<?php
declare(strict_types=1);

namespace App\Controller;

use App\Auth;
use App\Csrf;
use App\FormSchema;
use App\ContactMapper;
use App\ContactService;
use App\OdooClient;
use App\Repo\Forms;
use App\Repo\Submissions;

/** Panell de gestió (/admin), protegit per l'SSO de la UAB. */
final class Admin
{
    private const PER_PAGE = 50;
    private const CATALOG_TTL = 600;

    /** Idiomes de contacte disponibles a Mercuri (res.partner.lang). */
    public const LANGS = ['ca_ES' => 'Català', 'es_ES' => 'Castellà', 'en_GB' => 'Anglès'];

    private array $user;

    public function dispatch(string $method, string $path): void
    {
        send_security_headers("'none'");
        header('Cache-Control: no-store');
        $this->user = Auth::requireAdmin();

        if ($method === 'POST') {
            Csrf::check();
        }

        $routes = [
            ['GET', '#^/admin$#', 'forms'],
            ['GET', '#^/admin/forms/new$#', 'edit'],
            ['POST', '#^/admin/forms/new$#', 'save'],
            ['GET', '#^/admin/forms/(\d+)$#', 'edit'],
            ['POST', '#^/admin/forms/(\d+)$#', 'save'],
            ['POST', '#^/admin/forms/(\d+)/duplicate$#', 'duplicate'],
            ['POST', '#^/admin/forms/(\d+)/delete$#', 'delete'],
            ['GET', '#^/admin/submissions$#', 'submissions'],
            ['GET', '#^/admin/submissions/(\d+)$#', 'submission'],
            ['POST', '#^/admin/submissions/(\d+)/retry$#', 'retry'],
            ['GET', '#^/admin/odoo$#', 'odoo'],
            ['GET', '#^/admin/api/catalog$#', 'catalog'],
        ];
        foreach ($routes as [$verb, $pattern, $action]) {
            if ($verb === $method && preg_match($pattern, $path, $m)) {
                $this->$action(...array_map('intval', array_slice($m, 1)));
                return;
            }
        }
        abort(404, 'Pàgina no trobada.');
    }

    private function view(string $template, array $vars): void
    {
        render('admin/' . $template, $vars + [
            'user' => $this->user,
            'odooEnv' => OdooClient::envName(),
            'flash' => flash(),
        ], 'admin/layout');
    }

    // ---- Formularis -------------------------------------------------------

    private function forms(): void
    {
        $this->view('forms', ['title' => 'Formularis', 'forms' => Forms::all()]);
    }

    private function edit(?int $id = null): void
    {
        $form = $id === null ? $this->blankForm() : Forms::find($id);
        if ($form === null) {
            abort(404, 'Formulari no trobat.');
        }
        $this->showEditor($form, []);
    }

    private function showEditor(array $form, array $errors): void
    {
        $this->view('form_edit', [
            'title' => isset($form['id']) ? 'Edita: ' . $form['title'] : 'Nou formulari',
            'form' => $form,
            'errors' => $errors,
        ]);
    }

    private function save(?int $id = null): void
    {
        if ($id !== null && Forms::find($id) === null) {
            abort(404, 'Formulari no trobat.');
        }
        $in = $_POST;
        $errors = [];

        $title = trim((string) ($in['title'] ?? ''));
        if ($title === '') {
            $errors[] = 'El títol és obligatori.';
        }
        $slug = slugify((string) (($in['slug'] ?? '') !== '' ? $in['slug'] : $title));
        if ($slug === '') {
            $errors[] = "L'adreça (slug) no és vàlida.";
        } elseif (Forms::slugExists($slug, $id)) {
            $errors[] = "Ja hi ha un formulari amb l'adreça «{$slug}».";
        }

        $rawFields = json_decode((string) ($in['fields_json'] ?? '[]'), true);
        [$fields, $fieldErrors] = FormSchema::normalize(is_array($rawFields) ? $rawFields : []);
        $errors = array_merge($errors, $fieldErrors);
        if ($fields === []) {
            $errors[] = 'Afegeix com a mínim un camp.';
        }
        $targets = array_column($fields, 'odoo_field');
        if (!in_array('email', $targets, true)) {
            $errors[] = "Cal un camp mapat al camp d'Odoo «email»: és el que identifica el contacte.";
        }
        if (array_intersect(ContactMapper::NAME_FIELDS, $targets) === []) {
            $errors[] = 'Cal com a mínim un camp mapat al nom del contacte (firstname, lastname, lastname2 o name).';
        }
        $subtypes = array_values(array_filter(array_map('intval', (array) ($in['contact_subtype_ids'] ?? []))));
        if ($subtypes === []) {
            $errors[] = 'Tria com a mínim un subtipus de contacte (és obligatori a Odoo).';
        } else {
            // Tots els contactes de l'eina han de dur la visió obligatòria (FUAB): es comprova a Odoo
            try {
                $client = OdooClient::fromEnv();
                $errors = array_merge($errors, ContactService::checkSubtypes($client, $subtypes, ContactService::visionId($client)));
            } catch (\Throwable $e) {
                $errors[] = "No s'han pogut comprovar els subtipus a Odoo: " . $e->getMessage();
            }
        }
        $lang = (string) ($in['lang'] ?? '');

        $redirectUrl = trim((string) ($in['redirect_url'] ?? ''));
        if ($redirectUrl !== '' && !preg_match('#^https?://#i', $redirectUrl)) {
            $errors[] = "L'URL de redirecció ha de començar per http:// o https://.";
        }
        $accent = (string) ($in['accent_color'] ?? '');

        $form = [
            'title' => $title,
            'slug' => $slug,
            'intro' => trim((string) ($in['intro'] ?? '')),
            'submit_label' => trim((string) ($in['submit_label'] ?? '')) ?: 'Envia',
            'success_message' => trim((string) ($in['success_message'] ?? '')),
            'redirect_url' => $redirectUrl,
            'accent_color' => preg_match('/^#[0-9a-f]{6}$/i', $accent) ? $accent : '',
            'is_active' => !empty($in['is_active']),
            'fields' => $fields,
            'odoo' => [
                'env' => OdooClient::envName(),
                'model' => ContactService::MODEL,
                'contact_subtype_ids' => $subtypes,
                'category_ids' => array_values(array_filter(array_map('intval', (array) ($in['category_ids'] ?? [])))),
                'origin_contact_id' => (int) ($in['origin_contact_id'] ?? 0),
                'lang' => isset(self::LANGS[$lang]) ? $lang : '',
            ],
        ];

        if ($errors !== []) {
            if ($id !== null) {
                $form['id'] = $id;
            }
            http_response_code(422);
            $this->showEditor($form, $errors);
            return;
        }

        $newId = Forms::save($form, $id, $this->user['username']);
        flash('ok', 'Formulari desat.');
        redirect(path('/admin/forms/' . $newId));
    }

