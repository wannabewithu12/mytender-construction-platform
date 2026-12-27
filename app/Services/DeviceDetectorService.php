<?php

declare(strict_types=1);

namespace App\Services;

use Core\Request;

final class DeviceDetectorService
{
    /**
     * @return array<string, string>
     */
    public function detect(Request $request): array
    {
        $ua = $request->userAgent();
        $lower = strtolower($ua);

        $deviceType = 'desktop';
        if (preg_match('/ipad|tablet|playbook|silk/i', $ua) || (str_contains($lower, 'android') && !str_contains($lower, 'mobile'))) {
            $deviceType = 'tablet';
        } elseif (preg_match('/mobile|iphone|ipod|android|blackberry|opera mini|iemobile/i', $ua)) {
            $deviceType = 'mobile';
        }

        $osName = 'Unknown OS';
        $osVersion = '';
        if (preg_match('/Windows NT ([0-9.]+)/i', $ua, $m)) {
            $osName = 'Windows';
            $osVersion = $m[1] === '10.0' ? '10/11' : $m[1];
        } elseif (preg_match('/Android ([0-9.]+)/i', $ua, $m)) {
            $osName = 'Android';
            $osVersion = $m[1];
        } elseif (preg_match('/(?:iPhone|iPad).*OS ([0-9_]+)/i', $ua, $m)) {
            $osName = 'iOS';
            $osVersion = str_replace('_', '.', $m[1]);
        } elseif (preg_match('/Mac OS X ([0-9_]+)/i', $ua, $m)) {
            $osName = 'macOS';
            $osVersion = str_replace('_', '.', $m[1]);
        } elseif (str_contains($lower, 'linux')) {
            $osName = 'Linux';
        }

        $browserName = 'Browser';
        $browserVersion = '';
        if (preg_match('/Edg\/([0-9.]+)/i', $ua, $m)) {
            $browserName = 'Edge';
            $browserVersion = $m[1];
        } elseif (preg_match('/OPR\/([0-9.]+)/i', $ua, $m)) {
            $browserName = 'Opera';
            $browserVersion = $m[1];
        } elseif (preg_match('/Chrome\/([0-9.]+)/i', $ua, $m)) {
            $browserName = 'Chrome';
            $browserVersion = $m[1];
        } elseif (preg_match('/Firefox\/([0-9.]+)/i', $ua, $m)) {
            $browserName = 'Firefox';
            $browserVersion = $m[1];
        } elseif (preg_match('/Version\/([0-9.]+).*Safari/i', $ua, $m)) {
            $browserName = 'Safari';
            $browserVersion = $m[1];
        }

        $deviceName = trim("{$browserName} di {$osName}" . ($osVersion !== '' ? " {$osVersion}" : ''));
        $fingerprint = hash('sha256', $ua . '|' . $deviceType . '|' . $osName);

        return [
            'device_fingerprint' => $fingerprint,
            'device_type'        => $deviceType,
            'device_name'        => substr($deviceName, 0, 120),
            'os_name'            => substr($osName, 0, 60),
            'os_version'         => substr($osVersion, 0, 40),
            'browser_name'       => substr($browserName, 0, 60),
            'browser_version'    => substr($browserVersion, 0, 40),
            'ip_address'         => $request->ip(),
        ];
    }
}
