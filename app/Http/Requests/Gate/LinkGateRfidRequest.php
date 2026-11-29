<?php

declare(strict_types=1);

namespace App\Http\Requests\Gate;

use Illuminate\Foundation\Http\FormRequest;

class LinkGateRfidRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'uid' => ['required', 'string', 'min:4', 'max:40'],
        ];
    }
}
