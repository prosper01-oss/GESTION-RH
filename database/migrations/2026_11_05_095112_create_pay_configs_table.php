<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pay_configs', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60);
            $table->string('label');
            $table->decimal('value', 15, 6);
            $table->date('effective_from');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();

            $table->unique(['key', 'effective_from']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pay_configs');
    }
};
