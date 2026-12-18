<?php

namespace App\Http\Controllers\Administration;

use App\Enums\LeaveRequestRule;
use App\Models\Organization;
use App\Support\OrganizationAdminWrite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LeaveRequestRulesController
{
    public function index(Request $request): Response
    {
        $types = $request->user()->employeeProfile->organization->leaveTypes();
        $selected = $request->integer('type');

        return Inertia::render('administration/LeaveRequestRules', [
            'leaveTypes' => (clone $types)->orderBy('name')->get(['id', 'name']),
            'selected' => $selected > 0 ? $types->findOrFail($selected) : $types->orderBy('name')->first(),
            'rules' => array_map(fn (LeaveRequestRule $rule) => [
                'key' => $rule->value, 'label' => $rule->label(), 'bounds' => $rule->bounds(),
            ], LeaveRequestRule::cases()),
        ]);
    }

    public function update(Request $request, int $leaveType): RedirectResponse
    {
        OrganizationAdminWrite::run($request->user(), function (Organization $organization) use ($request, $leaveType): void {
            $type = $organization->leaveTypes()->findOrFail($leaveType);
            $keys = array_column(LeaveRequestRule::cases(), 'value');
            $validation = [
                'request_rules' => ['present', 'array:'.implode(',', $keys)],
                'request_reason_mode' => ['required', Rule::in(['hidden', 'optional', 'required'])],
                'share_request_reason' => ['required', 'boolean'],
                'allow_request_attachments' => ['required', 'boolean'],
            ];

            foreach (LeaveRequestRule::cases() as $rule) {
                $path = 'request_rules.'.$rule->value;
                $validation[$path] = ['sometimes', 'required', 'array:mode,value'];
                $validation[$path.'.mode'] = ['required_with:'.$path, Rule::in(['off', 'warn', 'block'])];
                if ($rule->bounds() !== null) {
                    [$min, $max] = $rule->bounds();
                    $validation[$path.'.value'] = [
                        'exclude_if:'.$path.'.mode,off', 'required_with:'.$path, 'integer', "between:$min,$max",
                    ];
                }
            }

            $data = $request->validate($validation);
            $rules = [];
            foreach ($data['request_rules'] as $name => $config) {
                if ($config['mode'] === 'off') {
                    continue;
                }

                $rules[$name] = ['mode' => $config['mode']];
                if (LeaveRequestRule::from($name)->bounds() !== null) {
                    $rules[$name]['value'] = (int) $config['value'];
                }
            }

            if (isset($rules['minimum_length']['value'], $rules['maximum_length']['value'])
                && $rules['minimum_length']['value'] > $rules['maximum_length']['value']) {
                throw ValidationException::withMessages([
                    'request_rules.maximum_length.value' => __('Maximum length must be at least the minimum length.'),
                ]);
            }

            $type->update([
                ...$data, 'request_rules' => $rules,
                'share_request_reason' => $data['request_reason_mode'] !== 'hidden' && $data['share_request_reason'],
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Leave request rules saved.')]);

        return to_route('administration.leave-request-rules.index', ['type' => $leaveType]);
    }
}
