<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Il digest di Personal Ticketing richiede qualche minuto, perché scrive una
 * scheda per argomento: l'intervista lo chiede, ne tiene l'id, e
 * FetchDigestJob lo ritira quando è pronto.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_interviews', function (Blueprint $table) {
            $table->unsignedBigInteger('digest_id')->nullable()->after('digest_error');
        });
    }

    public function down(): void
    {
        Schema::table('content_interviews', function (Blueprint $table) {
            $table->dropColumn('digest_id');
        });
    }
};
