<?php

declare(strict_types=1);

namespace App\Controllers;

use Core\Auth;
use Core\Request;
use Core\Session;

final class DashboardController
{
    public function index(Request $request): never
    {
        Session::reflash();
        $user = Auth::user();
        $target = match ((string) ($user['role'] ?? '')) {
            'admin'      => route('admin.dashboard'),
            'contractor' => route('kontraktor.dashboard'),
            default      => route('klien.dashboard'),
        };
        redirect($target);
    }
}
