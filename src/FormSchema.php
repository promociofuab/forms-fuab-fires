<?php
declare(strict_types=1);

namespace App;

/** Definició i validació dels camps d'un formulari. */
final class FormSchema
{
    public const TYPES = [
        'text' => 'Text curt',
        'email' => 'Correu electrònic',
        'tel' => 'Telèfon',
        'textarea' => 'Text llarg',
        'number' => 'Número',
        'date' => 'Data',
        'select' => 'Desplegable',
        'radio' => 'Opció única',
        'checkboxes' => 'Opcions múltiples',
        'studies' => "Estudis d'interès (productes d'Odoo)",
        'checkbox' => 'Casella sí/no',
        'consent' => 'Consentiment (RGPD)',
        'hidden' => 'Camp ocult',
        'fair' => 'Fira (ocult, es desa com a etiqueta)',
        'lang' => 'Idioma de contacte',
    ];

    public const WITH_OPTIONS = ['select', 'radio', 'checkboxes'];

    /** Tipus amb les opcions fixades per l'àmbit: els estudis marcats s'afegeixen als productes del contacte. */
    public const STUDIES = 'studies';

    /** Camp ocult amb el nom de la fira (valor fix): el contacte rep l'etiqueta «Fires / <nom>». */
    public const FAIR = 'fair';

    /** Tria de la llengua en què la persona vol rebre la informació: es desa a l'idioma del contacte (res.partner.lang). */
    public const LANG = 'lang';

    /** Idiomes que es poden triar, amb el nom en la pròpia llengua. Són els actius a Mercuri PRE i PRO. */
    public const LANGS = ['ca_ES' => 'Català', 'es_ES' => 'Español', 'en_GB' => 'English'];

    /** Tipus que només poden aparèixer un cop per formulari. */
    private const UNIQUE_TYPES = [self::STUDIES => "d'estudis d'interès", self::FAIR => 'de fira', self::LANG => "d'idioma"];

    /** Camps habituals de res.partner, per suggerir el mapatge si Odoo no respon. */
    public const COMMON_CONTACT_FIELDS = [
        'firstname' => 'Nom',
        'lastname' => 'Primer cognom',
        'lastname2' => 'Segon cognom',
        'email' => 'Correu electrònic',
        'phone' => 'Telèfon',
        'mobile' => 'Mòbil',
        'function' => 'Càrrec',
        'company_name' => 'Nom de l\'empresa',
        'street' => 'Adreça',
        'zip' => 'Codi postal',
        'city' => 'Població',
        'website' => 'Lloc web',
        'niu' => 'NIU',
        'authorization' => "Autorització de l'ús de dades (consentiment de comunicacions)",
        'name' => 'Nom complet (si no es fan servir nom i cognoms)',
    ];

    /**
     * Neteja la llista de camps rebuda de l'editor.
     *
     * @return array{0: list<array>, 1: list<string>} [camps, errors]
     */
    public static function normalize(array $raw): array
    {
        $fields = [];
        $errors = [];
        $names = [];
        $types = [];
        foreach (array_values($raw) as $i => $f) {
            if (!is_array($f)) {
                continue;
            }
            $pos = $i + 1;
            $label = trim((string) ($f['label'] ?? ''));
            $type = (string) ($f['type'] ?? 'text');
            $name = slugify((string) (($f['name'] ?? '') !== '' ? $f['name'] : $label), '_');
            $name = substr($name, 0, 60);

            if (!isset(self::TYPES[$type])) {
                $type = 'text';
            }
            if ($label === '') {
                $errors[] = "El camp #$pos no té etiqueta.";
            }
            if ($name === '' || !preg_match('/^[a-z]/', $name)) {
                $name = 'camp_' . $pos;
            }
            if (isset($names[$name])) {
                $errors[] = "El nom intern «{$name}» està repetit (camp #$pos).";
            }
            $names[$name] = true;

            $odoo = in_array($type, [self::STUDIES, self::FAIR, self::LANG], true) ? '' : trim((string) ($f['odoo_field'] ?? ''));
            if (isset(self::UNIQUE_TYPES[$type], $types[$type])) {
                $errors[] = 'Només hi pot haver un camp ' . self::UNIQUE_TYPES[$type] . " (camp #$pos).";
            }
            $types[$type] = true;
            $default = trim((string) ($f['default'] ?? ''));
            if ($type === self::FAIR && $default === '') {
                $errors[] = "Indica el nom de la fira al camp «{$label}».";
            } elseif ($type === self::LANG && $default !== '' && !isset(self::LANGS[$default])) {
                $default = '';
            } elseif ($type === self::FAIR && mb_strlen($default) > 120) {
                $errors[] = "El nom de la fira del camp «{$label}» és massa llarg (màxim 120 caràcters).";
            }
            if ($odoo !== '' && !preg_match('/^[a-z_][a-z0-9_]*$/', $odoo)) {
                $errors[] = "El camp d'Odoo «{$odoo}» del camp #$pos no és vàlid.";
                $odoo = '';
            }

            $options = [];
            if (in_array($type, self::WITH_OPTIONS, true)) {
                $rawOptions = is_array($f['options'] ?? null) ? $f['options'] : preg_split('/\R/', (string) ($f['options'] ?? ''));
                $options = array_values(array_unique(array_filter(array_map(
                    static fn ($o): string => trim((string) $o),
                    $rawOptions
                ), static fn (string $o): bool => $o !== '')));
                if ($options === []) {
                    $errors[] = "El camp «{$label}» necessita com a mínim una opció.";
                }
            }

            $url = trim((string) ($f['url'] ?? ''));
            if ($url !== '' && !preg_match('#^https?://#i', $url)) {
                $errors[] = "L'enllaç del camp «{$label}» ha de començar per http:// o https://.";
                $url = '';
            }

            $fields[] = [
                'name' => $name,
                'label' => $label,
                'type' => $type,
                'required' => $type !== self::FAIR && (!empty($f['required']) || $type === 'consent'),
                'placeholder' => trim((string) ($f['placeholder'] ?? '')),
                'help' => trim((string) ($f['help'] ?? '')),
                'options' => $options,
                'default' => $default,
                'url' => $url,
                'width' => ($f['width'] ?? 'full') === 'half' ? 'half' : 'full',
                'odoo_field' => $odoo,
            ];
        }
        return [$fields, $errors];
    }

