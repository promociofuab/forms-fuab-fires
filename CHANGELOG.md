# Registre de canvis

Tots els canvis rellevants d'aquest projecte es documenten en aquest fitxer.

El format segueix [Keep a Changelog](https://keepachangelog.com/ca/1.1.0/)
i el projecte fa servir [Versionat Semàntic](https://semver.org/lang/ca/).

## [Sense publicar]

## [0.1.0] - 2026-12-02

Primera versió funcional, verificada amb proves de punta a punta contra Odoo PRE.

### Afegit

- Formularis públics a `/f/{slug}`, sense autenticació i incrustables amb `<iframe>` amb alçada automàtica.
- Tipus de camp: text, correu, telèfon, text llarg, número, data, desplegable, opció única,
  opcions múltiples, casella sí/no, consentiment RGPD i camp ocult (emplenable des de l'URL).
- Captura de paràmetres UTM i de la pàgina d'origen de cada enviament.
- Protecció antispam: testimoni signat amb HMAC (temps mínim i caducitat), camp trampa i límit
  d'enviaments per IP (`FORM_RATE_LIMIT`).
- Creació de leads (`crm.lead`) a Odoo via JSON-RPC, amb entorns PRE i PRO (`ODOO_ENV`).
  Compatible amb Odoo 15 (Mercuri) fins a 18.
- Mapatge de cada camp a un camp de `crm.lead`, amb concatenació quan diversos camps
  apunten al mateix; totes les respostes es copien a les notes internes del lead.
- Configuració per formulari de tipus de registre, equip de vendes, comercial, etiquetes,
  font/mitjà/campanya UTM i plantilla del títol del lead.
- Panell de gestió a `/admin` protegit amb l'SSO CAS de la UAB i llista d'usuaris autoritzats
  (`ADMIN_USERS`): llistat, edició, duplicació i eliminació de formularis.
- Editor visual de camps amb desplegables carregats des d'Odoo.
- Historial d'enviaments amb filtres, detall i reintent manual cap a Odoo.
- Script `bin/retry-failed.php` per reintentar automàticament (cron) els enviaments fallits.
- Pàgina de diagnòstic de la connexió amb Odoo (versió, usuari i permisos).
- Emmagatzematge en SQLite per defecte, amb suport opcional per a MySQL.

[Sense publicar]: https://github.com/promociofuab/forms-fuab-fires/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/promociofuab/forms-fuab-fires/releases/tag/v0.1.0
