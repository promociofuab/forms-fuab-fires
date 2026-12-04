<?php
use App\Csrf;
use App\FormSchema;
use App\Repo\Submissions;

$fieldsByName = [];
foreach ($form['fields'] ?? [] as $f) {
    $fieldsByName[$f['name']] = $f;
}
?>
<div class="page-head">
    <h1>Enviament #<?= $s['id'] ?></h1>
    <a class="btn" href="<?= e(path('/admin/submissions?form=' . $s['form_id'])) ?>">← Enviaments de «<?= e($s['form_title']) ?>»</a>
</div>

<section class="card">
    <h2>Estat a Odoo</h2>
    <p>
        <span class="badge badge-<?= e($s['status']) ?>"><?= e(Submissions::STATUSES[$s['status']] ?? $s['status']) ?></span>
        <?php if ($label = Submissions::odooLabel($s)): ?>
            <strong><?= e($label) ?></strong> a Odoo <?= e(strtoupper((string) $s['odoo_env'])) ?>
        <?php endif; ?>
        <span class="muted small">· <?= (int) $s['attempts'] ?> intent(s) · actualitzat <?= e($s['updated_at']) ?></span>
    </p>
    <?php if ($s['error']): ?>
        <pre class="error-box"><?= e($s['error']) ?></pre>
    <?php endif; ?>
    <?php if ($s['status'] !== 'sent'): ?>
        <form method="post" action="<?= e(path('/admin/submissions/' . $s['id'] . '/retry')) ?>">
            <?= Csrf::field() ?>
            <button type="submit" class="btn btn-primary">Reintenta l'enviament a Odoo</button>
        </form>
    <?php endif; ?>
</section>

<section class="card">
    <h2>Dades rebudes</h2>
    <dl class="data-list">
        <?php foreach ($s['data'] as $name => $value): ?>
            <dt><?= e($fieldsByName[$name]['label'] ?? $name) ?></dt>
            <dd><?= nl2br(e(FormSchema::display($fieldsByName[$name] ?? [], $value))) ?: '<span class="muted">—</span>' ?></dd>
        <?php endforeach; ?>
    </dl>
</section>

<section class="card">
    <h2>Context</h2>
    <dl class="data-list">
        <dt>Data</dt><dd><?= e($s['created_at']) ?></dd>
        <?php if (!empty($s['meta']['offline'])): ?>
            <dt>Omplert</dt><dd><?= e($s['meta']['captured_at'] ?? '') ?: '—' ?> <span class="muted small">· sense connexió, enviat quan la tauleta en va tenir</span></dd>
        <?php endif; ?>
        <dt>Pàgina d'origen</dt><dd><?= e($s['meta']['referer'] ?? '') ?: '—' ?></dd>
        <?php foreach ($s['meta']['utm'] ?? [] as $k => $v): ?>
            <dt><?= e($k) ?></dt><dd><?= e($v) ?></dd>
        <?php endforeach; ?>
        <dt>Navegador</dt><dd class="small"><?= e($s['meta']['user_agent'] ?? '') ?: '—' ?></dd>
    </dl>
</section>
