<?php

namespace App\Http\Requests;

use App\Models\BookingType;
use App\Models\Group;
use App\Models\Schedule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The Group Settings combined save (#1074, spec #1071, ADR-0027 §3): any subset of the Settings
 * tab's switch sections in one request. A section is submitted when any of its fields is in the
 * request, and then all of its fields are required. `authorize()` checks every submitted section
 * against its own existing gate and refuses the whole request if any one fails (or none is
 * submitted), so a refused section never saves alongside an allowed one. Validation is
 * all-or-nothing by the same token: Laravel validates every rule before the controller runs.
 * The controller passes `validated()`, never `all()`.
 *
 * A new section joins by adding an entry to {@see self::SECTIONS} and its rules to
 * {@see self::sectionRules()}.
 */
class UpdateGroupSettingsRequest extends FormRequest
{
    /**
     * Each section's fields and the ability that gates it, with the policy class the ability is
     * reached through (the abilities are reached on the Group, so the policy is named by class).
     *
     * @var array<string, array{ability: string, policy: class-string, fields: list<string>}>
     */
    public const SECTIONS = [
        // Emails to members: Shift reminders (#486) and the Empty-desk alert (#487), ADR-0024 §7.
        'reminders' => [
            'ability' => 'updateReminders',
            'policy' => Schedule::class,
            'fields' => ['reminders_enabled', 'reminder_lead_days'],
        ],
        'empty_desk' => [
            'ability' => 'updateEmptyDeskAlert',
            'policy' => Schedule::class,
            'fields' => ['empty_desk_alert_enabled', 'empty_desk_days_ahead', 'watched_shift_kinds'],
        ],
        // Sign-ups: Self-serve shifts (#582, ADR-0026 §1, §2) and Choose who can sign up
        // (#1012, ADR-0021 §4), #1075.
        'self_serve' => [
            'ability' => 'updateSelfServe',
            'policy' => Schedule::class,
            'fields' => ['self_serve_shifts', 'self_serve_unit_minutes'],
        ],
        'audiences' => [
            'ability' => 'updateAudiences',
            'policy' => Schedule::class,
            'fields' => ['chosen_audiences'],
        ],
        // Group tours (#1076, ADR-0032 §1, §4, §9): the booked-tour shift kind, the Schedule name
        // and the copy address, under the Booker's BookingTypePolicy `manage` gate.
        'group_tours' => [
            'ability' => 'manage',
            'policy' => BookingType::class,
            'fields' => ['group_tour_shift_kind_id', 'group_tour_label', 'booking_copy_email'],
        ],
    ];

    /**
     * The sections this request submits, by key.
     *
     * @return list<string>
     */
    public function submittedSections(): array
    {
        return array_keys(array_filter(
            self::SECTIONS,
            fn (array $section): bool => collect($section['fields'])->contains(fn (string $field): bool => $this->exists($field)),
        ));
    }

    public function authorize(): bool
    {
        $sections = $this->submittedSections();

        return $sections !== [] && collect($sections)->every(
            fn (string $key): bool => $this->user()->can(self::SECTIONS[$key]['ability'], [self::SECTIONS[$key]['policy'], $this->route('group')]),
        );
    }

    /**
     * The rules of the submitted sections only.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = $this->sectionRules($this->route('group'));

        return collect($this->submittedSections())->flatMap(fn (string $key): array => $rules[$key])->all();
    }

    /**
     * Each section's rules. The day counts are whole numbers of at least one day, capped well
     * above the department's 3–4 so a fat-fingered value cannot queue weeks of premature mail.
     * The watched-kinds list may be empty; each id, like the group-tour shift kind, must be a
     * shift kind of *this* Group. The self-serve unit is a whole number of minutes, floored at 15
     * (legacy's finest picker step) and capped at 240 so one unit cannot stretch past a shift.
     *
     * @return array<string, array<string, array<mixed>>>
     */
    private function sectionRules(Group $group): array
    {
        return [
            'reminders' => [
                'reminders_enabled' => ['required', 'boolean'],
                'reminder_lead_days' => ['required', 'integer', 'min:1', 'max:90'],
            ],
            'empty_desk' => [
                'empty_desk_alert_enabled' => ['required', 'boolean'],
                'empty_desk_days_ahead' => ['required', 'integer', 'min:1', 'max:90'],
                'watched_shift_kinds' => ['present', 'array'],
                'watched_shift_kinds.*' => ['integer', Rule::exists('shift_kinds', 'id')->where('group_id', $group->getKey())],
            ],
            'self_serve' => [
                'self_serve_shifts' => ['required', 'boolean'],
                'self_serve_unit_minutes' => ['required', 'integer', 'min:15', 'max:240'],
            ],
            'audiences' => [
                'chosen_audiences' => ['required', 'boolean'],
            ],
            // The kind is optional and one of the Group's own; the label is content, never
            // translated (ADR-0004); a blank copy address clears it.
            'group_tours' => [
                'group_tour_shift_kind_id' => ['present', 'nullable', 'integer', Rule::exists('shift_kinds', 'id')->where('group_id', $group->getKey())],
                'group_tour_label' => ['required', 'string', 'max:255'],
                'booking_copy_email' => ['present', 'nullable', 'email', 'max:255'],
            ],
        ];
    }
}
