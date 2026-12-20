<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Suspicious activity": requests that look like attacks or ended in 401/403/404/419/429, and account
 * events (failed and successful logins, lockouts, registrations, password reset links, wrong 2FA codes).
 * Kept for every request, also those left out by the sample rate.
 */
return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('laracheck.connection');
    }

    public function up(): void
    {
        Schema::connection($this->getConnection())->create('laracheck_security_events', function (Blueprint $table) {
            $table->id();
            $table->string('trace_id', 36)->index();
            $table->string('kind', 16); // request | login_failed | lockout | login | registered | reset_requested | otp_failed
            $table->string('signature', 32)->nullable(); // sqli, xss, rce... (requests only)
            $table->string('ip', 45)->nullable();
            $table->string('user_id')->nullable();
            $table->string('identifier')->nullable(); // login / e-mail of account events; uploaded file name, header for requests
            $table->string('method', 10)->nullable();
            $table->text('url')->nullable();
            $table->string('route')->nullable();
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->string('environment', 64)->nullable();
            $table->dateTime('occurred_at', 3)->index();

            $table->index(['kind', 'occurred_at']);
            $table->index(['ip', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('laracheck_security_events');
    }
};
