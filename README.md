# Formularis FUAB → Contactes d'Odoo

Aplicació PHP per crear formularis públics que desen les persones com a contactes (`res.partner`) a Odoo
(Mercuri: Odoo 15 amb el mòdul propi de la UAB). No es creen leads ni oportunitats.
El panell de gestió està protegit amb l'SSO de la UAB (CAS); els formularis són públics i es poden incrustar en qualsevol web.

## Requisits

- PHP 8.1 o superior, amb les extensions `pdo_sqlite` (o `pdo_mysql`), `curl`, `dom`, `mbstring` i (recomanada) `intl`
- Apache amb `mod_rewrite` (o nginx, vegeu més avall)
- Cap dependència de Composer

## Estructura

```
public/            ← DocumentRoot (index.php, assets/)
src/               ← codi (CAS, client Odoo, validació, controladors)
templates/         ← plantilles del panell i dels formularis
data/              ← base de dades SQLite i memòria cau (no ha de ser accessible per web)
bin/               ← scripts de línia d'ordres (reintents)
.env               ← configuració i claus (MAI al repositori)
```

## Instal·lació

1. Copia el projecte al servidor i apunta el **DocumentRoot a `public/`**.
   Si l'allotjament no ho permet, el `.htaccess` de l'arrel redirigeix a `public/` i bloqueja `.env`, `data/`, `src/`…
2. Crea `.env` a partir de `.env.example` i omple:
   - `APP_URL`: URL pública exacta (sense barra final)
   - `APP_SECRET`: `openssl rand -hex 32`
   - `ODOO_ENV` (`pre`/`pro`), `ODOO_URL[_PRE]`, `ODOO_DB[_PRE]`, `ODOO_LOGIN`, `ODOO_API_KEY[_PRE]`
   - `ADMIN_USERS`: NIU/usuaris CAS que poden gestionar formularis, separats per comes
3. Dona permisos d'escriptura a l'usuari del servidor web sobre `data/`.
4. Les taules es creen soles a la primera petició.

### SSO de la UAB (CAS)

- Servidor: `CAS_BASE_URL=https://sso.uab.cat/cas` (protocol CAS 3, validació a `/p3/serviceValidate`).
- El *service* que s'envia al CAS és `APP_URL/login`. **Cal demanar al servei d'identitat de la UAB que l'autoritzi**
  (per a cada entorn: desenvolupament i producció).
- Només els usuaris d'`ADMIN_USERS` accedeixen al panell. Un usuari no autoritzat veu un missatge amb el seu identificador
  per poder-lo afegir.

### Usuari d'integració a Odoo

L'usuari `noreply@mercuri.uab.cat` necessita permisos per **crear i modificar contactes**, i de lectura sobre els subtipus
(`uab.subtipo.contacto`), les visions (`uab.vision`), els productes (`product.template`) i orígens (`uab.origin.contacto`) de contacte i les etiquetes. La pàgina **Odoo** del panell comprova
connexió i permisos.

## Ús

- **Fires → Nova fira**: nom de la fira i formularis que vol (Turisme, Seguretat, Cicles). Es crea un formulari per
  àmbit a partir de les plantilles de `src/Templates.php` i l'etiqueta «Fires / <nom>» a Odoo (sota l'etiqueta pare
  «Fires», que ha d'existir). La pàgina pública és `/fira/<slug>`: primer es tria el formulari i després s'omple; en acabar
  torna sola a l'inici. Els formularis generats es poden retocar a l'editor com qualsevol altre.
- **Camp «Fira»**: camp ocult de valor fix amb el nom de la fira; el contacte rep l'etiqueta «Fires / <nom>».
  Es pot afegir també a un formulari solt.
- **Camp «Idioma de contacte»**: tria entre Català, Español i English, que es desa a l'idioma del contacte (`lang`).
  A diferència de la resta de dades, també canvia l'idioma d'un contacte existent. L'«Idioma del contacte» de la
  configuració del formulari només s'aplica a contactes nous de formularis sense aquest camp.
- **Consentiment de comunicacions**: les plantilles inclouen un checkbox obligatori, abans del de privacitat, mapat al
  camp `authorization` («Autorizacion del uso de datos») del contacte. Qualsevol checkbox de consentiment es pot mapar
  a un camp booleà d'Odoo des de l'editor.
- **Formularis → Formulari solt**: títol, adreça (`/f/<slug>`), camps i configuració del contacte: **àmbit** i
  **subtipus** (obligatoris; el tipus es dedueix del subtipus), origen, etiquetes i idioma.
- **Àmbits**: l'àmbit determina les visions i el subtipus dels contactes (definits a `src/Areas.php`):

  | Àmbit | Visions | Subtipus |
  |---|---|---|
  | Turisme | FUAB + PROMOCIÓ | Futur estudiant de grau (37) o de màster (39) |
  | Seguretat | FUAB + PROMOCIÓ | Futur estudiant de grau (37) o de màster (39) |
  | CFGS | FUAB | Futur estudiant de CFGS (35) |

  Si un contacte existent ja té altres visions o subtipus, es conserven i s'hi afegeixen els de l'àmbit.
- **Estudis d'interès**: el camp d'aquest tipus mostra com a caselles els estudis de l'àmbit (definits a `src/Areas.php`
  pel codi Sigma, `product.template.sigma_id`). Els marcats s'afegeixen als productes relacionats del contacte (`product_ids`).
  Els IDs de producte no coincideixen entre PRE i PRO, per això es busquen pel codi Sigma a cada enviament; si n'hi ha
  més d'un, es prefereix el vigent. La pàgina **Odoo** del panell mostra si cada estudi té producte a l'entorn actiu.
