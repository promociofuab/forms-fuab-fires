<?php
use App\Areas;
use App\ContactService;
use App\Csrf;

$publicUrl = url('/fira/' . $fair['slug']);
?>
<div class="page-head">
    <h1><?= e($fair['name']) ?> <?= $fair['is_active'] ? '<span class="badge badge-ok">Activa</span>' : '<span class="badge">Inactiva</span>' ?></h1>
    <div class="head-actions">
        <a class="btn" href="<?= e($publicUrl) ?>" target="_blank" rel="noopener">Obre la pàgina de la fira ↗</a>
        <form method="post" action="<?= e(path('/admin/fires/' . $fair['id'] . '/active')) ?>" class="inline">
            <?= Csrf::field() ?>
            <button type="submit" class="btn"><?= $fair['is_active'] ? 'Desactiva' : 'Activa' ?></button>
        </form>
    </div>
</div>

<section class="card">
    <h2>Pàgina pública</h2>
    <label>Enllaç (primer es tria el formulari i després s'omple)
        <input type="text" readonly value="<?= e($publicUrl) ?>" onclick="this.select()">
    </label>
    <p class="muted small">Etiqueta dels contactes a Odoo: «<?= e(ContactService::FAIRS_TAG) ?> / <?= e($fair['name']) ?>».
        Creada per <?= e($fair['created_by'] ?? '—') ?> (<?= e($fair['created_at'] ?? '') ?>).</p>
</section>

<section class="card">
    <h2>Formularis</h2>
    <?php if (!$forms): ?>
        <p class="muted">Aquesta fira encara no té cap formulari.</p>
    <?php else: ?>
        <table class="table">
            <thead><tr><th>Formulari</th><th>Àmbit</th><th>Estat</th><th class="num">Enviaments</th><th class="num">Pendents / error</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($forms as $f): ?>
                <tr>
                    <td><a href="<?= e(path('/admin/forms/' . $f['id'])) ?>"><strong><?= e($f['title']) ?></strong></a>
                        <div class="muted small">/f/<?= e($f['slug']) ?></div></td>
                    <td><?= e(Areas::label($f['odoo']['area'] ?? null)) ?></td>
                    <td><?= $f['is_active'] ? '<span class="badge badge-ok">Actiu</span>' : '<span class="badge">Inactiu</span>' ?></td>
                    <td class="num"><a href="<?= e(path('/admin/submissions?form=' . $f['id'])) ?>"><?= (int) $f['total'] ?></a></td>
                    <td class="num"><?= (int) $f['failed'] > 0
                        ? '<a class="badge badge-error" href="' . e(path('/admin/submissions?status=error&form=' . $f['id'])) . '">' . (int) $f['failed'] . '</a>'
                        : '0' ?></td>
                    <td class="actions"><a href="<?= e(url('/f/' . $f['slug'])) ?>" target="_blank" rel="noopener">Obre ↗</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <?php if ($missing): ?>
        <form method="post" action="<?= e(path('/admin/fires/' . $fair['id'] . '/forms')) ?>" class="add-forms">
            <?= Csrf::field() ?>
            <strong>Afegeix formularis:</strong>
            <?php foreach ($missing as $key => $label): ?>
                <label class="checkbox-inline"><input type="checkbox" name="areas[]" value="<?= e($key) ?>"> <?= e($label) ?></label>
            <?php endforeach; ?>
            <button type="submit" class="btn btn-sm">Afegeix</button>
        </form>
    <?php endif; ?>
</section>
