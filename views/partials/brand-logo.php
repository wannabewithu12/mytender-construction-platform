<?php
$size = $size ?? 'md';
$idPrefix = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($idPrefix ?? 'mt'));
[$w, $h] = match ($size) {
    'sm' => [32, 30],
    'lg' => [42, 38],
    default => [36, 33],
};
?>
<svg width="<?= $w ?>" height="<?= $h ?>" viewBox="0 0 44 40" fill="none" aria-hidden="true">
    <defs>
        <linearGradient id="<?= e($idPrefix) ?>Left" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" stop-color="#60A5FA"/>
            <stop offset="100%" stop-color="#1D4ED8"/>
        </linearGradient>
        <linearGradient id="<?= e($idPrefix) ?>Center" x1="0" y1="0" x2="1" y2="1">
            <stop offset="0%" stop-color="#FFFFFF"/>
            <stop offset="100%" stop-color="#BFDBFE"/>
        </linearGradient>
        <linearGradient id="<?= e($idPrefix) ?>Right" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" stop-color="#F8FAFC"/>
            <stop offset="100%" stop-color="#94A3B8"/>
        </linearGradient>
    </defs>
    <polygon points="5,15 13,11 13,34 5,34" fill="url(#<?= e($idPrefix) ?>Left)"/>
    <polygon points="13,11 16,13 16,34 13,34" fill="#1E3A8A"/>
    <polygon points="15,6 24,3 24,34 15,34" fill="url(#<?= e($idPrefix) ?>Center)"/>
    <polygon points="24,3 28,6 28,34 24,34" fill="#3B82F6"/>
    <polygon points="28,13 35,15 35,34 28,34" fill="url(#<?= e($idPrefix) ?>Right)"/>
    <polygon points="35,15 38,17 38,34 35,34" fill="#475569"/>
    <rect x="2" y="34" width="40" height="2.5" rx="1.25" fill="#F97316" fill-opacity="0.9"/>
</svg>
