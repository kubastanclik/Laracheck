<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Browser SDK: sessions, their page views and replay recordings, plus the links to server-side data. */
return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('laracheck.connection');
    }

    public function up(): void
    {
        $schema = Schema::connection($this->getConnection());

        $schema->create('laracheck_browser_sessions', function (Blueprint $table) {
            $table->string('id', 36)->primary();
            $table->text('entry_url');
            $table->string('user_agent')->nullable();
            $table->string('screen', 32)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_id')->nullable();
            $table->string('environment', 64)->nullable();
            $table->unsignedInteger('page_views')->default(0);
            $table->unsignedInteger('errors_count')->default(0);
            $table->boolean('has_replay')->default(false);
            $table->unsignedBigInteger('replay_bytes')->default(0);
            // server clock minus browser clock, so server times can be placed on the recording's timeline
            $table->bigInteger('clock_skew_ms')->default(0);
            $table->dateTime('started_at', 3);
            $table->dateTime('last_seen_at', 3)->index();
        });

        $schema->create('laracheck_browser_page_views', function (Blueprint $table) {
            $table->id();
            $table->string('session_id', 36)->index();
            $table->string('trace_id', 36)->nullable()->index();
            $table->text('url');
            $table->string('title')->nullable();
            $table->dateTime('occurred_at', 3)->index();
        });

        $schema->create('laracheck_browser_replay_chunks', function (Blueprint $table) {
            $table->id();
            $table->string('session_id', 36);
            $table->unsignedInteger('seq')->default(0);
            $table->unsignedBigInteger('started_at'); // browser epoch ms of the first event
            $table->unsignedBigInteger('ended_at');
            $table->unsignedInteger('events_count');
            $table->unsignedInteger('bytes');
            $table->longText('payload'); // base64(gzip(json events))
            $table->dateTime('occurred_at', 3)->index();

            $table->index(['session_id', 'started_at']);
        });

        $schema->table('laracheck_issues', function (Blueprint $table) {
            $table->string('platform', 16)->default('php')->index();
        });

        $schema->table('laracheck_issue_events', function (Blueprint $table) {
            $table->string('session_id', 36)->nullable()->index();
        });

        $schema->table('laracheck_request_events', function (Blueprint $table) {
            $table->string('session_id', 36)->nullable()->index();
        });
    }

    public function down(): void
    {
        $schema = Schema::connection($this->getConnection());

        foreach (['request_events' => 'session_id', 'issue_events' => 'session_id', 'issues' => 'platform'] as $name => $column) {
            $schema->table('laracheck_'.$name, function (Blueprint $table) use ($column) {
                $table->dropIndex([$column]);
                $table->dropColumn($column);
            });
        }

        foreach (['browser_replay_chunks', 'browser_page_views', 'browser_sessions'] as $table) {
            $schema->dropIfExists('laracheck_'.$table);
        }
    }
};
