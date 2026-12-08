<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class PrintStaffCardsRequest extends FormRequest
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
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'card_status' => ['nullable', 'string', 'in:active,rfid,revoked,none'],
            'search' => ['nullable', 'string', 'max:100'],
            'user_ids' => ['nullable', 'array', 'max:200'],
            'user_ids.*' => ['integer', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'unit_id.exists' => 'Unit yang dipilih tidak ditemukan.',
            'user_ids.max' => 'Maksimal 200 pegawai dapat dicetak sekaligus.',
        ];
    }
}
