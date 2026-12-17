<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fields of the Cyprus income tax return (TAXISnet), section Γ "Rents", that the
     * portal did not hold yet: property code (column 2), construction completion date
     * (column 3) and the building cost without the land (column 5.1).
     */
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->unsignedTinyInteger('tax_property_code')->nullable()->after('year_built');
            $table->date('construction_completed_on')->nullable()->after('tax_property_code');
            $table->decimal('building_cost', 14, 2)->nullable()->after('construction_completed_on');
        });
    }

    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->dropColumn(['tax_property_code', 'construction_completed_on', 'building_cost']);
        });
    }
};
