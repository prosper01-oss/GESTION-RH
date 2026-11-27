<?php

namespace App\Http\Requests\Pointage;

use App\Enums\AttendanceType;
use App\Enums\PermissionName;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Ajout ou modification d'un pointage par l'Admin de sécurité : le motif est obligatoire (section 5.3).
 */
class CorrectAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasPermission(PermissionName::CorrectAttendance);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'employee_id' => [Rule::requiredIf($this->isMethod('post')), 'integer', Rule::exists('employees', 'id')],
            'recorded_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'type' => ['required', Rule::enum(AttendanceType::class)],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Le motif de la correction est obligatoire.',
        ];
    }
}
