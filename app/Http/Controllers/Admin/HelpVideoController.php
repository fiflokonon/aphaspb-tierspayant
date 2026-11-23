<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveHelpVideoRequest;
use App\Models\HelpVideo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Tenir la liste des vidéos de formation : fiche, ordre, retrait.
 */
class HelpVideoController extends Controller
{
    public function update(SaveHelpVideoRequest $request, HelpVideo $helpVideo): RedirectResponse
    {
        $helpVideo->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Vidéo mise à jour.']);

        return to_route('help');
    }

    /**
     * Monter ou descendre une vidéo d'un cran.
     *
     * La liste est renumérotée de 1 à n à chaque déplacement : des positions
     * égales ou trouées (vidéos retirées) ne laissent jamais un bouton sans
     * effet.
     */
    public function move(Request $request, HelpVideo $helpVideo): RedirectResponse
    {
        $direction = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]])['direction'];

        DB::transaction(function () use ($helpVideo, $direction) {
            $ids = HelpVideo::query()
                ->whereNotNull('published_at')
                ->orderBy('position')
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id')
                ->all();

            $index = array_search($helpVideo->id, $ids, true);

            if (! is_int($index)) {
                return;
            }

            $target = $direction === 'up' ? $index - 1 : $index + 1;

            if (! isset($ids[$target])) {
                return;
            }

            [$ids[$index], $ids[$target]] = [$ids[$target], $ids[$index]];

            foreach ($ids as $position => $id) {
                HelpVideo::query()->whereKey($id)->update(['position' => $position + 1]);
            }
        });

        return to_route('help');
    }

    /**
     * Retirer une vidéo, ou abandonner un envoi en cours : la ligne et le
     * fichier partent ensemble (HelpVideo::booted()).
     */
    public function destroy(Request $request, HelpVideo $helpVideo): RedirectResponse
    {
        $helpVideo->delete();

        if ($helpVideo->isPublished()) {
            Inertia::flash('toast', ['type' => 'success', 'message' => sprintf('« %s » a été retirée.', $helpVideo->title)]);
        }

        return to_route('help');
    }
}
