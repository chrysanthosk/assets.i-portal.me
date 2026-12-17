<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Renewal, notice, rent increase and security deposit terms of an agreement. */
    public function up(): void
    {
        Schema::table('asset_rentals', function (Blueprint $table) {
            $table->boolean('renews_automatically')->default(false)->after('agreement_end_date');
            $table->unsignedTinyInteger('notice_months')->nullable()->after('renews_automatically');
            $table->decimal('rent_increase_pct', 5, 2)->nullable()->after('notice_months');
            $table->unsignedSmallInteger('rent_increase_every_months')->nullable()->after('rent_increase_pct');
            $table->decimal('deposit_amount', 14, 2)->nullable()->after('currency');
            $table->date('deposit_received_on')->nullable()->after('deposit_amount');
            $table->date('deposit_returned_on')->nullable()->after('deposit_received_on');
        });
    }

    public function down(): void
    {
        Schema::table('asset_rentals', function (Blueprint $table) {
            $table->dropColumn(['renews_automatically', 'notice_months', 'rent_increase_pct', 'rent_increase_every_months',
                'deposit_amount', 'deposit_received_on', 'deposit_returned_on']);
        });
    }
};
