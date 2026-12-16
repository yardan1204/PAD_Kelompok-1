<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buildings', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->timestamps();
        });

        DB::table('buildings')->insertUsing(
            ['name', 'created_at', 'updated_at'],
            DB::table('rooms')->select('building')->distinct()
                ->selectRaw('CURRENT_TIMESTAMP, CURRENT_TIMESTAMP'),
        );

        Schema::table('rooms', function (Blueprint $table) {
            $table->index('building');
            $table->foreign('building')->references('name')->on('buildings')
                ->cascadeOnUpdate()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->dropForeign(['building']);
            $table->dropIndex(['building']);
        });

        Schema::dropIfExists('buildings');
    }
};
