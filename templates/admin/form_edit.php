<?php
use App\Csrf;
use App\FormSchema;

$isNew = !isset($form['id']);
$action = $isNew ? path('/admin/forms/new') : path('/admin/forms/' . $form['id']);
$odoo = $form['odoo'] + ['lead_type' => 'lead', 'tag_ids' => [], 'name_template' => ''];
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
$publicUrl = $isNew ? null : url('/f/' . $form['slug']);

/** Select d'Odoo: es mostra l'ID desat i el JavaScript hi carrega els noms des d'Odoo. */
$odooSelect = static function (string $name, string $catalog, mixed $current, bool $multiple = false): string {
    $ids = array_values(array_filter(array_map('intval', (array) $current)));
    $html = sprintf(
        '<select name="%s" data-catalog="%s" data-current="%s"%s>',
        e($name . ($multiple ? '[]' : '')), e($catalog), e(json_encode($ids)), $multiple ? ' multiple size="6"' : ''
    );
    if (!$multiple) {
        $html .= '<option value="">— Cap —</option>';
    }
    foreach ($ids as $id) {
        $html .= '<option value="' . $id . '" selected>ID ' . $id . '</option>';
    }
    return $html . '</select>';
};
?>
<div class="page-head">
    <h1><?= e($isNew ? 'Nou formulari' : $form['title']) ?></h1>
    <?php if (!$isNew): ?>
        <div class="head-actions">
            <a class="btn" href="<?= e($publicUrl) ?>" target="_blank" rel="noopener">Veure formulari ↗</a>
            <a class="btn" href="<?= e(path('/admin/submissions?form=' . $form['id'])) ?>">Enviaments</a>
        </div>
    <?php endif; ?>
</div>

<?php if ($errors): ?>
    <div class="alert alert-error">
        <strong>No s'ha pogut desar:</strong>
        <ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<?php if (!$isNew && ($form['odoo']['env'] ?? $odooEnv) !== $odooEnv): ?>
    <div class="alert alert-warn">
        Aquest formulari es va configurar contra Odoo <?= e(strtoupper($form['odoo']['env'])) ?> i ara l'entorn actiu és
        <?= e(strtoupper($odooEnv)) ?>. Els identificadors d'equip, comercial, etiquetes i UTM poden no coincidir: revisa'ls i desa.
    </div>
<?php endif; ?>

<form method="post" action="<?= e($action) ?>" id="form-editor" class="editor">
    <?= Csrf::field() ?>
    <input type="hidden" name="fields_json" id="fields_json">

    <section class="card">
        <h2>General</h2>
        <div class="grid">
            <label class="col-2">Títol *
                <input type="text" name="title" value="<?= e($form['title']) ?>" required maxlength="190">
            </label>
            <label>Adreça pública
                <span class="input-prefix"><span>/f/</span><input type="text" name="slug" value="<?= e($form['slug']) ?>" pattern="[a-z0-9\-]*" placeholder="es genera del títol"></span>
            </label>
            <label class="checkbox-inline">
                <input type="checkbox" name="is_active" value="1" <?= $form['is_active'] ? 'checked' : '' ?>> Formulari actiu (accepta enviaments)
            </label>
            <label class="col-2">Text introductori
                <textarea name="intro" rows="3"><?= e($form['intro']) ?></textarea>
            </label>
            <label>Text del botó
                <input type="text" name="submit_label" value="<?= e($form['submit_label']) ?>">
            </label>
            <label>Color principal
                <input type="color" name="accent_color" value="<?= e($form['accent_color'] ?: '#00796b') ?>">
            </label>
            <label class="col-2">Missatge d'agraïment
                <textarea name="success_message" rows="2"><?= e($form['success_message']) ?></textarea>
            </label>
            <label class="col-2">Redirecció després d'enviar (opcional)
                <input type="url" name="redirect_url" value="<?= e($form['redirect_url']) ?>" placeholder="https://www.uab.cat/gracies">
                <small>Si s'indica, en lloc del missatge d'agraïment s'enviarà l'usuari a aquesta pàgina.</small>
            </label>
        </div>
    </section>

    <section class="card">
        <div class="section-head">
            <h2>Camps</h2>
            <button type="button" class="btn" id="add-field">+ Afegeix camp</button>
        </div>
        <p class="muted small">
            «Camp d'Odoo» indica on es desa cada resposta al lead (<code>crm.lead</code>). Si diversos camps apunten al mateix
            (p. ex. Nom i Cognoms → <code>contact_name</code>) s'hi concatenen. Totes les respostes s'afegeixen també a les notes internes del lead.
        </p>
        <div id="fields" class="fields"></div>
        <datalist id="odoo-fields">
            <?php foreach (FormSchema::COMMON_LEAD_FIELDS as $name => $label): ?>
                <option value="<?= e($name) ?>"><?= e($label) ?></option>
            <?php endforeach; ?>
        </datalist>
    </section>

    <section class="card">
        <div class="section-head">
            <h2>Destinació a Odoo</h2>
            <span class="muted small" id="catalog-status">Carregant dades d'Odoo <?= e(strtoupper($odooEnv)) ?>…</span>
        </div>
        <div class="grid">
            <label>Tipus de registre
                <select name="lead_type">
                    <option value="lead" <?= $odoo['lead_type'] === 'lead' ? 'selected' : '' ?>>Iniciativa (lead)</option>
                    <option value="opportunity" <?= $odoo['lead_type'] === 'opportunity' ? 'selected' : '' ?>>Oportunitat</option>
                </select>
            </label>
            <label>Títol del lead
                <input type="text" name="name_template" value="<?= e($odoo['name_template']) ?>" placeholder="{form} - {contact_name}">
                <small><code>{form}</code> = títol del formulari; <code>{nom_camp}</code> = resposta d'un camp.</small>
            </label>
            <label>Equip de vendes <?= $odooSelect('team_id', 'teams', $odoo['team_id'] ?? 0) ?></label>
            <label>Comercial assignat <?= $odooSelect('user_id', 'users', $odoo['user_id'] ?? 0) ?></label>
            <label>Etiquetes <?= $odooSelect('tag_ids', 'tags', $odoo['tag_ids'], true) ?>
                <small>Ctrl/Cmd + clic per seleccionar-ne diverses.</small>
            </label>
            <div class="stack">
                <label>Font (UTM source) <?= $odooSelect('source_id', 'sources', $odoo['source_id'] ?? 0) ?></label>
                <label>Mitjà (UTM medium) <?= $odooSelect('medium_id', 'mediums', $odoo['medium_id'] ?? 0) ?></label>
                <label>Campanya (UTM campaign) <?= $odooSelect('campaign_id', 'campaigns', $odoo['campaign_id'] ?? 0) ?></label>
            </div>
        </div>
    </section>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary">Desa el formulari</button>
        <a class="btn" href="<?= e(path('/admin')) ?>">Cancel·la</a>
    </div>
