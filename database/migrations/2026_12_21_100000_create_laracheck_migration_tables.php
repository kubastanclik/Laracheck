<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Migrations" (beta): every run of php artisan migrate (rollback, fresh, refresh, reset...) with each
 * migration it ran, how long it took, its SQL (values replaced by ?) and why it failed.
 */
return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('laracheck.connection');
    }

    public function up(): void
    {
        $schema = Schema::connection($this->getConnection());

        $schema->create('laracheck_migration_runs', function (Blueprint $table) {
            $table->string('id', 36)->primary();
            $table->string('trace_id', 36)->nullable();
            $table->string('command', 64)->nullable(); // migrate, migrate:rollback... null: run from code
            $table->string('method', 8); // up | down
            $table->string('status', 16); // success | failed | nothing | interrupted
            $table->boolean('pretend')->default(false);
            $table->boolean('forced')->default(false);
            $table->unsignedInteger('migrations_count')->default(0);
            $table->string('failed_migration')->nullable();
            $table->text('error')->nullable();
            $table->double('duration_ms')->default(0);
            $table->string('environment', 64)->nullable();
            $table->string('release', 128)->nullable();
            $table->string('server', 128)->nullable();
            $table->string('user', 64)->nullable();
            $table->dateTime('started_at', 3);
            $table->dateTime('occurred_at', 3)->index(); // when it finished
        });

        $schema->create('laracheck_migration_steps', function (Blueprint $table) {
            $table->id();
            $table->string('run_id', 36)->index();
            $table->string('migration');
            $table->string('method', 8);
            $table->string('status', 16); // done | failed | skipped
            $table->double('duration_ms')->nullable();
            $table->unsignedInteger('queries')->default(0);
            $table->double('query_ms')->default(0);
            $table->text('statements')->nullable(); // JSON list, normalized, the first 20
            $table->text('error')->nullable();
            $table->dateTime('occurred_at', 3)->index();

            $table->index(['migration', 'occurred_at']);
        });
    }

    public function down(): void
    {
        $schema = Schema::connection($this->getConnection());
        $schema->dropIfExists('laracheck_migration_steps');
        $schema->dropIfExists('laracheck_migration_runs');
    }
};
