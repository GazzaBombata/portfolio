<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Gli articoli firmati su testate esterne (Agenda Digitale e simili). Stanno
 * a parte dai post: non hanno un testo qui, solo il link alla testata, e non
 * passano dalla board. Si gestiscono dal pannello e la homepage li elenca.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('press_articles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('outlet', 120);
            $table->string('url', 500);
            $table->date('published_at');
            $table->string('coauthors')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('press_articles');
    }
};
