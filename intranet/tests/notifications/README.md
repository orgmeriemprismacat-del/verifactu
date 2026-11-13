# Proves de notificacions amb dades sintètiques

Les proves offline s'executen amb `sh intranet/tests/run-notifications-offline.sh`.
PHP 8.4, mysqli, cURL, PDO, ctype, mbstring i pcntl per a la concurrència local.

## MySQL i HTTP locals

**Només en un contenidor descartable**, publicar MySQL 8 a `127.0.0.1:13369`;
no reutilitzar un túnel o una BD amb dades. Els tests requereixen doble opt-in,
usuari `root` sense contrasenya exclusiu del contenidor i el marcador
`PRISMA_NOTIFICATION_SYNTHETIC_ONLY`. El bootstrap refusa una BD preexistent
que no porti aquest marcador. No s'importa ni s'exporta cap dada del hosting.

```sh
export PRISMA_NOTIFICATION_TEST_ALLOW_DATABASE=1
export PRISMA_NOTIFICATION_TEST_MYSQL_PORT=13369
export PRISMA_NOTIFICATION_TEST_WORK=/workspace/work/notifications-http
export PHP_TEST_BINARY=php
mkdir -p "$PRISMA_NOTIFICATION_TEST_WORK"
php intranet/tests/test-notifications-mysql.php
php intranet/tests/test-notification-worker.php
php intranet/tests/notifications/http-fixture.php seed
```

Arrencar el servidor PHP local, en una terminal separada, amb aquests valors
**sintètics**, mai amb un fitxer de secrets de hosting:

```sh
SIF_ENV=development \
SIF_LEGACY_INTRANET_DB_DSN='mysql:host=127.0.0.1;port=13369;dbname=intra_dev;charset=utf8mb4' \
SIF_LEGACY_INTRANET_DB_USER=root \
SIF_LEGACY_DB_DSN='mysql:host=127.0.0.1;port=13369;dbname=web_dev;charset=utf8mb4' \
SIF_LEGACY_DB_USER=root \
INTRA_NOTIFICACIONS_ENABLED=1 \
INTRANET_ALLOWED_ORIGINS=https://intranet-dev.prisma.cat \
WEB_ERROR_NOTIFICATIONS_FEED_ENABLED=1 \
WEB_ERROR_NOTIFICATIONS_HMAC_SECRET=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa \
php -d session.save_path="$PRISMA_NOTIFICATION_TEST_WORK/sessions" \
  -S 127.0.0.1:18869 intranet/tests/notifications/http-router.php
```

En l'altra terminal:

```sh
python3 intranet/tests/test-notifications-http.py
node intranet/tests/test-notifications-browser.cjs
```

Per repetir-les, aturar el servidor, tornar a fer `http-fixture.php seed` i
reiniciar-lo: les proves de lectura i descart canvien expressament les dades.
Playwright/Chromium han d'estar instal·lats; `CHROMIUM_PATH` és opcional.
Les dues còpies portables de journal/protocol es contrasten byte a byte.

El router de prova adapta HTTPS en memòria i el navegador usa un pont a loopback.
Això prova el PHP real, el bootstrap de sessió, CSRF, rols, MySQL i la vista/JS;
**no** el certificat TLS, DNS, Apache rewrite, el login real ni l'HMAC entre els
hosts reals. No desplegar cap fitxer de `tests/` al DocumentRoot.
