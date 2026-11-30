<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Le interazioni come numero unico.
 *
 * L'export di LinkedIn e l'analisi di Scaling Tales danno le interazioni già
 * sommate («Engagements»), senza dividerle in reazioni, commenti e
 * condivisioni. Metterle nella colonna delle reazioni avrebbe fatto credere
 * che ci fossero solo reazioni.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_metrics', function (Blueprint $table) {
            $table->unsignedInteger('engagements')->nullable()->after('impressions');
        });
    }

    public function down(): void
    {
        Schema::table('content_metrics', function (Blueprint $table) {
            $table->dropColumn('engagements');
        });
    }
};
