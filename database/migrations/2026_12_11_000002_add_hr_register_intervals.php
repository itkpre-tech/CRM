<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('hr_overtime', fn (Blueprint $table) => $table->date('end_date')->nullable());
        Schema::table('hr_short_visits', function (Blueprint $table) {
            $table->date('end_date')->nullable();
            $table->time('time_from')->nullable();
            $table->time('time_to')->nullable();
            $table->string('location')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('hr_short_visits', fn (Blueprint $table) => $table->dropColumn(['end_date', 'time_from', 'time_to', 'location']));
        Schema::table('hr_overtime', fn (Blueprint $table) => $table->dropColumn('end_date'));
    }
};
