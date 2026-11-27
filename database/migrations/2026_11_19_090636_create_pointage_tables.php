<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Module Admin de sécurité : profils d'horaire, badges QR, pointages et journal des accès.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('work_schedules', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique();
            $table->time('morning_start');
            $table->time('morning_end');
            $table->time('afternoon_start')->nullable();
            $table->time('afternoon_end')->nullable();
            $table->unsignedSmallInteger('late_tolerance_minutes')->default(10);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::table('departments', function (Blueprint $table) {
            $table->string('color', 7)->nullable()->after('name');
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->foreignId('work_schedule_id')->nullable()->after('department_id')->constrained()->nullOnDelete();
        });

        Schema::create('badges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('token', 64)->unique();
            $table->date('issued_on');
            $table->date('expires_on');
            $table->string('status', 20)->default('actif')->index();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('deactivated_at')->nullable();
            $table->string('deactivation_reason')->nullable();
            $table->foreignId('deactivated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('badge_id')->nullable()->constrained()->nullOnDelete();
            $table->date('work_date');
            $table->dateTime('recorded_at');
            $table->string('type', 10);
            $table->string('mode', 10);
            $table->string('reason')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['employee_id', 'work_date']);
            $table->index('work_date');
        });

        Schema::create('badge_scans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('badge_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('attendance_id')->nullable()->constrained()->nullOnDelete();
            $table->string('outcome', 20)->index();
            $table->foreignId('scanned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->index();
        });

        $now = now();
        DB::table('work_schedules')->insert([
            ['name' => 'Standard', 'morning_start' => '08:00', 'morning_end' => '12:00', 'afternoon_start' => '15:00', 'afternoon_end' => '17:30', 'late_tolerance_minutes' => 10, 'is_default' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Laboratoire', 'morning_start' => '07:00', 'morning_end' => '15:00', 'afternoon_start' => null, 'afternoon_end' => null, 'late_tolerance_minutes' => 10, 'is_default' => false, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('badge_scans');
        Schema::dropIfExists('attendances');
        Schema::dropIfExists('badges');

        Schema::table('employees', function (Blueprint $table) {
            $table->dropConstrainedForeignId('work_schedule_id');
        });

        Schema::table('departments', function (Blueprint $table) {
            $table->dropColumn('color');
        });

        Schema::dropIfExists('work_schedules');
    }
};
