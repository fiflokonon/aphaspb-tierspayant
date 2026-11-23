<?php

namespace App\Http\Controllers;

use App\Enums\HelpVideoAudience;
use App\Models\HelpVideo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * L'onglet « Aide » : les vidéos de formation à la plateforme.
 *
 * Un seul écran pour les deux espaces. L'administration y voit toutes les
 * vidéos et de quoi les tenir ; une officine, celles qui la concernent.
 */
class HelpController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $canManage = Gate::allows('manage-network');

        return Inertia::render('help/Index', [
            'videos' => HelpVideo::query()
                ->visibleTo($request->user())
                ->orderBy('position')
                ->orderBy('id')
                ->get()
                ->map(fn (HelpVideo $video): array => [
                    'id' => $video->id,
                    'title' => $video->title,
                    'description' => $video->description,
                    'audience' => $video->audience->value,
                    'audienceLabel' => $video->audience->label(),
                    'sizeBytes' => $video->size_bytes,
                    'streamUrl' => route('help.videos.stream', $video, absolute: false),
                    // Construites ici : le serveur possède les noms de route.
                    'updateUrl' => $canManage ? route('admin.help-videos.update', $video, absolute: false) : null,
                    'moveUrl' => $canManage ? route('admin.help-videos.move', $video, absolute: false) : null,
                    'destroyUrl' => $canManage ? route('admin.help-videos.destroy', $video, absolute: false) : null,
                ])
                ->all(),
            'manage' => $canManage ? [
                'uploadUrl' => route('admin.help-videos.store', absolute: false),
                'maxSizeBytes' => HelpVideo::MAX_SIZE_BYTES,
                'audiences' => array_map(
                    fn (HelpVideoAudience $audience): array => ['value' => $audience->value, 'label' => $audience->label()],
                    HelpVideoAudience::cases(),
                ),
            ] : null,
        ]);
    }
}
