<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['users', 'rooms', 'buildings', 'academic_units', 'program_studies', 'schedules'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->string('campus_key', 130)->nullable()->unique();
                if (in_array($table, ['users', 'rooms'])) {
                    $t->json('campus_meta')->nullable();
                }
            });
        }
        Schema::create('campus_tickets', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->json('details');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campus_tickets');
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->dropUnique(['campus_key']);
                $t->dropColumn('campus_key');
                if (in_array($table, ['users', 'rooms'])) {
                    $t->dropColumn('campus_meta');
                }
            });
        }
    }
};
