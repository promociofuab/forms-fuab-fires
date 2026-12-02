<div class="thanks" role="status">
    <div class="thanks-icon" aria-hidden="true">✓</div>
    <h1><?= e($form['title']) ?></h1>
    <p><?= nl2br(e($form['success_message'] ?: 'Gràcies! Hem rebut les teves dades.')) ?></p>
</div>
