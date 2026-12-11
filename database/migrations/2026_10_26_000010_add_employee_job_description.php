<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        if (Schema::hasTable('employees') && !Schema::hasColumn('employees', 'job_description')) {
            Schema::table('employees', function(Blueprint $table) { $table->text('job_description')->nullable(); });
        }
    }
    public function down(): void {
        // Preserve HR descriptions to avoid accidental loss during rollback.
    }
};
