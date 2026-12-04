<?php

declare(strict_types=1);

namespace App\Http\Requests\Ppdb;

use App\Services\Ppdb\PpdbRequirementService;
use Illuminate\Foundation\Http\FormRequest;

final class SavePpdbAnswersRequest extends FormRequest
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
            'answers' => ['required', 'array', 'min:1'],
            'answers.*' => ['nullable', 'string', 'max:'.PpdbRequirementService::MAX_ANSWER_LENGTH],
        ];
    }
}
