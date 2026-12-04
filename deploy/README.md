# Desplegament a producció (Hetzner)

L'aplicació es publica a **https://fires.fuab.cc** des de la branca **`production`** de GitHub.

| Què | On (servidor) |
|---|---|
| Codi (clon de `production`, de l'usuari `fuabdeploy`) | `/srv/forms-fuab-fires` |
| Configuració (`root:www-data`, 640) | `/srv/forms-fuab-fires/.env` |
| Base de dades SQLite (escrivible per `www-data`) | `/srv/forms-fuab-fires/data/` |
| nginx (fitxer d'aquest repositori: `nginx/fires.fuab.cc.conf`) | `/etc/nginx/sites-available/fires.fuab.cc` |
| Script d'actualització (`deploy.sh`) | `/usr/local/bin/deploy-forms-fuab` |
| Reintents a Odoo cada 15 min (`cron.d/forms-fuab`) | `/etc/cron.d/forms-fuab` → `/var/log/forms-fuab/retry.log` |
| Rotació del registre (`logrotate.d/forms-fuab`) | `/etc/logrotate.d/forms-fuab` |
| Registres d'nginx | `/var/log/nginx/fires.fuab.cc.*.log` |

PHP 8.3-FPM (`www-data`) i nginx són els del sistema i els comparteixen altres serveis del servidor.

## Publicar una versió

1. Tanca la versió a `develop` i porta-la a `production` (vegeu «Versions i registre de canvis» al README principal).
2. Al servidor, com a root: `deploy-forms-fuab`

L'script baixa `production`, comprova la sintaxi PHP abans de posar-la en marxa (si falla, no canvia res),
ajusta permisos i recarrega PHP-FPM. No toca el `.env` ni `data/`.

## Configuració de producció (`.env`)

Diferències respecte al `.env` de desenvolupament:

- `APP_URL=https://fires.fuab.cc`, `APP_DEBUG=false` i un `APP_SECRET` propi.
- `ODOO_ENV=pre` durant la beta. Per enviar a Mercuri de producció: `ODOO_ENV=pro` i `systemctl reload php8.3-fpm`.
- `ADMIN_USERS` amb els identificadors de l'SSO dels administradors.
- Sense `AUTH_DEV_USER` (de tota manera, s'ignora fora de `php -S`) ni dades d'accés al servidor.

## HTTPS

Certificat de Let's Encrypt emès el 2026-12-04 amb `certbot --nginx -d fires.fuab.cc --redirect` (DNS
`fires.fuab.cc` → `204.168.239.100`). Certbot ha afegit al fitxer d'nginx del servidor el bloc `listen 443` i la
redirecció 301 des d'HTTP; el `deploy/nginx/fires.fuab.cc.conf` del repositori és només la base HTTP. La renovació és
automàtica (`certbot.timer`); es pot comprovar amb `certbot renew --cert-name fires.fuab.cc --dry-run`.

## Pendents de la primera instal·lació

- **SSO**: que la UAB autoritzi el servei `https://fires.fuab.cc/login` al CAS (`ADMIN_USERS=1134509` ja configurat).
  Fins llavors el panell no és accessible i no es poden crear fires a producció.
