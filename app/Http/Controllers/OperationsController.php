<?php
namespace App\Http\Controllers;

use App\Services\OperationsSnapshot;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class OperationsController extends Controller
{
    public function index(Request $request)
    {
        $snapshot = OperationsSnapshot::get($request);
        return view('crm.operations', $snapshot);
    }
}
