<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Intégration Shopify (vendeurs pros, opt-in) : boutique connectée (app du Dev
 * Dashboard : identifiant client + secret chiffré, jeton 24 h chiffré), lien annonce ↔ variante Shopify, commande Shopify de chaque vente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shopify_boutiques', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('domaine', 255);
            // App du Dev Dashboard (client credentials grant) : identifiant client,
            // et secret chiffré (cast « encrypted ») jamais réaffiché ni journalisé.
            $table->string('client_id', 100);
            $table->text('client_secret');
            // Jeton d'accès obtenu côté serveur (valable 24 h), chiffré, et son expiration.
            $table->text('jeton')->nullable();
            $table->timestamp('jeton_expire_at')->nullable();
            $table->string('location_id', 100)->nullable();
            $table->string('nom_boutique', 255)->nullable();
            $table->timestamp('connectee_at')->nullable();
            $table->timestamp('derniere_synchro_at')->nullable();
            // Code court (jeton_invalide, reseau, limite…), jamais de donnée personnelle.
            $table->string('derniere_erreur', 40)->nullable();
            $table->text('dernier_rapport')->nullable();
            $table->timestamps();
        });

        Schema::table('listings', function (Blueprint $table) {
            $table->string('shopify_product_id', 100)->nullable()->index();
            $table->string('shopify_variant_id', 100)->nullable()->index();
            $table->string('shopify_inventory_item_id', 100)->nullable()->index();
            // Masquée par la synchro (stock Shopify à 0) : remise en ligne au retour du stock.
            $table->timestamp('shopify_masquee_at')->nullable();
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->string('shopify_order_id', 100)->nullable()->index();
            // null | envoyee | erreur | annulee
            $table->string('shopify_statut', 16)->nullable();
            $table->string('shopify_erreur', 40)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex(['shopify_order_id']);
            $table->dropColumn(['shopify_order_id', 'shopify_statut', 'shopify_erreur']);
        });
        Schema::table('listings', function (Blueprint $table) {
            $table->dropIndex(['shopify_product_id']);
            $table->dropIndex(['shopify_variant_id']);
            $table->dropIndex(['shopify_inventory_item_id']);
            $table->dropColumn(['shopify_product_id', 'shopify_variant_id', 'shopify_inventory_item_id', 'shopify_masquee_at']);
        });
        Schema::dropIfExists('shopify_boutiques');
    }
};
