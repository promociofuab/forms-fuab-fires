<?php
declare(strict_types=1);

namespace App;

use App\Repo\Forms;
use App\Repo\Submissions;

/**
 * Envia (o reenvia) un enviament desat a Odoo com a contacte (res.partner):
 * si ja hi ha un contacte amb el mateix correu, l'actualitza sense trepitjar dades; si no, en crea un.
 */
final class ContactService
{
    public const MODEL = 'res.partner';

    /** Etiqueta pare (res.partner.category) de les etiquetes de fira. Ha d'existir a Odoo (PRE: ID 3, PRO: ID 7). */
    public const FAIRS_TAG = 'Fires';

    /** @return array{ok: bool, odoo_id: ?int, action: ?string, error: ?string} */
    public static function send(int $submissionId): array
    {
        $submission = Submissions::find($submissionId);
        if ($submission === null) {
            return ['ok' => false, 'odoo_id' => null, 'action' => null, 'error' => 'Enviament inexistent'];
        }
        $form = Forms::find((int) $submission['form_id']);
        if ($form === null) {
            return ['ok' => false, 'odoo_id' => null, 'action' => null, 'error' => 'Formulari inexistent'];
        }

        $env = OdooClient::envName();
        try {
            [$id, $action] = self::upsert(OdooClient::fromEnv(), $form, $submission['data']);
            Submissions::markSent($submissionId, $env, $id, $action);
            return ['ok' => true, 'odoo_id' => $id, 'action' => $action, 'error' => null];
        } catch (\Throwable $e) {
            error_log("[odoo] enviament $submissionId: " . $e->getMessage());
            Submissions::markError($submissionId, $env, $e->getMessage());
            return ['ok' => false, 'odoo_id' => null, 'action' => null, 'error' => $e->getMessage()];
        }
    }

    /** @return array{0: int, 1: string} [id del contacte, 'created' | 'updated'] */
    public static function upsert(OdooClient $client, array $form, array $data): array
    {
        $cfg = $form['odoo'];
        $vals = ContactMapper::values($form, $data);
        $email = (string) ($vals['email'] ?? '');
        if ($email === '') {
            throw new OdooException("L'enviament no té correu electrònic: cal un camp mapat a «email».");
        }

        $area = Areas::get($cfg['area'] ?? null);
        if ($area === null) {
            throw new OdooException("El formulari no té àmbit (Turisme, Seguretat o CFGS): configura'l al panell.");
        }
        $subtypeIds = array_values(array_filter(array_map('intval', (array) ($cfg['contact_subtype_ids'] ?? []))));
        if (!Areas::allows((string) $cfg['area'], $subtypeIds)) {
            throw new OdooException("El subtipus de contacte no és vàlid per a l'àmbit {$area['label']}: revisa el formulari.");
        }
        $visionIds = self::visionIds($client, $area['visions']);
        $typeIds = self::typesOf($client, $subtypeIds);
        $cfg['product_ids'] = self::productIds($client, self::studiesOf($form, $data));
        $lang = self::langOf($form, $data);
        $fair = self::fairOf($form, $data);
        if ($fair !== '') {
            $cfg['category_ids'] = [...(array) ($cfg['category_ids'] ?? []), self::fairTagId($client, $fair)];
        }
        $fields = array_values(array_unique(array_merge(
            ['id', 'contact_type', 'contact_subtype', 'category_id', 'product_ids', 'origin_contact', 'lang'],
            array_keys($vals)
        )));
        $existing = $client->searchRead(
            self::MODEL,
            [['email', '=ilike', ContactMapper::escapeLike($email)]],
            $fields,
            1,
            'id asc'
        );

        if ($existing === []) {
            $extras = ContactMapper::createExtras($cfg, $typeIds);
            if ($lang !== '') { // la tria de la persona preval sobre l'idioma per defecte del formulari
                $extras['lang'] = $lang;
            }
            $id = $client->create(self::MODEL, $vals + $extras);
            $action = 'created';
        } else {
            $id = (int) $existing[0]['id'];
            $update = ContactMapper::updateValues($cfg, $typeIds, $vals, $existing[0]);
            // Excepció a «sense trepitjar»: la persona acaba de dir en quina llengua vol la informació
            if ($lang !== '' && ($existing[0]['lang'] ?? null) !== $lang) {
                $update['lang'] = $lang;
            }
            if ($update !== []) {
                $client->write(self::MODEL, [$id], $update);
            }
            $action = 'updated';
        }
        self::ensureVisions($client, $id, $visionIds);
        return [$id, $action];
    }

    /** IDs de les visions indicades pel nom (uab.vision); totes han d'existir a l'entorn actiu. */
    public static function visionIds(OdooClient $client, array $names): array
    {
        $rows = $client->searchRead('uab.vision', [['name', 'in', array_values($names)]], ['id', 'name']);
        $missing = array_diff($names, array_column($rows, 'name'));
        if ($missing !== []) {
            throw new OdooException('No existeix a Odoo la visió: ' . implode(', ', $missing) . '.');
        }
        return array_map('intval', array_column($rows, 'id'));
    }

