<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Les vidéos de formation de l'onglet « Aide ».
 *
 * Le fichier vit sur le disque privé (`storage/app/private/help-videos`), hors
 * du dépôt et hors du webroot : il n'est servi qu'à une session ouverte. Il
 * arrive par morceaux (`received_bytes`) et n'est publié qu'une fois complet
 * (`published_at`). Un envoi abandonné est purgé par `model:prune`.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('help_videos', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->string('description', 500)->nullable();
            $table->string('audience', 20);
            $table->unsignedInteger('position')->default(0);
            $table->string('path')->unique();
            $table->string('original_name');
            $table->string('mime_type', 50)->nullable();
            $table->unsignedBigInteger('size_bytes');
            $table->unsignedBigInteger('received_bytes')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(['published_at', 'position']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('help_videos');
    }
};
