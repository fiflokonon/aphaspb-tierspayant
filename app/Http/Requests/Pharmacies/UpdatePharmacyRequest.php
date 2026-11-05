<?php

namespace App\Http\Requests\Pharmacies;

use App\Http\Requests\Concerns\ValidatesWhatsappPhone;
use App\Models\City;
use App\Models\Pharmacy;
use App\Rules\PharmacyName;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * The officine's own details, edited after onboarding: name, city, contact.
 *
 * Separate from SavePharmacyRequest, which serves the creation modal, where
 * no city is asked and the one-officine-per-titulaire rule applies.
 */
class UpdatePharmacyRequest extends FormRequest
{
    use ValidatesWhatsappPhone;

    /**
     * Refuse before validating: a member without the right gets a 403, not
     * the list of fields they could not have saved anyway.
     */
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('pharmacy'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|Exists|string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', new PharmacyName],
            'city' => $this->cityRules(),
            'whatsapp_phone' => $this->whatsappPhoneRules(),
        ];
    }

    /**
     * A commune of the list, as at onboarding: the officine's region follows
     * from its city.
     *
     * An officine registered before the list was imposed keeps the spelling
     * it typed as long as it does not touch the field: requiring a list value
     * there would block a simple rename.
     *
     * @return array<int, Exists|string>
     */
    protected function cityRules(): array
    {
        /** @var Pharmacy $pharmacy */
        $pharmacy = $this->route('pharmacy');

        if ($pharmacy->city !== null && $this->input('city') === $pharmacy->city) {
            return ['required', 'string'];
        }

        return ['required', 'string', Rule::exists(City::class, 'name')];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'city.required' => 'La ville est obligatoire.',
            'city.exists' => 'Choisissez une ville de la liste.',
            ...$this->whatsappPhoneMessages(),
        ];
    }
}
