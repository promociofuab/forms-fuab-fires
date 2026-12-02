<?php
$accent = $form['accent_color'] ?? '';
?><!DOCTYPE html>
<html lang="ca">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?></title>
    <link rel="stylesheet" href="<?= e(path('/assets/form.css')) ?>">
    <?php if ($accent !== ''): ?>
        <style>:root { --accent: <?= e($accent) ?>; }</style>
    <?php endif; ?>
</head>
<body>
<main class="form-wrap">
    <?= $content ?>
</main>
<script>
(function () {
    // Comunica l'alçada a la pàgina que incrusta el formulari (iframe)
    if (window.parent === window) return;
    var slug = <?= json_encode($form['slug'] ?? '', JSON_HEX_TAG) ?>;
    var post = function () {
        window.parent.postMessage({ type: 'fuab-form-height', slug: slug, height: document.documentElement.scrollHeight }, '*');
    };
    window.addEventListener('load', post);
    if ('ResizeObserver' in window) new ResizeObserver(post).observe(document.body);
})();
</script>
</body>
</html>
