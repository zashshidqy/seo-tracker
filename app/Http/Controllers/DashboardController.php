<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        return view('dashboard.index', [
            'user' => $request->user(),
            'companyName' => config('seo.company_name'),
            'allowedHosts' => config('seo.allowed_hosts', []),
            'gscConfigured' => filled(config('services.google.client_id')) && filled(config('services.google.client_secret')),
            'timezone' => config('app.timezone'),
        ]);
    }
}
