<?php
declare(strict_types=1);

namespace App\Controller;

use App\Areas;
use App\Csrf;
use App\Env;
use App\FormSchema;
use App\ContactService;
use App\Repo\Fairs;
use App\Repo\Forms;
use App\Repo\Submissions;

/** Formularis públics: /f/{slug}. No requereixen autenticació. */
final class PublicForm
{
    private const UTM_KEYS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'];

    /** Pàgina d'una fira (/fira/{slug}): es tria el formulari i després s'omple. */
    public function fair(string $slug): void
    {
        send_security_headers(Env::get('FORM_FRAME_ANCESTORS', '*'));
        header('Cache-Control: no-store');

        $fair = Fairs::findBySlug($slug);
        $forms = $fair && $fair['is_active'] ? Forms::byFair($fair['id'], true) : [];
        if ($forms === []) {
            http_response_code(404);
            render('public/unavailable', ['title' => 'Formulari no disponible'], 'public/layout');
            return;
        }
        if (count($forms) === 1) { // amb un sol formulari no cal triar
            redirect(path('/f/' . $forms[0]['slug']), 302);
        }
        // La tauleta desa la fira i tots els seus formularis per poder-los omplir sense connexió
        $precache = [path('/fira/' . $fair['slug'])];
        foreach ($forms as $f) {
            array_push($precache, path('/f/' . $f['slug']), path('/f/' . $f['slug']) . '?enviat=1');
        }
        render('public/fair', [
            'fair' => $fair, 'forms' => $forms, 'title' => $fair['name'], 'form' => ['slug' => 'fira-' . $fair['slug']],
            'precache' => $precache, 'offlineReady' => true,
        ], 'public/layout');
    }

    /** Pàgina de la fira activa del formulari, encara que només en tingui un (llavors redirigeix al formulari). */
    private function fairUrl(array $form): ?string
    {
        $fair = empty($form['fair_id']) ? null : Fairs::find($form['fair_id']);
        return $fair && $fair['is_active'] ? path('/fira/' . $fair['slug']) : null;
    }

    /** Pàgina de la fira a la qual es pot tornar des d'un formulari (només si n'hi ha més d'un per triar). */
    private function fairHome(array $form): ?string
    {
        if (empty($form['fair_id'])) {
            return null;
        }
        $fair = Fairs::find($form['fair_id']);
        return $fair && $fair['is_active'] && count(Forms::byFair($fair['id'], true)) > 1 ? path('/fira/' . $fair['slug']) : null;
    }