- Cada camp es pot mapar a un camp de `res.partner` (`firstname`, `lastname`, `lastname2`, `email`, `phone`, `niu`…).
  És obligatori mapar un camp a `email` i com a mínim un al nom. Diversos camps cap al mateix camp s'hi concatenen.
  Les respostes **sense** camp d'Odoo no s'envien a Odoo: només queden a l'historial d'enviaments de l'aplicació.
- **Contactes existents**: es busquen pel correu (sense distingir majúscules). Si ja existeix, **no se sobreescriu cap dada**:
  només s'omplen els camps buits i s'hi afegeixen el tipus, el subtipus, les visions i les etiquetes del formulari (sense treure'n cap).
  Si no existeix, es crea.
- **Incrustació**: el panell genera el codi `<iframe>` amb alçada automàtica. Accepta valors per a camps ocults (`?nom_camp=valor`);
  els paràmetres `utm_*` es registren a l'historial d'enviaments.
- **Sense connexió**: a la fira, els formularis funcionen encara que la tauleta o l'ordinador perdin la connexió
  (Chrome o Edge recomanats; a l'iPad també, però sense enviament en segon pla). Cal **obrir la pàgina de la fira amb
  connexió abans de començar**, al mateix dispositiu i navegador i sense incrustar-la: quan acaba de desar la fira i
  els seus formularis, mostra «Preparat per funcionar sense connexió». Les respostes fetes sense xarxa es desen al
  dispositiu i s'envien soles quan torna la connexió; una barra indica quantes en queden i té un botó «Envia ara».
  No s'han d'esborrar les dades del navegador ni tancar la sessió del dispositiu amb respostes pendents.
  A l'iPad, convé afegir la pàgina a la pantalla d'inici: Safari esborra les dades de les webs que no es fan servir
  durant uns dies. Ho fan `public/sw.js` (service worker) i `public/assets/form.js`.
- **Enviaments**: cada resposta es desa localment *abans* d'enviar-la a Odoo. Si Odoo falla, queda en estat *Error* i es pot reintentar
  des del panell o automàticament:

```
*/15 * * * * php /ruta/al/projecte/bin/retry-failed.php
```

## Seguretat

- Panell: sessió CAS, cookies `Secure`/`HttpOnly`/`SameSite=Lax`, CSRF a tots els POST, `frame-ancestors 'none'`.
- Formularis públics: testimoni signat amb HMAC (caduca a 48 h i rebutja enviaments en menys de 3 s), camp trampa antibots,
  límit d'enviaments per IP (`FORM_RATE_LIMIT`), IP desada només com a hash.
- Respostes fetes sense connexió (capçalera `X-Offline-Sync`): el testimoni val 30 dies i el límit és
  `FORM_SYNC_RATE_LIMIT`. Fins que no s'envien, les dades personals queden al navegador del dispositiu (IndexedDB),
  i s'esborren quan el servidor confirma que les ha rebudes.
- `FORM_FRAME_ANCESTORS` limita quins dominis poden incrustar els formularis (p. ex. `https://*.uab.cat`).
- La clau API d'Odoo només viu al `.env` del servidor i mai s'envia al navegador.

## Desenvolupament local

Per entrar al panell sense l'SSO (que només accepta les adreces autoritzades per la UAB), posa al `.env` local
`AUTH_DEV_USER=usuari@uab.cat`. Només té efecte amb `php -S` i des de `localhost`; en un servidor real s'ignora.

```
php -S localhost:8000 -t public public/index.php
```

Amb `APP_URL=http://localhost:8000`. Per provar l'SSO en local, `http://localhost:8000/login` també ha d'estar autoritzat al CAS.

## Producció

L'aplicació es publica a https://fires.fuab.cc (servidor de Hetzner) des de la branca `production`.
Tot el que cal per instal·lar-la i actualitzar-la és a [deploy/README.md](deploy/README.md).

## nginx

```
root /ruta/al/projecte/public;
location / { try_files $uri /index.php$is_args$args; }
location ~ \.php$ { include fastcgi_params; fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name; fastcgi_pass php-fpm; }
```

## Versions i registre de canvis

El projecte segueix el [Versionat Semàntic](https://semver.org/lang/ca/) (`MAJOR.MENOR.PEDAÇ`).
La versió actual és al fitxer `VERSION` i es mostra al peu del panell. Els canvis es documenten a [CHANGELOG.md](CHANGELOG.md).

- **PEDAÇ** (0.1.**1**): correccions d'errors que no canvien el funcionament.
- **MENOR** (0.**2**.0): funcionalitats noves compatibles amb l'existent.
- **MAJOR** (**1**.0.0): canvis incompatibles (configuració, base de dades, URL públiques…).
  Mentre siguem a 0.x, els canvis incompatibles poden anar en una versió MENOR.
- **Versions prèvies** (1.0.0-**beta**, 1.0.0-beta.2…): versions per provar abans de la definitiva.

### Branques

- **`develop`**: desenvolupament. Tots els canvis es fan i es proven aquí.
- **`production`**: el que hi ha publicat al servidor de producció (Hetzner). Només hi entren versions tancades,
  fusionant `develop`; no s'hi fan commits directes.

Per publicar una versió:

1. A `develop`, mou les entrades de *[Sense publicar]* a una secció nova amb el número i la data al `CHANGELOG.md`.
2. Actualitza el fitxer `VERSION` i fes el commit.
3. Fusiona a producció: `git checkout production && git merge --ff-only develop`.
4. Etiqueta i puja: `git tag -a vX.Y.Z -m "Versió X.Y.Z"` i `git push origin develop production --follow-tags`.
5. Publica la branca `production` al servidor.
