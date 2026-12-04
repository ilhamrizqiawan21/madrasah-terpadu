<?php

declare(strict_types=1);

namespace App\Http\Requests\Ppdb;

use App\Enums\PpdbRequirementType;
use App\Services\Ppdb\PpdbRequirementService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SavePpdbRequirementsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'max:'.PpdbRequirementService::MAX_ITEMS],
            'items.*.key' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9][a-z0-9_]{0,63}$/'],
            'items.*.label' => ['required', 'string', 'max:120'],
            'items.*.type' => ['required', 'string', Rule::in(array_column(PpdbRequirementType::cases(), 'value'))],
            'items.*.is_required' => ['sometimes', 'boolean'],
            'items.*.help_text' => ['nullable', 'string', 'max:255'],
        ];
    }
}
