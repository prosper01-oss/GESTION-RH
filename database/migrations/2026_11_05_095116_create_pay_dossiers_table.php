<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pay_dossiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->unique()->constrained('employees')->cascadeOnDelete();
            $table->decimal('salaire_de_base', 12, 2);
            $table->string('categorie_professionnelle')->nullable();
            $table->string('echelon')->nullable();
            $table->decimal('taux_horaire', 10, 4)->nullable();
            $table->unsignedTinyInteger('nb_personnes_charge')->default(0);
            $table->string('numero_ostie')->nullable();
            $table->string('nif')->nullable();
            $table->string('payment_mode', 20)->default('especes'); // virement|mobile_money|especes
            $table->string('bank_name')->nullable();
            $table->string('bank_account')->nullable();
            $table->string('mobile_money_number')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pay_dossiers');
    }
};
