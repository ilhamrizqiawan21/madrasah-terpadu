<?php

declare(strict_types=1);

namespace App\Http\Requests\Ppdb;

use Illuminate\Foundation\Http\FormRequest;

final class AssignPpdbInterviewRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $rules = [
            'date' => ['required_without:selection_session_id', 'date_format:Y-m-d'],
            'time' => ['required_without:selection_session_id', 'date_format:H:i'],
            'reason' => ['required', 'string', 'max:500'],
        ];

        if ($this->routeIs('admin.ppdb.applicants.session.reschedule')) {
            $rules['selection_session_id'] = ['prohibits:date,time', 'integer', 'exists:ppdb_selection_sessions,id'];
        } else {
            $rules['date'][0] = 'required';
            $rules['time'][0] = 'required';
        }

        return $rules;
    }
}
