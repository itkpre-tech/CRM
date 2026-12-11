<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('medco_projects')) {
            Schema::table('medco_projects', function (Blueprint $table) {
                if (!Schema::hasColumn('medco_projects', 'quotation_no')) $table->string('quotation_no', 100)->nullable();
                if (!Schema::hasColumn('medco_projects', 'project_site')) $table->string('project_site', 255)->nullable();
                if (!Schema::hasColumn('medco_projects', 'clients_name')) $table->string('clients_name', 255)->nullable();
                if (!Schema::hasColumn('medco_projects', 'est_starting_date')) $table->date('est_starting_date')->nullable();
                if (!Schema::hasColumn('medco_projects', 'project_details')) $table->text('project_details')->nullable();
            });
        }

        // Preserve the original REMS table names and key field names for Medco overhead.
        if (!Schema::hasTable('MedcoLaborDailyAttendance')) {
            Schema::create('MedcoLaborDailyAttendance', function (Blueprint $table) {
                $table->bigIncrements('AttendanceID');
                $table->unsignedBigInteger('ProjectID')->index();
                $table->unsignedBigInteger('EnteredBy')->nullable()->index();
                $table->date('AttendanceDate');
                $table->string('StaffID', 80);
                $table->string('Designation', 180)->nullable();
                $table->decimal('HrsWork', 8, 2);
                $table->decimal('LaborCost', 16, 2);
                $table->timestamp('DateEntered')->nullable();
                $table->unique(['ProjectID', 'AttendanceDate', 'StaffID'], 'medco_labor_project_date_staff_unique');
            });
        }

        if (!Schema::hasTable('ProjectMaintenanceParts')) {
            Schema::create('ProjectMaintenanceParts', function (Blueprint $table) {
                $table->bigIncrements('PartsID');
                $table->unsignedBigInteger('ProjectID')->index();
                $table->unsignedBigInteger('GenUserID')->nullable()->index();
                $table->date('DateInserted');
                $table->string('Item', 180);
                $table->text('description')->nullable();
                $table->decimal('quantity', 12, 3);
                $table->decimal('unitprice', 16, 2);
                $table->decimal('totalprice', 16, 2);
            });
        }

        if (!Schema::hasTable('HR_AttendanceSummary')) {
            Schema::create('HR_AttendanceSummary', function (Blueprint $table) {
                $table->bigIncrements('SrNo');
                $table->unsignedBigInteger('PersonnelID')->index();
                $table->date('AttendanceDate');
                $table->unsignedInteger('AttendanceAdjustmentTypeID')->nullable();
                $table->unique(['PersonnelID', 'AttendanceDate'], 'hr_attendance_summary_person_date_unique');
            });
        }

        if (!Schema::hasTable('HR_AttendanceAdjustment')) {
            Schema::create('HR_AttendanceAdjustment', function (Blueprint $table) {
                $table->bigIncrements('SrNo');
                $table->unsignedBigInteger('ApprovedBy')->nullable();
                $table->unsignedBigInteger('UserWhoModified')->nullable();
                $table->unsignedBigInteger('AttendanceID')->default(0);
                $table->string('StaffID', 80);
                $table->string('IPUSERWHOMODIFIED', 45)->nullable();
                $table->dateTime('DateEncoded')->nullable();
                $table->unsignedInteger('AttendanceAdjustmentTypeID')->default(6);
                $table->unsignedInteger('AttendanceAdjustedForID')->default(1);
            });
        }

        if (Schema::hasTable('attendance') && !Schema::hasColumn('attendance', 'attendance_adjustment_type_id')) {
            Schema::table('attendance', function (Blueprint $table) {
                $table->unsignedInteger('attendance_adjustment_type_id')->nullable()->index();
            });
        }

        if (Schema::hasTable('crm_access_roles')) {
            $role = DB::table('crm_access_roles')->where('name', 'Accountant')->first();
            if ($role) {
                $permissions = json_decode($role->permissions ?? '[]', true);
                if (!is_array($permissions)) $permissions = [];
                $permissions = array_values(array_unique(array_merge($permissions, [
                    'accounting.medco_overhead_view',
                    'accounting.medco_overhead_manage',
                    'accounting.medco_overhead_export',
                ])));
                DB::table('crm_access_roles')->where('id', $role->id)->update([
                    'permissions' => json_encode($permissions),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        // Medco labour, parts and attendance-adjustment records are accounting/HR evidence.
        // Keep source-named tables and added project fields on rollback to prevent accidental data loss.
    }
};
