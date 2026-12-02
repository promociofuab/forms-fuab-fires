<?php
declare(strict_types=1);

namespace App\Controller;

use App\Auth;
use App\Csrf;
use App\FormSchema;
use App\LeadService;
use App\OdooClient;
use App\Repo\Forms;
use App\Repo\Submissions;

/** Panell de gestió (/admin), protegit per l'SSO de la UAB. */
final class Admin
{
    private const PER_PAGE = 50;
    private const CATALOG_TTL = 600;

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
                'lead_type' => ($in['lead_type'] ?? '') === 'opportunity' ? 'opportunity' : 'lead',
                'team_id' => (int) ($in['team_id'] ?? 0),
                'user_id' => (int) ($in['user_id'] ?? 0),
                'tag_ids' => array_values(array_filter(array_map('intval', (array) ($in['tag_ids'] ?? [])))),
                'source_id' => (int) ($in['source_id'] ?? 0),
                'medium_id' => (int) ($in['medium_id'] ?? 0),
                'campaign_id' => (int) ($in['campaign_id'] ?? 0),
                'name_template' => trim((string) ($in['name_template'] ?? '')),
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
                $field('nom', 'Nom', 'text', true, 'contact_name', 'half'),
                $field('cognoms', 'Cognoms', 'text', true, 'contact_name', 'half'),
                $field('email', 'Correu electrònic', 'email', true, 'email_from', 'half'),
                $field('telefon', 'Telèfon', 'tel', false, 'phone', 'half'),
                $field('consentiment', "Accepto la política de privacitat", 'consent', true, ''),
            ],
            'odoo' => ['env' => OdooClient::envName(), 'lead_type' => 'lead', 'tag_ids' => [], 'name_template' => '{form} - {contact_name}'],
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
        $result = LeadService::send($id);
        $result['ok']
            ? flash('ok', "Lead creat a Odoo (ID {$result['lead_id']}).")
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
            try { // Odoo 18 prefereix has_access(); fins a Odoo 17 només hi ha check_access_rights()
                $info['can_create'] = (bool) $client->executeKw('crm.lead', 'has_access', ['create']);
            } catch (\Throwable) {
                $info['can_create'] = (bool) $client->executeKw('crm.lead', 'check_access_rights', ['create'], ['raise_exception' => false]);
            }
        } catch (\Throwable $e) {
            $info['error'] = $e->getMessage();
        }
        $this->view('odoo', ['title' => 'Connexió amb Odoo', 'info' => $info]);
    }

    /** Llistes d'Odoo per a l'editor (equips, comercials, etiquetes, UTM i camps de crm.lead). */
    private function catalog(): void
    {
        $env = OdooClient::envName();
        $cacheFile = APP_ROOT . "/data/catalog-$env.json";
        if (empty($_GET['refresh']) && is_file($cacheFile) && filemtime($cacheFile) > time() - self::CATALOG_TTL) {
            json_response(json_decode((string) file_get_contents($cacheFile), true));
        }
        try {
            $c = OdooClient::fromEnv();
            $fields = [];
            foreach ($c->fieldsGet('crm.lead') as $name => $def) {
                if (empty($def['readonly']) && in_array($def['type'], ['char', 'text', 'html', 'boolean', 'integer', 'float', 'date', 'selection'], true)) {
                    $fields[] = ['name' => $name, 'label' => $def['string'], 'type' => $def['type']];
                }
            }
            usort($fields, static fn ($a, $b) => strcmp($a['label'], $b['label']));
            $catalog = [
                'env' => $env,
                'teams' => $c->searchRead('crm.team'),
                'users' => $c->searchRead('res.users', [['share', '=', false]], ['id', 'name'], 1000),
                'tags' => $c->searchRead('crm.tag'),
                'sources' => $c->searchRead('utm.source', [], ['id', 'name'], 1000),
                'mediums' => $c->searchRead('utm.medium', [], ['id', 'name'], 1000),
                'campaigns' => $c->searchRead('utm.campaign', [], ['id', 'name'], 1000),
                'lead_fields' => $fields,
            ];
            file_put_contents($cacheFile, json_encode($catalog, JSON_UNESCAPED_UNICODE), LOCK_EX);
            json_response($catalog);
        } catch (\Throwable $e) {
            json_response(['error' => $e->getMessage()], 502);
        }
    }
}
