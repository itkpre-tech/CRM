<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;

class CrmAccess {
    public function handle(Request $request,Closure $next) {
        $user=$request->user();
        if (!$user || !$user->active) abort(403);
        $resource=$request->route('resource');
        if ($resource!==null) {
            $spec=config('crm.resources.'.$resource);
            if (!$spec || !empty($spec['special'])) abort(404);
            $route=$request->route()?->getName();
            $action=match($route) {
                'crm.resource.index','crm.resource.show','crm.resource.employees.inactive'=>'view',
                'crm.resource.create','crm.resource.store'=>'create',
                'crm.resource.edit','crm.resource.update','crm.resource.employees.status','crm.resource.leave_requests.cancel'=>'edit',
                'crm.resource.delete'=>'delete',
                'crm.resource.export','crm.resource.employees.inactive.export'=>'export',
                default=>null,
            };
            if (!$action || !$user->canResource($resource,$action)) abort(403);
        }
        return $next($request);
    }
}
