<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pay_irsa_brackets', function (Blueprint $table) {
            $table->id();
            $table->integer('min_amount');
            $table->integer('max_amount')->nullable();
            $table->decimal('rate', 5, 4);
            $table->date('effective_from');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pay_irsa_brackets');
    }
};
