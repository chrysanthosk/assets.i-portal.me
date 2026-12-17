<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Per-user UI design: null (never chosen: follow the device), 'classic' or 'glass'.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('design', 16)->nullable()->after('two_factor_recovery_codes');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('design');
        });
    }
};
