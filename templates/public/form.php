<?php
$val = static fn (string $name): mixed => $values[$name] ?? null;
$id = static fn (string $name): string => 'f-' . $name;
?>
<?php if ($home): ?>
    <a class="back-link" href="<?= e($home) ?>">← Torna a l'inici</a>
<?php endif; ?>
<h1><?= e($form['title']) ?></h1>
<?php if ($form['intro'] !== '' && $form['intro'] !== null): ?>
    <div class="intro"><?= nl2br(e($form['intro'])) ?></div>
<?php endif; ?>

<?php if ($generalError): ?>
    <div class="alert" role="alert"><?= e($generalError) ?></div>
<?php endif; ?>

<form method="post" action="<?= e(path('/f/' . $form['slug'])) ?>" novalidate>
    <input type="hidden" name="_t" value="<?= e($token) ?>">
    <input type="hidden" name="_ref" value="<?= e($tracking['referer'] ?? '') ?>">
    <?php /* Els omple form.js: identificador contra duplicats i hora en què s'omple (per als enviaments sense connexió) */ ?>
    <input type="hidden" name="_uid" value="">
    <input type="hidden" name="_at" value="">
    <?php foreach ($tracking['utm'] ?? [] as $k => $v): ?>
        <input type="hidden" name="_utm[<?= e($k) ?>]" value="<?= e($v) ?>">
    <?php endforeach; ?>
    <div class="hp" aria-hidden="true">
        <label>No omplis aquest camp <input type="text" name="_hp" tabindex="-1" autocomplete="off"></label>
    </div>

    <div class="fields">
    <?php foreach ($form['fields'] as $f):
        $name = $f['name'];
        $error = $errors[$name] ?? null;
        $value = $val($name);
        $req = !empty($f['required']);
        $aria = $error ? ' aria-invalid="true" aria-describedby="' . e($id($name)) . '-err"' : '';
        $reqAttr = $req ? ' required' : '';
        $inputName = 'f[' . e($name) . ']';

        if ($f['type'] === 'fair') { // valor fix del servidor: no viatja pel formulari
            continue;
        }
        if ($f['type'] === 'hidden'): ?>
            <input type="hidden" name="<?= $inputName ?>" value="<?= e($value ?? $f['default']) ?>">
            <?php continue; endif; ?>

        <div class="field field-<?= e($f['type']) ?> w-<?= e($f['width'] ?? 'full') ?><?= $error ? ' has-error' : '' ?>"
             data-name="<?= e($name) ?>" data-type="<?= e($f['type']) ?>" data-required="<?= $req ? '1' : '0' ?>">
        <?php switch ($f['type']):
            case 'checkbox':
            case 'consent': ?>
                <label class="check">
                    <input type="checkbox" name="<?= $inputName ?>" value="1" <?= !empty($value) ? 'checked' : '' ?><?= $reqAttr . $aria ?>>
                    <span>
                        <?= e($f['label']) ?>
                        <?= $req ? '<span class="req" aria-hidden="true">*</span>' : '' ?>
                        <?php if ($f['type'] === 'consent' && $f['url'] !== ''): ?>
                            (<a href="<?= e($f['url']) ?>" target="_blank" rel="noopener">consulta-la</a>)
                        <?php endif; ?>
                    </span>
                </label>
                <?php break;

            case 'radio':
            case 'lang':
            case 'checkboxes':
            case 'studies':
                $multi = !in_array($f['type'], ['radio', 'lang'], true);
                $selected = array_map('strval', $multi ? (array) $value : [(string) $value]);
                // Estudis: les opcions són els de l'àmbit del formulari (valor = codi Sigma)
                $opts = match ($f['type']) {
                    'studies' => $studies,
                    'lang' => \App\FormSchema::LANGS, // valor = codi d'idioma d'Odoo
                    default => array_combine($f['options'], $f['options']),
                }; ?>
                <fieldset<?= $aria ?>>
                    <legend><?= e($f['label']) ?><?= $req ? ' <span class="req" aria-hidden="true">*</span>' : '' ?></legend>
                    <?php foreach ($opts as $optValue => $opt): ?>
                        <label class="check">
                            <input type="<?= $multi ? 'checkbox' : 'radio' ?>" name="<?= $inputName . ($multi ? '[]' : '') ?>"
                                   value="<?= e((string) $optValue) ?>" <?= in_array((string) $optValue, $selected, true) ? 'checked' : '' ?><?= !$multi && $req ? ' required' : '' ?>>
                            <span><?= e($opt) ?></span>
                        </label>
                    <?php endforeach; ?>
                </fieldset>
                <?php break;

            default: ?>
                <label for="<?= e($id($name)) ?>"><?= e($f['label']) ?><?= $req ? ' <span class="req" aria-hidden="true">*</span>' : '' ?></label>
                <?php if ($f['type'] === 'textarea'): ?>
                    <textarea id="<?= e($id($name)) ?>" name="<?= $inputName ?>" rows="5" maxlength="5000"
                              placeholder="<?= e($f['placeholder']) ?>"<?= $reqAttr . $aria ?>><?= e($value) ?></textarea>
                <?php elseif ($f['type'] === 'select'): ?>
                    <select id="<?= e($id($name)) ?>" name="<?= $inputName ?>"<?= $reqAttr . $aria ?>>
                        <option value=""><?= e($f['placeholder'] ?: 'Selecciona una opció') ?></option>
                        <?php foreach ($f['options'] as $opt): ?>
                            <option value="<?= e($opt) ?>" <?= $value === $opt ? 'selected' : '' ?>><?= e($opt) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php else:
                    $autocomplete = ['email' => 'email', 'tel' => 'tel'][$f['type']] ?? 'on'; ?>
                    <input id="<?= e($id($name)) ?>" type="<?= e($f['type']) ?>" name="<?= $inputName ?>" value="<?= e($value) ?>"
                           placeholder="<?= e($f['placeholder']) ?>" autocomplete="<?= $autocomplete ?>"
                           <?= $f['type'] === 'number' ? 'step="any"' : 'maxlength="255"' ?><?= $reqAttr . $aria ?>>
                <?php endif; ?>
        <?php endswitch; ?>

            <?php if ($f['help'] !== ''): ?>
                <small class="help"><?= nl2br(e($f['help'])) ?></small>
            <?php endif; ?>
            <?php if ($error): ?>
                <small class="error" id="<?= e($id($name)) ?>-err"><?= e($error) ?></small>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
    </div>

    <p class="req-note"><span class="req">*</span> Camps obligatoris</p>
    <button type="submit" class="submit"><?= e($form['submit_label'] ?: 'Envia') ?></button>
</form>
