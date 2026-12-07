<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * La recherche d'e-mail sur les sites des commerces regarde désormais plus de
 * pages (contactez-nous, mentions légales) et lit les adresses masquées :
 * on refait un passage sur les commerces restés sans e-mail.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('relais_prospects')
            ->whereNull('email')->whereNotNull('site_web')->where('statut', 'nouveau')
            ->update(['email_cherche_at' => null]);
    }

    public function down(): void
    {
        // Rien à défaire.
    }
};
