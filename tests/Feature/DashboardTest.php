<?php

use App\Enums\PharmacyRole;
use App\Models\Pharmacy;
use App\Models\PharmacyInvitation;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

// The dashboard is gated by the declare-payments ability, which reads the
// Joomla group ids from configuration.
beforeEach(function () {
    useJoomlaTestKeys();
    // Les invitations de membres sont éteintes par défaut ; les cas qui les
    // montrent couvrent leur fonctionnement une fois rallumées.
    config(['app.member_invitations' => true]);
});

test('guests are redirected to the login page', function () {
    $user = User::factory()->create();
    $pharmacy = $user->currentPharmacy;

    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $pharmacy = $user->currentPharmacy;

    $response = $this
        ->actingAs($user)
        ->get(route('dashboard'));

    $response->assertOk();
});

test('dashboard includes pending invitations for the authenticated user', function () {
    $owner = User::factory()->create(['name' => 'Taylor Otwell']);
    $invitedUser = User::factory()->create(['email' => 'invited@example.com']);
    $pharmacy = Pharmacy::factory()->create(['name' => 'Laravel Pharmacy']);

    $pharmacy->members()->attach($owner, ['role' => PharmacyRole::Owner->value]);

    $invitation = PharmacyInvitation::factory()->create([
        'pharmacy_id' => $pharmacy->id,
        'email' => 'invited@example.com',
        'invited_by' => $owner->id,
    ]);

    $response = $this
        ->actingAs($invitedUser)
        ->get(route('dashboard'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('pharmacy/Dashboard')
        ->has('pendingInvitations', 1)
        ->where('pendingInvitations.0.code', $invitation->code)
        ->where('pendingInvitations.0.inviterName', 'Taylor Otwell')
        ->where('pendingInvitations.0.pharmacy.name', 'Laravel Pharmacy')
        ->where('pendingInvitations.0.pharmacy.slug', $pharmacy->slug)
        ->missing('pendingInvitations.0.pharmacyName'),
    );
});

test('dashboard does not include accepted invitations', function () {
    $owner = User::factory()->create();
    $invitedUser = User::factory()->create(['email' => 'invited@example.com']);
    $pharmacy = Pharmacy::factory()->create();

    $pharmacy->members()->attach($owner, ['role' => PharmacyRole::Owner->value]);

    PharmacyInvitation::factory()->accepted()->create([
        'pharmacy_id' => $pharmacy->id,
        'email' => 'invited@example.com',
        'invited_by' => $owner->id,
    ]);

    $response = $this
        ->actingAs($invitedUser)
        ->get(route('dashboard'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('pharmacy/Dashboard')
        ->has('pendingInvitations', 0),
    );
});

test('dashboard excludes expired invitations without deleting them', function () {
    $owner = User::factory()->create();
    $invitedUser = User::factory()->create(['email' => 'invited@example.com']);
    $pharmacy = Pharmacy::factory()->create();

    $pharmacy->members()->attach($owner, ['role' => PharmacyRole::Owner->value]);

    $invitation = PharmacyInvitation::factory()->expired()->create([
        'pharmacy_id' => $pharmacy->id,
        'email' => 'invited@example.com',
        'invited_by' => $owner->id,
    ]);

    $response = $this
        ->actingAs($invitedUser)
        ->get(route('dashboard'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('pharmacy/Dashboard')
        ->has('pendingInvitations', 0),
    );

    $this->assertDatabaseHas('pharmacy_invitations', [
        'id' => $invitation->id,
    ]);
});

test('dashboard does not include or delete other users invitations', function () {
    $owner = User::factory()->create();
    $invitedUser = User::factory()->create(['email' => 'invited@example.com']);
    $pharmacy = Pharmacy::factory()->create();

    $pharmacy->members()->attach($owner, ['role' => PharmacyRole::Owner->value]);

    $invitation = PharmacyInvitation::factory()->expired()->create([
        'pharmacy_id' => $pharmacy->id,
        'email' => 'someone@example.com',
        'invited_by' => $owner->id,
    ]);

    $response = $this
        ->actingAs($invitedUser)
        ->get(route('dashboard'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('pharmacy/Dashboard')
        ->has('pendingInvitations', 0),
    );

    $this->assertDatabaseHas('pharmacy_invitations', [
        'id' => $invitation->id,
    ]);
});
