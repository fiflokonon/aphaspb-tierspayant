<?php

use App\Models\User;
use App\Services\Settings\SettingsRepository;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    useJoomlaTestKeys();
    $this->admin = User::factory()->networkAdmin()->notOnboarded()->create();
});

test('one officine per titulaire is the default', function () {
    $this->actingAs($this->admin)
        ->get(route('admin.pharmacies'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('multiPharmacyOwnershipAllowed', false));
});

test('the admin opens and closes multi-officine mode', function () {
    $this->actingAs($this->admin)
        ->from(route('admin.pharmacies'))
        ->patch(route('admin.settings.multi-pharmacy'), ['allowed' => true])
        ->assertRedirect(route('admin.pharmacies'));

    expect(app(SettingsRepository::class)->multiPharmacyOwnershipAllowed())->toBeTrue();

    $this->actingAs($this->admin)
        ->patch(route('admin.settings.multi-pharmacy'), ['allowed' => false]);

    expect(app(SettingsRepository::class)->multiPharmacyOwnershipAllowed())->toBeFalse();
});

test('an officine cannot open multi-officine mode', function () {
    $this->actingAs(User::factory()->create())
        ->patch(route('admin.settings.multi-pharmacy'), ['allowed' => true])
        ->assertForbidden();

    expect(app(SettingsRepository::class)->multiPharmacyOwnershipAllowed())->toBeFalse();
});
