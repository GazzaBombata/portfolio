<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The token Personal Ticketing uses to reach the MCP server. Only its hash is
 * kept: the token is shown once, when it is made, and never again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_profiles', function (Blueprint $table) {
            $table->string('mcp_token_hash', 64)->nullable()->unique();
            $table->timestamp('mcp_token_created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('content_profiles', function (Blueprint $table) {
            $table->dropUnique(['mcp_token_hash']);
            $table->dropColumn(['mcp_token_hash', 'mcp_token_created_at']);
        });
    }
};