    private function duplicate(int $id): void
    {
        $form = Forms::find($id) ?? abort(404, 'Formulari no trobat.');
        $base = $form['slug'] . '-copia';
        $slug = $base;
        for ($i = 2; Forms::slugExists($slug); $i++) {
            $slug = "$base-$i";
        }
        $form['slug'] = $slug;
        $form['title'] .= ' (còpia)';
        $form['is_active'] = false;
        $newId = Forms::save($form, null, $this->user['username']);
        flash('ok', 'Formulari duplicat. La còpia està desactivada fins que la revisis.');
        redirect(path('/admin/forms/' . $newId));
    }

    private function delete(int $id): void
    {
        $form = Forms::find($id) ?? abort(404, 'Formulari no trobat.');
        if (Submissions::countByForm($id) > 0) {
            flash('error', "«{$form['title']}» té enviaments desats i no es pot eliminar. Desactiva'l.");
            redirect(path('/admin/forms/' . $id));
        }
        Forms::delete($id);
        flash('ok', 'Formulari eliminat.');
        redirect(path('/admin'));
    }

    private function blankForm(): array
    {
        $field = static fn (string $name, string $label, string $type, bool $req, string $odoo, string $width = 'full') => [
            'name' => $name, 'label' => $label, 'type' => $type, 'required' => $req,
            'placeholder' => '', 'help' => '', 'options' => [], 'default' => '', 'url' => '',
            'width' => $width, 'odoo_field' => $odoo,
        ];
        return [
            'title' => '', 'slug' => '', 'intro' => '', 'submit_label' => 'Envia',
            'success_message' => "Gràcies! Hem rebut les teves dades i aviat ens posarem en contacte amb tu.",
            'redirect_url' => '', 'accent_color' => '', 'is_active' => true,
            'fields' => [
                $field('nom', 'Nom', 'text', true, 'firstname'),
                $field('cognom1', 'Primer cognom', 'text', true, 'lastname', 'half'),
                $field('cognom2', 'Segon cognom', 'text', false, 'lastname2', 'half'),
                $field('email', 'Correu electrònic', 'email', true, 'email', 'half'),
                $field('telefon', 'Telèfon', 'tel', false, 'phone', 'half'),
                $field('consentiment', "Accepto la política de privacitat", 'consent', true, ''),
            ],
            'odoo' => [
                'env' => OdooClient::envName(), 'model' => ContactService::MODEL,
                'contact_subtype_ids' => [], 'category_ids' => [], 'origin_contact_id' => 0, 'lang' => '',
            ],
        ];
    }

    // ---- Enviaments -------------------------------------------------------

    private function submissions(): void
    {
        $formId = (int) ($_GET['form'] ?? 0) ?: null;
        $status = isset($_GET['status']) && $_GET['status'] !== '' ? (string) $_GET['status'] : null;
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $result = Submissions::search($formId, $status, self::PER_PAGE, ($page - 1) * self::PER_PAGE);

        $this->view('submissions', [
            'title' => 'Enviaments',
            'rows' => $result['rows'],
            'total' => $result['total'],
            'page' => $page,
            'pages' => max(1, (int) ceil($result['total'] / self::PER_PAGE)),
            'forms' => Forms::all(),
            'formId' => $formId,
            'status' => $status,
        ]);
    }

