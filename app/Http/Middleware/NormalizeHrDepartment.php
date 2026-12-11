<?php

namespace App\Http\Middleware;

use App\Support\HrCatalog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class NormalizeHrDepartment
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('crm.hr.*', 'crm.resource.employees.*') || $request->route('resource') === 'employees') {
            foreach ([$request->query, $request->isJson() ? $request->json() : $request->request] as $input) {
                $department = $input->all()['department'] ?? null;
                if (is_string($department)) {
                    $input->set('department', HrCatalog::canonicalDepartment($department));
                }
            }
        }

        return $next($request);
    }
}
