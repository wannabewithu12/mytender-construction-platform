<?php
$detectedHeadDevice = (new \App\Services\DeviceDetectorService())->detect(request());
?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#06080F" id="meta-theme-color">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<link rel="preconnect" href="https://fonts.bunny.net">
<link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700,800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(asset('css/mytender.css')) ?>">
<script src="<?= e(asset('js/i18n-dict.js')) ?>" defer></script>
<script src="<?= e(asset('js/i18n-engine.js')) ?>" defer></script>
<script>
    (function () {
        var root = document.documentElement;
        root.setAttribute('data-server-device', <?= json_encode($detectedHeadDevice['device_type'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);
        root.setAttribute('data-server-os', <?= json_encode(strtolower($detectedHeadDevice['os_name']), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);

        var saved = localStorage.getItem('mytender_theme');
        var isDark = saved !== 'light';
        if (isDark) root.classList.add('dark');
        var metaTheme = document.getElementById('meta-theme-color');
        if (metaTheme) metaTheme.setAttribute('content', isDark ? '#06080F' : '#F8FAFC');

        function syncViewportMode() {
            var w = window.innerWidth || root.clientWidth || 1024;
            var h = window.innerHeight || root.clientHeight || 768;
            var isPortrait = h >= w;
            var mode = 'desktop-landscape';
            if (900 >= w) mode = isPortrait ? 'mobile-portrait' : 'mobile-landscape';
            else if (1024 > w || isPortrait) mode = 'tablet-adaptive';
            root.setAttribute('data-viewport-mode', mode);
            root.setAttribute('data-orientation', isPortrait ? 'portrait' : 'landscape');
        }
        syncViewportMode();
        window.addEventListener('resize', syncViewportMode, { passive: true });
        window.addEventListener('orientationchange', syncViewportMode, { passive: true });
    })();

    function toggleTheme() {
        var isDark = document.documentElement.classList.toggle('dark');
        localStorage.setItem('mytender_theme', isDark ? 'dark' : 'light');
        var metaTheme = document.getElementById('meta-theme-color');
        if (metaTheme) metaTheme.setAttribute('content', isDark ? '#06080F' : '#F8FAFC');
    }

    function togglePassword(inputId, btn) {
        var inp = document.getElementById(inputId);
        if (!inp) return;
        var show = inp.type === 'password';
        inp.type = show ? 'text' : 'password';
        if (btn) btn.setAttribute('aria-pressed', show ? 'true' : 'false');
    }

    // Pemformat titik otomatis (.) untuk seluruh input nominal Rupiah (data-rupiah)
    document.addEventListener('DOMContentLoaded', function () {
        function formatDots(raw, allowNegative, stripDbDecimals) {
            var str = String(raw == null ? '' : raw).trim();
            if (str === '') return { formatted: '', raw: '' };
            var isNeg = allowNegative && str.charAt(0) === '-';
            if (isNeg) str = str.slice(1);
            // Hindari nilai decimal DB seperti "125000000.00" dikali 100 saat inisialisasi
            if (stripDbDecimals && /^\d+\.\d{1,2}$/.test(str)) {
                str = str.split('.')[0];
            }
            var digits = str.replace(/[^0-9]/g, '');
            if (digits === '') return { formatted: isNeg ? '-' : '', raw: isNeg ? '-' : '' };
            digits = digits.replace(/^0+(?=\d)/, '');
            var formatted = (isNeg ? '-' : '') + digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
            return { formatted: formatted, raw: (isNeg ? '-' : '') + digits };
        }

        document.querySelectorAll('input[data-rupiah]').forEach(function (input) {
            if (input.dataset.rupiahInit === '1') return;
            input.dataset.rupiahInit = '1';
            var allowNeg = input.getAttribute('data-allow-negative') === '1';
            var origName = input.getAttribute('name');
            var hidden = null;

            input.setAttribute('type', 'text');
            input.setAttribute('inputmode', allowNeg ? 'text' : 'numeric');
            input.setAttribute('autocomplete', 'off');

            if (origName) {
                hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = origName;
                input.removeAttribute('name');
                input.insertAdjacentElement('afterend', hidden);
            }

            function sync(preserveCaret, stripDbDecimals) {
                var selStart = input.selectionStart;
                var beforeLen = input.value.length;
                var digitsBeforeCaret = preserveCaret && selStart !== null
                    ? input.value.slice(0, selStart).replace(/[^0-9-]/g, '').length
                    : null;
                var res = formatDots(input.value, allowNeg, !!stripDbDecimals);
                input.value = res.formatted;
                input.dataset.rawValue = res.raw;
                if (hidden) hidden.value = res.raw;

                if (preserveCaret && digitsBeforeCaret !== null && input.value.length !== beforeLen) {
                    var pos = 0, seen = 0;
                    while (pos < input.value.length && seen < digitsBeforeCaret) {
                        if (/[0-9-]/.test(input.value.charAt(pos))) seen++;
                        pos++;
                    }
                    try { input.setSelectionRange(pos, pos); } catch (e) {}
                }
            }

            sync(false, true);
            input.addEventListener('input', function () { sync(true, false); });
            input.addEventListener('blur', function () { sync(false, false); });
            if (input.form) {
                input.form.addEventListener('submit', function () { sync(false, false); });
            }
        });
    });
</script>
<style>
    html:not(.dark) .theme-dark-only, html.dark .theme-light-only { display: none; }
</style>
