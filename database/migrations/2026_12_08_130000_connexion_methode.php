<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Par quel moyen le membre s'est inscrit (users.inscrit_via) et s'est connecté
 * (user_sessions.methode) : e-mail, lien magique, Google, Apple, Facebook.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('inscrit_via', 20)->nullable()->after('facebook_id');
        });
        Schema::table('user_sessions', function (Blueprint $table) {
            $table->string('methode', 20)->nullable()->after('event_type');
        });
        // Comptes déjà reliés depuis l'arrivée de la connexion sociale.
        foreach (['google', 'apple', 'facebook'] as $f) {
            DB::table('users')->whereNotNull($f . '_id')->whereNull('inscrit_via')
                ->where('created_at', '>=', '2026-12-08')->update(['inscrit_via' => $f]);
        }
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('inscrit_via'));
        Schema::table('user_sessions', fn (Blueprint $table) => $table->dropColumn('methode'));
    }
};
