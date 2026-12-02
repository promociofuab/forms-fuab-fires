<div class="page-head">
    <h1>Fires</h1>
    <a class="btn btn-primary" href="<?= e(path('/admin/fires/new')) ?>">+ Nova fira</a>
</div>

<?php if (!$fairs): ?>
    <div class="card empty">
        <p>Encara no hi ha cap fira.</p>
        <a class="btn btn-primary" href="<?= e(path('/admin/fires/new')) ?>">Crea la primera fira</a>
    </div>
<?php else: ?>
<table class="table">
    <thead>
    <tr>
        <th>Fira</th>
        <th>Estat</th>
        <th class="num">Formularis</th>
        <th class="num">Enviaments</th>
        <th class="num">Pendents / error</th>
        <th></th>
    </tr>
    </thead>
    <tbody>
    <?php foreach ($fairs as $fa): ?>
        <tr>
            <td>
                <a href="<?= e(path('/admin/fires/' . $fa['id'])) ?>"><strong><?= e($fa['name']) ?></strong></a>
                <div class="muted small">/fira/<?= e($fa['slug']) ?></div>
            </td>
            <td><?= $fa['is_active'] ? '<span class="badge badge-ok">Activa</span>' : '<span class="badge">Inactiva</span>' ?></td>
            <td class="num"><?= (int) $fa['forms'] ?></td>
            <td class="num"><?= (int) $fa['total'] ?></td>
            <td class="num"><?= (int) $fa['failed'] > 0 ? '<span class="badge badge-error">' . (int) $fa['failed'] . '</span>' : '0' ?></td>
            <td class="actions">
                <a href="<?= e(url('/fira/' . $fa['slug'])) ?>" target="_blank" rel="noopener">Obre ↗</a>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>
