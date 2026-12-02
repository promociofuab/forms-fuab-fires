<?php if ($home): ?>
    <?php /* Punt d'informació d'una fira: torna sol a l'inici perquè la persona següent pugui triar */ ?>
    <meta http-equiv="refresh" content="15;url=<?= e($home) ?>">
<?php endif; ?>
<div class="thanks" role="status">
    <div class="thanks-icon" aria-hidden="true">✓</div>
    <h1><?= e($form['title']) ?></h1>
    <p><?= nl2br(e($form['success_message'] ?: 'Gràcies! Hem rebut les teves dades.')) ?></p>
    <?php if ($home): ?>
        <a class="back-link" href="<?= e($home) ?>">← Torna a l'inici</a>
    <?php endif; ?>
</div>
