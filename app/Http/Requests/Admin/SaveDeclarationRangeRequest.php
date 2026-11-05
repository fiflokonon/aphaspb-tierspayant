<?php

namespace App\Http\Requests\Admin;

use App\Data\Period;
use App\Services\Declarations\DeclarationRange;
use App\Support\MonthLabel;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Le plancher des déclarations et le rattrapage demandé aux nouvelles officines.
 *
 * Le plancher peut descendre aussi loin que l'admin le juge utile, mais pas
 * dans le futur : le mois en cours doit toujours rester déclarable.
 */
class SaveDeclarationRangeRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'floor_year' => ['required', 'integer', 'min:2000'],
            'floor_month' => ['required', 'integer', 'between:1,12'],
            'catch_up_months' => ['required', 'integer', 'min:0', 'max:'.DeclarationRange::MAX_CATCH_UP_MONTHS],
            'opening_day' => ['required', 'integer', 'min:1', 'max:'.DeclarationRange::MAX_OPENING_DAY],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $floor = $this->floor()->toOrdinal();

            if ($floor > now()->year * 12 + now()->month) {
                $validator->errors()->add('floor_month', 'Le plancher ne peut pas être dans le futur.');

                return;
            }

            // Comparé au jour d'ouverture envoyé, pas à celui en base : les deux
            // changent ensemble, et un plancher au-delà du dernier mois ouvert
            // ne laisserait plus aucun mois déclarable.
            $latest = app(DeclarationRange::class)->currentWithOpeningDay($this->integer('opening_day'));

            if ($floor > $latest->toOrdinal()) {
                $validator->errors()->add('floor_month', 'Le plancher ne peut pas dépasser '.mb_strtolower(MonthLabel::long($latest->month, $latest->year)).', le dernier mois déjà ouvert à la déclaration.');
            }
        });
    }

    /**
     * Get the validation messages that apply to the request.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'floor_year.required' => 'Indiquez l’année du plancher.',
            'floor_month.required' => 'Indiquez le mois du plancher.',
            'catch_up_months.required' => 'Indiquez le nombre de mois à rattraper.',
            'catch_up_months.max' => 'Le rattrapage ne peut pas dépasser '.DeclarationRange::MAX_CATCH_UP_MONTHS.' mois.',
            'opening_day.required' => 'Indiquez le jour d’ouverture du mois.',
            'opening_day.min' => 'Le jour d’ouverture va du 1 au '.DeclarationRange::MAX_OPENING_DAY.'.',
            'opening_day.max' => 'Le jour d’ouverture va du 1 au '.DeclarationRange::MAX_OPENING_DAY.'.',
        ];
    }

    public function floor(): Period
    {
        return new Period($this->integer('floor_year'), $this->integer('floor_month'));
    }
}
