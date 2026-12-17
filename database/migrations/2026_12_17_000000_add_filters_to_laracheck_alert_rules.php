<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Alert rule filters: platform, table, route, host... (JSON, depends on the rule type). */
return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('laracheck.connection');
    }

    public function up(): void
    {
        Schema::connection($this->getConnection())->table('laracheck_alert_rules', function (Blueprint $table) {
            $table->text('filters')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('laracheck_alert_rules', function (Blueprint $table) {
            $table->dropColumn('filters');
        });
    }
};