</form>

<?php if (!$isNew): ?>
    <section class="card">
        <h2>Publicació</h2>
        <label>Enllaç directe
            <input type="text" readonly value="<?= e($publicUrl) ?>" onclick="this.select()">
        </label>
        <label>Codi per incrustar-lo en una web (iframe amb alçada automàtica)
            <textarea readonly rows="7" onclick="this.select()"><?= e(sprintf(
                "<iframe src=\"%s\" id=\"fuab-form-%s\" title=\"%s\" style=\"width:100%%;border:0;min-height:400px\" loading=\"lazy\"></iframe>\n"
                . "<script>\nwindow.addEventListener('message', function (e) {\n  if (e.origin !== '%s' || !e.data || e.data.type !== 'fuab-form-height') return;\n"
                . "  var f = document.getElementById('fuab-form-' + e.data.slug);\n  if (f) f.style.height = e.data.height + 'px';\n});\n</script>",
                $publicUrl, $form['slug'], e($form['title']),
                parse_url($publicUrl, PHP_URL_SCHEME) . '://' . parse_url($publicUrl, PHP_URL_HOST) . (parse_url($publicUrl, PHP_URL_PORT) ? ':' . parse_url($publicUrl, PHP_URL_PORT) : '')
            )) ?></textarea>
            <small>Pots afegir paràmetres UTM a l'URL (<code>?utm_source=…&amp;utm_campaign=…</code>) i omplir camps ocults (<code>?nom_camp=valor</code>).</small>
        </label>
    </section>

    <section class="card danger-zone">
        <h2>Altres accions</h2>
        <form method="post" action="<?= e(path('/admin/forms/' . $form['id'] . '/duplicate')) ?>" class="inline">
            <?= Csrf::field() ?>
            <button type="submit" class="btn">Duplica</button>
        </form>
        <form method="post" action="<?= e(path('/admin/forms/' . $form['id'] . '/delete')) ?>" class="inline"
              onsubmit="return confirm('Segur que vols eliminar aquest formulari?')">
            <?= Csrf::field() ?>
            <button type="submit" class="btn btn-danger">Elimina</button>
        </form>
        <p class="muted small">Només es poden eliminar formularis sense enviaments; els altres es poden desactivar.</p>
        <p class="muted small">Creat per <?= e($form['created_by'] ?? '—') ?> (<?= e($form['created_at'] ?? '') ?>) ·
            Modificat per <?= e($form['updated_by'] ?? '—') ?> (<?= e($form['updated_at'] ?? '') ?>)</p>
    </section>
<?php endif; ?>

<script type="application/json" id="fields-data"><?= json_encode($form['fields'], $jsonFlags) ?></script>
<script type="application/json" id="field-types"><?= json_encode([
    'types' => FormSchema::TYPES,
    'withOptions' => FormSchema::WITH_OPTIONS,
    'catalogUrl' => path('/admin/api/catalog'),
], $jsonFlags) ?></script>
