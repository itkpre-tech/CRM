<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        if (!Schema::hasColumn('employees', 'attendance_shift')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->string('attendance_shift', 20)->default('morning');
            });
        }
    }
    public function down(): void {
        if (Schema::hasColumn('employees', 'attendance_shift')) {
            Schema::table('employees', fn(Blueprint $table) => $table->dropColumn('attendance_shift'));
        }
    }
};
