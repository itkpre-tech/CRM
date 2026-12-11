<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('employee_profile_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->string('record_type', 24);
            $table->json('data');
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index(['employee_id', 'record_type', 'active']);
        });
        Schema::table('employees', function (Blueprint $table) {
            $table->decimal('work_hours', 5, 2)->nullable()->default(8);
        });

        $columns = [
            'passport' => ['passport_number','passport_expiry'],
            'emirates-id' => ['emirates_id','emirates_id_expiry'],
            'visa' => ['visa_number','visa_expiry'],
            'labour-card' => ['labor_card_number','labor_card_expiry'],
        ];
        DB::transaction(function () use ($columns) {
            $importedAt = now();
            DB::table('employees')->select('id', ...array_merge(...array_values($columns)))
                ->chunkById(250, function ($employees) use ($columns, $importedAt) {
                    $records = [];
                    foreach ($employees as $employee) {
                        foreach ($columns as $type => [$number, $expiry]) {
                            if (blank($employee->$number) && blank($employee->$expiry)) continue;
                            $records[] = [
                                'employee_id'=>$employee->id,
                                'record_type'=>$type,
                                'data'=>json_encode(['number'=>$employee->$number,'expiry_date'=>$employee->$expiry], JSON_THROW_ON_ERROR),
                                'active'=>true,
                                'created_at'=>$importedAt,
                                'updated_at'=>$importedAt,
                            ];
                        }
                    }
                    if ($records) DB::table('employee_profile_records')->insert($records);
                });
            DB::table('employees')->where('department','Management')->update(['department'=>'Executive Management']);
            DB::table('employees')->whereIn('company_branch',['Head Office (KPRE & MEDCO)','Head Office KPRE','Head Office, KPRE & MEDCO, Dubai'])
                ->update(['company_branch'=>'Head Office Dubai']);
            DB::table('employees')->where('job_title','Web Programmer')->update(['job_title'=>'Software Engineer']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_profile_records');
        Schema::table('employees', fn(Blueprint $table) => $table->dropColumn('work_hours'));
    }
};
