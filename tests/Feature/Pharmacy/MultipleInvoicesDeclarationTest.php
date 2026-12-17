<?php

use App\Enums\PharmacyRole;
use App\Models\Declaration;
use App\Models\DeclarationDeletion;
use App\Models\Insurer;
use App\Models\NilDeclaration;
use App\Models\Pharmacy;
use App\Models\User;
use App\Services\Declarations\InvoiceSafeguards;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    useJoomlaTestKeys();
    $this->travelTo(CarbonImmutable::create(2026, 8, 15));

    $this->user = User::factory()->notOnboarded()->create(['name' => 'Awa Dossou']);
    $this->pharmacy = Pharmacy::factory()->create();
    $this->pharmacy->members()->attach($this->user, ['role' => PharmacyRole::Owner->value]);
    $this->user->switchPharmacy($this->pharmacy);
    $this->user = $this->user->fresh();

    // Alphabetical, which is the round's order.
    $this->first = Insurer::factory()->create(['name' => sprintf('Officine %d · A', $this->pharmacy->id)]);
    $this->second = Insurer::factory()->create(['name' => sprintf('Officine %d · B', $this->pharmacy->id)]);

    $this->pharmacy->insurers()->attach([$this->first->id, $this->second->id]);
});

/** @return array<string, mixed> */
function invoicePayload(Insurer $insurer, int|string|null $rank, array $overrides = []): array
{
    return [
        'insurer_id' => $insurer->id,
        'period_year' => 2026,
        'period_month' => 7,
        ...($rank === null ? [] : ['invoice_rank' => $rank]),
        'amount_invoiced' => 500_000,
        'invoice_deposited_on' => '2026-07-16',
        'payments' => [],
        ...$overrides,
    ];
}

function julyInvoice(Pharmacy $pharmacy, Insurer $insurer, int $rank, array $attributes = []): Declaration
{
    return Declaration::factory()->create([
        'pharmacy_id' => $pharmacy->id,
        'insurer_id' => $insurer->id,
        'period_year' => 2026,
        'period_month' => 7,
        'invoice_rank' => $rank,
        ...$attributes,
    ]);
}

test('an insurer takes as many invoices as the month holds, each with its own deposit and delay', function () {
    foreach ([[400_000, '2026-07-01', '2026-07-31'], [600_000, '2026-07-16', '2026-07-26'], [250_000, '2026-07-20', '2026-08-10']] as [$amount, $deposit, $paid]) {
        $this->actingAs($this->user)->post(route('pharmacy.declare.store'), invoicePayload($this->first, 'new', [
            'amount_invoiced' => $amount,
            'invoice_deposited_on' => $deposit,
            'payments' => [['amount' => $amount, 'paid_on' => $paid]],
        ]))->assertSessionHasNoErrors();
    }

    $invoices = Declaration::query()->orderBy('invoice_rank')->get();

    expect($invoices->pluck('invoice_rank')->all())->toBe([1, 2, 3])
        ->and($invoices->pluck('amount_invoiced')->all())->toBe([400_000, 600_000, 250_000])
        ->and($invoices->pluck('delay_days')->all())->toBe([30, 10, 21]);
});

