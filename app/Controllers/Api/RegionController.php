<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use Core\Request;

final class RegionController
{
    public function provinces(Request $request): never
    {
        $rows = db()->fetchAll('SELECT id, name FROM provinces ORDER BY name ASC');
        json_response(['success' => true, 'data' => $rows], 200, 'public, max-age=86400');
    }

    public function regencies(Request $request, string $provinceId): never
    {
        $rows = db()->fetchAll('SELECT id, province_id, name FROM regencies WHERE province_id = ? ORDER BY name ASC', [trim($provinceId)]);
        json_response(['success' => true, 'data' => $rows], 200, 'public, max-age=86400');
    }

    public function districts(Request $request, string $regencyId): never
    {
        $rows = db()->fetchAll('SELECT id, regency_id, name FROM districts WHERE regency_id = ? ORDER BY name ASC', [trim($regencyId)]);
        json_response(['success' => true, 'data' => $rows], 200, 'public, max-age=86400');
    }
}
