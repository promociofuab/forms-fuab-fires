<div class="page-head">
    <h1>Formularis</h1>
    <div class="head-actions">
        <a class="btn" href="<?= e(path('/admin/forms/new')) ?>">+ Formulari solt</a>
        <a class="btn btn-primary" href="<?= e(path('/admin/fires/new')) ?>">+ Nova fira</a>
    </div>
</div>

<?php if (!$forms): ?>
    <div class="card empty">
        <p>Encara no hi ha cap formulari.</p>
        <a class="btn btn-primary" href="<?= e(path('/admin/forms/new')) ?>">Crea el primer formulari</a>
    </div>
<?php else: ?>
<table class="table">
    <thead>
    <tr>
        <th>Formulari</th>
        <th>Estat</th>
        <th class="num">Enviaments</th>
        <th class="num">Pendents / error</th>
        <th>Últim enviament</th>
        <th></th>
    </tr>
    </thead>
    <tbody>
    <?php foreach ($forms as $f): ?>
        <tr>
            <td>
                <a href="<?= e(path('/admin/forms/' . $f['id'])) ?>"><strong><?= e($f['title']) ?></strong></a>
                <div class="muted small">
                    <?php if ($f['fair_name']): ?><a href="<?= e(path('/admin/fires/' . $f['fair_id'])) ?>"><?= e($f['fair_name']) ?></a> · <?php endif; ?>
                    <?= e(App\Areas::label($f['odoo']['area'] ?? null)) ?> · /f/<?= e($f['slug']) ?>
                </div>
            </td>
            <td><?= $f['is_active'] ? '<span class="badge badge-ok">Actiu</span>' : '<span class="badge">Inactiu</span>' ?></td>
            <td class="num"><a href="<?= e(path('/admin/submissions?form=' . $f['id'])) ?>"><?= (int) $f['total'] ?></a></td>
            <td class="num">
                <?php if ((int) $f['failed'] > 0): ?>
                    <a class="badge badge-error" href="<?= e(path('/admin/submissions?status=error&form=' . $f['id'])) ?>"><?= (int) $f['failed'] ?></a>
                <?php else: ?>0<?php endif; ?>
            </td>
            <td class="muted"><?= e($f['last_at'] ?? '—') ?></td>
            <td class="actions">
                <a href="<?= e(url('/f/' . $f['slug'])) ?>" target="_blank" rel="noopener">Obre ↗</a>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>
