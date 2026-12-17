<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The bill or receipt an expense was read from (kept with the property's documents). */
    public function up(): void
    {
        Schema::table('asset_expenses', function (Blueprint $table) {
            $table->unsignedBigInteger('asset_document_id')->nullable()->after('description');
            $table->index('asset_document_id');
        });
    }

    public function down(): void
    {
        Schema::table('asset_expenses', function (Blueprint $table) {
            $table->dropIndex(['asset_document_id']);
            $table->dropColumn('asset_document_id');
        });
    }
};
