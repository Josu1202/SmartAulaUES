<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_portals', fn (Blueprint $table) => $table->boolean('location_required')->nullable());
    }

    public function down(): void
    {
        Schema::table('attendance_portals', fn (Blueprint $table) => $table->dropColumn('location_required'));
    }
};
