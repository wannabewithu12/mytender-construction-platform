<?php

declare(strict_types=1);

use App\Controllers\Api\HealthController;
use App\Controllers\Api\MidtransWebhookController;
use App\Controllers\Api\RegionController;
use Core\Router;

$router = Router::getInstance();

$router->group(['prefix' => 'api/v1'], static function (Router $r): void {
    $r->get('/health', [HealthController::class, 'index'], 'api.health');
    $r->get('/health/ready', [HealthController::class, 'ready'], 'api.health.ready');

    $r->get('/regions/provinces', [RegionController::class, 'provinces'], 'api.regions.provinces');
    $r->get('/regions/provinces/{provinceId}/regencies', [RegionController::class, 'regencies'], 'api.regions.regencies');
    $r->get('/regions/regencies/{regencyId}/districts', [RegionController::class, 'districts'], 'api.regions.districts');

    $r->post('/webhooks/midtrans', [MidtransWebhookController::class, 'handle'], 'api.webhooks.midtrans');
});
