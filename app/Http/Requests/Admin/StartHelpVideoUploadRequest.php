<?php

namespace App\Http\Requests\Admin;

use App\Models\HelpVideo;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rules\Enum;

/**
 * L'annonce d'un envoi : la fiche de la vidéo, plus le nom et la taille du
 * fichier qui va suivre par morceaux.
 *
 * L'extension n'est qu'un premier filtre, le navigateur pouvant annoncer ce
 * qu'il veut : le contenu est vérifié à la fin de l'envoi
 * (HelpVideoUploadController::complete()).
 */
class StartHelpVideoUploadRequest extends SaveHelpVideoRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|Enum|string>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'file_name' => ['required', 'string', 'max:255', 'regex:/\.(mp4|webm)$/i'],
            'file_size' => ['required', 'integer', 'min:1', 'max:'.HelpVideo::MAX_SIZE_BYTES],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'file_name.required' => 'Choisissez le fichier de la vidéo.',
            'file_name.regex' => 'La vidéo doit être un fichier MP4 ou WebM.',
            'file_size.max' => 'La vidéo dépasse la taille maximale de '.intdiv(HelpVideo::MAX_SIZE_BYTES, 1024 ** 3).' Go.',
        ];
    }
}
