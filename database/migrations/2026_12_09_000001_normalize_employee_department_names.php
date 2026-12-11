<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            DB::table('employees')->whereRaw('LOWER(TRIM(department)) = ?', ['medco'])
                ->update(['department' => 'Medco']);

            DB::table('employees')->whereIn(DB::raw('LOWER(TRIM(department))'), [
                'marketing & business',
                'marketing & business development',
            ])->update(['department' => 'Marketing']);
        });
    }

    public function down(): void
    {
        // Existing Marketing employees cannot be distinguished from renamed records.
    }
};
