<?php
use Core\Session;

$success = Session::getFlash('success');
$error = Session::getFlash('error');
$warning = Session::getFlash('warning');
$info = Session::getFlash('info');
?>
<?php if ($success): ?>
    <div class="alert alert-success" role="status">
        <?= icon_svg('check', 18, 18) ?>
        <div><?= e($success) ?></div>
    </div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="alert alert-error" role="alert">
        <?= icon_svg('alert', 18, 18) ?>
        <div><?= e($error) ?></div>
    </div>
<?php endif; ?>
<?php if ($warning): ?>
    <div class="alert alert-warning" role="alert">
        <?= icon_svg('alert', 18, 18) ?>
        <div><?= e($warning) ?></div>
    </div>
<?php endif; ?>
<?php if ($info): ?>
    <div class="alert alert-info" role="status">
        <?= icon_svg('bell', 18, 18) ?>
        <div><?= e($info) ?></div>
    </div>
<?php endif; ?>
