<?php

namespace App\Models;

use App\Enums\AttendanceType;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\WorkScheduleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Profil d'horaire (« Standard », « Laboratoire »…) : créneaux attendus et tolérance de retard.
 * Sans créneau d'après-midi, la journée est continue : une entrée et une sortie.
 */
#[Fillable(['name', 'morning_start', 'morning_end', 'afternoon_start', 'afternoon_end', 'late_tolerance_minutes', 'is_default'])]
class WorkSchedule extends Model
{
    /** @use HasFactory<WorkScheduleFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'late_tolerance_minutes' => 'integer',
            'is_default' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Employee, $this>
     */
    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    /**
     * Profil appliqué aux agents sans profil affecté.
     */
    public static function fallback(): ?self
    {
        return self::query()->orderByDesc('is_default')->orderBy('id')->first();
    }

    public function isContinuous(): bool
    {
        return $this->afternoon_start === null || $this->afternoon_end === null;
    }

    /**
     * Pointages attendus dans la journée, dans l'ordre chronologique.
     *
     * @return list<array{key: string, time: string, type: AttendanceType}>
     */
    public function slots(): array
    {
        $slots = [
            ['key' => 'morning_start', 'time' => $this->morning_start, 'type' => AttendanceType::Entree],
            ['key' => 'morning_end', 'time' => $this->morning_end, 'type' => AttendanceType::Sortie],
        ];

        if (! $this->isContinuous()) {
            $slots[] = ['key' => 'afternoon_start', 'time' => $this->afternoon_start, 'type' => AttendanceType::Entree];
            $slots[] = ['key' => 'afternoon_end', 'time' => $this->afternoon_end, 'type' => AttendanceType::Sortie];
        }

        return $slots;
    }

    /**
     * Créneau le plus proche de l'heure du pointage (section 3.3).
     *
     * @return array{key: string, time: string, type: AttendanceType}
     */
    public function nearestSlot(CarbonInterface $moment): array
    {
        $day = CarbonImmutable::parse($moment->toDateString());

        return collect($this->slots())
            ->sortBy(fn (array $slot): float => abs($moment->diffInSeconds($day->setTimeFromTimeString($slot['time']))))
            ->first();
    }

    /**
     * Les heures sont stockées « HH:MM:SS » en MySQL : seules les heures et minutes sont exposées.
     */
    protected function morningStart(): Attribute
    {
        return $this->hourMinute();
    }

    protected function morningEnd(): Attribute
    {
        return $this->hourMinute();
    }

    protected function afternoonStart(): Attribute
    {
        return $this->hourMinute();
    }

    protected function afternoonEnd(): Attribute
    {
        return $this->hourMinute();
    }

    private function hourMinute(): Attribute
    {
        return Attribute::get(fn (?string $value): ?string => $value === null ? null : substr($value, 0, 5));
    }
}
