<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('alter table gadgets_that_do_not_exist add column price integer');
    }

    public function down(): void
    {
    }
};
