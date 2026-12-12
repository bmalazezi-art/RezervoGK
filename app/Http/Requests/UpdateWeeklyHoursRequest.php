<?php

namespace App\Http\Requests;

use App\Models\GoalkeeperProfile;
use App\Support\AvailabilityCalendar;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateWeeklyHoursRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('keeper')) ?? false;
    }

    /** One city per day used to be sent as a single id; a page that was already open still sends it that way. */
    protected function prepareForValidation(): void
    {
        if (is_array($this->input('days'))) {
            $this->merge(['days' => array_map(function ($day) {
                if (is_array($day) && ! array_key_exists('city_ids', $day) && isset($day['city_id'])) {
                    $day['city_ids'] = [$day['city_id']];
                }

                return is_array($day) ? array_diff_key($day, ['city_id' => true]) : $day;
            }, $this->input('days'))]);
        }
        if (is_array($this->input('extraDateCities'))) {
            $this->merge(['extraDateCities' => array_map(fn ($cities) => is_array($cities) ? $cities : array_filter([$cities], fn ($id) => $id !== null), $this->input('extraDateCities'))]);
        }
    }

    public function rules(): array
    {
        return [
            'days' => ['present', 'array', 'list', 'max:7'],
            'days.*' => ['required', 'array:weekday,start,end,city_ids'],
            'days.*.city_ids' => ['sometimes', 'array', 'list', 'max:'.(GoalkeeperProfile::MAX_ADDITIONAL_CITIES + 1)],
            'days.*.city_ids.*' => ['required', 'integer'],
            'days.*.weekday' => ['required', 'integer', 'between:1,7', 'distinct'],
            'days.*.start' => ['required', 'date_format:H:i'],
            'days.*.end' => ['required', 'date_format:H:i'],
            'offDates' => ['sometimes', 'array', 'list', 'max:30'],
            'offDates.*' => ['required', 'distinct', ...AvailabilityCalendar::dateRules()],
            'extraDates' => ['sometimes', 'array', 'list', 'max:30'],
            'extraDates.*' => ['required', 'distinct', ...AvailabilityCalendar::dateRules()],
            // Extra date => city ids; a date without any is in the primary city.
            'extraDateCities' => ['sometimes', 'array'],
            'extraDateCities.*' => ['array', 'list', 'max:'.(GoalkeeperProfile::MAX_ADDITIONAL_CITIES + 1)],
            'extraDateCities.*.*' => ['required', 'integer'],
            'user_id' => ['prohibited'], 'goalkeeper_profile_id' => ['prohibited'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->any()) {
                return;
            }
            $cityIds = $this->route('keeper')->serviceCityIds();
            foreach ($this->input('days') as $index => $day) {
                if ($day['start'] === $day['end']) {
                    $validator->errors()->add("days.$index.end", __('Ora e përfundimit duhet të ndryshojë nga ora e fillimit.'));
                }
                if (array_diff(array_map('intval', $day['city_ids'] ?? []), $cityIds)) {
                    $validator->errors()->add("days.$index.city_ids", __('Zgjidh një nga qytetet e profilit tënd.'));
                }
            }
            foreach ((array) $this->input('extraDateCities', []) as $date => $chosen) {
                if (! in_array($date, (array) $this->input('extraDates', []), true)) {
                    $validator->errors()->add('extraDateCities', __('Qyteti mund të caktohet vetëm për një datë shtesë.'));
                } elseif (array_diff(array_map('intval', $chosen), $cityIds)) {
                    $validator->errors()->add("extraDateCities.$date", __('Zgjidh një nga qytetet e profilit tënd.'));
                }
            }
        }];
    }

    public function messages(): array
    {
        return ['days.*.start.date_format' => __('Ora e fillimit duhet të jetë në formatin OO:MM, nga 00:00 deri në 23:59.'),
            'days.*.end.date_format' => __('Ora e përfundimit duhet të jetë në formatin OO:MM. Për mesnatë përdor 00:00 (ditën tjetër).')];
    }
}
