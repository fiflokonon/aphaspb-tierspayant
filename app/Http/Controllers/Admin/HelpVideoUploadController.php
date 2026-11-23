<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StartHelpVideoUploadRequest;
use App\Models\HelpVideo;
use finfo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;

/**
 * Déposer une vidéo de formation par morceaux.
 *
 * Une vidéo d'une heure pèse vite 200 Mo, bien au-delà des 2 à 8 Mo qu'un
 * hébergement mutualisé accepte en un envoi. Le navigateur annonce donc le
 * fichier (store), l'envoie en morceaux de HelpVideo::CHUNK_BYTES dans le
 * corps brut de requêtes PUT (chunk), puis demande la publication (complete).
 *
 * Chaque morceau dit où il commence (en-tête `Upload-Offset`) : un morceau
 * renvoyé après une coupure réseau est reconnu et ignoré, et un trou est
 * refusé avec la position attendue, d'où le navigateur reprend.
 *
 * Réponses JSON : ces requêtes partent de fetch(), pas d'une visite Inertia.
 */
class HelpVideoUploadController extends Controller
{
    public function store(StartHelpVideoUploadRequest $request): JsonResponse
    {
        $extension = Str::lower(pathinfo($request->validated('file_name'), PATHINFO_EXTENSION));

        $video = DB::transaction(function () use ($request, $extension): HelpVideo {
            $video = HelpVideo::query()->create([
                'title' => $request->validated('title'),
                'description' => $request->validated('description'),
                'audience' => $request->validated('audience'),
                // En fin de liste : la dernière déposée vient après les autres.
                'position' => (int) HelpVideo::query()->max('position') + 1,
                'path' => 'help-videos/'.Str::uuid().'.'.$extension,
                'original_name' => $request->validated('file_name'),
                'size_bytes' => $request->integer('file_size'),
            ]);

            Storage::disk(HelpVideo::DISK)->put($video->path, '');

            return $video;
        });

        return response()->json([
            'chunkUrl' => route('admin.help-videos.chunk', $video),
            'completeUrl' => route('admin.help-videos.complete', $video),
            'cancelUrl' => route('admin.help-videos.destroy', $video),
            'chunkBytes' => HelpVideo::CHUNK_BYTES,
        ], 201);
    }

    public function chunk(Request $request, HelpVideo $helpVideo): JsonResponse
    {
        abort_if($helpVideo->isPublished(), 409, 'Cette vidéo est déjà publiée.');

        $offset = $request->header('Upload-Offset');
        $body = $request->getContent();
        $length = strlen($body);

        if (! is_string($offset) || ! ctype_digit($offset) || $length === 0 || $length > HelpVideo::CHUNK_BYTES) {
            return response()->json(['message' => 'Morceau de vidéo invalide.'], 422);
        }

        $offset = (int) $offset;

        // Verrouillée le temps d'écrire : deux onglets qui enverraient la même
        // vidéo ne doivent pas entrelacer leurs morceaux dans le fichier.
        return DB::transaction(function () use ($helpVideo, $offset, $body, $length): JsonResponse {
            $video = HelpVideo::query()->lockForUpdate()->findOrFail($helpVideo->id);

            // Déjà reçu : le navigateur renvoie un morceau dont il n'a pas eu
            // l'accusé. Rien à écrire, il continue après.
            if ($offset + $length <= $video->received_bytes) {
                return response()->json(['received' => $video->received_bytes]);
            }

            if ($offset !== $video->received_bytes) {
                return response()->json([
                    'message' => 'Le morceau ne suit pas le précédent.',
                    'received' => $video->received_bytes,
                ], 409);
            }

            if ($offset + $length > $video->size_bytes) {
                return response()->json(['message' => 'La vidéo dépasse la taille annoncée.'], 422);
            }

            file_put_contents(Storage::disk(HelpVideo::DISK)->path($video->path), $body, FILE_APPEND | LOCK_EX);

            $video->forceFill(['received_bytes' => $offset + $length])->save();

            return response()->json(['received' => $video->received_bytes]);
        });
    }

    public function complete(HelpVideo $helpVideo): JsonResponse
    {
        if ($helpVideo->isPublished()) {
            return response()->json(['message' => 'Cette vidéo est déjà publiée.'], 409);
        }

        if (! $helpVideo->isFullyReceived()) {
            return response()->json([
                'message' => 'La vidéo n’est pas encore entièrement reçue.',
                'received' => $helpVideo->received_bytes,
            ], 409);
        }

        // Le contenu, pas l'extension : seul ce que le navigateur sait lire
        // dans une balise <video> est publié. finfo directement, et non
        // Storage::mimeType() : Flysystem retombe sur l'extension quand le
        // contenu est « inconclusif », et un texte nommé .mp4 passerait.
        $mimeType = (new finfo(FILEINFO_MIME_TYPE))->file(Storage::disk(HelpVideo::DISK)->path($helpVideo->path));

        if (! in_array($mimeType, ['video/mp4', 'video/webm'], true)) {
            $helpVideo->delete();

            return response()->json(['message' => 'Ce fichier n’est pas une vidéo MP4 ou WebM.'], 422);
        }

        $helpVideo->publish($mimeType);

        Inertia::flash('toast', ['type' => 'success', 'message' => sprintf('« %s » est en ligne.', $helpVideo->title)]);

        return response()->json(['published' => true]);
    }
}
