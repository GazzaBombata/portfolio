<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Le impostazioni del modulo contenuti stanno sul profilo di chi lo usa, e si
 * cambiano dal pannello. Nell'env restano solo i segreti dell'applicazione:
 * un indirizzo di feed o un obiettivo settimanale non sono segreti, e sono di
 * una persona, non dell'installazione.
 *
 * Il token di Personal Ticketing sta qui, cifrato, e non nell'env: apre le
 * riunioni e le email di UNA persona. In env valeva per tutti, quindi
 * l'intervista di chiunque avrebbe ricevuto gli spunti di quella persona.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_profiles', function (Blueprint $table) {
            $table->string('substack_feed_url')->nullable()->after('pillars');
            $table->string('personal_ticketing_url')->nullable()->after('substack_feed_url');
            $table->text('personal_ticketing_token')->nullable()->after('personal_ticketing_url');
            $table->boolean('public_archive')->default(false)->after('personal_ticketing_token');
            $table->unsignedTinyInteger('archive_featured')->default(6)->after('public_archive');
            $table->unsignedTinyInteger('weekly_target')->default(2)->after('archive_featured');
        });
    }

    public function down(): void
    {
        Schema::table('content_profiles', function (Blueprint $table) {
            $table->dropColumn(['substack_feed_url', 'personal_ticketing_url', 'personal_ticketing_token', 'public_archive', 'archive_featured', 'weekly_target']);
        });
    }
};
