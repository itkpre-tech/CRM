<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('crm_inquiries', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 32)->nullable()->unique();
            $table->foreignId('contact_id')->constrained('contacts')->restrictOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->foreignId('interested_unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->string('department', 20); // leasing | selling
            $table->foreignId('assigned_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('source', 24)->default('phone');
            $table->string('priority', 12)->default('normal');
            $table->string('status', 24)->default('new');
            $table->decimal('budget', 16, 2)->nullable();
            $table->text('requirements')->nullable();
            $table->dateTime('next_follow_up')->nullable();
            $table->dateTime('assigned_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['department', 'status']);
            $table->index(['assigned_employee_id', 'status']);
            $table->index('next_follow_up');
        });
        Schema::create('crm_inquiry_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_id')->constrained('crm_inquiries')->cascadeOnDelete();
            $table->string('event', 24); // created | assigned | reassigned | followed_up | status_changed
            $table->text('note')->nullable();
            $table->json('changes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');
            $table->index(['inquiry_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_inquiry_activities');
        Schema::dropIfExists('crm_inquiries');
    }
};
