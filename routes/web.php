<?php

use App\Http\Controllers\Admin\AnonymityThresholdController;
use App\Http\Controllers\Admin\DeclarationFollowUpController;
use App\Http\Controllers\Admin\DeclarationRangeController;
use App\Http\Controllers\Admin\EvaluationCampaignController;
use App\Http\Controllers\Admin\EvaluationSharingController;
use App\Http\Controllers\Admin\HelpVideoController;
use App\Http\Controllers\Admin\HelpVideoUploadController;
use App\Http\Controllers\Admin\InsurerManagementController;
use App\Http\Controllers\Admin\InsurerSheetController;
use App\Http\Controllers\Admin\MultiPharmacyOwnershipController;
use App\Http\Controllers\Admin\NetworkExportController;
use App\Http\Controllers\Admin\NetworkPenaltyLedgerController;
use App\Http\Controllers\Admin\NetworkStatsController;
use App\Http\Controllers\Admin\NetworkTrendsController;
use App\Http\Controllers\Admin\PharmacySheetController;
use App\Http\Controllers\Admin\RegionManagementController;
use App\Http\Controllers\Admin\RegisteredPharmaciesController;
use App\Http\Controllers\Auth\AccessDeniedController;
use App\Http\Controllers\Auth\EmailConflictController;
use App\Http\Controllers\Auth\JoomlaCallbackController;
use App\Http\Controllers\Auth\LoginRedirectController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Dev\LocalLoginController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\HelpVideoStreamController;
use App\Http\Controllers\HomeRedirectController;
use App\Http\Controllers\Notifications\NotificationCentreController;
use App\Http\Controllers\Onboarding\PharmacyInsurersController;
use App\Http\Controllers\Onboarding\PharmacyProfileController;
use App\Http\Controllers\Pharmacies\PharmacyInvitationController;
use App\Http\Controllers\Pharmacy\DeclarationController;
use App\Http\Controllers\Pharmacy\DeclarationHistoryController;
use App\Http\Controllers\Pharmacy\InsurerEvaluationController;
use App\Http\Controllers\Pharmacy\InsurerRelationshipController;
use App\Http\Controllers\Pharmacy\NilDeclarationController;
use App\Http\Controllers\Pharmacy\PaymentJourneyController;
use App\Http\Controllers\Pharmacy\PenaltySettlementController;
use App\Http\Controllers\Pharmacy\PharmacyExportController;
use App\Http\Controllers\Pharmacy\PharmacyInsurersController as MyInsurersController;
use App\Http\Controllers\Pharmacy\PharmacyPenaltyLedgerController;
use App\Http\Middleware\EnsurePharmacyMembership;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeRedirectController::class)->name('home');

Route::get('login', LoginRedirectController::class)->name('login');
Route::post('auth/callback', JoomlaCallbackController::class)->name('auth.callback');
Route::post('auth/logout', LogoutController::class)->name('auth.logout');
Route::get('auth/no-access', AccessDeniedController::class)->name('auth.denied');
Route::get('auth/email-conflict', EmailConflictController::class)->name('auth.email-conflict');

