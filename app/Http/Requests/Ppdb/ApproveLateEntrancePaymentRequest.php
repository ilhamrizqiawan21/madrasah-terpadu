<?php

declare(strict_types=1);

namespace App\Http\Requests\Ppdb;

use Illuminate\Foundation\Http\FormRequest;

final class ApproveLateEntrancePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:1000']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['reason' => 'alasan persetujuan'];
    }
}
