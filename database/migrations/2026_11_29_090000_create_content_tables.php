<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Il modulo contenuti: post, canali, fonti, profilo editoriale, interviste,
 * statistiche e collegamenti agli account esterni.
 *
 * Sostituisce la board Notion tenuta con Scaling Tales fino al 26/11/2026. Gli
 * stati sono sei e non i dieci della board: in un anno ne erano stati usati
 * cinque, e due coppie («To approve» e «To double-check», «Ready to post» e
 * «Scheduled») non avevano mai significato cose diverse.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('slug');
            $table->string('status', 20)->default('idea');
            $table->string('kind')->nullable();
            $table->string('pillar')->nullable();
            $table->longText('body')->nullable();
            $table->text('notes')->nullable();
            /*
             * Data e ora, non solo data: la pubblicazione automatica su
             * LinkedIn parte da qui, e «martedì» senza ora vorrebbe dire
             * mezzanotte.
             */
            $table->dateTime('planned_for')->nullable();
            $table->dateTime('published_at')->nullable();
            // I post che le bozze prendono come esempio di tono.
            $table->boolean('is_reference')->default(false);
            // L'archivio pubblico mostra tutti i pubblicati; questo li toglie uno per uno.
            $table->boolean('is_public')->default(true);
            $table->json('attachments')->nullable();
            $table->foreignId('content_interview_id')->nullable();
            // Il nome del file nell'export di Notion: rende l'import ripetibile.
            $table->string('notion_key')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'slug']);
            $table->unique(['user_id', 'notion_key']);
            $table->index(['user_id', 'status', 'planned_for']);
        });

        Schema::create('content_post_channels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('content_post_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 40);
            // Il testo adattato al canale; vuoto vuol dire «quello del post».
            $table->longText('body')->nullable();
            $table->string('url', 2048)->nullable();
            $table->string('external_id')->nullable();
            $table->dateTime('published_at')->nullable();
            /*
             * La pubblicazione automatica si chiede canale per canale. Un post
             * programmato non esce da solo finché qualcuno non lo ha detto
             * esplicitamente: uscire per sbaglio non si annulla.
             */
            $table->boolean('auto_publish')->default(false);
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->unique(['content_post_id', 'channel']);
        });

        Schema::create('content_interviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('since');
            $table->dateTime('started_at');
            $table->dateTime('finished_at')->nullable();
            $table->string('digest_status', 20)->nullable();
            $table->string('digest_error')->nullable();
            $table->text('summary')->nullable();
            $table->json('commitments')->nullable();
            $table->timestamps();
        });

        Schema::create('content_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('content_post_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('content_interview_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 30);
            $table->string('title')->nullable();
            $table->string('reference', 2048)->nullable();
            $table->text('excerpt')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();
        });

        Schema::create('content_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->longText('body')->nullable();
            $table->json('pillars')->nullable();
            $table->timestamps();
        });

        /*
         * Ogni versione del profilo che viene sostituita. Il profilo è il
         * contesto di ogni bozza: se il tono cambia, fra tre mesi serve sapere
         * quale profilo c'era quando un post è stato scritto.
         */
        Schema::create('content_profile_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->longText('body')->nullable();
            $table->json('pillars')->nullable();
            $table->timestamps();
        });

        Schema::create('content_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('content_post_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 40);
            $table->date('measured_on');
            $table->unsignedInteger('impressions')->nullable();
            $table->unsignedInteger('reactions')->nullable();
            $table->unsignedInteger('comments')->nullable();
            $table->unsignedInteger('shares')->nullable();
            $table->string('source', 40)->default('manuale');
            $table->timestamps();

            $table->unique(['content_post_id', 'channel', 'measured_on', 'source'], 'content_metrics_unique_reading');
        });

        Schema::create('content_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 30);
            $table->string('external_id');
            $table->string('name')->nullable();
            $table->text('access_token');
            $table->dateTime('expires_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'provider']);
        });

        // La terza conversazione dell'assistente.
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE assistant_messages MODIFY topic ENUM('finance','health','content') NOT NULL DEFAULT 'finance'");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::table('assistant_messages')->where('topic', 'content')->delete();
            DB::statement("ALTER TABLE assistant_messages MODIFY topic ENUM('finance','health') NOT NULL DEFAULT 'finance'");
        }

        Schema::dropIfExists('content_accounts');
        Schema::dropIfExists('content_metrics');
        Schema::dropIfExists('content_profile_versions');
        Schema::dropIfExists('content_profiles');
        Schema::dropIfExists('content_sources');
        Schema::dropIfExists('content_interviews');
        Schema::dropIfExists('content_post_channels');
        Schema::dropIfExists('content_posts');
    }
};
