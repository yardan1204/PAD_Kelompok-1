<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->json('extra_roles')->nullable());
        Schema::create('role_module_settings', function (Blueprint $table) {
            $table->string('role')->primary();
            $table->json('disabled_modules');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_module_settings');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('extra_roles'));
    }
};
