<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LeaveRequestInput extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->employeeProfile?->is_active === true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'leave_type_id' => ['required', 'integer', 'min:1'],
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:1900-01-01'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'minutes_per_day' => ['nullable', 'integer', 'between:1,1440'],
        ];
    }

    /** @return array{int, string, string, int|null} */
    public function calculationInputs(): array
    {
        $data = $this->validated();

        return [
            (int) $data['leave_type_id'],
            $data['starts_on'],
            $data['ends_on'],
            isset($data['minutes_per_day']) ? (int) $data['minutes_per_day'] : null,
        ];
    }
}
