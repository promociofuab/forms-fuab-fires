<!DOCTYPE html>
<html lang="ca">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= $code >= 400 ? "Error " . e($code) : "Formularis FUAB" ?></title>
    <link rel="stylesheet" href="<?= e(path('/assets/admin.css')) ?>">
</head>
<body class="error-page">
    <main class="card narrow">
        <h1><?= $code >= 400 ? "Error " . e($code) : "Sessió tancada" ?></h1>
        <p><?= e($message) ?></p>
        <p><a href="<?= e(path('/admin')) ?>">Torna a l'inici</a></p>
    </main>
</body>
</html>
