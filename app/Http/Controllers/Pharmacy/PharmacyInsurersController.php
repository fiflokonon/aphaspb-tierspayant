<?php

namespace App\Http\Controllers\Pharmacy;

use App\Http\Controllers\Controller;
use App\Http\Requests\Onboarding\SavePharmacyInsurersRequest;
use App\Models\Declaration;
use App\Models\Insurer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The insurers an officine works with, editable after the onboarding.
 *
 * Untying an insurer removes it from the monthly round and nothing else: past
 * declarations are a register, not a consequence of the current selection, and
 * they keep counting in the network statistics.
 */
class PharmacyInsurersController extends Controller
{
    public function edit(Request $request): Response
    {
        $pharmacy = $request->user()->currentPharmacy;
        $links = $pharmacy->insurers()->get(['insurers.id']);
        $linked = $links->pluck('id');

        // One aggregate rather than a count per row: seven insurers today, but
        // the admin adds them freely and an N+1 here would be free to write.
        $declarations = Declaration::query()
            ->where('pharmacy_id', $pharmacy->id)
            ->selectRaw('insurer_id, COUNT(*) as total')
            ->groupBy('insurer_id')
            ->pluck('total', 'insurer_id');

        return Inertia::render('pharmacy/Insurers', [
            // Retired insurers this officine still works with belong here too.
            // Filtering on active alone made them invisible yet counted: the
            // officine could neither see them nor untie them, while the monthly
            // round kept offering them.
            'insurers' => Insurer::query()
                ->where(fn (Builder $query) => $query->active()->orWhereIn('id', $linked))
                ->orderBy('name')
                ->get(['id', 'name', 'is_active'])
                ->map(fn (Insurer $insurer): array => [
                    'id' => $insurer->id,
                    'name' => $insurer->name,
                    'isActive' => $insurer->is_active,
                    'declarations' => (int) ($declarations[$insurer->id] ?? 0),
                    // Construite ici et non côté Vue : le serveur possède les
                    // noms de route, comme partout ailleurs dans cet espace.
                    'url' => route('pharmacy.insurers.show', $insurer->id, absolute: false),
                ])
                ->all(),
            'selected' => $linked->all(),
            // Les assureurs facturés par quinzaine : deux déclarations par mois.
            'fortnightly' => $links
                ->filter(fn (Insurer $insurer): bool => (bool) $insurer->pivot?->getAttribute('fortnightly'))
                ->pluck('id')
                ->values()
                ->all(),
        ]);
    }

    public function update(SavePharmacyInsurersRequest $request): RedirectResponse
    {
        $pharmacy = $request->user()->currentPharmacy;

        /** @var list<int> $ids */
        $ids = array_map('intval', $request->validated('insurers') ?? []);

        if ($other = trim((string) $request->validated('other'))) {
            $ids[] = Insurer::query()
                ->firstOrCreate(['name' => $other], ['is_active' => false])
                ->id;
        }

        $fortnightly = array_map('intval', $request->validated('fortnightly') ?? []);

        // Le rythme vit sur le lien officine–assureur : changer de rythme ne
        // touche aucune déclaration passée, et un mois déjà entamé garde le
        // découpage qu'il a (MonthlyDeclarationRun::halvesFor()).
        $pharmacy->insurers()->sync(collect(array_unique($ids))->mapWithKeys(fn (int $id): array => [
            $id => ['fortnightly' => in_array($id, $fortnightly, true)],
        ])->all());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Your insurers have been saved.')]);

        return to_route('pharmacy.insurers');
    }
}
