<?php
use App\Repo\Submissions;

$query = static fn (array $over): string => path('/admin/submissions') . '?' . http_build_query(array_filter(
    $over + ['form' => $formId, 'status' => $status],
    static fn ($v) => $v !== null && $v !== ''
));
/** Resum curt de l'enviament: nom i correu si en té. */
$summary = static function (array $row): string {
    $parts = [];
    foreach ($row['data'] as $value) {
        if (is_string($value) && $value !== '' && mb_strlen($value) < 80) {
            $parts[] = $value;
        }
        if (count($parts) >= 3) {
            break;
        }
    }
    return implode(' · ', $parts);
};
?>
<div class="page-head">
    <h1>Enviaments <span class="muted">(<?= (int) $total ?>)</span></h1>
</div>

<form method="get" class="filters">
    <select name="form" onchange="this.form.submit()">
        <option value="">Tots els formularis</option>
        <?php foreach ($forms as $f): ?>
            <option value="<?= $f['id'] ?>" <?= $formId === $f['id'] ? 'selected' : '' ?>><?= e($f['title']) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="status" onchange="this.form.submit()">
        <option value="">Tots els estats</option>
        <?php foreach (Submissions::STATUSES as $key => $label): ?>
            <option value="<?= e($key) ?>" <?= $status === $key ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
    </select>
</form>

<?php if (!$rows): ?>
    <div class="card empty"><p>No hi ha enviaments amb aquests filtres.</p></div>
<?php else: ?>
<table class="table">
    <thead>
    <tr><th>#</th><th>Data</th><th>Formulari</th><th>Dades</th><th>Estat</th><th>Odoo</th></tr>
    </thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
        <tr>
            <td><a href="<?= e(path('/admin/submissions/' . $r['id'])) ?>"><?= $r['id'] ?></a></td>
            <td class="nowrap"><?= e($r['created_at']) ?></td>
            <td><?= e($r['form_title']) ?></td>
            <td><a href="<?= e(path('/admin/submissions/' . $r['id'])) ?>"><?= e($summary($r)) ?></a></td>
            <td><span class="badge badge-<?= e($r['status']) ?>"><?= e(Submissions::STATUSES[$r['status']] ?? $r['status']) ?></span></td>
            <td class="nowrap"><?= ($label = Submissions::odooLabel($r)) ? e(strtoupper((string) $r['odoo_env']) . ' · ' . $label) : '—' ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php if ($pages > 1): ?>
    <nav class="pager">
        <?php if ($page > 1): ?><a href="<?= e($query(['page' => $page - 1])) ?>">← Anterior</a><?php endif; ?>
        <span>Pàgina <?= $page ?> de <?= $pages ?></span>
        <?php if ($page < $pages): ?><a href="<?= e($query(['page' => $page + 1])) ?>">Següent →</a><?php endif; ?>
    </nav>
<?php endif; ?>
<?php endif; ?>
