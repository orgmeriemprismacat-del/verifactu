# UC-017 · Preflight de custòdia WEB ↔ PAY (Comvive)

**Estat:** diagnòstic candidat, no executat al servidor. #2149 integrada a main; #2028 i #2027 continuen pendents d'acceptació operativa.

## Objectiu i límits

Acreditar que la reserva WEB (PHP-FPM), el checkout PAY (PHP-FPM) i el cron de correu REGAL (PHP CLI del mateix usuari/runtime que `scripts/cron/correus-confirmacio-pagament-regal.php`) accedeixen al mateix document privat amb el contracte real de custòdia 0700/0600, segell, SHA-256, lectura de bytes. Només dades sintètiques, sense BD, Dompdf, SMTP, Redsys, AEAT o canvi de flags operatius. No acredita permisos d'un entorn diferent, cron real programat, ni el flux de compra complet.

**Important:** no emplenar `SIF_GIFT_WEB_CARD_ROOT` a PAY per fer només la prova: RedsysGiftPaymentIntentService considera una arrel operativa no buida fins i tot si el flag és OFF i pot bloquejar nous intents sense PDF. Tampoc desactivar unilateralment una arrel/flag operatiu si ja existeixen intents marcats. La prova utilitza variables QA independents i només fa overrides en memòria del procés diagnòstic.

## Preparació per FTP, DEV primer

1. Confirmar desplegament dels fitxers de #2149, tant WEB com PAY. Confirmar les rutes físiques reals del DocumentRoot WEB/PAY amb Comvive, no deduir-les del domini.
2. Crear manualment una arrel dedicada dins `WEB htdocs/private/targetes-regal` (fora dels dos DocumentRoot), amb permís 0700, no symlink. Verificar que no queda publicada per Alias Apache. No ampliar permisos ni obrir directoris si PAY no pot llegir.
3. Afegir temporalment a les configuracions privades existents `private/config/runtime-secrets.ini` de WEB i PAY (no substituir el fitxer):

```ini
SIF_GIFT_WEB_CARD_QA_ENABLED="1"
SIF_GIFT_WEB_CARD_QA_ROOT="RUTA_FISICA_REAL_WEB_PRIVATE_TARGETES_REGAL"
SIF_GIFT_WEB_CARD_QA_WEB_PUBLIC_ROOT="RUTA_FISICA_REAL_WEB_PUBLIC"
SIF_GIFT_WEB_CARD_QA_TOKEN="TOKEN_TEMPORAL_ALEATORI_PROPI_MINIM_32_CARACTERS"
```

Mateixes rutes de l'entorn i token temporal diferent dels secrets d'API, mai a URL, GitHub o correu. Si l'arrel operativa ja està configurada, QA exigeix coincidència. No tocar `SIF_GIFT_WEB_CARD_ENABLED`, cutover, SMTP ni altres flags. El diagnòstic rebutja PROD i hosts diferents.

4. El fitxer font és `sif/scripts/qa/uc017-web-gift-storage-probe.php`. Està fora dels manifestos de release perquè és temporal. Copiar **només durant la finestra de prova** via FTP als llocs següents, sota el mateix nom:
   - WEB-DEV: `htdocs/public/uc017-web-gift-storage-probe.php`.
   - PAY-DEV: `htdocs/public/uc017-web-gift-storage-probe.php`.
   - PAY-DEV: `htdocs/scripts/uc017-web-gift-storage-probe.php` (privat, per cron).
   - Si el layout real és diferent, no improvisar: adaptar i revisar abans. Els scripts exigeixen els directoris germans `public`, `app` o `src`, `config`.

## Execució i evidència

1. Obrir `https://web-dev.prisma.cat/uc017-web-gift-storage-probe.php`, introduir token per POST. Genera un únic directori sintètic `.uc017-probe-<nonce>` sota l'arrel privada, usant el writer real. Retorna nonce, SHA-256, mida i hash del codi de custòdia; no PDF ni dades reals.
2. Obrir `https://pay-dev.prisma.cat/uc017-web-gift-storage-probe.php`, introduir token, nonce i SHA-256 retornats per WEB. PAY només llegeix i comprova els mateixos bytes.
3. Afegir només al fitxer privat de PAY:

```ini
SIF_GIFT_WEB_CARD_QA_NONCE="NONCE_DEL_RESULTAT_WEB"
SIF_GIFT_WEB_CARD_QA_SHA256="HASH_DEL_RESULTAT_WEB"
```

Executar una vegada la còpia privada amb una tasca temporal del panell Comvive, **mateix executable PHP, usuari i restriccions del cron REGAL**, sense args. Capturar stdout/estat de sortida del panell o redirecció a fitxer privat controlat si el panell ho permet; no publicar un log. El script no envia correu. Eliminar la tasca temporal immediatament després.
4. Conservar les tres sortides JSON sanejades amb rol, entorn, hora, nonce, SHA-256, mida, hash de codi i estat. Els tres han de ser `SYNTHETIC_PROBE_OK`, mateix nonce, hash PDF, mida i hash de codi. La còpia CLI ha de donar codi 0. Un resultat verd de PHP-FPM no acredita el cron.
5. Confirmar a Apache/Comvive que l'arrel privada no està servida per HTTP (incloent àlies, rutes antigues i symlinks); no buscar ni publicar targetes reals. Repetir a PRE amb hosts `web-pre.prisma.cat`, `pay-pre.prisma.cat`, rutes i token propis, mai reutilitzar prova DEV.

## Si falla

- `PRIVATE_ROOT`: ruta incorrecta, open_basedir, arrel pública/no privada, discrepància de configuració o permisos; consultar Comvive.
- `ISOLATED_PROBE`: falta accés al directori o nonce incorrecte.
- `WEB_WRITE`: permisos, link/flock/rename, escriptura o verificació de segell.
- `PAY_READ`: UID/ACL/open_basedir, directori diferent, lectura o hash divergent.

No relaxar 0600/0700 a 0644/0755 ni publicar el PDF. Si el proveïdor no permet la compartició segura entre processos, obrir implementació de transport intern HTTPS autenticat i de només lectura, amb autorització SIF, prova de hash i clau exclusiva. No donar per implementada aquesta alternativa amb el preflight.

## Neteja i GO

Retirar els dos endpoints HTTP, el script/cron temporal, el token i totes les variables QA dels fitxers privats. Eliminar via FTP **només** el directori `.uc017-probe-<nonce>` creat durant aquesta sessió, mai fitxers de regals, marcadors reals o carpetes de producció. Verificar que els endpoints ja no existeixen. Conservar només els resultats sanejats a l'evidència tècnica.

Encara amb preflight verd: activar els flags operatius coordinadament només després d'aprovació del pla de tall i prova funcional de compra, KO/OK, reintents, outbox, vigència, lliurament fiscal i compatibilitat històrica. PROD necessita verificació pròpia acordada amb Comvive; no extrapolar DEV/PRE. No s'ha executat cap acció de servidor ni s'han executat proves en aquesta PR.
