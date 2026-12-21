<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Date of the last contractual rent increase that was applied. */
    public function up(): void
    {
        Schema::table('asset_rentals', function (Blueprint $table) {
            $table->date('rent_increased_on')->nullable()->after('rent_increase_every_months');
        });
    }

    public function down(): void
    {
        Schema::table('asset_rentals', function (Blueprint $table) {
            $table->dropColumn('rent_increased_on');
        });
    }
};
