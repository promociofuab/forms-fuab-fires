<div class="page-head">
    <h1>Connexió amb Odoo <span class="env env-<?= e($odooEnv) ?>"><?= e(strtoupper($odooEnv)) ?></span></h1>
</div>

<section class="card">
    <?php if ($info['ok']): ?>
        <div class="alert alert-ok">Connexió correcta.</div>
    <?php else: ?>
        <div class="alert alert-error">No s'ha pogut connectar: <?= e($info['error'] ?? 'error desconegut') ?></div>
    <?php endif; ?>
    <dl class="data-list">
        <dt>Entorn</dt><dd><?= e(strtoupper($odooEnv)) ?> <span class="muted small">(variable ODOO_ENV)</span></dd>
        <dt>URL</dt><dd><?= e($info['url'] ?? '—') ?></dd>
        <dt>Base de dades</dt><dd><?= e($info['db'] ?? '—') ?></dd>
        <dt>Usuari d'integració</dt><dd><?= e($info['login'] ?? '—') ?></dd>
        <dt>Versió del servidor</dt><dd><?= e($info['version'] ?? '—') ?></dd>
        <dt>UID</dt><dd><?= e($info['uid'] ?? '—') ?></dd>
        <?php foreach (['create' => 'Pot crear contactes', 'write' => 'Pot actualitzar contactes'] as $op => $label): ?>
            <dt><?= e($label) ?></dt>
            <dd><?= isset($info["can_$op"]) ? ($info["can_$op"] ? 'Sí' : '<strong>No</strong>: cal donar permisos sobre contactes a l\'usuari') : '—' ?></dd>
        <?php endforeach; ?>
        <?php if (array_key_exists('fairs_tag', $info)): ?>
            <dt>Etiqueta pare «<?= e(App\ContactService::FAIRS_TAG) ?>»</dt>
            <dd><?= $info['fairs_tag'] ? 'ID ' . (int) $info['fairs_tag'] : '<strong>No trobada</strong>: cal crear-la a Odoo perquè les fires puguin etiquetar els contactes' ?></dd>
        <?php endif; ?>
    </dl>
    <?php if (!empty($info['products'])): ?>
        <h2>Estudis d'interès per àmbit</h2>
        <table class="table">
            <thead><tr><th>Àmbit</th><th>Estudi</th><th>Codi Sigma</th><th>Producte a Odoo</th></tr></thead>
            <tbody>
            <?php foreach ($info['products'] as $p): ?>
                <tr>
                    <td><?= e($p['area']) ?></td>
                    <td><?= e($p['label']) ?></td>
                    <td><code><?= e($p['code']) ?></code></td>
                    <td><?= $p['id'] ? 'ID ' . (int) $p['id'] : '<span class="badge badge-error">No trobat</span>' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    <p class="muted small">Per canviar d'entorn, modifica <code>ODOO_ENV</code> (pre/pro) al fitxer <code>.env</code> del servidor.</p>
</section>
