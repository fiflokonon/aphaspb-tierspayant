<?php

namespace App\Http\Requests\Pharmacy;

use App\Enums\DeclarationStatus;
use App\Enums\PeriodHalf;
use App\Http\Requests\Concerns\ValidatesPeriodHalf;
use App\Models\Declaration;
use App\Rules\DeclarablePeriod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\RequiredIf;

class SaveDeclarationRequest extends FormRequest
{
    use ValidatesPeriodHalf;

    /**
     * Memoized: read by a rule closure, by the after() hook and by the
     * controller, for one query.
     */
    protected ?bool $hasExistingDeclaration = null;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|Enum|RequiredIf|string>>
     */
    public function rules(): array
    {
        // Read the column, not the relation: it is unambiguously nullable and
        // needs no query. Zero can match no pharmacy, so an unset officine
        // simply fails the exists rule.
        $pharmacyId = $this->user()->current_pharmacy_id ?? 0;

        return [
            'insurer_id' => [
                'required',
                'integer',
                // Existing is not enough: it has to be one this officine ticked.
                Rule::exists('insurer_pharmacy', 'insurer_id')
                    ->where('pharmacy_id', $pharmacyId),
            ],
            'period_year' => ['required', 'integer'],
            'period_month' => ['required', 'integer'],
            'period' => [new DeclarablePeriod],
            // Absent = mois entier (ValidatesPeriodHalf).
            'period_half' => ['nullable', Rule::enum(PeriodHalf::class)],
            'amount_invoiced' => ['required', 'integer', 'min:0'],
            'status' => ['nullable', new Enum(DeclarationStatus::class)],
            // A monthly invoice cannot be filed before the month it covers, and
            // it cannot be dated in the future.
            // Sans objet sur un montant à zéro : il n'y a pas eu de facture,
            // donc pas de dépôt (voir isNilDeclaration()).
            'invoice_deposited_on' => [
                Rule::requiredIf(fn (): bool => ! $this->isNilDeclaration()),
                'nullable',
                'date',
                'before_or_equal:today',
                ...($this->declaredMonthStart() === null
                    ? []
                    : ['after_or_equal:'.$this->declaredMonthStart()]),
            ],
            // An insurer settles a month in one transfer or several. Each line
            // carries its own date — that is the whole point of the list, and
            // it is what keeps a recorded amount from ever losing the date its
            // delay is measured from.
            // Plafonnée : chaque ligne devient une ligne en base, et rien du
            // côté client ne borne ce que la requête transporte. Deux douzaines
            // de virements sur un seul mois de facturation est déjà au-delà de
            // ce qu'un assureur produit.
            'payments' => ['array', 'max:24'],
            'payments.*.amount' => ['required', 'integer', 'min:1'],
            'payments.*.paid_on' => [
                'required',
                'date',
                'before_or_equal:today',
                'after_or_equal:invoice_deposited_on',
            ],
            'private_note' => ['nullable', 'string', 'max:150'],
            // Absent = pas de changement. Jamais écrit tel quel : store() le
            // confronte à l'état d'avant, puis passe par SettlePenalty.
            'penalty_settlement' => ['nullable', Rule::in(['due', 'paid', 'waived'])],
            // L'état que le formulaire a affiché. Absent (onglet ancien, API) :
            // store() se replie sur l'état enregistré.
            'penalty_settlement_shown' => ['nullable', Rule::in(['due', 'paid', 'waived'])],
            // Case du formulaire : les assureurs encore sans réponse ce mois
            // n'ont pas de facture non plus. Jamais cochée par défaut.
            'remaining_without_invoice' => ['boolean'],
        ];
    }

    /**
     * Feed the period pair to DeclarablePeriod as a single value.
     *
     * @return array<string, mixed>
     */
    public function validationData(): array
    {
        return [
            ...$this->all(),
            'period' => [$this->input('period_year'), $this->input('period_month')],
        ];
    }

    /**
     * The first day of the declared month, or null when the pair is unusable.
     *
     * Only used to bound the deposit date; DeclarablePeriod judges the period
     * itself, and a nonsensical pair must not raise a second, confusing error.
     */
    public function declaredMonthStart(): ?string
    {
        $year = $this->integer('period_year');
        $month = $this->integer('period_month');

        if ($year < 2000 || $month < 1 || $month > 12) {
            return null;
        }

        return sprintf('%04d-%02d-01', $year, $month);
    }

