<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;
use Throwable;
final class RemsErrorRecorder {
 public static function capture(Throwable $e): void {
  // Do not duplicate SQL, secrets, request bodies, stack arguments, or raw exception messages in the UI.
  try {
   $request=app()->bound('request')?request():null;
   DB::table('rems_system_errors')->insert(['user_id'=>$request?->user()?->id,'exception'=>substr(get_class($e),0,255),'message'=>$e instanceof QueryException?'Database operation failed. See restricted application logs.':'Application exception. See restricted application logs for details.','page'=>substr((string)$request?->route()?->uri(),0,255),'ip'=>$request?->ip(),'database_error'=>$e instanceof QueryException,'created_at'=>now()]);
  } catch(Throwable $ignored) { /* Laravel's normal logger remains the fallback, including database outages. */ }
 }
}
