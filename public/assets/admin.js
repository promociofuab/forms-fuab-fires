/* Editor de camps i càrrega de catàlegs d'Odoo per al panell de formularis. */
(function () {
    'use strict';

    var root = document.getElementById('fields');
    if (!root) return;

    var config = JSON.parse(document.getElementById('field-types').textContent);
    var fields = JSON.parse(document.getElementById('fields-data').textContent) || [];
    var editor = document.getElementById('form-editor');
    var output = document.getElementById('fields_json');

    // Els camps existents mantenen el nom intern; els nous el generen de l'etiqueta
    fields.forEach(function (f) { f._autoName = false; });

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function slugify(s) {
        return String(s).normalize('NFD').replace(/\p{M}/gu, '').toLowerCase()
            .replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').slice(0, 40);
    }

    function typeOptions(current) {
        return Object.keys(config.types).map(function (k) {
            return '<option value="' + k + '"' + (k === current ? ' selected' : '') + '>' + esc(config.types[k]) + '</option>';
        }).join('');
    }

    /** Estudis de l'àmbit triat, que són les opcions del camp «Estudis d'interès». */
    function studiesText() {
        var sel = document.getElementById('area');
        var area = sel && config.areas ? config.areas[sel.value] : null;
        if (!area) return 'tria l\'àmbit del formulari per veure quins estudis s\'hi mostren.';
        return Object.keys(area.products).map(function (k) { return area.products[k]; }).join(' · ') + ' (segons l\'àmbit ' + area.label + ').';
    }

    function rowHtml(f, i) {
        var hasOptions = config.withOptions.indexOf(f.type) !== -1;
        var isFair = f.type === 'fair';
        var isHidden = f.type === 'hidden' || isFair;
        var isCheck = f.type === 'checkbox' || f.type === 'consent';
        var isStudies = f.type === 'studies';
        var isLang = f.type === 'lang';
        var html = '' +
            '<div class="field-row-head">' +
            '  <span class="pos">' + (i + 1) + '</span>' +
            '  <span class="title">' + esc(f.label || '(sense etiqueta)') + '</span>' +
            '  <button type="button" class="btn btn-sm" data-act="up" title="Puja"' + (i === 0 ? ' disabled' : '') + '>↑</button>' +
            '  <button type="button" class="btn btn-sm" data-act="down" title="Baixa"' + (i === fields.length - 1 ? ' disabled' : '') + '>↓</button>' +
            '  <button type="button" class="btn btn-sm btn-danger" data-act="remove" title="Elimina">✕</button>' +
            '</div>' +
            '<div class="grid">' +
            '  <label class="span-2">Etiqueta <input type="text" data-k="label" value="' + esc(f.label) + '"></label>' +
            '  <label>Tipus <select data-k="type">' + typeOptions(f.type) + '</select></label>' +
            '  <label>Nom intern <input type="text" data-k="name" value="' + esc(f.name) + '" pattern="[a-z][a-z0-9_]*"></label>' +
            (isStudies || isFair || isLang
                ? '  <span class="muted small">' + (isFair
                    ? 'El contacte rep l\'etiqueta «Fires / nom de la fira»'
                    : isLang ? 'Desa l\'idioma triat a la fitxa del contacte (també si ja en tenia un)'
                    : 'Desa els estudis marcats als productes del contacte') + '</span>'
                : '  <label>Camp d\'Odoo <input type="text" data-k="odoo_field" list="odoo-fields" value="' + esc(f.odoo_field) + '" placeholder="(només a notes)"></label>');

        if (!isHidden) {
            html += '  <label>Amplada <select data-k="width">' +
                '<option value="full"' + (f.width !== 'half' ? ' selected' : '') + '>Sencera</option>' +
                '<option value="half"' + (f.width === 'half' ? ' selected' : '') + '>Mitja</option></select></label>';
            if (f.type !== 'consent') {
                html += '  <label class="checkbox-inline"><input type="checkbox" data-k="required"' + (f.required ? ' checked' : '') + '> Obligatori</label>';
            } else {
                html += '  <span></span>';
            }
            html += '  <span></span>';
        }
        if (isLang) {
            html += '  <label class="span-2">Opció marcada per defecte <select data-k="default"><option value="">— Cap —</option>' +
                Object.keys(config.langs).map(function (k) {
                    return '<option value="' + esc(k) + '"' + (f['default'] === k ? ' selected' : '') + '>' + esc(config.langs[k]) + '</option>';
                }).join('') + '</select></label>';
        }
        if (!isHidden && !isCheck && !isStudies && !isLang && f.type !== 'radio' && f.type !== 'checkboxes') {
            html += '  <label class="span-2">Text d\'exemple (placeholder) <input type="text" data-k="placeholder" value="' + esc(f.placeholder) + '"></label>';
        }
        if (isHidden || (!isCheck && !hasOptions && !isStudies && !isLang)) {
            html += '  <label class="span-2">' + (isFair ? 'Nom de la fira (fix: no es pot canviar des de la URL)'
                : isHidden ? 'Valor fix (es pot sobreescriure des de la URL)' : 'Valor per defecte') +
                ' <input type="text" data-k="default" value="' + esc(f['default']) + '"></label>';
        }
        if (f.type === 'consent') {
            html += '  <label class="span-2">Enllaç a la política de privacitat <input type="url" data-k="url" value="' + esc(f.url) + '" placeholder="https://"></label>';
        }
        if (isStudies) {
            html += '  <div class="span-4 muted small">Opcions: ' + esc(studiesText()) + '</div>';
        }
        if (hasOptions) {
            html += '  <label class="span-4">Opcions (una per línia) <textarea rows="4" data-k="options">' + esc((f.options || []).join('\n')) + '</textarea></label>';
        }
        if (!isHidden) {
            html += '  <label class="span-4">Text d\'ajuda <input type="text" data-k="help" value="' + esc(f.help) + '"></label>';
        }
        return html + '</div>';
    }

    function render() {
        root.innerHTML = '';
        fields.forEach(function (f, i) {
            var div = document.createElement('div');
            div.className = 'field-row';
            div.dataset.index = i;
            div.innerHTML = rowHtml(f, i);
            root.appendChild(div);
        });
    }

    root.addEventListener('input', function (ev) {
        var el = ev.target;
        var key = el.dataset.k;
        if (!key) return;
        var row = el.closest('.field-row');
        var f = fields[+row.dataset.index];

        if (key === 'required') f.required = el.checked;
        else if (key === 'options') f.options = el.value.split('\n');
        else f[key] = el.value;

        if (key === 'name') f._autoName = false;
        if (key === 'label') {
            row.querySelector('.title').textContent = el.value || '(sense etiqueta)';
            if (f._autoName) {
                f.name = slugify(el.value);
                row.querySelector('[data-k="name"]').value = f.name;
            }
        }
        if (key === 'type') render(); // canvia els controls visibles
    });

    root.addEventListener('click', function (ev) {
        var btn = ev.target.closest('button[data-act]');
        if (!btn) return;
        var i = +btn.closest('.field-row').dataset.index;
        var act = btn.dataset.act;
        if (act === 'remove') {
            if (!confirm('Eliminar el camp «' + (fields[i].label || '') + '»?')) return;
            fields.splice(i, 1);
        } else {
            var j = act === 'up' ? i - 1 : i + 1;
            var tmp = fields[i]; fields[i] = fields[j]; fields[j] = tmp;
        }
        render();
    });

    document.getElementById('add-field').addEventListener('click', function () {
        fields.push({
            name: '', label: '', type: 'text', required: false, placeholder: '', help: '',
            options: [], 'default': '', url: '', width: 'full', odoo_field: '', _autoName: true
        });
        render();
        var rows = root.querySelectorAll('.field-row');
        rows[rows.length - 1].querySelector('[data-k="label"]').focus();
    });

    editor.addEventListener('submit', function () {
        output.value = JSON.stringify(fields.map(function (f) {
            var copy = Object.assign({}, f);
            delete copy._autoName;
            copy.options = (copy.options || []).map(function (o) { return o.trim(); }).filter(Boolean);
            return copy;
        }));
    });

    render();

    // ---- Àmbit del formulari: determina els subtipus disponibles i les visions del contacte ----
    var areaSel = document.getElementById('area');
    var subtypeSel = document.getElementById('contact_subtype_id');
    if (areaSel && subtypeSel && config.areas) {
        areaSel.addEventListener('change', function () {
            var area = config.areas[areaSel.value];
            var info = document.getElementById('area-visions');
            render(); // les opcions del camp d'estudis depenen de l'àmbit
            if (!area) {
                subtypeSel.innerHTML = '<option value="">— Tria primer l\'àmbit —</option>';
                info.textContent = 'Determina les visions i els subtipus del contacte.';
                return;
            }
            var ids = Object.keys(area.subtypes);
            var html = ids.length > 1 ? '<option value="">— Tria el subtipus —</option>' : '';
            ids.forEach(function (id) {
                html += '<option value="' + esc(id) + '"' + (ids.length === 1 ? ' selected' : '') + '>' + esc(area.subtypes[id]) + '</option>';
            });
            subtypeSel.innerHTML = html;
            info.textContent = 'Visions del contacte: ' + area.visions.join(' + ');
        });
    }

    // ---- Catàlegs d'Odoo (origen de contacte, etiquetes, camps de res.partner) ----
    var status = document.getElementById('catalog-status');
    fetch(config.catalogUrl, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            if (data.error) throw new Error(data.error);
            document.querySelectorAll('select[data-catalog]').forEach(function (sel) {
                var items = data[sel.dataset.catalog] || [];
                var current = JSON.parse(sel.dataset.current || '[]');
                var html = sel.multiple ? '' : '<option value="">— Cap —</option>';
                var known = {};
                var group = null;
                items.forEach(function (it) {
                    known[it.id] = true;
                    if (it.group !== undefined && it.group !== group) { // opcions agrupades (p. ex. subtipus per tipus)
                        html += (group !== null ? '</optgroup>' : '') + '<optgroup label="' + esc(it.group) + '">';
                        group = it.group;
                    }
                    html += '<option value="' + it.id + '"' + (current.indexOf(it.id) !== -1 ? ' selected' : '') + '>' + esc(it.name) + '</option>';
                });
                if (group !== null) html += '</optgroup>';
                current.forEach(function (id) { // valors desats que ja no existeixen a Odoo
                    if (!known[id]) html += '<option value="' + id + '" selected>ID ' + id + ' (no trobat a Odoo)</option>';
                });
                sel.innerHTML = html;
            });
            if (data.contact_fields && data.contact_fields.length) {
                document.getElementById('odoo-fields').innerHTML = data.contact_fields.map(function (f) {
                    return '<option value="' + esc(f.name) + '">' + esc(f.label + ' (' + f.type + ')') + '</option>';
                }).join('');
            }
            status.textContent = 'Dades carregades d\'Odoo ' + String(data.env || '').toUpperCase() + '.';
        })
        .catch(function (err) {
            status.textContent = 'No s\'han pogut carregar les dades d\'Odoo: ' + err.message;
            status.style.color = '#b42318';
        });
})();