    public function handle(string $slug): void
    {
        send_security_headers(Env::get('FORM_FRAME_ANCESTORS', '*'));
        header('Cache-Control: no-store');

        $form = Forms::findBySlug($slug);
        // Enviament fet sense connexió que la tauleta envia ara (public/sw.js)
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_SERVER['HTTP_X_OFFLINE_SYNC'] ?? '') === '1') {
            $form === null
                ? json_response(['ok' => false, 'error' => 'Formulari inexistent'], 404)
                : $this->sync($form); // s'accepta encara que el formulari s'hagi desactivat després de la fira
        }
        if ($form === null || !$form['is_active']) {
            http_response_code(404);
            render('public/unavailable', ['title' => 'Formulari no disponible'], 'public/layout');
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->submit($form);
            return;
        }

        if (isset($_GET['enviat'])) {
            render('public/thanks', ['form' => $form, 'title' => $form['title'], 'home' => $this->fairHome($form)], 'public/layout');
            return;
        }

        $this->show($form, $this->prefill($form), [], null, [
            'referer' => mb_substr((string) ($_SERVER['HTTP_REFERER'] ?? ''), 0, 500),
            'utm' => $this->utmFrom($_GET),
        ]);
    }

    private function submit(array $form): void
    {
        $input = is_array($_POST['f'] ?? null) ? $_POST['f'] : [];
        $tracking = [
            'referer' => mb_substr((string) ($_POST['_ref'] ?? ''), 0, 500),
            'utm' => $this->utmFrom(is_array($_POST['_utm'] ?? null) ? $_POST['_utm'] : []),
        ];

        // Trampa per a bots: camp invisible que una persona mai no omple
        if (!empty($_POST['_hp'])) {
            redirect(path('/f/' . $form['slug']) . '?enviat=1');
        }

        // Ja rebut: la connexió va caure abans que arribés la resposta i la tauleta el torna a enviar
        $uid = $this->clientUid();
        if ($uid !== null && Submissions::idByClientUid($uid) !== null) {
            redirect(path('/f/' . $form['slug']) . '?enviat=1');
        }

        if (!Csrf::checkFormToken($form['id'], $_POST['_t'] ?? null)) {
            http_response_code(422);
            $this->show($form, $input, [], "No s'ha pogut enviar el formulari: ha caducat o s'ha enviat massa ràpid. Revisa les dades i torna-ho a provar.", $tracking);
            return;
        }

        $ipHash = hash_hmac('sha256', client_ip(), Env::require('APP_SECRET'));
        if (Submissions::countRecent($form['id'], $ipHash, 600) >= Env::int('FORM_RATE_LIMIT', 30)) {
            http_response_code(429);
            $this->show($form, $input, [], 'Has fet massa enviaments en poca estona. Espera uns minuts i torna-ho a provar.', $tracking);
            return;
        }

        [$data, $errors] = FormSchema::validate($form['fields'], $input, Areas::products($form['odoo']['area'] ?? null));
        if ($errors !== []) {
            http_response_code(422);
            $this->show($form, $input, $errors, 'Revisa els camps marcats.', $tracking);
            return;
        }

        $meta = $tracking + [
            'submitted_at' => now(),
            'user_agent' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 300),
        ];
        $id = $this->store($form, $data, $meta, $ipHash, $uid);
        // L'enviament ja és desat: si Odoo falla, es pot reintentar des del panell
        ContactService::send($id);

        if (!empty($form['redirect_url'])) {
            render('public/redirect', ['form' => $form, 'title' => $form['title']], 'public/layout');
            return;
        }
        redirect(path('/f/' . $form['slug']) . '?enviat=1');
    }

    /**
     * Rep un enviament que la tauleta va desar sense connexió. Respon en JSON: amb ok, la tauleta l'esborra de la cua;
     * amb un error, el conserva i el torna a provar més tard. Les dades no vàlides es desen igualment (estat «invalid»)
     * perquè no es perdin: ja no es pot demanar a la persona que les corregeixi.
     */
    private function sync(array $form): never
    {
        $input = is_array($_POST['f'] ?? null) ? $_POST['f'] : [];
        if (!empty($_POST['_hp'])) {
            json_response(['ok' => true]);
        }
        if (!Csrf::checkFormToken($form['id'], $_POST['_t'] ?? null, Csrf::SYNC_MAX_SECONDS)) {
            json_response(['ok' => false, 'error' => 'El formulari desat a la tauleta ha caducat (més de 30 dies).'], 422);
        }
        $uid = $this->clientUid();
        if ($uid === null) {
            json_response(['ok' => false, 'error' => "Falta l'identificador de l'enviament."], 422);
        }
        if (($id = Submissions::idByClientUid($uid)) !== null) {
            json_response(['ok' => true, 'id' => $id, 'duplicate' => true]);
        }

        $ipHash = hash_hmac('sha256', client_ip(), Env::require('APP_SECRET'));
        if (Submissions::countRecent($form['id'], $ipHash, 600) >= Env::int('FORM_SYNC_RATE_LIMIT', 1000)) {
            json_response(['ok' => false, 'error' => 'Massa enviaments: es tornarà a provar més tard.'], 429);
        }

        [$data, $errors] = FormSchema::validate($form['fields'], $input, Areas::products($form['odoo']['area'] ?? null));
        $meta = [
            'referer' => mb_substr((string) ($_POST['_ref'] ?? ''), 0, 500),
            'utm' => $this->utmFrom(is_array($_POST['_utm'] ?? null) ? $_POST['_utm'] : []),
            'submitted_at' => now(),
            'captured_at' => $this->capturedAt($_POST['_at'] ?? null),
            'offline' => true,
            'user_agent' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 300),
        ];
        $id = $this->store($form, $data, $meta, $ipHash, $uid);

        if ($errors !== []) {
            $labels = array_column($form['fields'], 'label', 'name');
            $lines = array_map(
                static fn (string $name, string $msg): string => ($labels[$name] ?? $name) . ": $msg",
                array_keys($errors),
                $errors
            );
            Submissions::markInvalid($id, "Enviament fet sense connexió amb dades no vàlides:\n" . implode("\n", $lines));
            json_response(['ok' => true, 'id' => $id, 'invalid' => true]);
        }
        ContactService::send($id); // si Odoo falla, el cron el reintenta
        json_response(['ok' => true, 'id' => $id]);
    }

    /** Desa l'enviament. Si un altre amb el mateix identificador s'hi ha avançat (doble enviament), retorna aquell. */
    private function store(array $form, array $data, array $meta, string $ipHash, ?string $uid): int
    {
        try {
            return Submissions::create($form['id'], $data, $meta, $ipHash, $uid);
        } catch (\PDOException $e) {
            $existing = $uid !== null ? Submissions::idByClientUid($uid) : null;
            if ($existing === null) {
                throw $e;
            }
            return $existing;
        }
    }

    /** Identificador de l'enviament generat al navegador (public/assets/form.js). */
    private function clientUid(): ?string
    {
        $uid = $_POST['_uid'] ?? null;
        return is_string($uid) && preg_match('/^[A-Za-z0-9-]{16,64}$/', $uid) ? $uid : null;
    }

    /** Hora en què es va omplir el formulari a la tauleta (ISO 8601), en hora local del servidor. */
    private function capturedAt(mixed $value): ?string
    {
        if (!is_string($value) || $value === '' || strlen($value) > 40) {
            return null;
        }
        try {
            $date = new \DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
        return $date->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
    }

    private function show(array $form, array $values, array $errors, ?string $generalError, array $tracking): void
    {
        render('public/form', [
            'form' => $form,
            'title' => $form['title'],
            'values' => $values,
            'errors' => $errors,
            'generalError' => $generalError,
            'token' => Csrf::formToken($form['id']),
            'studies' => Areas::products($form['odoo']['area'] ?? null),
            'home' => $this->fairHome($form),
            'tracking' => $tracking,
            // Per poder-lo omplir sense connexió: el formulari, la pàgina de gràcies i la de la fira
            'precache' => array_values(array_filter([
                path('/f/' . $form['slug']),
                path('/f/' . $form['slug']) . '?enviat=1',
                $this->fairUrl($form),
            ])),
        ], 'public/layout');
    }

    /** Valors inicials: els camps ocults es poden emplenar des de la URL (?nom_camp=valor). */
    private function prefill(array $form): array
    {
        $values = [];
        foreach ($form['fields'] as $f) {
            if ($f['type'] === 'hidden') {
                $q = $_GET[$f['name']] ?? null;
                $values[$f['name']] = is_string($q) && $q !== '' ? mb_substr($q, 0, 255) : $f['default'];
            } elseif ($f['default'] !== '') {
                $values[$f['name']] = $f['default'];
            }
        }
        return $values;
    }

    private function utmFrom(array $source): array
    {
        $utm = [];
        foreach (self::UTM_KEYS as $key) {
            if (isset($source[$key]) && is_string($source[$key]) && $source[$key] !== '') {
                $utm[$key] = mb_substr($source[$key], 0, 200);
            }
        }
        return $utm;
    }
}
