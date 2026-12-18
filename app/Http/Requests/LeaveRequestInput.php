<?php

namespace App\Http\Requests;

use App\Models\EmployeeProfile;
use App\Models\LeaveType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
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
            'reason' => ['nullable', 'string', 'max:1000'],
            'attachments' => ['nullable', 'array', 'list', 'max:3'],
            'attachments.*' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:2048'],
            'minutes_per_day' => ['nullable', 'integer', 'between:1,1440'],
        ];
    }

    public function substitute(EmployeeProfile $profile): ?EmployeeProfile
    {
        $value = $this->validated('substitute_profile_id');
        if ($value === null) {
            return null;
        }

        $substitute = $profile->substituteCandidates()->whereKey((int) $value)->first();
        if ($substitute === null) {
            throw ValidationException::withMessages([
                'substitute_profile_id' => __('Choose an active teammate as your substitute.'),
            ]);
        }

        return $substitute;
    }

    /** @return array{reason: string|null, files: list<UploadedFile>} */
    public function detailsFor(LeaveType $type): array
    {
        $reason = $this->validated('reason');
        $files = $this->validated('attachments') ?? [];
        $errors = [];
        if ($type->request_reason_mode === 'required' && $reason === null) {
            $errors['reason'] = __('Enter a reason for this leave type.');
        }
        if ($type->request_reason_mode === 'hidden' && $reason !== null) {
            $errors['reason'] = __('This leave type does not accept a reason.');
        }
        if (! $type->allow_request_attachments && $files !== []) {
            $errors['attachments'] = __('This leave type does not accept attachments.');
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return ['reason' => $reason, 'files' => $files];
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
