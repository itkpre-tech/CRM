<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        foreach(['contacts','properties'] as $table) Schema::table($table,function(Blueprint $t){
            $t->foreignId('tools_assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::create('tools_documents',function(Blueprint $t){
            $t->id();$t->string('kind',32);$t->string('document_type',100)->nullable();$t->date('document_date');$t->string('title');$t->text('description')->nullable();$t->string('recipient',190)->nullable();$t->string('recipient_number',100)->nullable();$t->text('recipient_details')->nullable();$t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();$t->string('status',20)->default('draft');$t->timestamps();$t->index(['kind','created_by','status']);
        });
        Schema::create('tools_document_files',function(Blueprint $t){
            $t->id();$t->foreignId('document_id')->constrained('tools_documents')->restrictOnDelete();$t->string('path');$t->string('original_name');$t->string('mime_type',120);$t->unsignedBigInteger('file_size');$t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();$t->timestamps();
        });
        Schema::create('tools_daily_reports',function(Blueprint $t){
            $t->id();$t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();$t->foreignId('contact_id')->nullable()->constrained('contacts')->nullOnDelete();$t->date('report_date');$t->string('title');$t->text('body');$t->string('status',20)->default('active');$t->timestamps();$t->index(['created_by','report_date']);
        });
        Schema::create('tools_correspondence',function(Blueprint $t){
            $t->id();$t->string('kind',20);$t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();$t->date('document_date');$t->string('title');$t->text('body');$t->string('status',20)->default('pending');$t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();$t->timestamp('reviewed_at')->nullable();$t->text('review_note')->nullable();$t->timestamps();$t->index(['kind','status','created_by']);
        });
        Schema::create('tools_correspondence_recipients',function(Blueprint $t){
            $t->id();$t->foreignId('correspondence_id')->constrained('tools_correspondence')->cascadeOnDelete();$t->foreignId('user_id')->constrained('users')->cascadeOnDelete();$t->string('recipient_type',4);$t->timestamp('read_at')->nullable();$t->unique(['correspondence_id','user_id'],'tools_correspondence_unique_recipient');$t->index(['user_id','read_at']);
        });
        Schema::create('tools_reminders',function(Blueprint $t){
            $t->id();$t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();$t->dateTime('due_at');$t->text('body');$t->string('status',20)->default('active');$t->timestamps();$t->index(['created_by','due_at']);
        });
        Schema::create('tools_reminder_recipients',function(Blueprint $t){
            $t->id();$t->foreignId('reminder_id')->constrained('tools_reminders')->cascadeOnDelete();$t->foreignId('user_id')->constrained('users')->cascadeOnDelete();$t->timestamp('completed_at')->nullable();$t->unique(['reminder_id','user_id']);
        });
        Schema::create('tools_planner_events',function(Blueprint $t){
            $t->id();$t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();$t->dateTime('starts_at');$t->string('event_type',100);$t->string('title');$t->string('venue')->nullable();$t->text('body')->nullable();$t->string('priority',15);$t->boolean('private')->default(true);$t->string('status',20)->default('active');$t->timestamps();$t->index(['starts_at','status']);
        });
        Schema::create('tools_planner_attendees',function(Blueprint $t){
            $t->id();$t->foreignId('event_id')->constrained('tools_planner_events')->cascadeOnDelete();$t->foreignId('user_id')->constrained('users')->cascadeOnDelete();$t->unique(['event_id','user_id']);
        });
        Schema::create('tools_transfers',function(Blueprint $t){
            $t->id();$t->string('resource',20);$t->unsignedBigInteger('record_id');$t->foreignId('from_user_id')->nullable()->constrained('users')->nullOnDelete();$t->foreignId('to_user_id')->nullable()->constrained('users')->nullOnDelete();$t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();$t->text('reason');$t->timestamps();$t->index(['resource','record_id']);
        });
        Schema::create('tools_sms',function(Blueprint $t){
            $t->id();$t->uuid('request_token')->unique();$t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();$t->foreignId('contact_id')->nullable()->constrained('contacts')->nullOnDelete();$t->foreignId('employee_id')->nullable()->constrained('employees')->nullOnDelete();$t->string('recipient_type',20);$t->text('consent_note')->nullable();$t->string('recipient',20);$t->text('body');$t->string('status',20);$t->timestamps();$t->index(['created_by','created_at']);
        });
    }
    public function down(): void {
        foreach(['tools_sms','tools_transfers','tools_planner_attendees','tools_planner_events','tools_reminder_recipients','tools_reminders','tools_correspondence_recipients','tools_correspondence','tools_daily_reports','tools_document_files','tools_documents'] as $table)Schema::dropIfExists($table);
        foreach(['contacts','properties'] as $table)Schema::table($table,fn(Blueprint $t)=>$t->dropConstrainedForeignId('tools_assigned_user_id'));
    }
};
