<?php
use App\Areas;
use App\Csrf;
use App\FormSchema;

$isNew = !isset($form['id']);
$action = $isNew ? path('/admin/forms/new') : path('/admin/forms/' . $form['id']);
$odoo = $form['odoo'] + ['area' => '', 'contact_subtype_ids' => [], 'category_ids' => [], 'origin_contact_id' => 0, 'lang' => ''];
$odoo['contact_subtype_ids'] = array_map('intval', (array) $odoo['contact_subtype_ids']);
$currentArea = Areas::get($odoo['area']);
$langs = \App\Controller\Admin::LANGS;
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
$publicUrl = $isNew ? null : url('/f/' . $form['slug']);

/** Select d'Odoo: es mostra l'ID desat i el JavaScript hi carrega els noms des d'Odoo. */
$odooSelect = static function (string $name, string $catalog, mixed $current, bool $multiple = false): string {
    $ids = array_values(array_filter(array_map('intval', (array) $current)));
    $html = sprintf(
        '<select name="%s" data-catalog="%s" data-current="%s"%s>',
        e($name . ($multiple ? '[]' : '')), e($catalog), e(json_encode($ids)), $multiple ? ' multiple size="8"' : ''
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

<?php if (!empty($form['fair_id']) && ($fair = \App\Repo\Fairs::find($form['fair_id']))): ?>
    <div class="alert alert-info">
        Formulari de la fira <a href="<?= e(path('/admin/fires/' . $fair['id'])) ?>"><strong><?= e($fair['name']) ?></strong></a>:
        apareix a la pàgina pública <a href="<?= e(url('/fira/' . $fair['slug'])) ?>" target="_blank" rel="noopener">/fira/<?= e($fair['slug']) ?></a> mentre estigui actiu.
    </div>
<?php endif; ?>

<?php if (!$isNew && ($form['odoo']['env'] ?? $odooEnv) !== $odooEnv): ?>
    <div class="alert alert-warn">
        Aquest formulari es va configurar contra Odoo <?= e(strtoupper($form['odoo']['env'])) ?> i ara l'entorn actiu és
        <?= e(strtoupper($odooEnv)) ?>. L'origen i les etiquetes de contacte poden no coincidir: revisa'ls i desa.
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
            «Camp d'Odoo» indica on es desa cada resposta al contacte (<code>res.partner</code>). Cal mapar un camp a
            <code>email</code> (identifica el contacte) i com a mínim un al nom (<code>firstname</code>, <code>lastname</code>,
            <code>lastname2</code>). Si diversos camps apunten al mateix, s'hi concatenen. Les respostes sense camp d'Odoo
            <strong>no s'envien</strong> a Odoo: només queden a l'historial d'enviaments d'aquesta aplicació.
        </p>
        <div id="fields" class="fields"></div>
        <datalist id="odoo-fields">
            <?php foreach (FormSchema::COMMON_CONTACT_FIELDS as $name => $label): ?>
                <option value="<?= e($name) ?>"><?= e($label) ?></option>
            <?php endforeach; ?>
        </datalist>
    </section>

    <section class="card">
        <div class="section-head">
            <h2>Contacte a Odoo</h2>
            <span class="muted small" id="catalog-status">Carregant dades d'Odoo <?= e(strtoupper($odooEnv)) ?>…</span>
        </div>
        <p class="muted small">
            Cada enviament es desa com a contacte. Si ja n'hi ha un amb el mateix correu, s'actualitza
            <strong>sense sobreescriure</strong> cap dada: només s'omplen els camps buits i s'hi afegeixen el tipus, el subtipus, les etiquetes i les visions de l'àmbit.
        </p>
        <div class="grid">
            <label>Àmbit del formulari *
                <select name="area" id="area" required>
                    <option value="">— Tria l'àmbit —</option>
                    <?php foreach (Areas::AREAS as $key => $a): ?>
                        <option value="<?= e($key) ?>" <?= $odoo['area'] === $key ? 'selected' : '' ?>><?= e($a['label']) ?></option>
                    <?php endforeach; ?>
                </select>
                <small id="area-visions"><?= $currentArea ? 'Visions del contacte: ' . e(implode(' + ', $currentArea['visions'])) : 'Determina les visions i els subtipus del contacte.' ?></small>
            </label>
            <label>Subtipus de contacte *
                <select name="contact_subtype_id" id="contact_subtype_id" required>
                    <?php if (!$currentArea): ?>
                        <option value="">— Tria primer l'àmbit —</option>
                    <?php else: ?>
                        <?php if (count($currentArea['subtypes']) > 1): ?><option value="">— Tria el subtipus —</option><?php endif; ?>
                        <?php foreach ($currentArea['subtypes'] as $sid => $slabel): ?>
                            <option value="<?= (int) $sid ?>" <?= in_array($sid, $odoo['contact_subtype_ids'], true) ? 'selected' : '' ?>><?= e($slabel) ?></option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
                <small>El tipus de contacte («Futuro estudiante») s'assigna automàticament.</small>
            </label>
            <label>Etiquetes <?= $odooSelect('category_ids', 'partner_tags', $odoo['category_ids'], true) ?>
                <small>Opcional.</small>
            </label>
            <label>Origen del contacte <?= $odooSelect('origin_contact_id', 'origins', $odoo['origin_contact_id']) ?>
                <small>Només s'assigna si el contacte no en té cap.</small>
            </label>
            <label>Idioma del contacte
                <select name="lang">
                    <option value="">— Per defecte d'Odoo —</option>
                    <?php foreach ($langs as $code => $label): ?>
                        <option value="<?= e($code) ?>" <?= $odoo['lang'] === $code ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <small>Només per a contactes nous, i si el formulari no té un camp «Idioma de contacte» (la tria de la persona preval).</small>
            </label>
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
            <small>Pots omplir camps ocults des de l'URL (<code>?nom_camp=valor</code>). Els paràmetres UTM (<code>?utm_source=…</code>) es registren a l'historial d'enviaments de l'aplicació, no a Odoo.</small>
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
    'areas' => Areas::AREAS,
    'langs' => FormSchema::LANGS,
], $jsonFlags) ?></script>
