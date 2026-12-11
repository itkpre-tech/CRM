<?php
namespace App\Http\Controllers;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\Routing\Controller;

class AuthController extends Controller {
 public function loginForm(){return view('auth.login');}
 public function login(Request $request){
  $data=$request->validate(['login'=>['required','string','max:190'],'password'=>['required','string']]);
  $login=mb_strtolower(trim($data['login']));
  $key='kp-crm-login:'.hash('sha256',$login.'|'.$request->ip());
  if(RateLimiter::tooManyAttempts($key,5))throw ValidationException::withMessages(['login'=>'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.']);
  $user=User::whereRaw('LOWER(username) = ?',[$login])->orWhereRaw('LOWER(email) = ?',[$login])->first();
  if(!$user || !Auth::attempt(['id'=>$user->id,'password'=>$data['password'],'active'=>1],$request->boolean('remember'))){
   RateLimiter::hit($key,60);throw ValidationException::withMessages(['login'=>'Invalid credentials or inactive account.']);
  }
  RateLimiter::clear($key);$request->session()->regenerate();return redirect()->route('crm.dashboard');
 }
 public function logout(Request $request){Auth::logout();$request->session()->invalidate();$request->session()->regenerateToken();return redirect()->route('login');}
 public function profile(){return view('crm.profile');}
 public function changePassword(Request $request){
  $data=$request->validate(['current_password'=>'required|current_password','password'=>['required','string','confirmed']]);
  $request->user()->update(['password'=>$data['password']]);return back()->with('success','Password updated.');
 }
 public function locale(Request $request,string $locale){abort_unless(in_array($locale,['en','ar'],true),404);session(['crm_locale'=>$locale]);return back();}
}
