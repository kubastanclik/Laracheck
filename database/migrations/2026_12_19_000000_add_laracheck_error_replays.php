<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Settings changed from the dashboard, and "keep the recording only around errors" sessions. */
return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('laracheck.connection');
    }

    public function up(): void
    {
        $schema = Schema::connection($this->getConnection());

        $schema->create('laracheck_settings', function (Blueprint $table) {
            $table->string('key', 100)->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        $schema->table('laracheck_browser_sessions', function (Blueprint $table) {
            // "errors": recorded in full, trimmed to the moments around errors (or deleted) once the session ends
            $table->string('replay_policy', 16)->nullable();
            $table->dateTime('replay_finalized_at')->nullable();
        });
    }

    public function down(): void
    {
        $schema = Schema::connection($this->getConnection());

        $schema->table('laracheck_browser_sessions', fn (Blueprint $table) => $table->dropColumn(['replay_policy', 'replay_finalized_at']));
        $schema->dropIfExists('laracheck_settings');
    }
};
