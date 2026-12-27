<?php

declare(strict_types=1);

namespace App\Controllers;

use Core\Request;
use Core\Translator;

final class LocaleController
{
    public function update(Request $request): never
    {
        $locale = strtolower($request->string('locale', 'id'));
        Translator::setLocale($locale);
        if ($request->expectsJson()) {
            json_response(['ok' => true, 'locale' => Translator::locale()]);
        }
        back();
    }
}