    /**
     * What the instalments as a whole are allowed to add up to.
     *
     * Each line is judged on its own by the rules above; only the total needs
     * the invoice to compare itself against, and only the status can say
     * whether any transfer should be there at all.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->hasAny(['insurer_id', 'period', 'period_half'])) {
                return;
            }

            $this->validatePeriodHalf($validator);

            if ($validator->errors()->hasAny(['amount_invoiced', 'payments', 'period_half'])) {
                return;
            }

            // Un mois déjà déclaré ne bascule pas en « pas de facture » par un
            // zéro : la déclaration et son historique de corrections seraient
            // perdus. On corrige le montant, ou on rejette la facture.
            if ($this->isZeroAmount() && $this->existingDeclaration()) {
                $validator->errors()->add(
                    'amount_invoiced',
                    'Une facture est déjà enregistrée pour ce mois : corrigez son montant plutôt que de le passer à 0.',
                );

                return;
            }

            $received = $this->amountReceived();

            if ($received > $this->integer('amount_invoiced')) {
                $validator->errors()->add(
                    'payments',
                    'Le total des versements ne peut pas dépasser le montant facturé.',
                );

                return;
            }

            // Le statut et les versements doivent se répondre, dans les deux
            // sens. `status` est un champ ouvert sur une route publique : sans
            // le second test, un POST forgé posait une déclaration « payée »
            // sans un franc ni une date, que les agrégats réseau comptaient
            // comme réglée tout en la privant de délai — moyenne et part dans
            // les clous sous-estimées, en silence.
            $settled = $this->resolvedStatus()->isSettled();

            if ($received > 0 && ! $settled) {
                $validator->errors()->add(
                    'payments',
                    "Un versement n'a pas de sens sur une facture déclarée rejetée.",
                );

                return;
            }

            if ($received === 0 && $settled && $this->input('status') !== null) {
                $validator->errors()->add(
                    'payments',
                    'Un statut « payé » ou « partiel » suppose au moins un versement.',
                );
            }
        });
    }

    /**
     * The instalments as the action expects them, in the order submitted.
     *
     * Anything malformed is dropped rather than cast. The after() callback that
     * totals these runs even when the per-line rules have already failed, so
     * this is reached with whatever the client sent — a list of scalars, a
     * string, a line missing its date. Each of those already carries its own
     * error; casting them here would only turn a 422 into a 500.
     *
     * @return list<array{amount: int, paid_on: string}>
     */
    public function instalments(): array
    {
        $lines = $this->input('payments');

        if (! is_array($lines)) {
            return [];
        }

        $instalments = [];

        foreach ($lines as $line) {
            if (! is_array($line)) {
                continue;
            }

            $amount = $line['amount'] ?? null;
            $paidOn = $line['paid_on'] ?? null;

            if (! is_numeric($amount) || ! is_string($paidOn)) {
                continue;
            }

            $instalments[] = [
                'amount' => (int) $amount,
                'paid_on' => $paidOn,
            ];
        }

        return $instalments;
    }

    /**
     * Le choix « Pénalité de ce mois », ou null s'il n'a pas été envoyé.
     *
     * « due » remet la pénalité en dû ; « paid » / « waived » la closent.
     */
    public function penaltyChoice(): ?string
    {
        $choice = $this->input('penalty_settlement');

        return is_string($choice) && $choice !== '' ? $choice : null;
    }

    /**
     * L'état de clôture que le formulaire affichait, ou null s'il ne l'a pas dit.
     */
    public function penaltyShown(): ?string
    {
        $shown = $this->input('penalty_settlement_shown');

        return is_string($shown) && $shown !== '' ? $shown : null;
    }

    /**
     * What the instalments add up to.
     *
     * The received amount is no longer typed in: it is the sum of the lines,
     * both here and on the model. Reading it from the request would be a
     * second source of truth for the same number.
     */
    public function amountReceived(): int
    {
        return array_sum(array_column($this->instalments(), 'amount'));
    }

    /**
     * Whether this submission is « pas de facture ce mois » rather than a
     * declaration: nothing invoiced, nothing received, not a rejected invoice,
     * and no declaration of this month to overwrite.
     *
     * A zero-amount declaration would need a deposit date it does not have,
     * and would weigh in every network aggregate; NilDeclaration carries the
     * answer without a figure.
     */
    public function isNilDeclaration(): bool
    {
        return $this->isZeroAmount()
            && $this->instalments() === []
            && ! $this->existingDeclaration();
    }

    protected function isZeroAmount(): bool
    {
        return $this->filled('amount_invoiced')
            && $this->integer('amount_invoiced') === 0
            && $this->input('status') !== DeclarationStatus::Rejected->value;
    }

    protected function existingDeclaration(): bool
    {
        return $this->hasExistingDeclaration ??= Declaration::query()
            ->where('pharmacy_id', $this->user()->current_pharmacy_id)
            ->where('insurer_id', $this->integer('insurer_id'))
            ->where('period_year', $this->integer('period_year'))
            ->where('period_month', $this->integer('period_month'))
            ->where('period_half', $this->periodHalf())
            ->exists();
    }

    /**
     * The status this submission ends up with: the explicit one, or the derived.
     */
    public function resolvedStatus(): DeclarationStatus
    {
        $explicit = $this->input('status');

        if ($explicit !== null && $explicit !== '') {
            return DeclarationStatus::from((string) $explicit);
        }

        return DeclarationStatus::derive(
            $this->integer('amount_invoiced'),
            $this->amountReceived(),
        );
    }

    /**
     * Whether the pharmacist overrode the derived status by hand.
     */
    public function isStatusManual(): bool
    {
        $explicit = $this->input('status');

        if ($explicit === null || $explicit === '') {
            return false;
        }

        return DeclarationStatus::from((string) $explicit) !== DeclarationStatus::derive(
            $this->integer('amount_invoiced'),
            $this->amountReceived(),
        );
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'insurer_id.exists' => 'Cet assureur ne fait pas partie de ceux que vous avez cochés.',
            'invoice_deposited_on.required' => 'Indiquez la date de dépôt de la facture.',
            'invoice_deposited_on.before_or_equal' => 'La date de dépôt ne peut pas être dans le futur.',
            'invoice_deposited_on.after_or_equal' => 'La facture ne peut pas avoir été déposée avant le mois déclaré.',
            'payments.max' => 'Une déclaration mensuelle ne peut pas porter plus de 24 versements.',
            'payments.*.amount.required' => 'Indiquez le montant de ce versement.',
            'payments.*.amount.min' => 'Un versement porte forcément sur un montant.',
            'payments.*.paid_on.required' => 'Indiquez la date de ce versement.',
            'payments.*.paid_on.before_or_equal' => 'La date de paiement ne peut pas être dans le futur.',
            'payments.*.paid_on.after_or_equal' => 'Le paiement ne peut pas précéder le dépôt de la facture.',
        ];
    }
}
