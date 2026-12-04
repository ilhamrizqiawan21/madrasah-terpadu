<?php

declare(strict_types=1);

namespace App\Http\Requests\Student;

use App\Enums\Role;
use App\Models\PpdbApplicantDocument;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class UploadPpdbDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->hasRole(Role::Student->value);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'requirement' => ['required', 'string', 'max:100'],
            'document' => [
                'required',
                'file',
                'mimes:'.implode(',', PpdbApplicantDocument::MIMES),
                'max:'.PpdbApplicantDocument::MAX_KB,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'requirement.required' => 'Jenis berkas persyaratan wajib dipilih.',
            'document.required' => 'Pilih berkas yang akan diunggah.',
            'document.mimes' => 'Format berkas harus PDF, JPG, atau PNG.',
            'document.max' => 'Ukuran berkas maksimal 5 MB.',
        ];
    }
}
