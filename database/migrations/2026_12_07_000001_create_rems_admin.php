<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('rems_admin_aliases',function(Blueprint $t){$t->id();$t->string('target',100)->unique();$t->string('alias',190);$t->boolean('active')->default(true);$t->text('description');$t->timestamps();});
  Schema::create('rems_admin_definitions',function(Blueprint $t){$t->id();$t->string('category',80);$t->string('name',190);$t->boolean('active')->default(true);$t->unique(['category','name']);$t->timestamps();});
  Schema::create('rems_admin_developers',function(Blueprint $t){$t->id();$t->string('name',190)->unique();$t->text('description')->nullable();$t->string('website',500)->nullable();$t->string('country',120);$t->boolean('active')->default(true);$t->timestamps();});
  Schema::create('rems_admin_projects',function(Blueprint $t){$t->id();$t->foreignId('developer_id')->constrained('rems_admin_developers')->restrictOnDelete();$t->string('name',190);$t->string('availability',100);$t->date('availability_date')->nullable();foreach(['country','state','city','location'] as $c)$t->string($c,190);$t->boolean('verified')->default(false);$t->boolean('financed')->default(false);$t->boolean('active')->default(true);$t->text('description')->nullable();$t->unique(['developer_id','name']);$t->timestamps();});
  Schema::create('rems_admin_files',function(Blueprint $t){$t->id();$t->string('category',30);$t->string('title');$t->foreignId('project_id')->nullable()->constrained('rems_admin_projects')->cascadeOnDelete();$t->string('path');$t->string('original_name');$t->timestamps();});
  Schema::create('rems_system_errors',function(Blueprint $t){$t->id();$t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();$t->string('exception',255);$t->string('message',500);$t->string('page',255)->nullable();$t->string('ip',45)->nullable();$t->boolean('database_error')->default(false);$t->timestamp('resolved_at')->nullable();$t->timestamp('created_at')->index();});
  Schema::create('rems_rss_settings',function(Blueprint $t){$t->unsignedInteger('id')->primary();foreach(['author','title','link','webmaster_email','editor_email','title_template','link_template'] as $c)$t->string($c,500)->nullable();$t->text('description')->nullable();$t->text('description_template')->nullable();$t->boolean('active')->default(false);$t->timestamps();});
  Schema::create('rems_rss_properties',function(Blueprint $t){$t->foreignId('property_id')->primary()->constrained('properties')->cascadeOnDelete();$t->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();$t->timestamp('published_at');});
 }
 public function down(): void {foreach(['rems_rss_properties','rems_rss_settings','rems_system_errors','rems_admin_files','rems_admin_projects','rems_admin_developers','rems_admin_definitions','rems_admin_aliases'] as $table)Schema::dropIfExists($table);}
};
