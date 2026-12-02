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

    /**
     * 'products': estudis que l'usuari pot marcar al camp «Estudis d'interès», per codi Sigma
     * (product.template.sigma_id). Els IDs de producte són diferents a PRE i PRO; el codi Sigma no.
     * Els codis són strings encara que siguin numèrics (PHP converteix les claus numèriques en enters).
     */
    public const AREAS = [
        'turisme' => [
            'label' => 'Turisme',
            'visions' => ['FUAB', 'PROMOCIÓ'],
            'subtypes' => self::FUTURS_ESTUDIANTS,
            'products' => [
                '1621' => 'Grau en Turisme',
                '1642' => 'Grau en Turisme en anglès',
                '1625' => 'Grau en Direcció Hotelera',
            ],
        ],
        'seguretat' => [
            'label' => 'Seguretat',
            'visions' => ['FUAB', 'PROMOCIÓ'],
            'subtypes' => self::FUTURS_ESTUDIANTS,
            'products' => [
                '1437' => 'Grau en Prevenció i Seguretat Integral',
                '1438' => 'Grau Online en Prevenció i Seguretat Integral',
            ],
        ],
        'cfgs' => [
            'label' => 'CFGS',
            'visions' => ['FUAB'],
            'subtypes' => [35 => 'Futur estudiant de CFGS'],
            'products' => [
                'CFGS_ASIRC' => 'CFGS en Administració de Sistemes Informàtics en Xarxa - Perfil Professional Ciberseguretat',
                'CFGS_CI' => 'CFGS en Comerç Internacional',
                'CFGS_CII' => 'CFGS en Comerç Internacional en anglès',
                'CFGS_TL' => 'CFGS en Transport i Logística',
            ],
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

    /** Estudis de l'àmbit: [codi Sigma (string) => nom]. */
    public static function products(?string $key): array
    {
        $products = [];
        foreach (self::get($key)['products'] ?? [] as $code => $label) {
            $products[(string) $code] = $label;
        }
        return $products;
    }

    /** Nom d'un estudi pel codi Sigma, de qualsevol àmbit (per a l'historial d'enviaments). */
    public static function productLabel(string $code): string
    {
        foreach (array_keys(self::AREAS) as $key) {
            $label = self::products($key)[$code] ?? null;
            if ($label !== null) {
                return $label;
            }
        }
        return $code;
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
