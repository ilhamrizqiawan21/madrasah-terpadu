<?php

declare(strict_types=1);

namespace App\Http\Requests\Ppdb;

use Illuminate\Foundation\Http\FormRequest;

final class ReceiveEntrancePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['cash_box_id' => ['required', 'integer', 'min:1']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['cash_box_id' => 'rekening penerima'];
    }
}
