/**
 * Envoi d'une vidéo de formation par morceaux.
 *
 * Une vidéo d'une heure pèse vite 200 Mo : bien au-delà de ce qu'un
 * hébergement mutualisé accepte en un envoi, et une coupure au 180ᵉ Mo ferait
 * tout recommencer. Le fichier part donc en morceaux, chacun dans le corps
 * brut d'un PUT, avec sa position dans l'en-tête `Upload-Offset`.
 *
 * Le serveur (HelpVideoUploadController) répond toujours combien d'octets il
 * tient : c'est cette valeur, et non un compteur local, qui dit d'où repartir.
 * Un morceau dont l'accusé s'est perdu est ainsi renvoyé sans dommage, et un
 * trou est comblé.
 */

export type UploadTarget = {
    chunkUrl: string;
    completeUrl: string;
    chunkBytes: number;
};

export type Send = (url: string, init: RequestInit) => Promise<Response>;

export type UploadOptions = {
    /** fetch(), remplaçable dans les tests. */
    send?: Send;
    onProgress?: (received: number, total: number) => void;
    signal?: AbortSignal;
    /** Nouvelles tentatives par morceau, sur coupure réseau ou erreur 5xx. */
    retries?: number;
    /** Attente avant une nouvelle tentative, en ms (doublée à chaque fois). */
    retryDelay?: number;
    headers?: Record<string, string>;
};

export class UploadError extends Error {}

/** Le morceau qui commence à `offset`, ou null quand tout est envoyé. */
export function chunkAt(
    size: number,
    offset: number,
    chunkBytes: number,
): { start: number; end: number } | null {
    if (offset >= size) {
        return null;
    }

    return { start: offset, end: Math.min(size, offset + chunkBytes) };
}

/**
 * Les en-têtes que Laravel attend d'une requête fetch() : le jeton CSRF lu
 * dans le cookie XSRF-TOKEN, et une réponse JSON plutôt qu'une redirection.
 */
export function laravelHeaders(cookie: string): Record<string, string> {
    const token = cookie
        .split('; ')
        .find((entry) => entry.startsWith('XSRF-TOKEN='))
        ?.slice('XSRF-TOKEN='.length);

    return {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...(token ? { 'X-XSRF-TOKEN': decodeURIComponent(token) } : {}),
    };
}

async function messageOf(
    response: Response,
    fallback: string,
): Promise<string> {
    try {
        const body = (await response.json()) as { message?: string };

        return body.message ?? fallback;
    } catch {
        return fallback;
    }
}

async function receivedOf(response: Response): Promise<number | null> {
    try {
        const body = (await response.json()) as { received?: number };

        return typeof body.received === 'number' ? body.received : null;
    } catch {
        return null;
    }
}

function wait(ms: number, signal?: AbortSignal): Promise<void> {
    return new Promise((resolve, reject) => {
        const timer = setTimeout(resolve, ms);

        signal?.addEventListener('abort', () => {
            clearTimeout(timer);
            reject(new DOMException('Envoi annulé.', 'AbortError'));
        });
    });
}

/**
 * Envoie `file` morceau par morceau, puis demande la publication.
 *
 * Rejette avec une UploadError portant le message du serveur sur un refus
 * (fichier trop grand, contenu qui n'est pas une vidéo), ou après avoir épuisé
 * les nouvelles tentatives d'un morceau.
 */
export async function uploadInChunks(
    file: Blob,
    target: UploadTarget,
    options: UploadOptions = {},
): Promise<void> {
    const send = options.send ?? ((url, init) => fetch(url, init));
    const retries = options.retries ?? 4;
    const retryDelay = options.retryDelay ?? 1000;
    const headers = options.headers ?? {};
    let offset = 0;

    options.onProgress?.(0, file.size);

    for (
        let chunk = chunkAt(file.size, offset, target.chunkBytes);
        chunk !== null;
        chunk = chunkAt(file.size, offset, target.chunkBytes)
    ) {
        let attempt = 0;

        for (;;) {
            let response: Response | null = null;

            try {
                response = await send(target.chunkUrl, {
                    method: 'PUT',
                    headers: {
                        ...headers,
                        'Content-Type': 'application/octet-stream',
                        'Upload-Offset': String(chunk.start),
                    },
                    body: file.slice(chunk.start, chunk.end),
                    signal: options.signal,
                });
            } catch (error) {
                if (options.signal?.aborted) {
                    throw error;
                }
            }

            // Accepté, ou hors de séquence : dans les deux cas le serveur dit
            // où il en est, et c'est de là qu'on repart.
            if (response !== null && (response.ok || response.status === 409)) {
                const received = await receivedOf(response);

                if (received === null) {
                    throw new UploadError(
                        await messageOf(response, "L'envoi a été interrompu."),
                    );
                }

                offset = received;
                break;
            }

            // Un refus franc ne se répare pas en réessayant.
            if (response !== null && response.status < 500) {
                throw new UploadError(
                    await messageOf(response, "L'envoi a été refusé."),
                );
            }

            if (attempt >= retries) {
                throw new UploadError(
                    'La connexion a été perdue pendant l’envoi. Réessayez.',
                );
            }

            await wait(retryDelay * 2 ** attempt, options.signal);
            attempt++;
        }

        options.onProgress?.(offset, file.size);
    }

    const response = await send(target.completeUrl, {
        method: 'POST',
        headers,
        signal: options.signal,
    });

    if (!response.ok) {
        throw new UploadError(
            await messageOf(response, 'La vidéo n’a pas pu être publiée.'),
        );
    }
}
