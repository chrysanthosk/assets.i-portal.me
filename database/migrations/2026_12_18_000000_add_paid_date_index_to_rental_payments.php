<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Reports filter paid payments by paid_date range. */
    public function up(): void
    {
        Schema::table('rental_payments', function (Blueprint $table) {
            $table->index(['status', 'paid_date'], 'rental_payments_status_paid_date_index');
        });
    }

    public function down(): void
    {
        Schema::table('rental_payments', function (Blueprint $table) {
            $table->dropIndex('rental_payments_status_paid_date_index');
        });
    }
};
