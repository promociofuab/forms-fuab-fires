<?php
declare(strict_types=1);

namespace App;

/** Converteix un enviament de formulari en els valors d'un contacte (res.partner) d'Odoo. */
final class ContactMapper
{
    /** Camps de res.partner que identifiquen la persona (cal mapar-ne almenys un). */
    public const NAME_FIELDS = ['firstname', 'lastname', 'lastname2', 'name'];

    /**
     * Valors dels camps mapats. Diversos camps cap al mateix camp d'Odoo s'hi concatenen.
     * Les respostes sense camp d'Odoo no s'envien.
     */
    public static function values(array $form, array $data): array
    {
        $vals = [];
        foreach ($form['fields'] as $f) {
            $target = $f['odoo_field'] ?? '';
            if ($target === '' || !array_key_exists($f['name'], $data)) {
                continue;
            }
            $value = $data[$f['name']];
            if (in_array($f['type'], ['checkbox', 'consent'], true)) {
                $vals[$target] = (bool) $value;
                continue;
            }
            $value = trim(FormSchema::display($f, $value));
            if ($value === '') {
                continue;
            }
            $vals[$target] = isset($vals[$target]) && is_string($vals[$target]) ? $vals[$target] . ' ' . $value : $value;
        }
        if (isset($vals['email']) && is_string($vals['email'])) {
            $vals['email'] = mb_strtolower($vals['email']);
        }
        return $vals;
    }

    /**
     * Relacions many2many que el formulari assigna: [camp de res.partner => ids].
     * 'product_ids' són els estudis marcats a l'enviament, ja resolts a IDs de product.template.
     * El mòdul UAB exigeix tipus (contact_type) i subtipus (contact_subtype) alhora;
     * els tipus es dedueixen dels subtipus triats ($typeIds).
     */
    public static function relations(array $cfg, array $typeIds): array
    {
        return array_filter([
            'contact_type' => self::ids($typeIds),
            'contact_subtype' => self::ids($cfg['contact_subtype_ids'] ?? []),
            'category_id' => self::ids($cfg['category_ids'] ?? []),
            'product_ids' => self::ids($cfg['product_ids'] ?? []),
        ]);
    }

    /** Valors fixos del formulari per a un contacte nou (tipus, subtipus, origen, etiquetes, idioma). */
    public static function createExtras(array $cfg, array $typeIds): array
    {
        $extras = [];
        foreach (self::relations($cfg, $typeIds) as $field => $ids) {
            $extras[$field] = [[6, 0, $ids]];
        }
        if (!empty($cfg['origin_contact_id'])) {
            $extras['origin_contact'] = (int) $cfg['origin_contact_id'];
        }
        if (!empty($cfg['lang'])) {
            $extras['lang'] = (string) $cfg['lang'];
        }
        return $extras;
    }

    /**
     * Canvis per a un contacte existent sense trepitjar res: només s'omplen camps buits
     * i s'afegeixen (mai no es treuen) tipus, subtipus, etiquetes i productes.
     *
     * @param array $existing registre llegit d'Odoo (camps de $vals + contact_type, contact_subtype, category_id, product_ids, origin_contact)
     */
    public static function updateValues(array $cfg, array $typeIds, array $vals, array $existing): array
    {
        $update = [];
        foreach ($vals as $field => $value) {
            if ($field !== 'email' && self::isEmpty($existing[$field] ?? null)) {
                $update[$field] = $value;
            }
        }
        // S'envia sempre la llista completa (actuals + nous) amb l'ordre (6, 0, ids): el mòdul UAB
        // interpreta l'ordre "afegeix" (4, id) de contact_subtype com una substitució i esborraria
        // els subtipus que el contacte ja tenia (verificat a Mercuri PRE).
        $relations = self::relations($cfg, $typeIds);
        $merged = [];
        $changed = [];
        foreach ($relations as $field => $ids) {
            $current = self::ids($existing[$field] ?? []);
            $merged[$field] = array_values(array_unique(array_merge($current, $ids)));
            $changed[$field] = array_diff($ids, $current) !== [];
        }
        // Tipus i subtipus van junts: si cal afegir-ne algun, s'envien tots dos camps
        if (!empty($changed['contact_type']) || !empty($changed['contact_subtype'])) {
            foreach (['contact_type', 'contact_subtype'] as $field) {
                if (isset($merged[$field])) {
                    $update[$field] = [[6, 0, $merged[$field]]];
                }
            }
        }
        foreach (['category_id', 'product_ids'] as $field) {
            if (!empty($changed[$field])) {
                $update[$field] = [[6, 0, $merged[$field]]];
            }
        }
        if (!empty($cfg['origin_contact_id']) && self::isEmpty($existing['origin_contact'] ?? null)) {
            $update['origin_contact'] = (int) $cfg['origin_contact_id'];
        }
        return $update;
    }

    /** Escapa els comodins de LIKE perquè la cerca per correu sigui exacta (sense distingir majúscules). */
    public static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    private static function isEmpty(mixed $value): bool
    {
        return $value === null || $value === false || $value === '' || $value === [];
    }

    private static function ids(mixed $ids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', (array) $ids))));
    }
}
