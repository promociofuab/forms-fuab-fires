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

        $visionId = self::visionId($client);
        $typeIds = self::typesOf($client, $cfg['contact_subtype_ids'] ?? [], $visionId);
        $fields = array_values(array_unique(array_merge(
            ['id', 'contact_type', 'contact_subtype', 'category_id', 'origin_contact'],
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
            $id = $client->create(self::MODEL, $vals + ContactMapper::createExtras($cfg, $typeIds));
            $action = 'created';
        } else {
            $id = (int) $existing[0]['id'];
            $update = ContactMapper::updateValues($cfg, $typeIds, $vals, $existing[0]);
            if ($update !== []) {
                $client->write(self::MODEL, [$id], $update);
            }
            $action = 'updated';
        }
        self::ensureVision($client, $id, $visionId);
        return [$id, $action];
    }

    /** Nom de la visió que han de dur tots els contactes de l'eina (uab.vision). */
    public static function visionName(): string
    {
        return Env::get('ODOO_CONTACT_VISION', 'FUAB');
    }

    /** ID de la visió obligatòria a l'entorn d'Odoo actiu. */
    public static function visionId(OdooClient $client): int
    {
        $rows = $client->searchRead('uab.vision', [['name', '=', self::visionName()]], ['id'], 1);
        if ($rows === []) {
            throw new OdooException('No existeix la visió «' . self::visionName() . "» a Odoo (ODOO_CONTACT_VISION).");
        }
        return (int) $rows[0]['id'];
    }

    /**
     * Comprova que tots els subtipus existeixen i pertanyen a la visió obligatòria.
     *
     * @return list<string> errors (buit si tot és correcte)
     */
    public static function checkSubtypes(OdooClient $client, array $subtypeIds, int $visionId): array
    {
        $subtypeIds = array_values(array_unique(array_filter(array_map('intval', $subtypeIds))));
        $rows = $subtypeIds === [] ? [] : (array) $client->executeKw(
            'uab.subtipo.contacto', 'read', [$subtypeIds], ['fields' => ['name', 'vision_ids']]
        );
        $errors = [];
        $found = array_column($rows, 'id');
        foreach (array_diff($subtypeIds, $found) as $missing) {
            $errors[] = "El subtipus de contacte #$missing no existeix a Odoo.";
        }
        foreach ($rows as $row) {
            if (!in_array($visionId, (array) $row['vision_ids'], true)) {
                $errors[] = "El subtipus «{$row['name']}» no és de la visió " . self::visionName() . '.';
            }
        }
        return $errors;
    }

    /** Tipus de contacte (uab.tipo.contacto) dels subtipus indicats, que han de ser de la visió obligatòria. */
    private static function typesOf(OdooClient $client, array $subtypeIds, int $visionId): array
    {
        $subtypeIds = array_values(array_filter(array_map('intval', $subtypeIds)));
        if ($subtypeIds === []) {
            throw new OdooException('El formulari no té cap subtipus de contacte configurat.');
        }
        $errors = self::checkSubtypes($client, $subtypeIds, $visionId);
        if ($errors !== []) {
            throw new OdooException(implode(' ', $errors) . ' Revisa la configuració del formulari.');
        }
        $rows = (array) $client->executeKw('uab.subtipo.contacto', 'read', [$subtypeIds], ['fields' => ['type_id']]);
        $types = [];
        foreach ($rows as $row) {
            if (!empty($row['type_id'][0])) {
                $types[] = (int) $row['type_id'][0];
            }
        }
        return array_values(array_unique($types));
    }

    /** Garanteix que el contacte porta la visió obligatòria (sense treure'n cap altra). */
    private static function ensureVision(OdooClient $client, int $partnerId, int $visionId): void
    {
        $row = $client->executeKw(self::MODEL, 'read', [[$partnerId]], ['fields' => ['vision_ids']])[0] ?? [];
        $current = array_map('intval', (array) ($row['vision_ids'] ?? []));
        if (!in_array($visionId, $current, true)) {
            $client->write(self::MODEL, [$partnerId], ['vision_ids' => [[6, 0, array_values(array_unique([...$current, $visionId]))]]]);
        }
    }
}
