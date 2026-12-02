<?php
use App\Areas;
use App\ContactService;
use App\Csrf;
use App\Templates;
?>
<div class="page-head">
    <h1>Nova fira</h1>
</div>

<?php if ($errors): ?>
    <div class="alert alert-error">
        <strong>No s'ha pogut crear la fira:</strong>
        <ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<form method="post" action="<?= e(path('/admin/fires/new')) ?>" class="editor">
    <?= Csrf::field() ?>
    <section class="card">
        <h2>1. Nom de la fira</h2>
        <label>Nom *
            <input type="text" name="name" value="<?= e($values['name']) ?>" required maxlength="120" placeholder="Fira de Nadal 2026" autofocus>
            <small>Els contactes de la fira rebran l'etiqueta «<?= e(ContactService::FAIRS_TAG) ?> / <em>nom</em>» a Odoo
                <?= e(strtoupper($odooEnv)) ?>. Si no existeix, es crea ara. El nom no es pot canviar després.</small>
        </label>
    </section>

    <section class="card">
        <h2>2. Quins formularis vols?</h2>
        <div class="choice-list">
            <?php foreach (Templates::CHOICES as $key => $label): ?>
                <label class="checkbox-inline">
                    <input type="checkbox" name="areas[]" value="<?= e($key) ?>" <?= in_array($key, $values['areas'], true) ? 'checked' : '' ?>>
                    <span><strong><?= e($label) ?></strong>
                        <span class="muted small">— <?= e(implode(' · ', Areas::products($key))) ?></span></span>
                </label>
            <?php endforeach; ?>
        </div>
        <p class="muted small">Cada formulari es crea a partir de la seva plantilla i després el pots retocar a l'editor.</p>
    </section>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary">Crea la fira</button>
        <a class="btn" href="<?= e(path('/admin/fires')) ?>">Cancel·la</a>
    </div>
</form>
