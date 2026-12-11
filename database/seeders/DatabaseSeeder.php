<?php
namespace Database\Seeders;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use App\Models\User;
class DatabaseSeeder extends Seeder {
 public function run():void {
  $ownerEmail=env('CRM_OWNER_EMAIL','owner@example.test');
  $existingOwner=User::where('email',$ownerEmail)->first();
  if(!$existingOwner){
   $password=(string)env('CRM_OWNER_PASSWORD','');
   if(app()->environment('production') && strlen($password)<12)
    throw new \RuntimeException('Set a strong CRM_OWNER_PASSWORD (12+ characters) in .env before production seeding.');
   if($password===''){
    $password=bin2hex(random_bytes(18));
    echo \PHP_EOL.'ONE-TIME CRM OWNER PASSWORD: '.$password.\PHP_EOL.'Save it now; it will not be shown again.'.\PHP_EOL.\PHP_EOL;
   }
   User::create(['email'=>$ownerEmail,'name'=>'Kings Palace Owner','password'=>Hash::make($password),'role'=>'owner','active'=>true,'modules'=>[]]);
  }
  foreach([['1000','Cash & Bank','asset'],['1200','Accounts Receivable','asset'],['2000','Accounts Payable','liability'],['3000','Equity','equity'],['4000','Rental Income','income'],['4100','Sales Income','income'],['5000','Operating Expenses','expense']] as [$code,$name,$type]){
   if(!DB::table('accounts')->where('code',$code)->exists())DB::table('accounts')->insert(['code'=>$code,'name'=>$name,'type'=>$type,'status'=>'active','opening_balance'=>0,'created_at'=>now(),'updated_at'=>now()]);
  }
 }
}
