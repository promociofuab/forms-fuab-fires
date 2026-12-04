<?php
use App\Areas;
use App\ContactService;
use App\Csrf;
use App\Repo\Submissions;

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

<section class="card" id="enviaments">
    <h2>Enviaments <span class="muted">(<?= (int) $total ?>)</span></h2>
    <?php if (!$submissions): ?>
        <p class="muted">Encara no hi ha cap enviament als formularis d'aquesta fira.</p>
    <?php else: ?>
        <table class="table">
            <thead><tr><th>#</th><th>Data</th><th>Formulari</th><th>Dades</th><th>Estat</th><th>Odoo</th></tr></thead>
            <tbody>
            <?php foreach ($submissions as $r): ?>
                <tr>
                    <td><a href="<?= e(path('/admin/submissions/' . $r['id'])) ?>"><?= $r['id'] ?></a></td>
                    <td class="nowrap"><?= e($r['created_at']) ?><?= !empty($r['meta']['offline']) ? '<div class="muted small">sense connexió</div>' : '' ?></td>
                    <td><?= e($r['form_title']) ?></td>
                    <td><a href="<?= e(path('/admin/submissions/' . $r['id'])) ?>"><?= e(Submissions::summary($r)) ?></a></td>
                    <td><span class="badge badge-<?= e($r['status']) ?>"><?= e(Submissions::STATUSES[$r['status']] ?? $r['status']) ?></span></td>
                    <td class="nowrap"><?= ($label = Submissions::odooLabel($r)) ? e(strtoupper((string) $r['odoo_env']) . ' · ' . $label) : '—' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php if ($pages > 1):
            $pageUrl = static fn (int $p): string => path('/admin/fires/' . $fair['id']) . '?page=' . $p . '#enviaments'; ?>
            <nav class="pager">
                <?php if ($page > 1): ?><a href="<?= e($pageUrl($page - 1)) ?>">← Anteriors</a><?php endif; ?>
                <span>Pàgina <?= $page ?> de <?= $pages ?></span>
                <?php if ($page < $pages): ?><a href="<?= e($pageUrl($page + 1)) ?>">Següents →</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
