<?php

namespace App\Http\Requests;

use App\Models\EmployeeProfile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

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
            'substitute_profile_id' => ['nullable', 'integer', 'min:1'],
            'minutes_per_day' => ['nullable', 'integer', 'between:1,1440'],
        ];
    }

    public function substituteId(EmployeeProfile $profile): ?int
    {
        $value = $this->validated('substitute_profile_id');
        if ($value === null) {
            return null;
        }

        $id = (int) $value;
        if (! $profile->substituteCandidates()->whereKey($id)->exists()) {
            throw ValidationException::withMessages([
                'substitute_profile_id' => __('Choose an active teammate as your substitute.'),
            ]);
        }

        return $id;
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
