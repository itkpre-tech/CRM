<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('crm_inquiries', function (Blueprint $t) {
            foreach (['inquiry_type','property_class','country','city','location','company_phone','alternate_phone'] as $field) $t->string($field, 190)->nullable();
        });
        Schema::create('crm_call_reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('inquiry_id')->constrained('crm_inquiries')->cascadeOnDelete();
            $t->string('stage', 20);
            $t->text('note');
            $t->unsignedTinyInteger('rating')->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['inquiry_id','stage']);
        });
        Schema::create('crm_pbx_calls', function (Blueprint $t) {
            $t->id();
            $t->string('external_id', 190)->unique();
            $t->string('extension', 40);
            $t->string('employee_name', 190)->nullable();
            $t->string('department', 190)->nullable();
            $t->dateTime('called_at');
            $t->string('direction', 12);
            $t->string('phone', 100)->nullable();
            $t->unsignedInteger('duration_seconds');
            $t->decimal('charge', 14, 2)->default(0);
            $t->string('fingerprint', 64);
            $t->foreignId('imported_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['called_at','extension']);
        });
        Schema::create('crm_call_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('inquiry_id')->constrained('crm_inquiries')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('channel', 12);
            $t->string('recipient', 254);
            $t->string('subject', 190)->nullable();
            $t->text('body');
            $t->string('status', 24);
            $t->timestamps();
            $t->index(['channel','created_at']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('crm_call_messages');
        Schema::dropIfExists('crm_pbx_calls');
        Schema::dropIfExists('crm_call_reviews');
        Schema::table('crm_inquiries', fn(Blueprint $t) => $t->dropColumn(['inquiry_type','property_class','country','city','location','company_phone','alternate_phone']));
    }
};
