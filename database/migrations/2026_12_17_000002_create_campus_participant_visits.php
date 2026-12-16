<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->unsignedBigInteger('campus_scan_until')->default(0);
        });
        Schema::create('campus_participant_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('visit_date');
            $table->unsignedBigInteger('checked_in_at');
            $table->unsignedBigInteger('checked_out_at')->nullable();
            $table->unique(['booking_id', 'user_id', 'visit_date']);
            $table->index(['user_id', 'checked_out_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campus_participant_visits');
        Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn('campus_scan_until'));
    }
};
