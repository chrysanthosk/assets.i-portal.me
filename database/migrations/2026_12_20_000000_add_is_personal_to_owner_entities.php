<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Marks the owner entity that is the user personally (not a company or trust). */
    public function up(): void
    {
        Schema::table('owner_entities', function (Blueprint $table) {
            $table->boolean('is_personal')->default(false)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('owner_entities', function (Blueprint $table) {
            $table->dropColumn('is_personal');
        });
    }
};
