<?php

use App\Enums\PeriodHalf;
use App\Enums\PharmacyRole;
use App\Models\Declaration;
use App\Models\Insurer;
use App\Models\NilDeclaration;
use App\Models\Pharmacy;
use App\Models\User;
use App\Services\Declarations\DeclarationCalendar;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    useJoomlaTestKeys();
    $this->travelTo(CarbonImmutable::create(2026, 8, 15));

    $this->user = User::factory()->notOnboarded()->create(['name' => 'Awa Dossou']);
    $this->pharmacy = Pharmacy::factory()->create();
    $this->pharmacy->members()->attach($this->user, ['role' => PharmacyRole::Owner->value]);
    $this->user->switchPharmacy($this->pharmacy);
    $this->user = $this->user->fresh();

    // Alphabetical, which is the round's order: the fortnightly one first.
    $this->fortnightly = Insurer::factory()->create(['name' => sprintf('Officine %d · A quinzaine', $this->pharmacy->id)]);
    $this->monthly = Insurer::factory()->create(['name' => sprintf('Officine %d · B mensuel', $this->pharmacy->id)]);

    $this->pharmacy->insurers()->attach([
        $this->fortnightly->id => ['fortnightly' => true],
        $this->monthly->id => ['fortnightly' => false],
    ]);
});

/** @return array<string, mixed> */
function fortnightPayload(Insurer $insurer, ?PeriodHalf $half, array $overrides = []): array
{
    return [
        'insurer_id' => $insurer->id,
        'period_year' => 2026,
        'period_month' => 7,
        ...($half === null ? [] : ['period_half' => $half->value]),
        'amount_invoiced' => 500_000,
        'invoice_deposited_on' => '2026-07-16',
        'payments' => [],
        ...$overrides,
    ];
}

function julyIsComplete(Pharmacy $pharmacy): bool
{
    return collect(app(DeclarationCalendar::class)->months($pharmacy))
        ->firstWhere(fn (array $entry): bool => $entry['year'] === 2026 && $entry['month'] === 7)['isComplete'];
}

