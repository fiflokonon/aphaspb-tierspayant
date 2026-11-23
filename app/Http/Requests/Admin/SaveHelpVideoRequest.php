<?php

namespace App\Http\Requests\Admin;

use App\Enums\HelpVideoAudience;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/**
 * Ce qu'on lit d'une vidéo de formation : son titre, sa description, et
 * l'espace à qui elle s'adresse. Le fichier, lui, ne se remplace pas : on
 * retire la vidéo et on en dépose une autre.
 */
class SaveHelpVideoRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|Enum|string>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:500'],
            'audience' => ['required', Rule::enum(HelpVideoAudience::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Donnez un titre à la vidéo.',
            'audience.required' => 'Choisissez à qui s’adresse la vidéo.',
        ];
    }
}