Route::middleware(['auth', 'can:manage-network'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('network', NetworkStatsController::class)->name('network');
        Route::get('trends', NetworkTrendsController::class)->name('trends');
        Route::get('pharmacies', RegisteredPharmaciesController::class)->name('pharmacies');
        // Fiches : un nom d'officine à côté d'un assureur qui lui doit de
        // l'argent, sans montant par officine (décision du 15/10/2026).
        Route::get('pharmacies/{pharmacy}', PharmacySheetController::class)->name('pharmacies.show');
        Route::patch('settings/multi-pharmacy', MultiPharmacyOwnershipController::class)->name('settings.multi-pharmacy');
        // Seul écran réseau où un nom d'officine côtoie une donnée de
        // déclaration (complet / partiel / rien) : spec suivi des déclarations.
        Route::get('declarations-followup', DeclarationFollowUpController::class)->name('declarations-followup');
        Route::patch('settings/declaration-range', DeclarationRangeController::class)->name('settings.declaration-range');
        Route::get('insurers', [InsurerManagementController::class, 'index'])->name('insurers');
        Route::post('insurers', [InsurerManagementController::class, 'store'])->name('insurers.store');
        Route::patch('insurers/{insurer}', [InsurerManagementController::class, 'update'])->name('insurers.update');
        Route::get('insurers/{insurer}', InsurerSheetController::class)->name('insurers.show');
        Route::get('regions', [RegionManagementController::class, 'index'])->name('regions');
        Route::post('regions', [RegionManagementController::class, 'store'])->name('regions.store');
        Route::patch('regions/{region}', [RegionManagementController::class, 'update'])->name('regions.update');
        Route::delete('regions/{region}', [RegionManagementController::class, 'destroy'])->name('regions.destroy');
        Route::patch('settings/anonymity', AnonymityThresholdController::class)->name('settings.anonymity');
        Route::get('evaluations', [EvaluationCampaignController::class, 'index'])->name('evaluations');
        Route::post('evaluations', [EvaluationCampaignController::class, 'store'])->name('evaluations.store');
        Route::patch('evaluations/{campaign}', [EvaluationCampaignController::class, 'update'])->name('evaluations.update');
        Route::patch('settings/evaluation-sharing', EvaluationSharingController::class)->name('settings.evaluation-sharing');
        Route::get('csv-exports', [NetworkExportController::class, 'index'])->name('csv-exports');
        Route::get('csv-exports/download', [NetworkExportController::class, 'download'])->name('csv-exports.download');
        Route::get('penalties', [NetworkPenaltyLedgerController::class, 'index'])->name('penalty-ledger');
        Route::get('penalties/download', [NetworkPenaltyLedgerController::class, 'download'])->name('penalty-ledger.download');
        // Vidéos de l'onglet « Aide » : déposées par morceaux, voir
        // HelpVideoUploadController. L'écran lui-même est la route `help`.
        Route::post('help-videos', [HelpVideoUploadController::class, 'store'])->name('help-videos.store');
        Route::put('help-videos/{helpVideo}/chunk', [HelpVideoUploadController::class, 'chunk'])->name('help-videos.chunk');
        Route::post('help-videos/{helpVideo}/complete', [HelpVideoUploadController::class, 'complete'])->name('help-videos.complete');
        Route::patch('help-videos/{helpVideo}', [HelpVideoController::class, 'update'])->name('help-videos.update');
        Route::patch('help-videos/{helpVideo}/position', [HelpVideoController::class, 'move'])->name('help-videos.move');
        Route::delete('help-videos/{helpVideo}', [HelpVideoController::class, 'destroy'])->name('help-videos.destroy');
    });

// L'onglet « Aide », commun aux deux espaces : chacun n'y voit que ses vidéos.
Route::middleware(['auth', 'can:access-tierspayant'])->group(function () {
    Route::get('help', HelpController::class)->name('help');
    Route::get('help/videos/{helpVideo}', HelpVideoStreamController::class)->name('help.videos.stream');
});

Route::middleware(['auth', 'can:declare-payments'])
    ->prefix('onboarding')
    ->name('onboarding.')
    ->group(function () {
        Route::get('/', [PharmacyProfileController::class, 'edit'])->name('profile');
        Route::post('/', [PharmacyProfileController::class, 'store'])->name('profile.store');
        Route::get('insurers', [PharmacyInsurersController::class, 'edit'])->name('insurers');
        Route::post('insurers', [PharmacyInsurersController::class, 'store'])->name('insurers.store');
    });