    /**
     * Valida l'entrada pública contra la definició del formulari.
     *
     * @param array<string, string> $studies estudis de l'àmbit del formulari [codi Sigma => nom] (camp «studies»)
     * @return array{0: array<string, mixed>, 1: array<string, string>} [dades, errors per camp]
     */
    public static function validate(array $fields, array $input, array $studies = []): array
    {
        $data = [];
        $errors = [];
        foreach ($fields as $f) {
            $name = $f['name'];
            $raw = $input[$name] ?? null;
            $required = !empty($f['required']);

            switch ($f['type']) {
                case 'checkbox':
                case 'consent':
                    $value = is_string($raw) && $raw !== '' && $raw !== '0';
                    if ($required && !$value) {
                        $errors[$name] = 'Cal marcar aquesta casella.';
                    }
                    break;

                case 'checkboxes':
                    $value = is_array($raw)
                        ? array_values(array_intersect($f['options'], array_map('strval', array_filter($raw, 'is_string'))))
                        : [];
                    if ($required && $value === []) {
                        $errors[$name] = 'Selecciona com a mínim una opció.';
                    }
                    break;

                case self::STUDIES:
                    $picked = is_array($raw) ? array_map('strval', array_filter($raw, 'is_string')) : [];
                    $value = array_values(array_intersect(array_map('strval', array_keys($studies)), $picked));
                    if ($required && $value === []) {
                        $errors[$name] = 'Selecciona com a mínim un estudi.';
                    }
                    break;

                case self::FAIR: // valor fix: no es pot canviar des del formulari ni des de l'URL
                    $value = $f['default'];
                    break;

                case 'hidden':
                    $value = is_string($raw) ? mb_substr(trim($raw), 0, 255) : $f['default'];
                    break;

                default:
                    $value = is_string($raw) ? trim($raw) : '';
                    $error = $value === ''
                        ? ($required ? 'Aquest camp és obligatori.' : null)
                        : self::checkValue($f, $value);
                    if ($error !== null) {
                        $errors[$name] = $error;
                    }
            }
            $data[$name] = $value;
        }
        return [$data, $errors];
    }

    private static function checkValue(array $f, string $value): ?string
    {
        $max = $f['type'] === 'textarea' ? 5000 : 255;
        if (mb_strlen($value) > $max) {
            return "El text és massa llarg (màxim $max caràcters).";
        }
        return match ($f['type']) {
            'email' => filter_var($value, FILTER_VALIDATE_EMAIL) ? null : 'Escriu una adreça de correu vàlida.',
            'tel' => preg_match('/^\+?[0-9 ().\-]{6,20}$/', $value) ? null : 'Escriu un telèfon vàlid.',
            'number' => is_numeric(str_replace(',', '.', $value)) ? null : 'Escriu un número.',
            'date' => (\DateTime::createFromFormat('!Y-m-d', $value) ?: null)?->format('Y-m-d') === $value ? null : 'Escriu una data vàlida.',
            'select', 'radio' => in_array($value, $f['options'], true) ? null : 'Selecciona una opció de la llista.',
            self::LANG => isset(self::LANGS[$value]) ? null : 'Tria un idioma de la llista.',
            default => null,
        };
    }

    /** Representació en text d'un valor desat, per a llistats i notes. */
    public static function display(array $f, mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'Sí' : 'No';
        }
        if (($f['type'] ?? '') === self::LANG) {
            return self::LANGS[$value] ?? (string) $value;
        }
        if (is_array($value)) {
            if (($f['type'] ?? '') === self::STUDIES) {
                $value = array_map(static fn ($code): string => Areas::productLabel((string) $code), $value);
            }
            return implode(', ', $value);
        }
        return (string) $value;
    }
}
