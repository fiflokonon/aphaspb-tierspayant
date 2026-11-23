import { describe, expect, test } from 'vitest';
import {
    chunkAt,
    laravelHeaders,
    uploadInChunks,
    UploadError,
} from './chunkedUpload';
import type { Send } from './chunkedUpload';

const target = { chunkUrl: '/chunk', completeUrl: '/complete', chunkBytes: 4 };

function json(status: number, body: unknown): Response {
    return new Response(JSON.stringify(body), { status });
}

/** Un serveur qui tient le compte des octets reçus, comme le contrôleur. */
function server(script: (offset: number, call: number) => Response | null) {
    const offsets: number[] = [];
    let completed = false;

    const send: Send = async (url, init) => {
        if (url === '/complete') {
            completed = true;

            return json(200, { published: true });
        }

        const offset = Number(
            (init.headers as Record<string, string>)['Upload-Offset'],
        );
        offsets.push(offset);

        const response = script(offset, offsets.length);

        if (response === null) {
            throw new TypeError('Failed to fetch');
        }

        return response;
    };

    return { send, offsets, completed: () => completed };
}

describe('chunkAt', () => {
    test('cuts the file into chunks, the last one shorter', () => {
        expect(chunkAt(10, 0, 4)).toEqual({ start: 0, end: 4 });
        expect(chunkAt(10, 8, 4)).toEqual({ start: 8, end: 10 });
        expect(chunkAt(10, 10, 4)).toBeNull();
    });
});

describe('uploadInChunks', () => {
    test('sends every chunk in order, then publishes', async () => {
        const fake = server((offset) =>
            json(200, { received: Math.min(10, offset + 4) }),
        );
        const progress: number[] = [];

        await uploadInChunks(new Blob(['0123456789']), target, {
            send: fake.send,
            onProgress: (received) => progress.push(received),
        });

        expect(fake.offsets).toEqual([0, 4, 8]);
        expect(progress).toEqual([0, 4, 8, 10]);
        expect(fake.completed()).toBe(true);
    });

    test('resumes from what the server holds, not from its own count', async () => {
        // The server already holds 8 bytes: the answer to the first chunk was lost.
        const fake = server((offset) =>
            offset === 8
                ? json(200, { received: 10 })
                : json(409, { received: 8 }),
        );

        await uploadInChunks(new Blob(['0123456789']), target, {
            send: fake.send,
        });

        expect(fake.offsets).toEqual([0, 8]);
    });

    test('retries a chunk lost to the network', async () => {
        const fake = server((offset, call) =>
            call === 1
                ? null
                : json(200, { received: Math.min(10, offset + 4) }),
        );

        await uploadInChunks(new Blob(['0123456789']), target, {
            send: fake.send,
            retryDelay: 0,
        });

        expect(fake.offsets).toEqual([0, 0, 4, 8]);
    });

    test('gives up after the retries, without publishing', async () => {
        const fake = server(() => json(503, {}));

        await expect(
            uploadInChunks(new Blob(['0123456789']), target, {
                send: fake.send,
                retries: 2,
                retryDelay: 0,
            }),
        ).rejects.toBeInstanceOf(UploadError);

        expect(fake.offsets).toEqual([0, 0, 0]);
        expect(fake.completed()).toBe(false);
    });

    test('stops at once on a refusal, with the server message', async () => {
        const fake = server(() =>
            json(422, { message: 'La vidéo dépasse la taille annoncée.' }),
        );

        await expect(
            uploadInChunks(new Blob(['0123456789']), target, {
                send: fake.send,
            }),
        ).rejects.toThrow('La vidéo dépasse la taille annoncée.');

        expect(fake.offsets).toEqual([0]);
    });
});

describe('laravelHeaders', () => {
    test('carries the decoded XSRF token from the cookie', () => {
        expect(
            laravelHeaders('theme=dark; XSRF-TOKEN=abc%3D%3D; other=1')[
                'X-XSRF-TOKEN'
            ],
        ).toBe('abc==');
    });

    test('sends no token header when the cookie has none', () => {
        expect(laravelHeaders('theme=dark')).not.toHaveProperty('X-XSRF-TOKEN');
    });
});
