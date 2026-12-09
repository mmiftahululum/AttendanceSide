<?php
declare(strict_types=1);

function render_page_head(string $title, array $options = []): void
{
    $appName = (string) app_config('name', 'HackAttend');
    $basePath = app_base_path();
    $csrf = csrf_token();
    $includeLeaflet = !empty($options['leaflet']);
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0f766e">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="app-base" content="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="csrf-token" content="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
    <title><?= htmlspecialchars($title . ' - ' . $appName, ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="manifest" href="<?= htmlspecialchars(app_url('manifest.json'), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="icon" type="image/svg+xml" href="<?= htmlspecialchars(app_url('assets/icons/icon-192.svg'), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="apple-touch-icon" href="<?= htmlspecialchars(app_url('assets/icons/icon-192.png'), ENT_QUOTES, 'UTF-8') ?>">
    <?php if ($includeLeaflet): ?>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
    <?php endif; ?>
    <link rel="stylesheet" href="<?= htmlspecialchars(app_url('assets/css/app.css'), ENT_QUOTES, 'UTF-8') ?>">
</head>
<body>
    <?php
}

function render_page_scripts(array $scripts = [], array $options = []): void
{
    $includeLeaflet = !empty($options['leaflet']);
    ?>
    <script src="https://unpkg.com/vue@3/dist/vue.global.prod.js"></script>
    <?php if ($includeLeaflet): ?>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
    <?php endif; ?>
    <script src="<?= htmlspecialchars(app_url('assets/js/app.js'), ENT_QUOTES, 'UTF-8') ?>"></script>
    <?php foreach ($scripts as $scriptPath): ?>
    <script src="<?= htmlspecialchars(app_url($scriptPath), ENT_QUOTES, 'UTF-8') ?>"></script>
    <?php endforeach; ?>
</body>
</html>
    <?php
}
