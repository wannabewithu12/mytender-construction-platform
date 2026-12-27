<?php

declare(strict_types=1);

namespace App\Controllers\PublicSite;

use App\Services\CalculatorService;
use Core\Auth;
use Core\RateLimiter;
use Core\Request;

final class CalculatorController
{
    public function index(Request $request): string
    {
        $db = db();
        $specializations = $db->fetchAll('SELECT * FROM specializations WHERE is_active = 1 ORDER BY name ASC');
        $provinces = $db->fetchAll('SELECT * FROM provinces ORDER BY name ASC');

        $validSpecIds = array_map(static fn (array $s): int => (int) $s['id'], $specializations);
        $validProvIds = array_map(static fn (array $p): string => (string) $p['id'], $provinces);

        $rawSpec = (int) ($request->query('specialization_id') ?: ($validSpecIds[0] ?? 1));
        $specId = in_array($rawSpec, $validSpecIds, true) ? $rawSpec : ($validSpecIds[0] ?? 1);

        $rawProv = $request->queryString('province_id', '');
        $provId = ($rawProv !== '' && in_array($rawProv, $validProvIds, true)) ? $rawProv : '';

        $rawArea = $request->query('area_m2', 100);
        $areaM2 = is_numeric($rawArea) ? max(10.0, min(50000.0, (float) $rawArea)) : 100.0;
        $floors = max(1, min(30, (int) ($request->query('floors') ?: 1)));

        $material = $request->queryString('material_class', 'medium');
        if (!in_array($material, ['standard', 'medium', 'luxury'], true)) {
            $material = 'medium';
        }

        // Hanya simpan riwayat kalkulator ke DB untuk pengguna login + dibatasi rate limit (mencegah GET write flood)
        $shouldSave = false;
        if ($request->queryString('hitung', '') === '1' && Auth::check()) {
            $calcBucket = RateLimiter::bucketKey('calc_save', (string) Auth::id());
            $shouldSave = RateLimiter::allow($calcBucket, 20, 3600);
        }

        $result = (new CalculatorService())->calculate(
            $specId,
            $provId !== '' ? $provId : null,
            $areaM2,
            $floors,
            $material,
            Auth::id(),
            $shouldSave
        );

        return view('public.calculator', compact(
            'specializations', 'provinces', 'specId', 'provId', 'areaM2', 'floors', 'material', 'result'
        ));
    }
}
