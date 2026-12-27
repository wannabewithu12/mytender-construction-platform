<?php

declare(strict_types=1);

namespace App\Services;

final class CalculatorService
{
    /**
     * Menghitung estimasi biaya konstruksi (ALG-01) menggunakan tarif cost_rates.
     *
     * @return array<string, mixed>
     */
    public function calculate(
        int $specializationId,
        ?string $provinceId,
        float $areaM2,
        int $floors,
        string $materialClass,
        ?int $userId = null,
        bool $saveHistory = false
    ): array {
        $db = db();

        $areaM2 = max(10.0, min(50000.0, $areaM2));
        $floors = max(1, min(30, $floors));
        if (!in_array($materialClass, ['standard', 'medium', 'luxury'], true)) {
            $materialClass = 'medium';
        }

        // Cari tarif spesifik provinsi, fallback ke nasional (province_id IS NULL)
        $rate = null;
        if ($provinceId !== null && $provinceId !== '') {
            $rate = $db->fetch(
                'SELECT * FROM cost_rates WHERE specialization_id = ? AND material_class = ? AND province_id = ? AND is_active = 1 AND effective_from <= CURDATE() ORDER BY effective_from DESC, id DESC LIMIT 1',
                [$specializationId, $materialClass, $provinceId]
            );
        }
        if (!$rate) {
            $rate = $db->fetch(
                'SELECT * FROM cost_rates WHERE specialization_id = ? AND material_class = ? AND province_id IS NULL AND is_active = 1 AND effective_from <= CURDATE() ORDER BY effective_from DESC, id DESC LIMIT 1',
                [$specializationId, $materialClass]
            );
        }
        if (!$rate) {
            $rate = $db->fetch(
                'SELECT * FROM cost_rates WHERE material_class = ? AND is_active = 1 AND effective_from <= CURDATE() ORDER BY effective_from DESC, id ASC LIMIT 1',
                [$materialClass]
            );
        }

        $ratePerM2 = (float) ($rate['price_per_m2'] ?? match ($materialClass) {
            'standard' => 4_000_000,
            'luxury'   => 7_500_000,
            default    => 5_500_000,
        });
        $floorMult = (float) ($rate['floor_multiplier'] ?? 1.08);
        $contingencyPct = 10.0;

        $effectiveFloorFactor = $floors > 1 ? pow($floorMult, $floors - 1) : 1.0;
        $baseCost = round($areaM2 * $floors * $ratePerM2 * $effectiveFloorFactor, 2);
        $contingencyCost = round($baseCost * ($contingencyPct / 100), 2);
        $totalEstimated = round($baseCost + $contingencyCost, 2);

        $weights = [
            ['label' => 'Pekerjaan Persiapan & Tanah', 'percent' => 8],
            ['label' => 'Struktur & Pondasi',          'percent' => 32],
            ['label' => 'Arsitektur & Dinding',        'percent' => 28],
            ['label' => 'MEP (Listrik, Air, Sanitasi)','percent' => 14],
            ['label' => 'Finishing & Interior Dasar',  'percent' => 18],
        ];
        $breakdown = [];
        foreach ($weights as $w) {
            $breakdown[] = [
                'label'   => $w['label'],
                'percent' => $w['percent'],
                'amount'  => round($baseCost * ($w['percent'] / 100), 2),
            ];
        }

        $estimationId = null;
        if ($saveHistory && is_finite($totalEstimated) && $totalEstimated <= 9999999999999.0 && $effectiveFloorFactor <= 999.99) {
            try {
                $now = now_str();
                $estimationId = $db->insert('cost_estimations', [
                    'user_id'             => $userId,
                    'specialization_id'   => $specializationId,
                    'province_id'         => $provinceId ?: null,
                    'building_area_m2'    => $areaM2,
                    'floors'              => $floors,
                    'material_class'      => $materialClass,
                    'rate_per_m2'         => $ratePerM2,
                    'floor_factor'        => round($effectiveFloorFactor, 2),
                    'contingency_percent' => $contingencyPct,
                    'estimated_total'     => $totalEstimated,
                    'breakdown'           => json_encode($breakdown, JSON_UNESCAPED_UNICODE),
                    'created_at'          => $now,
                    'updated_at'          => $now,
                ]);
            } catch (\Throwable $e) {
                log_app('warning', 'Gagal menyimpan estimasi kalkulator: ' . $e->getMessage());
            }
        }

        return [
            'id'                  => $estimationId,
            'rate_per_m2'         => $ratePerM2,
            'floor_multiplier'    => $floorMult,
            'effective_factor'    => round($effectiveFloorFactor, 3),
            'base_cost'           => $baseCost,
            'contingency_percent' => $contingencyPct,
            'contingency_cost'    => $contingencyCost,
            'estimated_total'     => $totalEstimated,
            'min_range'           => round($totalEstimated * 0.90, 2),
            'max_range'           => round($totalEstimated * 1.12, 2),
            'breakdown'           => $breakdown,
        ];
    }
}
