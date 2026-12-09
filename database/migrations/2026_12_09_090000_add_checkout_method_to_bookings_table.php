<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cara check-out booking: scan (QR / kode cadangan) atau auto (BookingStatusSweeper menutup booking
 * checked_in yang melewati end_time). Null untuk booking yang belum/tidak check-out.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->enum('checkout_method', ['scan', 'auto'])->nullable()->after('checked_out_at');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('checkout_method');
        });
    }
};
