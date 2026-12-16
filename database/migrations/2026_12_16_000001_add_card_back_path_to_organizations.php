<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Design belakang kad keahlian kini boleh per organisasi (sama seperti depan).
 * Organisasi tanpa design belakang sendiri akan guna design belakang lalai
 * (app_settings.member_card_back_path).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('organizations', 'card_back_path')) {
            Schema::table('organizations', function (Blueprint $table) {
                $table->string('card_back_path')->nullable()->after('card_front_path');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('organizations', 'card_back_path')) {
            Schema::table('organizations', function (Blueprint $table) {
                $table->dropColumn('card_back_path');
            });
        }
    }
};
