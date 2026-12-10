<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * La rubrica dei tag di LinkedIn. Nel testo di un post si scrive @Fedespedi;
 * alla pubblicazione diventa @[Fedespedi](urn:li:organization:…), che è
 * l'unico formato in cui LinkedIn crea un tag vero. L'identificativo di una
 * persona non si può cercare con i permessi dell'app: si copia a mano, una
 * volta, e da qui in avanti vale per ogni post.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_tags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('handle', 120);
            $table->string('linkedin_name', 160);
            $table->string('urn', 160);
            $table->string('profile_url', 500)->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'handle']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_tags');
    }
};
