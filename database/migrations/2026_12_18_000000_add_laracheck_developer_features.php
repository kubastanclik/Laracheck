<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Deploys and releases, issue workflow (assignee, snooze, comments), Core Web Vitals, logs. */
return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('laracheck.connection');
    }

    public function up(): void
    {
        $schema = Schema::connection($this->getConnection());

        $schema->create('laracheck_deploys', function (Blueprint $table) {
            $table->id();
            $table->string('release', 128);
            $table->string('environment', 64)->nullable();
            $table->string('url', 500)->nullable();
            $table->text('notes')->nullable();
            $table->dateTime('deployed_at', 3)->index();

            $table->unique(['release', 'environment']);
        });

        $schema->table('laracheck_issues', function (Blueprint $table) {
            $table->string('first_release', 128)->nullable()->index();
            // "resolved in the next release": events from this release do not reopen the issue
            $table->string('resolved_in_release', 128)->nullable();
            $table->string('assignee')->nullable()->index();
            $table->dateTime('snooze_until')->nullable();
            $table->unsignedBigInteger('snooze_until_events')->nullable();
            $table->string('external_url', 500)->nullable();
        });

        $schema->create('laracheck_issue_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('issue_id')->constrained('laracheck_issues')->cascadeOnDelete();
            $table->string('type', 24); // comment, status, assign, link
            $table->string('author')->nullable();
            $table->text('body')->nullable();
            $table->dateTime('created_at');
        });

        $schema->create('laracheck_web_vitals', function (Blueprint $table) {
            $table->id();
            $table->string('session_id', 36)->nullable();
            $table->string('trace_id', 36)->nullable();
            $table->string('path', 500); // /products/{id}
            $table->text('url');
            $table->string('device', 16);
            foreach (['lcp', 'inp', 'cls', 'fcp', 'ttfb'] as $metric) {
                $table->double($metric)->nullable();
            }
            $table->dateTime('occurred_at', 3)->index();

            $table->index(['path', 'occurred_at']);
        });

        $schema->create('laracheck_logs', function (Blueprint $table) {
            $table->id();
            $table->string('trace_id', 36)->index();
            $table->string('session_id', 36)->nullable();
            $table->string('level', 16);
            $table->text('message');
            $table->text('context')->nullable();
            $table->dateTime('occurred_at', 3)->index();

            $table->index(['level', 'occurred_at']);
        });
    }

    public function down(): void
    {
        $schema = Schema::connection($this->getConnection());

        $schema->dropIfExists('laracheck_logs');
        $schema->dropIfExists('laracheck_web_vitals');
        $schema->dropIfExists('laracheck_issue_activities');
        $schema->table('laracheck_issues', function (Blueprint $table) {
            $table->dropIndex(['first_release']);
            $table->dropIndex(['assignee']);
            $table->dropColumn(['first_release', 'resolved_in_release', 'assignee', 'snooze_until', 'snooze_until_events', 'external_url']);
        });
        $schema->dropIfExists('laracheck_deploys');
    }
};
