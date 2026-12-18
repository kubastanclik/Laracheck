<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Session replays on a filesystem disk (laracheck.browser.replay.storage): the chunk row keeps the
 * metadata, the disk and the path of its file, so changing the setting never loses older recordings.
 * stored_bytes is what the chunk takes where it is stored: the settings page shows the total without
 * reading every recording.
 */
return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('laracheck.connection');
    }

    public function up(): void
    {
        Schema::connection($this->getConnection())->table('laracheck_browser_replay_chunks', function (Blueprint $table) {
            $table->string('disk', 64)->nullable();
            $table->string('path', 255)->nullable();
            $table->unsignedInteger('stored_bytes')->default(0);
        });

        DB::connection($this->getConnection())->table('laracheck_browser_replay_chunks')
            ->update(['stored_bytes' => DB::raw('length(payload)')]);
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('laracheck_browser_replay_chunks', function (Blueprint $table) {
            $table->dropColumn(['disk', 'path', 'stored_bytes']);
        });
    }
};