    /** Idioma triat a l'enviament (camp de tipus «lang»), o '' si el formulari no en té o no s'ha triat. */
    public static function langOf(array $form, array $data): string
    {
        foreach ($form['fields'] as $f) {
            if ($f['type'] === FormSchema::LANG) {
                $lang = (string) ($data[$f['name']] ?? '');
                return isset(FormSchema::LANGS[$lang]) ? $lang : '';
            }
        }
        return '';
    }

    /** Nom de la fira de l'enviament (camp de tipus «fair»), o '' si el formulari no en té. */
    public static function fairOf(array $form, array $data): string
    {
        foreach ($form['fields'] as $f) {
            if ($f['type'] === FormSchema::FAIR) {
                return trim((string) ($data[$f['name']] ?? $f['default']));
            }
        }
        return '';
    }

    /**
     * ID de l'etiqueta de la fira, filla de «Fires»; si encara no existeix, la crea.
     * Es busca pel nom perquè els IDs són diferents a PRE i PRO.
     */
    public static function fairTagId(OdooClient $client, string $name): int
    {
        $model = 'res.partner.category';
        $parent = $client->searchRead($model, [['name', '=', self::FAIRS_TAG], ['parent_id', '=', false]], ['id'], 1, 'id asc');
        if ($parent === []) {
            throw new OdooException("No existeix a Odoo l'etiqueta pare «" . self::FAIRS_TAG . "» per a les etiquetes de fira.");
        }
        $parentId = (int) $parent[0]['id'];
        $tag = $client->searchRead($model, [['name', '=', $name], ['parent_id', '=', $parentId]], ['id'], 1, 'id asc');
        return $tag !== [] ? (int) $tag[0]['id'] : $client->create($model, ['name' => $name, 'parent_id' => $parentId]);
    }

    /** Codis Sigma dels estudis marcats a l'enviament (camps de tipus «studies»). */
    public static function studiesOf(array $form, array $data): array
    {
        $codes = [];
        foreach ($form['fields'] as $f) {
            if ($f['type'] === FormSchema::STUDIES && is_array($data[$f['name']] ?? null)) {
                array_push($codes, ...array_map('strval', $data[$f['name']]));
            }
        }
        return array_values(array_unique($codes));
    }

    /**
     * IDs de producte (product.template) per codi Sigma a l'entorn actiu. Els IDs no coincideixen entre PRE i PRO,
     * i hi pot haver còpies antigues: es prefereix el producte vigent (uab_active) i, després, el més antic.
     */
    public static function productIds(OdooClient $client, array $codes): array
    {
        if ($codes === []) {
            return [];
        }
        $rows = $client->searchRead('product.template', [['sigma_id', 'in', $codes]], ['id', 'sigma_id', 'uab_active'], 0, 'id asc');
        $byCode = [];
        foreach ($rows as $row) {
            $code = (string) $row['sigma_id'];
            if (!isset($byCode[$code]) || (!$byCode[$code]['uab_active'] && $row['uab_active'])) {
                $byCode[$code] = $row;
            }
        }
        $missing = array_diff($codes, array_map('strval', array_keys($byCode)));
        if ($missing !== []) {
            throw new OdooException("No existeix a Odoo cap producte amb el codi Sigma: " . implode(', ', $missing) . '.');
        }
        return array_map(static fn (string $code): int => (int) $byCode[$code]['id'], $codes);
    }

    /** Tipus de contacte (uab.tipo.contacto) dels subtipus indicats, que han d'existir a Odoo. */
    private static function typesOf(OdooClient $client, array $subtypeIds): array
    {
        $rows = (array) $client->executeKw('uab.subtipo.contacto', 'read', [$subtypeIds], ['fields' => ['type_id']]);
        if (count($rows) !== count($subtypeIds)) {
            throw new OdooException('Algun subtipus de contacte del formulari no existeix a Odoo.');
        }
        $types = [];
        foreach ($rows as $row) {
            if (!empty($row['type_id'][0])) {
                $types[] = (int) $row['type_id'][0];
            }
        }
        return array_values(array_unique($types));
    }

    /** Garanteix que el contacte porta totes les visions de l'àmbit (sense treure'n cap altra). */
    private static function ensureVisions(OdooClient $client, int $partnerId, array $visionIds): void
    {
        $row = $client->executeKw(self::MODEL, 'read', [[$partnerId]], ['fields' => ['vision_ids']])[0] ?? [];
        $current = array_map('intval', (array) ($row['vision_ids'] ?? []));
        if (array_diff($visionIds, $current) !== []) {
            $merged = array_values(array_unique([...$current, ...$visionIds]));
            $client->write(self::MODEL, [$partnerId], ['vision_ids' => [[6, 0, $merged]]]);
        }
    }
}
