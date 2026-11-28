<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Date d'enregistrement de la carte pour les lives (suivi dans l'admin). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('encheres_carte_at')->nullable();
        });
        // Cartes déjà enregistrées : la règle est acceptée au même moment.
        DB::table('users')->whereNotNull('encheres_carte_pm')->update(['encheres_carte_at' => DB::raw('COALESCE(encheres_conditions_at, updated_at)')]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('encheres_carte_at');
        });
    }
};
