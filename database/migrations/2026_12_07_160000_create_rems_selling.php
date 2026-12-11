<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('contacts', function(Blueprint $t){
            $t->foreignId('selling_consultant_id')->nullable()->constrained('users')->nullOnDelete();
            $t->boolean('selling_active')->default(true);
        });
        Schema::table('properties', function(Blueprint $t){
            $t->foreignId('selling_consultant_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('selling_parent_id')->nullable()->constrained('properties')->restrictOnDelete();
            $t->string('selling_buyer_category',190)->nullable();
            $t->string('selling_availability_for',15)->default('sale');
            $t->string('selling_listing_status',20)->default('unavailable');
            $t->date('selling_available_on')->nullable();$t->date('selling_valid_until')->nullable();
            $t->boolean('selling_shared')->default(false);$t->boolean('selling_share_ads')->default(false);
            $t->text('selling_description')->nullable();
            $t->index(['selling_consultant_id','selling_listing_status'],'selling_property_scope');
        });
        foreach(['contact'=>'contacts','property'=>'properties'] as $kind=>$base){
            Schema::create('selling_'.$kind.'_details',function(Blueprint $t)use($kind,$base){
                $t->id();$t->foreignId($kind.'_id')->constrained($base)->cascadeOnDelete();$t->string('kind',30);$t->string('label',190);$t->text('value');$t->timestamps();$t->softDeletes();
            });
        }
        Schema::create('selling_property_prices',function(Blueprint $t){
            $t->id();$t->foreignId('property_id')->constrained('properties')->cascadeOnDelete();$t->string('category',100)->nullable();$t->string('price_type',100)->nullable();
            foreach(['price','premium','commission','transfer_fee','other_charges','security_deposit','total'] as $field)$t->decimal($field,16,2)->default(0);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();$t->timestamps();
        });
        Schema::create('selling_property_images',function(Blueprint $t){
            $t->id();$t->foreignId('property_id')->constrained('properties')->cascadeOnDelete();$t->string('path');$t->string('original_name');$t->string('mime_type',100);$t->timestamps();
        });
    }
    public function down(): void {
        foreach(['selling_property_images','selling_property_prices','selling_property_details','selling_contact_details'] as $table)Schema::dropIfExists($table);
        Schema::table('properties',function(Blueprint $t){$t->dropIndex('selling_property_scope');$t->dropConstrainedForeignId('selling_parent_id');$t->dropConstrainedForeignId('selling_consultant_id');$t->dropColumn(['selling_buyer_category','selling_availability_for','selling_listing_status','selling_available_on','selling_valid_until','selling_shared','selling_share_ads','selling_description']);});
        Schema::table('contacts',function(Blueprint $t){$t->dropConstrainedForeignId('selling_consultant_id');$t->dropColumn('selling_active');});
    }
};
