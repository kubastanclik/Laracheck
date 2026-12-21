<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('widgets', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });
        DB::table('widgets')->insert(['name' => 'secret-widget-name']);
    }

    public function down(): void
    {
        Schema::dropIfExists('widgets');
    }
};
