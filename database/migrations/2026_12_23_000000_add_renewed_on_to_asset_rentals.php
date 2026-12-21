<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The day the current term began when an agreement last renewed automatically. */
    public function up(): void
    {
        Schema::table('asset_rentals', function (Blueprint $table) {
            $table->date('renewed_on')->nullable()->after('renews_automatically');
        });
    }

    public function down(): void
    {
        Schema::table('asset_rentals', function (Blueprint $table) {
            $table->dropColumn('renewed_on');
        });
    }
};
