<?php

namespace App\Http\Controllers;

use App\Models\HelpVideo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Lire une vidéo de formation.
 *
 * Servie par le contrôleur, jamais par un lien public : le fichier est sur le
 * disque privé, et seule une session qui a le droit de la voir la reçoit.
 * BinaryFileResponse répond aux requêtes `Range` du lecteur : on avance dans
 * une vidéo de deux heures sans la télécharger en entier.
 */
class HelpVideoStreamController extends Controller
{
    public function __invoke(Request $request, HelpVideo $helpVideo): BinaryFileResponse
    {
        // 404 et non 403 : une vidéo qu'on ne peut pas voir n'existe pas pour soi.
        abort_unless(
            HelpVideo::query()->visibleTo($request->user())->whereKey($helpVideo->id)->exists(),
            404,
        );

        $disk = Storage::disk(HelpVideo::DISK);

        abort_unless($disk->exists($helpVideo->path), 404);

        return response()->file($disk->path($helpVideo->path), [
            'Content-Type' => $helpVideo->mime_type ?? 'video/mp4',
            // Le navigateur garde la vidéo une heure, pour lui seul.
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
