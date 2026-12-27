<?php
$variant = $variant ?? 'default';
$curLocale = \Core\Translator::locale();
$langs = [
    'id' => 'ID · Indonesia',
    'en' => 'EN · English',
    'zh' => 'ZH · 中文',
    'ja' => 'JA · 日本語',
];
?>
<form method="POST" action="<?= e(route('locale.update')) ?>" class="lang-switcher lang-switcher--<?= e($variant) ?>" onsubmit="if(window.MyTenderI18n){event.preventDefault();window.MyTenderI18n.switchLocale(this.locale.value);}">
    <?= csrf_field() ?>
    <?= icon_svg('globe', 15, 15, 'lang-icon') ?>
    <select name="locale" data-no-translate aria-label="<?= e(__('ui.nav.language')) ?>" title="<?= e(__('ui.nav.language')) ?>" onchange="if(window.MyTenderI18n){window.MyTenderI18n.switchLocale(this.value);}else{this.form.submit();}">
        <?php foreach ($langs as $code => $label): ?>
            <option value="<?= e($code) ?>" <?= $curLocale === $code ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
    </select>
</form>
