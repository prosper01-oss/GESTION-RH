<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('pay_dossiers', function (Blueprint $table) {
            $table->decimal('ind_fonction', 12, 2)->nullable()->after('nb_personnes_charge');
            $table->decimal('ind_risque', 12, 2)->nullable()->after('ind_fonction');
            $table->decimal('ind_logement', 12, 2)->nullable()->after('ind_risque');
            $table->decimal('ind_deplacement', 12, 2)->nullable()->after('ind_logement');
            $table->decimal('ind_garde', 12, 2)->nullable()->after('ind_deplacement');
            $table->decimal('ind_jour_ferie', 12, 2)->nullable()->after('ind_garde');
        });
    }

    public function down(): void
    {
        Schema::table('pay_dossiers', function (Blueprint $table) {
            $table->dropColumn(['ind_fonction', 'ind_risque', 'ind_logement', 'ind_deplacement', 'ind_garde', 'ind_jour_ferie']);
        });
    }
};
