<?php
declare(strict_types=1);

namespace App;

/**
 * Àmbits dels formularis. Cada àmbit fixa les visions (uab.vision, per nom) que han de dur els contactes
 * i els subtipus de contacte (uab.subtipo.contacto) que es poden triar.
 *
 * Els IDs de subtipus són els mateixos a Mercuri PRE i PRO (verificat el 2026-12-02):
 *   35 Futurs estudiants CFGS (visió FUAB), 37 Futurs estudiants grau i 39 Futurs estudiants MU (visió PROMOCIÓ).
 * Hi ha duplicats recents (137 MU a PRE, 140 grau a PRO) que no s'han de fer servir.
 */
final class Areas
{
    private const FUTURS_ESTUDIANTS = [
        37 => 'Futur estudiant de grau',
        39 => 'Futur estudiant de màster',
    ];

    public const AREAS = [
        'turisme' => [
            'label' => 'Turisme',
            'visions' => ['FUAB', 'PROMOCIÓ'],
            'subtypes' => self::FUTURS_ESTUDIANTS,
        ],
        'seguretat' => [
            'label' => 'Seguretat',
            'visions' => ['FUAB', 'PROMOCIÓ'],
            'subtypes' => self::FUTURS_ESTUDIANTS,
        ],
        'cfgs' => [
            'label' => 'CFGS',
            'visions' => ['FUAB'],
            'subtypes' => [35 => 'Futur estudiant de CFGS'],
        ],
    ];

    public static function get(?string $key): ?array
    {
        return self::AREAS[(string) $key] ?? null;
    }

    public static function label(?string $key): string
    {
        return self::get($key)['label'] ?? 'Sense àmbit';
    }

    /** Comprova que els subtipus són dels permesos per a l'àmbit. */
    public static function allows(string $key, array $subtypeIds): bool
    {
        $area = self::get($key);
        if ($area === null || $subtypeIds === []) {
            return false;
        }
        return array_diff(array_map('intval', $subtypeIds), array_keys($area['subtypes'])) === [];
    }
}
