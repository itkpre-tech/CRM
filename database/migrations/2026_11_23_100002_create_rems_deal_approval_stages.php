<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {public function up():void{Schema::create('account_deal_stage_reviews',function(Blueprint $t){$t->id();$t->unsignedBigInteger('leasing_deal_id');$t->string('stage',20);$t->string('decision',20);$t->text('remarks')->nullable();$t->unsignedBigInteger('reviewed_by');$t->timestamps();$t->unique(['leasing_deal_id','stage']);$t->index(['stage','decision']);});}public function down():void{Schema::dropIfExists('account_deal_stage_reviews');}};
