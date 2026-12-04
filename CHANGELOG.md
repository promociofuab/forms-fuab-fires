# Registre de canvis

Tots els canvis rellevants d'aquest projecte es documenten en aquest fitxer.

El format segueix [Keep a Changelog](https://keepachangelog.com/ca/1.1.0/)
i el projecte fa servir [Versionat Semàntic](https://semver.org/lang/ca/).

## [Sense publicar]

## [1.1.0-beta] - 2026-12-04

Les fires funcionen sense connexió: les respostes es desen a la tauleta o a l'ordinador i s'envien quan torna la
xarxa. El detall de cada fira mostra també els seus enviaments.

### Afegit

- **Fires sense connexió**: els formularis d'una fira es poden omplir encara que la tauleta o l'ordinador no tinguin
  xarxa. Les respostes es desen al dispositiu i s'envien soles quan torna la connexió: en segon pla a Chrome i Edge
  (Android i Windows), o en obrir la pàgina, cada minut o amb el botó «Envia ara» (iPad). Cal obrir la pàgina de
  la fira amb connexió abans de començar: en acabar de desar-la, mostra «Preparat per funcionar sense connexió».
  Una barra indica quantes respostes queden pendents d'enviar.
- **Validació al navegador**: els formularis públics comproven els camps abans d'enviar-los, amb les mateixes regles
  que el servidor.
- **Estat «Dades no vàlides»** als enviaments: una resposta feta sense connexió que no passa la validació del
  servidor quan arriba es desa igualment, perquè no es perdi, però no s'envia a Odoo ni es reintenta sola.
- **Hora real de l'enviament**: el detall d'un enviament fet sense connexió mostra quan es va omplir.
- **Enviaments de la fira**: la pàgina de detall d'una fira mostra, sota els formularis, la llista paginada dels
  enviaments de tots els seus formularis, amb el formulari, les dades principals, l'estat i el contacte d'Odoo.
  Els llistats d'enviaments indiquen quins es van fer sense connexió.

### Canviat

- Cada enviament porta un identificador generat al navegador: si arriba dues vegades (per exemple, perquè la
  connexió cau abans de la resposta), només es desa una vegada.
- Les respostes fetes sense connexió s'accepten fins a 30 dies després de carregar el formulari, encara que el
  formulari ja s'hagi desactivat, amb un límit d'enviaments propi (`FORM_SYNC_RATE_LIMIT`, per defecte 1000 cada
  10 minuts per IP i formulari).

### Corregit

- **Script de desplegament**: el `git reset` fallava perquè l'usuari de desplegament no podia llegir `data/`. Ara
  `data/` té el grup d'aquest usuari, amb permisos `2770`.

## [1.0.1-beta] - 2026-12-04

Publicació a producció a https://fires.fuab.cc. No hi ha canvis en el funcionament de l'aplicació.

### Afegit

- **Desplegament a producció** (`deploy/`): configuració d'nginx de fires.fuab.cc, script d'actualització des de la
  branca `production` (comprova la sintaxi PHP abans de posar en marxa la versió nova), cron de reintents a Odoo i
  rotació del seu registre. Documentat a `deploy/README.md`.
- **HTTPS a fires.fuab.cc**: certificat de Let's Encrypt amb renovació automàtica i redirecció des d'HTTP.

## [1.0.0-beta] - 2026-12-04

Primera versió beta per fer servir a les fires: es crea una fira, es trien els formularis (Turisme, Seguretat i/o
Cicles) i els contactes arriben a Odoo amb l'àmbit, els estudis, l'idioma, el consentiment i l'etiqueta de la fira.

Canvi incompatible amb la configuració de la 0.2.0: cal triar l'àmbit de cada formulari existent. Fins que no es faci,
els seus enviaments queden en error (es poden reintentar des del panell un cop configurat).

### Afegit

- **Fires**: es crea una fira amb el nom i els formularis que vol (Turisme, Seguretat i/o Cicles). Cada formulari
  es genera a partir de la plantilla de l'àmbit: nom, cognoms, correu, telèfon, estudis d'interès (obligatori),
  fira i consentiment, amb origen del contacte «Eventos» i subtipus de grau (Turisme i Seguretat) o de CFGS.
  Després es poden retocar a l'editor i afegir a la fira els formularis que falten.
- **Pàgina pública de la fira** (`/fira/<slug>`): primer es tria el formulari i després s'omple. El formulari té un
  enllaç per tornar a l'inici i, després d'enviar, hi torna sol al cap de 15 segons (punt d'informació a la fira).
  Si la fira només té un formulari actiu, la pàgina hi porta directament. Una fira desactivada deixa de ser visible.
- **Camp «Fira»**: camp ocult amb el nom de la fira, de valor fix (no es pot canviar des del formulari ni des de l'URL).
  El contacte rep l'etiqueta «Fires / <nom de la fira>», que es crea sota l'etiqueta pare «Fires» si encara no existeix.
  Es busca pel nom, perquè els IDs són diferents a PRE i PRO. L'etiqueta es crea en crear la fira i, si Odoo no
  respon, en el primer enviament.
- La pàgina de diagnòstic d'Odoo comprova que existeix l'etiqueta pare «Fires».
- **Camp «Idioma de contacte»**: la persona tria en quina llengua vol rebre la informació (Català, Español o English)
  i es desa a l'idioma de la fitxa del contacte (`lang`: `ca_ES`, `es_ES`, `en_GB`). És l'única dada d'un contacte existent
  que es canvia: la tria de la persona preval sobre l'idioma que tenia. Les plantilles de fira i el formulari nou per
  defecte l'inclouen, obligatori i amb Català marcat.
- **Consentiment de comunicacions** a les plantilles de fira i al formulari nou per defecte: checkbox obligatori just
  abans del de privacitat («Accepto rebre comunicacions informatives de la Fundació UAB sobre els estudis que
  m'interessen.»). Marca el camp «Autorizacion del uso de datos» (`authorization`) del contacte, també en contactes
  existents que no el tinguessin marcat.
- **Sessió simulada per a proves en local** (`AUTH_DEV_USER`): entra al panell amb l'usuari indicat sense passar per
  l'SSO. Només funciona amb el servidor de desenvolupament de PHP (`php -S`) i des del mateix equip; en qualsevol altre cas
  s'ignora i cal l'SSO. El panell mostra «Sessió simulada» mentre està activa.
- **Àmbit del formulari** (obligatori): Turisme, Seguretat o CFGS. Es tria a l'editor i es mostra al llistat.
- **Camp «Estudis d'interès»**: un tipus de camp nou que mostra, com a caselles, els estudis de l'àmbit del formulari.
  Els estudis marcats s'afegeixen als productes relacionats del contacte (`product_ids`), sense treure'n cap.
  Els productes s'identifiquen pel codi Sigma, perquè els IDs són diferents a PRE i PRO:
  - Turisme: Grau en Turisme (1621), Grau en Turisme en anglès (1642) i Grau en Direcció Hotelera (1625).
  - Seguretat: Grau en Prevenció i Seguretat Integral (1437) i Grau Online en Prevenció i Seguretat Integral (1438).
  - CFGS: Administració de Sistemes Informàtics en Xarxa - Perfil Ciberseguretat (CFGS_ASIRC), Comerç Internacional
    (CFGS_CI), Comerç Internacional en anglès (CFGS_CII) i Transport i Logística (CFGS_TL).
- El formulari nou per defecte inclou el camp d'estudis d'interès.
- La pàgina de diagnòstic d'Odoo comprova que cada estudi té producte a l'entorn actiu.

### Canviat

- El límit d'enviaments per IP i formulari (`FORM_RATE_LIMIT`) passa de 5 a 30 cada 10 minuts per defecte: en una
  fira, tots els enviaments d'una tauleta o de la wifi del recinte surten de la mateixa IP.
- El llistat de formularis mostra la fira de cada formulari, i el botó principal crea una fira; els formularis
  sense fira es poden seguir creant com a «Formulari solt».
- Les visions i els subtipus del contacte depenen de l'àmbit:
  - **Turisme i Seguretat**: visions FUAB + PROMOCIÓ, tipus «Futuro estudiante» i subtipus a triar entre
    «Futurs estudiants grau» (37) i «Futurs estudiants MU» (39).
  - **CFGS**: visió FUAB i subtipus «Futurs estudiants CFGS» (35), assignat automàticament.
- Si el contacte ja existeix, s'hi afegeixen les visions i el subtipus de l'àmbit sense treure'n cap.

### Eliminat

- La variable `ODOO_CONTACT_VISION` i la tria lliure de subtipus de contacte a l'editor.

## [0.2.0] - 2026-12-02

Els formularis desen contactes a Odoo en lloc de leads. Canvi incompatible amb la configuració de la 0.1.0:
cal revisar el mapatge de camps i triar un subtipus de contacte a cada formulari existent.

### Canviat

- **Els enviaments es desen com a contactes (`res.partner`) en lloc de leads (`crm.lead`).**
  Si ja existeix un contacte amb el mateix correu (cerca exacta sense distingir majúscules), s'actualitza sense
  sobreescriure cap dada: només s'omplen camps buits i s'hi afegeixen tipus, subtipus i etiquetes. Les relacions
  s'envien sempre com a llista completa, perquè el mòdul UAB de Mercuri substitueix els subtipus si se n'afegeix
  un de sol amb l'ordre `(4, id)`.
- La configuració d'Odoo de cada formulari ara és: subtipus de contacte (obligatori; el tipus se'n dedueix),
  origen del contacte, etiquetes i idioma. Cal mapar un camp a `email` i com a mínim un al nom.
- **Tots els contactes creats o actualitzats per l'eina duen la visió FUAB** (configurable amb `ODOO_CONTACT_VISION`).
  L'editor només ofereix subtipus d'aquesta visió (indicant totes les visions de cada subtipus), en desar es valida
  a Odoo i, després d'enviar, es garanteix que el contacte la porta (afegint-la sense treure'n cap altra).
- El formulari nou per defecte mapa Nom, Primer cognom i Segon cognom a `firstname`, `lastname` i `lastname2`.
- La pàgina de diagnòstic d'Odoo comprova els permisos de crear i modificar contactes.
- L'historial d'enviaments mostra el contacte associat i si s'ha creat o actualitzat.

### Eliminat

- Creació de leads i la seva configuració (tipus de registre, equip, comercial, etiquetes de CRM, UTM i títol del lead).
- Les respostes ja no es copien a Odoo: només s'envien els camps mapats. L'UTM i la pàgina d'origen queden a l'historial local.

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

[Sense publicar]: https://github.com/promociofuab/forms-fuab-fires/compare/v1.1.0-beta...HEAD
[1.1.0-beta]: https://github.com/promociofuab/forms-fuab-fires/compare/v1.0.1-beta...v1.1.0-beta
[1.0.1-beta]: https://github.com/promociofuab/forms-fuab-fires/compare/v1.0.0-beta...v1.0.1-beta
[1.0.0-beta]: https://github.com/promociofuab/forms-fuab-fires/compare/v0.2.0...v1.0.0-beta
[0.2.0]: https://github.com/promociofuab/forms-fuab-fires/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/promociofuab/forms-fuab-fires/releases/tag/v0.1.0
