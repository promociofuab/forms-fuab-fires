<?php
declare(strict_types=1);

namespace App;

use App\Repo\Forms;

/**
 * Plantilles dels formularis d'una fira: un per àmbit. En crear una fira es copien i després
 * cada formulari es pot retocar a l'editor sense afectar la plantilla ni les altres fires.
 */
final class Templates
{
    /** Títol públic de cada formulari (és el text dels botons de la pàgina de la fira). */
    public const TITLES = [
        'turisme' => 'Turisme i Direcció Hotelera',
        'seguretat' => 'Prevenció i Seguretat Integral',
        'cfgs' => 'Cicles Formatius de Grau Superior',
    ];

    /** Nom de cada opció quan es crea una fira. */
    public const CHOICES = [
        'turisme' => 'Turisme',
        'seguretat' => 'Seguretat',
        'cfgs' => 'Cicles',
    ];

    /** Subtipus de contacte per defecte: les fires ofereixen graus i cicles. */
    private const SUBTYPES = ['turisme' => [37], 'seguretat' => [37], 'cfgs' => [35]];

    /**
     * Consentiment obligatori per rebre comunicacions. Es desa al camp «Autorizacion del uso de datos»
     * (res.partner.authorization) del contacte; en un contacte existent es marca si no ho estava.
     */
    public const COMMUNICATIONS_LABEL = "Accepto rebre comunicacions informatives de la Fundació UAB sobre els estudis que m'interessen.";

    /** Origen del contacte (uab.origin.contacto): 1 = Eventos. Mateix ID a PRE i PRO. */
    private const ORIGIN_EVENTS = 1;

    /** Formulari nou d'una fira per a l'àmbit indicat, a punt per desar amb Forms::save(). */
    public static function build(string $area, array $fair): array
    {
        if (!isset(self::TITLES[$area])) {
            throw new \InvalidArgumentException("Àmbit desconegut: $area");
        }
        $field = static fn (string $name, string $label, string $type, array $extra = []): array => $extra + [
            'name' => $name, 'label' => $label, 'type' => $type, 'required' => false, 'placeholder' => '',
            'help' => '', 'options' => [], 'default' => '', 'url' => '', 'width' => 'full', 'odoo_field' => '',
        ];
        $studies = $area === 'cfgs' ? "Quins cicles t'interessen?" : "Quins estudis t'interessen?";

        return [
            'fair_id' => $fair['id'],
            'slug' => Forms::freeSlug($fair['slug'] . '-' . $area),
            'title' => self::TITLES[$area],
            'intro' => "Deixa'ns les teves dades i t'enviarem informació sobre els estudis que t'interessen.",
            'submit_label' => 'Vull rebre informació',
            'success_message' => "Gràcies! Hem rebut les teves dades i aviat t'enviarem la informació.",
            'redirect_url' => '',
            'accent_color' => '',
            'is_active' => true,
            'fields' => [
                $field('nom', 'Nom', 'text', ['required' => true, 'odoo_field' => 'firstname']),
                $field('cognom1', 'Primer cognom', 'text', ['required' => true, 'width' => 'half', 'odoo_field' => 'lastname']),
                $field('cognom2', 'Segon cognom', 'text', ['width' => 'half', 'odoo_field' => 'lastname2']),
                $field('email', 'Correu electrònic', 'email', ['required' => true, 'width' => 'half', 'odoo_field' => 'email']),
                $field('telefon', 'Telèfon', 'tel', ['width' => 'half', 'odoo_field' => 'phone']),
                $field('estudis', $studies, FormSchema::STUDIES, ['required' => true]),
                $field('idioma', 'En quina llengua vols rebre la informació?', FormSchema::LANG, ['required' => true, 'default' => 'ca_ES']),
                $field('fira', 'Fira', FormSchema::FAIR, ['default' => $fair['name']]),
                $field('comunicacions', self::COMMUNICATIONS_LABEL, 'consent', ['required' => true, 'odoo_field' => 'authorization']),
                $field('rgpd', 'He llegit i accepto la política de privacitat', 'consent', ['required' => true, 'url' => 'https://www.uab.cat/']),
            ],
            'odoo' => [
                'env' => OdooClient::envName(),
                'model' => ContactService::MODEL,
                'area' => $area,
                'contact_subtype_ids' => self::SUBTYPES[$area],
                'category_ids' => [],
                'origin_contact_id' => self::ORIGIN_EVENTS,
                'lang' => '',
            ],
        ];
    }
}
