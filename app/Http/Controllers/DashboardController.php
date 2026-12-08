<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function admin(Request $request)
    {
        return view('admin.dashboard', ['user' => $request->user()]);
    }

    public function customer(Request $request)
    {
        // Future customer-owned resources must be queried through this authenticated user.
        return view('customer.dashboard', ['user' => $request->user()]);
    }
}
