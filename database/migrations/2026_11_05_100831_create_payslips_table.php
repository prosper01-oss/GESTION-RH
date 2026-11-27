<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payslips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pay_period_id')->constrained('pay_periods')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees');
            $table->decimal('salaire_de_base', 12, 2);
            $table->decimal('brut_total', 12, 2)->default(0);
            $table->decimal('base_cnaps', 12, 2)->default(0);
            $table->decimal('cnaps_employee', 12, 2)->default(0);
            $table->decimal('cnaps_employer', 12, 2)->default(0);
            $table->decimal('ostie_employee', 12, 2)->default(0);
            $table->decimal('ostie_employer', 12, 2)->default(0);
            $table->decimal('fmfp_employer', 12, 2)->default(0);
            $table->decimal('base_irsa', 12, 2)->default(0);
            $table->decimal('irsa', 12, 2)->default(0);
            $table->decimal('total_retenues', 12, 2)->default(0);
            $table->decimal('net_a_payer', 12, 2)->default(0);
            $table->decimal('cout_employeur', 12, 2)->default(0);
            $table->unsignedTinyInteger('nb_personnes_charge')->default(0);
            $table->decimal('nb_jours_travailles', 5, 2)->nullable();
            $table->timestamps();

            $table->unique(['pay_period_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payslips');
    }
};
