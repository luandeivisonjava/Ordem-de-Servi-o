<?php

namespace App\Http\Controllers;

use App\Http\Requests\DashboardRequest;
use App\Support\OperationalDashboard;

class DashboardController extends Controller
{
    public function admin(DashboardRequest $request, OperationalDashboard $dashboard)
    {
        return view('admin.dashboard', ['user' => $request->user(), ...$dashboard->data($request->user(), $request->validated())]);
    }

    public function customer(DashboardRequest $request, OperationalDashboard $dashboard)
    {
        return view('customer.dashboard', ['user' => $request->user(), ...$dashboard->data($request->user(), $request->validated())]);
    }
}