test('the round moves on after the first invoice, and the form lists the insurer\'s invoices', function () {
    julyInvoice($this->pharmacy, $this->first, 1, ['designation' => 'Hospitalisation']);

    $this->actingAs($this->user)
        ->get(route('pharmacy.declare', ['year' => 2026, 'month' => 7]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('insurer.id', $this->second->id)
            ->where('invoice', ['rank' => null, 'number' => 1])
            ->where('invoices', [])
            ->where('newInvoiceUrl', null));

    $this->actingAs($this->user)
        ->get(route('pharmacy.declare', ['year' => 2026, 'month' => 7, 'insurer' => $this->first->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('invoice', ['rank' => 1, 'number' => 1])
            ->where('invoices.0.designation', 'Hospitalisation')
            ->where('invoices.0.isCurrent', true)
            ->where('newInvoiceUrl', route('pharmacy.declare', [
                'year' => 2026, 'month' => 7, 'insurer' => $this->first->id, 'invoice' => 'new',
            ])));

    $this->actingAs($this->user)
        ->get(route('pharmacy.declare', ['year' => 2026, 'month' => 7, 'insurer' => $this->first->id, 'invoice' => 'new']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('invoice', ['rank' => null, 'number' => 2])
            ->where('declaration', null));
});

test('a link written before several invoices still opens the second one', function () {
    julyInvoice($this->pharmacy, $this->first, 1);
    julyInvoice($this->pharmacy, $this->first, 2, ['amount_invoiced' => 700_000, 'amount_received' => 0, 'delay_days' => null]);

    $this->actingAs($this->user)
        ->get(route('pharmacy.declare', ['year' => 2026, 'month' => 7, 'insurer' => $this->first->id, 'half' => 2]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('invoice.rank', 2)
            ->where('declaration.amount_invoiced', 700_000));
});

test('saving an invoice by its rank corrects that one and leaves the others alone', function () {
    julyInvoice($this->pharmacy, $this->first, 1, ['amount_invoiced' => 400_000, 'amount_received' => 0, 'delay_days' => null]);
    julyInvoice($this->pharmacy, $this->first, 2, ['amount_invoiced' => 600_000, 'amount_received' => 0, 'delay_days' => null]);

    $this->actingAs($this->user)
        ->post(route('pharmacy.declare.store'), invoicePayload($this->first, 2, ['amount_invoiced' => 650_000]))
        ->assertSessionHasNoErrors();

    expect(Declaration::query()->orderBy('invoice_rank')->pluck('amount_invoiced')->all())->toBe([400_000, 650_000]);
});

test('a rank the month does not hold is refused', function () {
    julyInvoice($this->pharmacy, $this->first, 1);

    $this->actingAs($this->user)
        ->post(route('pharmacy.declare.store'), invoicePayload($this->first, 4))
        ->assertSessionHasErrors('invoice_rank');

    expect(Declaration::query()->count())->toBe(1);
});

test('a further invoice needs an amount, and does not turn the month into « pas de facture »', function () {
    julyInvoice($this->pharmacy, $this->first, 1);

    $this->actingAs($this->user)
        ->post(route('pharmacy.declare.store'), invoicePayload($this->first, 'new', ['amount_invoiced' => 0]))
        ->assertSessionHasErrors(['amount_invoiced' => 'Indiquez le montant de cette nouvelle facture.']);

    expect(Declaration::query()->count())->toBe(1)
        ->and(NilDeclaration::query()->count())->toBe(0);
});

test('an insurer with an invoice this month cannot be reported as having none', function () {
    julyInvoice($this->pharmacy, $this->first, 2);

    $this->actingAs($this->user)
        ->post(route('pharmacy.nil-declarations.store'), [
            'insurer_id' => $this->first->id,
            'period_year' => 2026,
            'period_month' => 7,
        ])
        ->assertSessionHasErrors('insurer_id');

    expect(NilDeclaration::query()->count())->toBe(0);
});

test('« enregistrer et saisir une autre facture » reopens the same insurer on a blank invoice', function () {
    $this->actingAs($this->user)
        ->post(route('pharmacy.declare.store'), invoicePayload($this->first, 'new', ['then' => 'another']))
        ->assertRedirect(route('pharmacy.declare', [
            'year' => 2026, 'month' => 7, 'insurer' => $this->first->id, 'invoice' => 'new',
        ]));
});

test('the designation and the invoice reference are kept, the reference without stray spaces or case', function () {
    $this->actingAs($this->user)
        ->post(route('pharmacy.declare.store'), invoicePayload($this->first, 'new', [
            'designation' => 'Consultations pédiatrie',
            'invoice_reference' => '  fac-2026   0142 ',
        ]))
        ->assertSessionHasNoErrors();

    expect(Declaration::query()->sole())
        ->designation->toBe('Consultations pédiatrie')
        ->invoice_reference->toBe('FAC-2026 0142');
});

test('an invoice reference already declared to the insurer is refused, on any month', function () {
    Declaration::factory()->create([
        'pharmacy_id' => $this->pharmacy->id,
        'insurer_id' => $this->first->id,
        'period_year' => 2026,
        'period_month' => 6,
        'invoice_reference' => 'FAC-0142',
    ]);

    $this->actingAs($this->user)
        ->post(route('pharmacy.declare.store'), invoicePayload($this->first, 'new', ['invoice_reference' => 'fac-0142']))
        ->assertSessionHasErrors(['invoice_reference' => 'Cette référence est déjà déclarée pour cet assureur (Juin 26).']);

    // The same number with another insurer is another invoice.
    $this->actingAs($this->user)
        ->post(route('pharmacy.declare.store'), invoicePayload($this->second, 'new', ['invoice_reference' => 'FAC-0142']))
        ->assertSessionHasNoErrors();

    expect(Declaration::query()->count())->toBe(2);
});

test('saving an invoice again keeps its own reference', function () {
    julyInvoice($this->pharmacy, $this->first, 1, ['invoice_reference' => 'FAC-0142', 'amount_invoiced' => 500_000, 'amount_received' => 0, 'delay_days' => null]);

    $this->actingAs($this->user)
        ->post(route('pharmacy.declare.store'), invoicePayload($this->first, 1, ['invoice_reference' => 'FAC-0142']))
        ->assertSessionHasNoErrors();
});

test('a likely duplicate is saved only once confirmed', function () {
    julyInvoice($this->pharmacy, $this->first, 1, [
        'amount_invoiced' => 500_000,
        'amount_received' => 0,
        'delay_days' => null,
        'invoice_deposited_on' => '2026-07-16',
    ]);

    $this->actingAs($this->user)
        ->post(route('pharmacy.declare.store'), invoicePayload($this->first, 'new'))
        ->assertSessionHasErrors('confirm_duplicate');

    expect(Declaration::query()->count())->toBe(1);

    $this->actingAs($this->user)
        ->post(route('pharmacy.declare.store'), invoicePayload($this->first, 'new', ['confirm_duplicate' => '1']))
        ->assertSessionHasNoErrors();

    expect(Declaration::query()->count())->toBe(2);
});

test('an amount far from the usual ones is saved only once confirmed', function () {
    foreach ([4, 5, 6] as $month) {
        Declaration::factory()->create([
            'pharmacy_id' => $this->pharmacy->id,
            'insurer_id' => $this->first->id,
            'period_year' => 2026,
            'period_month' => $month,
            'amount_invoiced' => 500_000,
        ]);
    }

    // A zero too many.
    $this->actingAs($this->user)
        ->post(route('pharmacy.declare.store'), invoicePayload($this->first, 'new', ['amount_invoiced' => 5_000_000]))
        ->assertSessionHasErrors('confirm_unusual_amount');

    // Within three times the usual amount: no question asked.
    $this->actingAs($this->user)
        ->post(route('pharmacy.declare.store'), invoicePayload($this->first, 'new', ['amount_invoiced' => 1_400_000]))
        ->assertSessionHasNoErrors();

    $this->actingAs($this->user)
        ->post(route('pharmacy.declare.store'), invoicePayload($this->first, 'new', [
            'amount_invoiced' => 5_000_000,
            'invoice_deposited_on' => '2026-07-20',
            'confirm_unusual_amount' => '1',
        ]))
        ->assertSessionHasNoErrors();

    // Reopened for a transfer, its amount unchanged, it asks nothing more.
    $this->actingAs($this->user)
        ->post(route('pharmacy.declare.store'), invoicePayload($this->first, 2, [
            'amount_invoiced' => 5_000_000,
            'invoice_deposited_on' => '2026-07-20',
            'payments' => [['amount' => 1_000_000, 'paid_on' => '2026-08-01']],
        ]))
        ->assertSessionHasNoErrors();

    expect(Declaration::query()->forPeriod(2026, 7)->orderBy('invoice_rank')->pluck('amount_invoiced')->all())
        ->toBe([1_400_000, 5_000_000]);
});

test('the history names each invoice and reopens it', function () {
    julyInvoice($this->pharmacy, $this->first, 2, ['designation' => 'Pharmacie hospitalière', 'invoice_reference' => 'FAC-9']);

    $this->actingAs($this->user)
        ->get(route('pharmacy.history'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('declarations.data.0.monthLabel', 'Juil. 26 · facture 2')
            ->where('declarations.data.0.designation', 'Pharmacie hospitalière')
            ->where('declarations.data.0.invoiceReference', 'FAC-9')
            ->where('declarations.data.0.editUrl', route('pharmacy.declare', [
                'insurer' => $this->first->id,
                'year' => 2026,
                'month' => 7,
                'invoice' => 2,
            ], absolute: false)));
});

test('an invoice entered too many is deleted with its transfers, and leaves the others alone', function () {
    julyInvoice($this->pharmacy, $this->first, 1);
    $extra = julyInvoice($this->pharmacy, $this->first, 2, ['amount_invoiced' => 300_000, 'amount_received' => 300_000, 'delay_days' => 10]);

    expect($extra->payments()->count())->toBe(1);

    $this->actingAs($this->user)
        ->delete(route('pharmacy.declarations.destroy', $extra))
        ->assertRedirect(route('pharmacy.declare', ['year' => 2026, 'month' => 7, 'insurer' => $this->first->id]))
        ->assertInertiaFlash('toast.message', sprintf('Juil. 26 · facture 2 supprimée pour %s.', $this->first->name));

    expect(Declaration::query()->pluck('invoice_rank')->all())->toBe([1])
        ->and(DB::table('declaration_payments')->where('declaration_id', $extra->id)->exists())->toBeFalse();
});

test('the first invoice of the month is never deleted', function () {
    $first = julyInvoice($this->pharmacy, $this->first, 1);

    $this->actingAs($this->user)
        ->delete(route('pharmacy.declarations.destroy', $first))
        ->assertInertiaFlash('toast.type', 'error');

    expect(Declaration::query()->count())->toBe(1);
});

test('another officine\'s invoice cannot be deleted, nor learnt to exist', function () {
    $other = Declaration::factory()->create(['period_year' => 2026, 'period_month' => 7, 'invoice_rank' => 2]);

    $this->actingAs($this->user)
        ->delete(route('pharmacy.declarations.destroy', $other))
        ->assertNotFound();

    expect(Declaration::query()->whereKey($other->id)->exists())->toBeTrue();
});

test('only the invoices after the first offer their deletion', function () {
    julyInvoice($this->pharmacy, $this->first, 1);
    $second = julyInvoice($this->pharmacy, $this->first, 2);

    $this->actingAs($this->user)
        ->get(route('pharmacy.declare', ['year' => 2026, 'month' => 7, 'insurer' => $this->first->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('declaration.destroyUrl', null));

    $this->actingAs($this->user)
        ->get(route('pharmacy.declare', ['year' => 2026, 'month' => 7, 'insurer' => $this->first->id, 'invoice' => 2]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('declaration.destroyUrl', route('pharmacy.declarations.destroy', $second)));
});

test('a deleted invoice leaves a snapshot of what it said and who deleted it', function () {
    julyInvoice($this->pharmacy, $this->first, 1);
    $extra = julyInvoice($this->pharmacy, $this->first, 2, [
        'designation' => 'Doublon',
        'invoice_reference' => 'FAC-7',
        'amount_invoiced' => 300_000,
        'amount_received' => 300_000,
        'delay_days' => 10,
    ]);

    $this->actingAs($this->user)->delete(route('pharmacy.declarations.destroy', $extra));

    expect(DeclarationDeletion::query()->sole())
        ->insurer_id->toBe($this->first->id)
        ->invoice_rank->toBe(2)
        ->designation->toBe('Doublon')
        ->invoice_reference->toBe('FAC-7')
        ->amount_invoiced->toBe(300_000)
        ->payments->toBe([['amount' => 300_000, 'paid_on' => $extra->paid_on->toDateString()]])
        ->user_id->toBe($this->user->id)
        ->author_name->toBe('Awa Dossou');
});

test('a form left open on an invoice that was deleted and replaced does not overwrite its successor', function () {
    julyInvoice($this->pharmacy, $this->first, 1);
    $deleted = julyInvoice($this->pharmacy, $this->first, 2);
    $staleId = $deleted->id;
    $deleted->delete();
    $successor = julyInvoice($this->pharmacy, $this->first, 2, ['amount_invoiced' => 800_000, 'amount_received' => 0, 'delay_days' => null]);

    $this->actingAs($this->user)
        ->post(route('pharmacy.declare.store'), invoicePayload($this->first, 2, ['declaration_id' => $staleId]))
        ->assertSessionHasErrors('invoice_rank');

    expect($successor->fresh()->amount_invoiced)->toBe(800_000);
});

test('a reference taken between the check and the save is a validation error, not a crash', function () {
    Declaration::factory()->create([
        'pharmacy_id' => $this->pharmacy->id,
        'insurer_id' => $this->first->id,
        'period_year' => 2026,
        'period_month' => 6,
        'invoice_reference' => 'FAC-0142',
    ]);

    // What a concurrent save looks like from here: the check saw nothing.
    $this->partialMock(InvoiceSafeguards::class)->shouldReceive('sameReference')->andReturn(null);

    $this->actingAs($this->user)
        ->post(route('pharmacy.declare.store'), invoicePayload($this->first, 'new', ['invoice_reference' => 'FAC-0142']))
        ->assertSessionHasErrors('invoice_reference');

    expect(Declaration::query()->count())->toBe(1);
});
