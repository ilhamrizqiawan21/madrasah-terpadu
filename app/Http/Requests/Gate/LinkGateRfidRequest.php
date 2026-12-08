<?php

declare(strict_types=1);

namespace App\Http\Requests\Gate;

use App\Enums\Permission;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class LinkGateRfidRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user instanceof User) {
            return false;
        }

        if ($this->filled('staff_id')) {
            return $user->can(Permission::UsersManage->value);
        }

        if ($this->filled('student_id')) {
            return $user->can(Permission::StudentsManage->value);
        }

        return $user->can(Permission::StudentsManage->value)
            || $user->can(Permission::UsersManage->value);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'student_id' => ['nullable', 'integer', 'required_without:staff_id', 'prohibits:staff_id', 'exists:students,id'],
            'staff_id' => ['nullable', 'integer', 'required_without:student_id', 'prohibits:student_id', 'exists:users,id'],
            'uid' => ['required', 'string', 'min:4', 'max:40'],
        ];
    }
}
