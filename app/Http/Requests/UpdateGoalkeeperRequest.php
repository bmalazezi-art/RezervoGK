<?php

namespace App\Http\Requests;

use App\Models\GoalkeeperProfile;
use App\Support\ProfilePhoto;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateGoalkeeperRequest extends FormRequest
{
    use ProfileFields;

    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('keeper')) ?? false;
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($this->boolean('remove_photo') && $this->hasFile('photo')) {
                $validator->errors()->add('photo', __('Zgjidh një fotografi të re ose hiqe fotografinë ekzistuese.'));
            }
        }];
    }

    public function rules(): array
    {
        return [...$this->profileRules(),
            'is_admin' => ['prohibited'], 'subscription_ends_at' => ['prohibited'],
            'trial_started_at' => ['prohibited'], 'trial_ends_at' => ['prohibited'],
            'formats' => ['required', 'array', 'min:1', 'max:10'],
            'experience_years' => ['required', 'integer', 'min:0', 'max:100'],
            'languages' => ['required', 'array', 'min:1', 'max:10'],
            'languages.*' => ['required', 'string', 'max:40', 'distinct:ignore_case'],
            'whatsapp' => ['required', 'string', 'regex:/^\+[1-9][0-9]{7,14}$/'],
            'photo' => ProfilePhoto::rules(),
            'remove_photo' => ['sometimes', 'boolean'],
            'level' => ['sometimes', 'nullable', Rule::in(GoalkeeperProfile::LEVELS)],
            'play_types' => ['sometimes', 'nullable', 'array', 'max:'.count(GoalkeeperProfile::PLAY_TYPES)],
            'play_types.*' => ['required', 'distinct', Rule::in(GoalkeeperProfile::PLAY_TYPES)],
            'current_club' => ['sometimes', 'nullable', 'string', 'max:80'],
            'preferred_foot' => ['sometimes', 'nullable', Rule::in(GoalkeeperProfile::FEET)],
            'height_cm' => ['sometimes', 'nullable', 'integer', 'min:140', 'max:220'],
            'photo_path' => ['prohibited'], 'photo_url' => ['prohibited'],
        ];
    }
}
