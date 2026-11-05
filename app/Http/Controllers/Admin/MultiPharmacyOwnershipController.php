<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveMultiPharmacyOwnershipRequest;
use App\Services\Settings\SettingsRepository;
use Illuminate\Http\RedirectResponse;

/**
 * Whether a titulaire may own more than one officine.
 *
 * Only the switch lives here: PharmacyPolicy::create applies it.
 */
class MultiPharmacyOwnershipController extends Controller
{
    public function __construct(protected SettingsRepository $settings)
    {
        //
    }

    public function __invoke(SaveMultiPharmacyOwnershipRequest $request): RedirectResponse
    {
        $this->settings->set(
            SettingsRepository::MULTI_PHARMACY_OWNERSHIP,
            $request->boolean('allowed') ? 1 : 0,
        );

        return back();
    }
}