    private function submission(int $id): void
    {
        $submission = Submissions::find($id) ?? abort(404, 'Enviament no trobat.');
        $this->view('submission', [
            'title' => 'Enviament #' . $id,
            's' => $submission,
            'form' => Forms::find($submission['form_id']),
        ]);
    }

    private function retry(int $id): void
    {
        Submissions::find($id) ?? abort(404, 'Enviament no trobat.');
        $result = ContactService::send($id);
        $result['ok']
            ? flash('ok', sprintf('Contacte %s a Odoo (ID %d).', $result['action'] === 'created' ? 'creat' : 'actualitzat', $result['odoo_id']))
            : flash('error', 'Odoo ha tornat a fallar: ' . $result['error']);
        redirect(path('/admin/submissions/' . $id));
    }

    // ---- Odoo -------------------------------------------------------------

    private function odoo(): void
    {
        $info = ['ok' => false];
        try {
            $client = OdooClient::fromEnv();
            $info += ['url' => $client->url, 'db' => $client->db, 'login' => $client->login];
            $info['version'] = $client->version()['server_version'] ?? '?';
            $info['uid'] = $client->uid();
            $info['ok'] = true;
            foreach (['create', 'write'] as $op) {
                try { // Odoo 18 prefereix has_access(); fins a Odoo 17 només hi ha check_access_rights()
                    $info["can_$op"] = (bool) $client->executeKw(ContactService::MODEL, 'has_access', [$op]);
                } catch (\Throwable) {
                    $info["can_$op"] = (bool) $client->executeKw(ContactService::MODEL, 'check_access_rights', [$op], ['raise_exception' => false]);
                }
            }
        } catch (\Throwable $e) {
            $info['error'] = $e->getMessage();
        }
        $this->view('odoo', ['title' => 'Connexió amb Odoo', 'info' => $info]);
    }

    /**
     * Subtipus de contacte de la visió obligatòria (FUAB), agrupats pel seu tipus.
     * Cada opció indica totes les visions del subtipus; els noms repetits dins d'un tipus porten l'ID.
     */
    private static function subtypeOptions(OdooClient $c): array
    {
        $visionId = ContactService::visionId($c);
        $visions = array_column($c->searchRead('uab.vision', [], ['id', 'name']), 'name', 'id');
        $rows = $c->searchRead('uab.subtipo.contacto', [['vision_ids', 'in', [$visionId]]], ['id', 'name', 'type_id', 'vision_ids'], 0, 'name');
        $count = [];
        foreach ($rows as $r) {
            $key = ($r['type_id'][0] ?? 0) . '|' . $r['name'];
            $count[$key] = ($count[$key] ?? 0) + 1;
        }
        $options = [];
        foreach ($rows as $r) {
            $dup = $count[($r['type_id'][0] ?? 0) . '|' . $r['name']] > 1;
            $names = array_map(static fn ($id) => $visions[$id] ?? "#$id", (array) $r['vision_ids']);
            $options[] = [
                'id' => $r['id'],
                'name' => $r['name'] . ($dup ? " (#{$r['id']})" : '') . ' · ' . implode(', ', $names),
                'group' => $r['type_id'][1] ?? 'Sense tipus',
            ];
        }
        usort($options, static fn ($a, $b) => [$a['group'], $a['name']] <=> [$b['group'], $b['name']]);
        return $options;
    }

    /** Llistes d'Odoo per a l'editor: subtipus i origen de contacte, etiquetes i camps de res.partner. */
    private function catalog(): void
    {
        $env = OdooClient::envName();
        $cacheFile = APP_ROOT . "/data/catalog-$env.json";
        if (empty($_GET['refresh']) && is_file($cacheFile) && filemtime($cacheFile) > time() - self::CATALOG_TTL) {
            $cached = json_decode((string) file_get_contents($cacheFile), true);
            if (($cached['vision'] ?? null) === ContactService::visionName()) { // ignora memòria cau antiga o d'una altra visió
                json_response($cached);
            }
        }
        try {
            $c = OdooClient::fromEnv();
            $fields = [];
            foreach ($c->fieldsGet(ContactService::MODEL) as $name => $def) {
                if (empty($def['readonly']) && in_array($def['type'], ['char', 'text', 'boolean', 'integer', 'float', 'date'], true)) {
                    $fields[] = ['name' => $name, 'label' => $def['string'], 'type' => $def['type']];
                }
            }
            usort($fields, static fn ($a, $b) => strcmp($a['label'], $b['label']));
            $catalog = [
                'env' => $env,
                'vision' => ContactService::visionName(),
                'contact_subtypes' => self::subtypeOptions($c),
                'origins' => $c->searchRead('uab.origin.contacto', [], ['id', 'name']),
                'partner_tags' => $c->searchRead('res.partner.category', [], ['id', 'name'], 1000),
                'contact_fields' => $fields,
            ];
            file_put_contents($cacheFile, json_encode($catalog, JSON_UNESCAPED_UNICODE), LOCK_EX);
            json_response($catalog);
        } catch (\Throwable $e) {
            json_response(['error' => $e->getMessage()], 502);
        }
    }
}
