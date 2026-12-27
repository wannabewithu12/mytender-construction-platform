<?php

declare(strict_types=1);

namespace App\Controllers\PublicSite;

use Core\Request;

final class LegalPagesController
{
    public function terms(Request $request): string
    {
        return view('public.terms');
    }

    public function privacy(Request $request): string
    {
        return view('public.privacy');
    }
}
