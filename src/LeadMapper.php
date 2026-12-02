<?php
declare(strict_types=1);

namespace App;

/** Converteix un enviament de formulari en els valors d'un crm.lead d'Odoo. */
final class LeadMapper
{
    public static function build(array $form, array $data, array $meta): array
    {
        $cfg = $form['odoo'];
        $vals = ['type' => ($cfg['lead_type'] ?? 'lead') === 'opportunity' ? 'opportunity' : 'lead'];
        $mappedDescription = [];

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
            $value = FormSchema::display($f, $value);
            if ($value === '') {
                continue;
            }
            if ($target === 'description') {
                $mappedDescription[] = $value;
                continue;
            }
            // Diversos camps cap al mateix camp d'Odoo (p. ex. nom + cognoms) s'hi concatenen
            $vals[$target] = isset($vals[$target]) && is_string($vals[$target]) ? $vals[$target] . ' ' . $value : $value;
        }

        if (!isset($vals['name'])) {
            $vals['name'] = self::title($form, $data, $vals);
        }

        foreach (['team_id', 'user_id', 'source_id', 'medium_id', 'campaign_id'] as $key) {
            if (!empty($cfg[$key])) {
                $vals[$key] = (int) $cfg[$key];
            }
        }
        $tags = array_values(array_filter(array_map('intval', $cfg['tag_ids'] ?? [])));
        if ($tags !== []) {
            $vals['tag_ids'] = [[6, 0, $tags]];
        }

        $vals['description'] = self::description($form, $data, $meta, $mappedDescription);
        return $vals;
    }

    /**
     * Títol del lead a partir de la plantilla, p. ex. "{form} - {nom} {cognoms}".
     * Els marcadors poden ser noms de camp del formulari o camps d'Odoo ja mapats ({contact_name}).
     */
    public static function title(array $form, array $data, array $vals = []): string
    {
        $template = trim((string) ($form['odoo']['name_template'] ?? '')) ?: '{form} - {contact_name}';
        $byName = [];
        foreach ($vals as $key => $value) {
            if (is_string($value)) {
                $byName[$key] = $value;
            }
        }
        foreach ($form['fields'] as $f) {
            $byName[$f['name']] = FormSchema::display($f, $data[$f['name']] ?? '');
        }
        $title = preg_replace_callback('/\{([a-z0-9_]+)\}/', static function (array $m) use ($form, $byName): string {
            return $m[1] === 'form' ? $form['title'] : ($byName[$m[1]] ?? '');
        }, $template);
        $title = trim(preg_replace('/\s+/', ' ', (string) $title) ?? '', " -–|·");
        return mb_substr($title !== '' ? $title : $form['title'], 0, 250);
    }

    private static function description(array $form, array $data, array $meta, array $mapped): string
    {
        $html = '';
        foreach ($mapped as $text) {
            $html .= '<p>' . nl2br(e($text)) . '</p>';
        }
        $html .= '<p><strong>Formulari:</strong> ' . e($form['title']) . ' (' . e(url('/f/' . $form['slug'])) . ')</p>';
        $html .= '<table class="table table-sm"><tbody>';
        foreach ($form['fields'] as $f) {
            $value = FormSchema::display($f, $data[$f['name']] ?? '');
            $html .= '<tr><th>' . e($f['label']) . '</th><td>' . nl2br(e($value)) . '</td></tr>';
        }
        $extra = [
            'Pàgina d\'origen' => $meta['referer'] ?? '',
            'utm_source' => $meta['utm']['utm_source'] ?? '',
            'utm_medium' => $meta['utm']['utm_medium'] ?? '',
            'utm_campaign' => $meta['utm']['utm_campaign'] ?? '',
            'utm_content' => $meta['utm']['utm_content'] ?? '',
            'utm_term' => $meta['utm']['utm_term'] ?? '',
            'Data d\'enviament' => $meta['submitted_at'] ?? '',
        ];
        foreach ($extra as $label => $value) {
            if ($value !== '') {
                $html .= '<tr><th>' . e($label) . '</th><td>' . e($value) . '</td></tr>';
            }
        }
        return $html . '</tbody></table>';
    }
}
