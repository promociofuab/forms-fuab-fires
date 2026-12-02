<!DOCTYPE html>
<html lang="ca">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($title) ?> · Formularis FUAB</title>
    <link rel="stylesheet" href="<?= e(path('/assets/admin.css')) ?>">
</head>
<body>
<header class="topbar">
    <a class="brand" href="<?= e(path('/admin')) ?>">Formularis FUAB</a>
    <nav>
        <a href="<?= e(path('/admin/fires')) ?>">Fires</a>
        <a href="<?= e(path('/admin')) ?>">Formularis</a>
        <a href="<?= e(path('/admin/submissions')) ?>">Enviaments</a>
        <a href="<?= e(path('/admin/odoo')) ?>">Odoo</a>
    </nav>
    <span class="env env-<?= e($odooEnv) ?>" title="Entorn d'Odoo actiu (ODOO_ENV)">Odoo <?= e(strtoupper($odooEnv)) ?></span>
    <?php if (!empty($user['simulated'])): ?>
        <span class="env env-pro" title="AUTH_DEV_USER: sessió sense SSO, només en local">Sessió simulada</span>
    <?php endif; ?>
    <span class="who" title="<?= e($user['username']) ?>"><?= e($user['name']) ?></span>
    <a class="logout" href="<?= e(path('/logout')) ?>">Surt</a>
</header>
<main class="container">
    <?php foreach ($flash as $f): ?>
        <div class="alert alert-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
    <?php endforeach; ?>
    <?= $content ?>
</main>
<footer class="app-footer">Formularis FUAB · v<?= e(app_version()) ?></footer>
<script src="<?= e(path('/assets/admin.js')) ?>"></script>
</body>
</html>