Route::middleware(['auth', 'can:declare-payments', 'onboarded'])
    ->prefix('pharmacy')
    ->name('pharmacy.')
    ->group(function () {
        Route::get('declare', [DeclarationController::class, 'show'])->name('declare');
        Route::post('declare', [DeclarationController::class, 'store'])->name('declare.store');
        Route::delete('declarations/{declaration}', [DeclarationController::class, 'destroy'])->name('declarations.destroy');
        Route::post('nil-declarations', [NilDeclarationController::class, 'store'])->name('nil-declarations.store');
        Route::delete('nil-declarations/{nilDeclaration}', [NilDeclarationController::class, 'destroy'])->name('nil-declarations.destroy');
        Route::get('history', DeclarationHistoryController::class)->name('history');
        Route::get('insurers', [MyInsurersController::class, 'edit'])->name('insurers');
        Route::patch('insurers', [MyInsurersController::class, 'update'])->name('insurers.update');
        // Nommée « show » : Wayfinder dérive le symbole TypeScript du dernier
        // segment du nom de route, et un mot réservé JS y casse l'inférence.
        Route::get('insurers/{insurer}', InsurerRelationshipController::class)->name('insurers.show');
        Route::get('evaluations', [InsurerEvaluationController::class, 'index'])->name('evaluations');
        Route::get('evaluations/{insurer}', [InsurerEvaluationController::class, 'edit'])->name('evaluations.edit');
        Route::put('evaluations/{insurer}', [InsurerEvaluationController::class, 'update'])->name('evaluations.update');
        Route::post('declarations/{declaration}/penalty-settlement', [PenaltySettlementController::class, 'store'])->name('penalty-settlement.store');
        Route::delete('declarations/{declaration}/penalty-settlement', [PenaltySettlementController::class, 'destroy'])->name('penalty-settlement.destroy');
        // Nommée « data-exports » et non « exports » : Wayfinder dérive le nom
        // du symbole TypeScript du nom de la route, et `export const exports`
        // entre en collision avec le `exports` de CommonJS — vue-tsc perd alors
        // le typage expando et refuse `.url()` et `.form`.
        Route::get('exports', [PharmacyExportController::class, 'index'])->name('data-exports');
        Route::get('exports/download', [PharmacyExportController::class, 'download'])->name('data-exports.download');
        // « penalty-ledger » et non « penalties » seul : le nom dit ce qu'est
        // l'écran, et aucun segment ne heurte un global JS côté Wayfinder.
        Route::get('penalties', [PharmacyPenaltyLedgerController::class, 'index'])->name('penalty-ledger');
        Route::get('penalties/download', [PharmacyPenaltyLedgerController::class, 'download'])->name('penalty-ledger.download');
    });

Route::prefix('{current_pharmacy}')
    ->middleware(['auth', 'verified', 'can:declare-payments', 'onboarded', EnsurePharmacyMembership::class])
    ->group(function () {
        Route::get('dashboard', PaymentJourneyController::class)->name('dashboard');
    });

Route::middleware(['auth'])->group(function () {
    Route::get('notifications', [NotificationCentreController::class, 'index'])->name('notifications.index');
    Route::patch('notifications/{notification}', [NotificationCentreController::class, 'update'])->name('notifications.update');

    Route::post('invitations/{invitation}/accept', [PharmacyInvitationController::class, 'accept'])->name('invitations.accept');
    Route::delete('invitations/{invitation}', [PharmacyInvitationController::class, 'decline'])->name('invitations.decline');
});

require __DIR__.'/settings.php';

/*
|--------------------------------------------------------------------------
| Local development only
|--------------------------------------------------------------------------
|
| A side door that opens a session without Joomla, so the screens can be
| looked at before the CMS plugin exists. Registered only when the
| application is local: in production these routes are absent from the
| router, not merely guarded. tests/Feature/Dev/LocalLoginTest.php asserts
| that absence.
|
*/

if (app()->isLocal()) {
    Route::get('dev/login/{profile}', LocalLoginController::class)->name('dev.login');
}
