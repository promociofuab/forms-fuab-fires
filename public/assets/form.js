/*
 * Pàgines públiques dels formularis:
 * - valida el formulari al navegador amb les mateixes regles que el servidor (src/FormSchema.php), perquè un
 *   enviament fet sense connexió no es pot corregir després;
 * - registra el service worker (public/sw.js), que permet omplir formularis sense connexió, i li demana que desi
 *   les pàgines de la fira;
 * - mostra quantes respostes queden pendents d'enviar i les envia quan torna la connexió.
 */
(function () {
    'use strict';

    var script = document.currentScript;
    var config = {
        sw: script && script.getAttribute('data-sw'),
        precache: [],
        ready: script && script.getAttribute('data-ready') === '1'
    };
    try {
        config.precache = JSON.parse((script && script.getAttribute('data-precache')) || '[]');
    } catch (e) { /* sense pàgines per desar */ }

    var sw = 'serviceWorker' in navigator && window.isSecureContext && window.parent === window && config.sw
        ? navigator.serviceWorker : null;

    // ---- Validació ---------------------------------------------------------------------------------------------

    var EMAIL = /^[^\s@]+@[^\s@.]+(\.[^\s@.]+)+$/;
    var TEL = /^\+?[0-9 ().\-]{6,20}$/;

    function message(field) {
        var type = field.getAttribute('data-type');
        var required = field.getAttribute('data-required') === '1';
        var checked = field.querySelector('input:checked');

        if (type === 'checkbox' || type === 'consent') {
            return required && !checked ? 'Cal marcar aquesta casella.' : null;
        }
        if (type === 'checkboxes' || type === 'studies') {
            if (!required || checked) return null;
            return type === 'studies' ? 'Selecciona com a mínim un estudi.' : 'Selecciona com a mínim una opció.';
        }
        if (type === 'radio' || type === 'lang') {
            return required && !checked ? 'Aquest camp és obligatori.' : null;
        }
        var input = field.querySelector('input, textarea, select');
        if (!input) return null;
        var value = input.value.trim();
        if (value === '') {
            return required ? 'Aquest camp és obligatori.' : null;
        }
        var max = type === 'textarea' ? 5000 : 255;
        if (value.length > max) return 'El text és massa llarg (màxim ' + max + ' caràcters).';
        if (type === 'email' && (!EMAIL.test(value) || value.indexOf('..') !== -1)) return 'Escriu una adreça de correu vàlida.';
        if (type === 'tel' && !TEL.test(value)) return 'Escriu un telèfon vàlid.';
        if (type === 'number' && !/^[+-]?(\d+([.,]\d*)?|[.,]\d+)([eE][+-]?\d+)?$/.test(value)) return 'Escriu un número.';
        if (type === 'date' && !/^\d{4}-\d{2}-\d{2}$/.test(value)) return 'Escriu una data vàlida.';
        return null;
    }

    function clearErrors(form) {
        Array.prototype.forEach.call(form.querySelectorAll('.field'), function (field) {
            field.classList.remove('has-error');
            Array.prototype.forEach.call(field.querySelectorAll('small.error'), function (el) { el.remove(); });
            Array.prototype.forEach.call(field.querySelectorAll('[aria-invalid]'), function (el) {
                el.removeAttribute('aria-invalid');
                el.removeAttribute('aria-describedby');
            });
        });
        var alert = document.querySelector('.alert.js-alert');
        if (alert) alert.remove();
    }

    function showAlert(form, text) {
        var alert = document.querySelector('.alert');
        if (!alert) {
            alert = document.createElement('div');
            alert.className = 'alert js-alert';
            alert.setAttribute('role', 'alert');
            form.parentNode.insertBefore(alert, form);
        }
        alert.textContent = text;
    }

    function validate(form) {
        clearErrors(form);
        var first = null;
        Array.prototype.forEach.call(form.querySelectorAll('.field[data-name]'), function (field) {
            var msg = message(field);
            if (!msg) return;
            var id = 'f-' + field.getAttribute('data-name') + '-err';
            var target = field.querySelector('fieldset') || field.querySelector('input, textarea, select');
            var small = document.createElement('small');
            small.className = 'error';
            small.id = id;
            small.textContent = msg;
            field.appendChild(small);
            field.classList.add('has-error');
            if (target) {
                target.setAttribute('aria-invalid', 'true');
                target.setAttribute('aria-describedby', id);
            }
            first = first || field;
        });
        if (first) {
            showAlert(form, 'Revisa els camps marcats.');
            first.scrollIntoView({ block: 'center' });
            var focusable = first.querySelector('input, textarea, select');
            if (focusable) focusable.focus({ preventScroll: true });
            return false;
        }
        return true;
    }

    function uid() {
        if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
        var bytes = new Uint8Array(16);
        crypto.getRandomValues(bytes);
        return Array.prototype.map.call(bytes, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
    }

    var form = document.querySelector('form[method="post"]');
    if (form) {
        var button = form.querySelector('.submit');
        var label = button ? button.textContent : '';
        form.addEventListener('submit', function (event) {
            if (button && button.disabled) {
                event.preventDefault();
                return;
            }
            if (!validate(form)) {
                event.preventDefault();
                return;
            }
            // Sense connexió i sense service worker, l'enviament es perdria: es conserva el que s'ha escrit
            if (!navigator.onLine && !(sw && sw.controller)) {
                event.preventDefault();
                showAlert(form, 'No hi ha connexió. Torna-ho a provar quan n\'hi hagi: les dades no s\'han esborrat.');
                return;
            }
            form.querySelector('[name="_uid"]').value = uid();
            form.querySelector('[name="_at"]').value = new Date().toISOString();
            if (button) {
                button.disabled = true;
                button.textContent = 'Enviant…';
            }
        });
        // Tornant enrere, el navegador pot restaurar la pàgina amb el botó desactivat
        window.addEventListener('pageshow', function () {
            if (button) {
                button.disabled = false;
                button.textContent = label;
            }
        });
    }

    // ---- Sense connexió ----------------------------------------------------------------------------------------

    if (!sw) return;

    var bar = document.getElementById('offline-bar');
    var state = { count: 0, rejected: 0, syncing: false, precached: null };

    function send(msg) {
        sw.ready.then(function (reg) {
            if (reg.active) reg.active.postMessage(msg);
        });
    }

    function render() {
        if (!bar) return;
        bar.textContent = '';
        if (state.count > 0) {
            var text = document.createElement('span');
            text.textContent = state.syncing
                ? 'Enviant les respostes pendents…'
                : (state.count === 1 ? '1 resposta pendent d\'enviar' : state.count + ' respostes pendents d\'enviar')
                    + (state.rejected > 0 ? ' (' + state.rejected + ' rebutjada' + (state.rejected > 1 ? 'des' : '')
                        + ' pel servidor: avisa l\'administrador)' : '');
            bar.appendChild(text);
            if (!state.syncing) {
                var retry = document.createElement('button');
                retry.type = 'button';
                retry.textContent = 'Envia ara';
                retry.addEventListener('click', function () {
                    state.syncing = true;
                    render();
                    send({ type: 'flush' });
                });
                bar.appendChild(retry);
            }
            bar.className = 'offline-bar is-pending';
            bar.hidden = false;
        } else if (config.ready && state.precached !== null) {
            bar.textContent = state.precached
                ? '✓ Preparat per funcionar sense connexió'
                : 'No s\'ha pogut desar tota la fira per funcionar sense connexió. Recarrega la pàgina amb connexió.';
            bar.className = 'offline-bar' + (state.precached ? '' : ' is-pending');
            bar.hidden = false;
        } else {
            bar.hidden = true;
        }
    }

    sw.addEventListener('message', function (event) {
        var data = event.data || {};
        if (data.type === 'queue') {
            var first = state.count === 0 && data.count > 0;
            state.count = data.count;
            state.rejected = data.rejected;
            state.syncing = data.syncing;
            render();
            if (first && navigator.onLine) send({ type: 'flush' });
        } else if (data.type === 'precached') {
            state.precached = data.ok;
            remember(data.ok);
            render();
        }
    });
    sw.startMessages();

    // A la fira, la pàgina d'inici es recarrega després de cada resposta: n'hi ha prou de desar-ho cada 10 minuts
    var PRECACHE_KEY = 'fuab-fires-precache:' + location.pathname;
    function recentlyPrecached() {
        try { return Date.now() - Number(localStorage.getItem(PRECACHE_KEY) || 0) < 600000; } catch (e) { return false; }
    }
    function remember(ok) {
        try { ok ? localStorage.setItem(PRECACHE_KEY, String(Date.now())) : localStorage.removeItem(PRECACHE_KEY); } catch (e) { /* res */ }
    }

    sw.register(config.sw).then(function () {
        send({ type: 'status' });
        if (!config.precache.length) return;
        if (recentlyPrecached()) {
            state.precached = true;
            render();
        } else if (navigator.onLine) {
            send({ type: 'precache', urls: config.precache });
        }
    }).catch(function () { /* sense funcionament sense connexió */ });

    // Quan torna la connexió, i de tant en tant (la wifi d'una fira va i ve sense avisar)
    window.addEventListener('online', function () { send({ type: 'flush' }); });
    setInterval(function () {
        if (state.count > 0 && !state.syncing) send({ type: 'flush' });
    }, 60000);
})();
