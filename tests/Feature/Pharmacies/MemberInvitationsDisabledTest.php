<?php

use App\Enums\PharmacyRole;
use App\Models\Pharmacy;
use App\Models\PharmacyInvitation;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

// L'invitation de membres est hors périmètre : éteinte par défaut, elle ne
// s'envoie pas et ne se montre nulle part. Aucun override de config ici.
beforeEach(fn () => useJoomlaTestKeys());

/**
 * Une invitation en attente pour $invited, envoyée par le titulaire de $pharmacy.
 */
function pendingInvitationFor(User $invited, Pharmacy $pharmacy): PharmacyInvitation
{
    $owner = User::factory()->create();
    $pharmacy->members()->attach($owner, ['role' => PharmacyRole::Owner->value]);

    return PharmacyInvitation::factory()->create([
        'pharmacy_id' => $pharmacy->id,
        'email' => $invited->email,
        'invited_by' => $owner->id,
    ]);
}

test('member invitations are off by default', function () {
    expect(PharmacyInvitation::enabled())->toBeFalse();
});

test('the titulaire is not offered to invite and sees no pending invitation', function () {
    $owner = User::factory()->create();
    $pharmacy = $owner->currentPharmacy;

    PharmacyInvitation::factory()->create([
        'pharmacy_id' => $pharmacy->id,
        'invited_by' => $owner->id,
    ]);

    $this->actingAs($owner)
        ->get(route('pharmacies.edit', $pharmacy))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('permissions.canCreateInvitation', false)
            ->where('permissions.canCancelInvitation', false)
            ->has('invitations', 0),
        );
});

test('sending an invitation is refused', function () {
    Notification::fake();

    $owner = User::factory()->create();

    $this->actingAs($owner)
        ->post(route('pharmacies.invitations.store', $owner->currentPharmacy), [
            'email' => 'invited@example.com',
            'role' => PharmacyRole::Member->value,
        ])
        ->assertForbidden();

    $this->assertDatabaseCount('pharmacy_invitations', 0);
    Notification::assertNothingSent();
});

test('an invitation already on record shows up nowhere', function () {
    $invited = User::factory()->create();
    pendingInvitationFor($invited, Pharmacy::factory()->create());

    // Officine explicite : créer celle de l'expéditeur a déplacé l'officine
    // par défaut des URL.
    $this->actingAs($invited)
        ->get(route('dashboard', ['current_pharmacy' => $invited->currentPharmacy->slug]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('pendingInvitations', 0)
            ->where('notificationCount', 0),
        );

    $this->actingAs($invited)
        ->get(route('notifications.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('notifications.unread', 0)
            ->has('notifications.items.data', 0),
        );
});

test('an invitation already on record can be neither accepted nor declined', function () {
    $invited = User::factory()->create();
    $pharmacy = Pharmacy::factory()->create();
    $invitation = pendingInvitationFor($invited, $pharmacy);

    $this->actingAs($invited)
        ->post(route('invitations.accept', $invitation))
        ->assertNotFound();

    $this->actingAs($invited)
        ->delete(route('invitations.decline', $invitation))
        ->assertNotFound();

    expect($pharmacy->members()->whereKey($invited->id)->exists())->toBeFalse();
    expect($invitation->fresh())->not->toBeNull();
});