test('the round asks a fortnightly insurer for both halves before moving on', function () {
    $this->actingAs($this->user)
        ->get(route('pharmacy.declare', ['year' => 2026, 'month' => 7]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('pharmacy/Declare')
            ->where('insurer.id', $this->fortnightly->id)
            ->where('half.value', PeriodHalf::First->value)
            ->has('halves', 2));

    $this->actingAs($this->user)
        ->post(route('pharmacy.declare.store'), fortnightPayload($this->fortnightly, PeriodHalf::First))
        ->assertSessionHasNoErrors();

    $this->actingAs($this->user)
        ->get(route('pharmacy.declare', ['year' => 2026, 'month' => 7]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('insurer.id', $this->fortnightly->id)
            ->where('half.value', PeriodHalf::Second->value));

    $this->actingAs($this->user)
        ->post(route('pharmacy.declare.store'), fortnightPayload($this->fortnightly, PeriodHalf::Second))
        ->assertSessionHasNoErrors();

    $this->actingAs($this->user)
        ->get(route('pharmacy.declare', ['year' => 2026, 'month' => 7]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('insurer.id', $this->monthly->id)
            ->where('half.value', PeriodHalf::Whole->value)
            ->where('halves', []));
});

test('each fortnight is its own invoice, with its own deposit and delay', function () {
    $this->actingAs($this->user)->post(route('pharmacy.declare.store'), fortnightPayload($this->fortnightly, PeriodHalf::First, [
        'amount_invoiced' => 400_000,
        'invoice_deposited_on' => '2026-07-01',
        'payments' => [['amount' => 400_000, 'paid_on' => '2026-07-31']],
    ]))->assertSessionHasNoErrors();

    $this->actingAs($this->user)->post(route('pharmacy.declare.store'), fortnightPayload($this->fortnightly, PeriodHalf::Second, [
        'amount_invoiced' => 600_000,
        'invoice_deposited_on' => '2026-07-16',
        'payments' => [['amount' => 600_000, 'paid_on' => '2026-07-26']],
    ]))->assertSessionHasNoErrors();

    $halves = Declaration::query()->orderBy('period_half')->get();

    expect($halves)->toHaveCount(2)
        ->and($halves->pluck('period_half')->all())->toBe([PeriodHalf::First, PeriodHalf::Second])
        ->and($halves->pluck('amount_invoiced')->all())->toBe([400_000, 600_000])
        ->and($halves->pluck('delay_days')->all())->toBe([30, 10]);
});

test('a fortnightly insurer cannot be declared for the whole month', function () {
    $this->actingAs($this->user)
        ->post(route('pharmacy.declare.store'), fortnightPayload($this->fortnightly, null))
        ->assertSessionHasErrors('period_half');

    expect(Declaration::query()->count())->toBe(0);
});

test('a month already declared whole is not split into fortnights', function () {
    Declaration::factory()->create([
        'pharmacy_id' => $this->pharmacy->id,
        'insurer_id' => $this->fortnightly->id,
        'period_year' => 2026,
        'period_month' => 7,
    ]);

    $this->actingAs($this->user)
        ->post(route('pharmacy.declare.store'), fortnightPayload($this->fortnightly, PeriodHalf::First))
        ->assertSessionHasErrors('period_half');

    // The month begun whole keeps its shape, whatever the rhythm became since.
    $this->actingAs($this->user)
        ->get(route('pharmacy.declare', ['year' => 2026, 'month' => 7, 'insurer' => $this->fortnightly->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('half.value', PeriodHalf::Whole->value)
            ->where('halves', []));
});

test('a monthly insurer cannot be declared by fortnight', function () {
    $this->actingAs($this->user)
        ->post(route('pharmacy.declare.store'), fortnightPayload($this->monthly, PeriodHalf::First))
        ->assertSessionHasErrors('period_half');
});

test('a month is complete only once both fortnights are answered', function () {
    Declaration::factory()->create([
        'pharmacy_id' => $this->pharmacy->id,
        'insurer_id' => $this->monthly->id,
        'period_year' => 2026,
        'period_month' => 7,
    ]);
    Declaration::factory()->create([
        'pharmacy_id' => $this->pharmacy->id,
        'insurer_id' => $this->fortnightly->id,
        'period_year' => 2026,
        'period_month' => 7,
        'period_half' => PeriodHalf::First,
    ]);

    expect(julyIsComplete($this->pharmacy))->toBeFalse();

    // « Pas de facture » answers the second fortnight as a declaration would.
    $this->actingAs($this->user)
        ->post(route('pharmacy.nil-declarations.store'), [
            'insurer_id' => $this->fortnightly->id,
            'period_year' => 2026,
            'period_month' => 7,
            'period_half' => PeriodHalf::Second->value,
        ])
        ->assertSessionHasNoErrors();

    expect(NilDeclaration::query()->sole()->period_half)->toBe(PeriodHalf::Second)
        ->and(julyIsComplete($this->pharmacy))->toBeTrue();
});

test('a fortnight already declared cannot be reported as having no invoice', function () {
    Declaration::factory()->create([
        'pharmacy_id' => $this->pharmacy->id,
        'insurer_id' => $this->fortnightly->id,
        'period_year' => 2026,
        'period_month' => 7,
        'period_half' => PeriodHalf::First,
    ]);

    $this->actingAs($this->user)
        ->post(route('pharmacy.nil-declarations.store'), [
            'insurer_id' => $this->fortnightly->id,
            'period_year' => 2026,
            'period_month' => 7,
            'period_half' => PeriodHalf::First->value,
        ])
        ->assertSessionHasErrors('insurer_id');

    expect(NilDeclaration::query()->count())->toBe(0);
});

test('« no invoice for the remaining insurers » spares the other fortnight of the insurer being saved', function () {
    $this->actingAs($this->user)
        ->post(route('pharmacy.declare.store'), fortnightPayload($this->fortnightly, PeriodHalf::First, [
            'remaining_without_invoice' => '1',
        ]))
        ->assertSessionHasNoErrors();

    expect(NilDeclaration::query()->sole())
        ->insurer_id->toBe($this->monthly->id)
        ->period_half->toBe(PeriodHalf::Whole);
});

test('the dashboard catch-up reports every open fortnight as having no invoice', function () {
    $this->actingAs($this->user)
        ->post(route('pharmacy.nil-declarations.store'), ['period_year' => 2026, 'period_month' => 7])
        ->assertSessionHasNoErrors();

    expect(NilDeclaration::query()->orderBy('insurer_id')->orderBy('period_half')->get()
        ->map(fn (NilDeclaration $nil): array => [$nil->insurer_id, $nil->period_half])->all())
        ->toBe([
            [$this->fortnightly->id, PeriodHalf::First],
            [$this->fortnightly->id, PeriodHalf::Second],
            [$this->monthly->id, PeriodHalf::Whole],
        ])
        ->and(julyIsComplete($this->pharmacy))->toBeTrue();
});

test('the history names the fortnight and reopens it', function () {
    Declaration::factory()->create([
        'pharmacy_id' => $this->pharmacy->id,
        'insurer_id' => $this->fortnightly->id,
        'period_year' => 2026,
        'period_month' => 7,
        'period_half' => PeriodHalf::Second,
    ]);

    $this->actingAs($this->user)
        ->get(route('pharmacy.history'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('declarations.data.0.monthLabel', 'Juil. 26 · 2ᵉ quinzaine')
            ->where('declarations.data.0.editUrl', route('pharmacy.declare', [
                'insurer' => $this->fortnightly->id,
                'year' => 2026,
                'month' => 7,
                'half' => PeriodHalf::Second->value,
            ], absolute: false)));
});

test('the officine sets the billing rhythm of each insurer', function () {
    $this->actingAs($this->user)
        ->patch(route('pharmacy.insurers.update'), [
            'insurers' => [$this->fortnightly->id, $this->monthly->id],
            'fortnightly' => [$this->monthly->id],
        ])
        ->assertRedirect(route('pharmacy.insurers'));

    $this->actingAs($this->user)
        ->get(route('pharmacy.insurers'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('fortnightly', [$this->monthly->id]));
});
