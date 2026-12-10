<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('laracheck.connection');
    }

    public function up(): void
    {
        $schema = Schema::connection($this->getConnection());

        $schema->create('laracheck_issues', function (Blueprint $table) {
            $table->id();
            $table->string('fingerprint', 64)->unique();
            $table->string('exception_class');
            $table->text('message');
            $table->string('file')->nullable();
            $table->unsignedInteger('line')->nullable();
            $table->string('level', 16)->default('error');
            $table->string('status', 16)->default('unresolved');
            $table->boolean('is_regression')->default(false);
            $table->string('environment', 64)->nullable();
            $table->string('last_release', 128)->nullable();
            $table->unsignedBigInteger('events_count')->default(0);
            $table->dateTime('first_seen_at');
            $table->dateTime('last_seen_at');
            $table->dateTime('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'last_seen_at']);
        });

        $schema->create('laracheck_issue_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('issue_id')->constrained('laracheck_issues')->cascadeOnDelete();
            $table->string('trace_id', 36)->nullable()->index();
            $table->string('environment', 64)->nullable();
            $table->string('release', 128)->nullable();
            $table->string('server', 128)->nullable();
            $table->string('user_identifier')->nullable();
            $table->longText('payload');
            $table->dateTime('occurred_at', 3)->index();

            $table->index(['issue_id', 'occurred_at']);
        });

        $schema->create('laracheck_request_events', function (Blueprint $table) {
            $table->id();
            $table->string('trace_id', 36)->index();
            $table->string('method', 10);
            $table->string('route')->nullable();
            $table->text('url');
            $table->unsignedSmallInteger('status_code');
            $table->double('duration_ms');
            $table->unsignedBigInteger('memory_peak')->nullable();
            $table->string('user_id')->nullable();
            $table->string('ip', 45)->nullable();
            $table->unsignedInteger('query_count')->default(0);
            $table->double('query_ms')->default(0);
            $table->unsignedInteger('cache_hits')->default(0);
            $table->unsignedInteger('cache_misses')->default(0);
            $table->string('environment', 64)->nullable();
            $table->string('server', 128)->nullable();
            $table->dateTime('occurred_at', 3)->index();

            $table->index(['route', 'occurred_at']);
        });

        $schema->create('laracheck_query_events', function (Blueprint $table) {
            $table->id();
            $table->string('trace_id', 36)->index();
            $table->string('sql_hash', 40);
            $table->text('statement');
            $table->string('connection')->nullable();
            $table->double('duration_ms');
            $table->string('location')->nullable();
            $table->dateTime('occurred_at', 3)->index();

            $table->index(['sql_hash', 'occurred_at']);
        });

        $schema->create('laracheck_outgoing_request_events', function (Blueprint $table) {
            $table->id();
            $table->string('trace_id', 36)->index();
            $table->string('method', 10);
            $table->string('host');
            $table->text('url');
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->double('duration_ms');
            $table->boolean('failed')->default(false);
            $table->dateTime('occurred_at', 3)->index();

            $table->index(['host', 'occurred_at']);
        });

        $schema->create('laracheck_job_events', function (Blueprint $table) {
            $table->id();
            $table->string('trace_id', 36)->index();
            $table->string('job');
            $table->string('queue')->nullable();
            $table->string('connection')->nullable();
            $table->string('status', 16);
            $table->unsignedInteger('attempt')->default(1);
            $table->double('duration_ms')->default(0);
            $table->text('exception')->nullable();
            $table->string('environment', 64)->nullable();
            $table->dateTime('occurred_at', 3)->index();

            $table->index(['status', 'occurred_at']);
        });

        $schema->create('laracheck_scheduled_task_events', function (Blueprint $table) {
            $table->id();
            $table->string('trace_id', 36)->index();
            $table->string('task');
            $table->string('expression')->nullable();
            $table->string('status', 16);
            $table->integer('exit_code')->nullable();
            $table->double('duration_ms')->default(0);
            $table->string('environment', 64)->nullable();
            $table->dateTime('occurred_at', 3)->index();

            $table->index(['status', 'occurred_at']);
        });

        $schema->create('laracheck_notification_events', function (Blueprint $table) {
            $table->id();
            $table->string('trace_id', 36)->index();
            $table->string('kind', 16);
            $table->string('name');
            $table->string('channel')->nullable();
            $table->boolean('failed')->default(false);
            $table->dateTime('occurred_at', 3)->index();
        });

        $schema->create('laracheck_alert_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type', 32);
            $table->double('threshold')->nullable();
            $table->unsignedInteger('window_minutes')->default(5);
            $table->unsignedInteger('cooldown_minutes')->default(30);
            $table->text('channels');
            $table->boolean('enabled')->default(true);
            $table->dateTime('last_triggered_at')->nullable();
            $table->timestamps();
        });

        $schema->create('laracheck_alert_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('alert_rule_id')->constrained('laracheck_alert_rules')->cascadeOnDelete();
            $table->string('subject');
            $table->text('body');
            $table->string('url')->nullable();
            $table->dateTime('created_at');
        });
    }

    public function down(): void
    {
        $schema = Schema::connection($this->getConnection());

        foreach (['alert_notifications', 'alert_rules', 'notification_events', 'scheduled_task_events', 'job_events',
            'outgoing_request_events', 'query_events', 'request_events', 'issue_events', 'issues'] as $table) {
            $schema->dropIfExists('laracheck_'.$table);
        }
    }
};
