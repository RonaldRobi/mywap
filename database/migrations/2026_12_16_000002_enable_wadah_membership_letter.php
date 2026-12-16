<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('organizations')->where('slug', 'wadah')->update(['membership_letter_enabled' => true]);
    }

    public function down(): void
    {
        // An administrator may have changed this setting after the migration.
    }
};
