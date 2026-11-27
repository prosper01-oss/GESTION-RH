<?php

namespace App\Http\Requests\Pointage;

use App\Enums\PermissionName;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveWorkScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasPermission(PermissionName::ManageWorkSchedules);
    }

    /**
     * Sans après-midi, la journée est continue (profil « Laboratoire » : 07h00 – 15h00).
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:50', Rule::unique('work_schedules', 'name')->ignore($this->route('workSchedule'))],
            'morning_start' => ['required', 'date_format:H:i'],
            'morning_end' => ['required', 'date_format:H:i', 'after:morning_start'],
            'afternoon_start' => ['nullable', 'required_with:afternoon_end', 'date_format:H:i', 'after:morning_end'],
            'afternoon_end' => ['nullable', 'required_with:afternoon_start', 'date_format:H:i', 'after:afternoon_start'],
            'late_tolerance_minutes' => ['required', 'integer', 'min:0', 'max:120'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'morning_end.after' => "La fin de la matinée doit suivre l'heure d'entrée.",
            'afternoon_start.after' => "L'après-midi doit commencer après la fin de la matinée.",
            'afternoon_end.after' => "La fin de l'après-midi doit suivre son heure d'entrée.",
        ];
    }
}
