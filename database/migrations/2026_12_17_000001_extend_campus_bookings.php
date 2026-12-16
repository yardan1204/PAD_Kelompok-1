<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('public_id', 64)->nullable()->unique();
            $table->json('campus_data')->nullable();
            $table->unsignedBigInteger('campus_version')->default(1);
        });
        Schema::create('campus_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 200);
            $table->string('mime', 32);
            $table->unsignedInteger('bytes');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campus_documents');
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropUnique(['public_id']);
            $table->dropColumn(['public_id', 'campus_data', 'campus_version']);
        });
    }
};
