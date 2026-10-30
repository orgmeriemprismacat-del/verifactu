# WEB GRUP — correcció del transport de dades personals (30/10/2026)

**Estat:** IMPLEMENTAT en candidata #1426 · PARCIALMENT PROVAT de forma local/offline · **NO DESPLEGAT NI E2E**.  
**Front propietari:** WEB UC118 (formularis GRUP) / UC091 (oferta comercial). **Sense canvi a SIF, factures, Redsys ni a les migracions.**

## Risc real corregit en aquesta candidata

Els passos 2, 3 i 4 del navegador enviaven nom, cognoms, document, telèfon, email i adreça a endpoints PHP per `GET`, fet que podia deixar informació personal a URL, logs i telemetria. Els PHP consumien `$_GET` i alteraven l'estat de la sessió. La correcció usa `POST` i conserva el contracte de `DescompteGrup` i l'alta final idempotent UC118/091.

- `web/ajax/mostrar_pagina_descompte_grup.php`: primer pas `GET` sense dades personals que emet el mateix CSRF de sessió que després consumeix el formulari final.
- `web/js1619773569/mostrarDescompteGrup.min.js`: token conservat al navegador; passos 2–4 `POST`; el pas 2 deixa d'enviar vuit camps de contacte que el PHP no feia servir; passos 3–4 mantenen el contingut dins del cos POST, sense URLs amb PII.
- `web/inc/Uc118GroupFormTransport.php`: autenticació de sessió, comparació constant-time de CSRF, comprovació d'origen i `X-Requested-With` amb l'autoritzador WEB existent; claus POST exactes, camps escalaris i límit de bytes; no obre BD.
- Tres PHP de previsualització: `autorizePreview()` abans dels includes de BD; l'estat de grup inexistent es rebutja. Els valors de contacte només es llegeixen de `$_POST`.
- `enviamentPubli.php`: el navegador GRUP fa `POST`, ja admès pel servidor. `comHasConegutPrisma.php`: envia el valor no personal `1` perquè el servidor només necessitava el sentinel `0`, no el correu real.
- `mailingNou.php`: accepta la crida POST del footer GRUP amb comprovació d'origen; les crides legacy GET d'altres pantalles **encara existeixen** i no han estat eliminades en aquesta correcció acotada.

## Evidència executada

1. **PHP CLI 8.4.24 local, còpies de bytes coincidents amb els blobs Git de la branca**: `php -l` 2/2 PASS i `web/tests/uc118-group-form-transport-no-db.php` **9/9 PASS**. La classe té blob `188918f64b1bc2598ac500c3c2ca88328bfd32a1` i el test `cd4ff73027d54bc47c659e8d31ed9f32821eff1a`; els SHA Git de les còpies executades coincidien. Sense BD, HTTP ni sessions reals.
2. **V8 parse de les fonts JS de Github:** `mostrarDescompteGrup.min.js`, gate de privadesa, fixture negativa i orquestrador de paquet sense errors de sintaxi. S'ha eliminat el shebang només per a la compilació de V8 en memòria, sense alterar els fitxers Git.
3. **Gate estàtic executat en V8 sobre fonts exactes llegides del connector GitHub**: 9 escenaris correctes, incloses detecció de GET, manca de CSRF, lectura PII per PHP, manca d'origen o de `hash_equals`, email en GET i absència de token inicial. La regressió identificada del fals positiu de `hash_equals` s'ha corregit. Gate `web/tests/group-personal-data-transport-release-guard.cjs` blob `0928636f9ac5a15fa2f6bafbd07b3e28c739d60a`. **És execució de la lògica estàtica en V8 aïllat, no el runner Node del checkout complet.**
4. `sif/scripts/package-web-pay-ftps-dev.cjs` incorpora gate Node i proves negatives, més test PHP pur; la comprovació final continua condicionada a construir un checkout real net i verificar tots els fitxers.

## Límits i NO-GO encara vigents

- El mòdul **general de subscripció** continua tenint consumidors legacy que envien email amb `GET` i un endpoint que encara admet `GET` amb efectes. El full WEBSITE no s'ha certificat; aquest defecte requereix un canvi coordinat de tots els consumidors i proves del butlletí, **no només del GRUP**. No inventar compatibilitat global.
- El procés de confirmació de newsletter encara construeix un enllaç antic amb email a `?mail=`; fora de l'abast d'aquest transport GRUP.
- No s'ha executat el flux real d'alta de grup amb sessió i MySQL, ni s'ha provat Apache, càrrega del JS, navegadors, concurrència, reintents, snapshot comercial o E2E WEB→PAY.
- La responsable informa que **ja ha pujat SIF de `main`**. Aquesta correcció no obliga a tornar a pujar-lo. Cal contrastar la diferència `sif/public/pay-web.php` de la release, i comprovar el SIF físic abans de començar el checkout.
- **Cap FTP, DDL, SQL, flag, API de cobrament, factura, SMTP o AEAT.** No certificar que una prova de codi local és una acceptació d'entorn.

**Resultat QA:** els tres AJAX de GRUP són ara candidats coherentment protegits a la branca #1426 i passen les proves offline citades. **NO-GO** per declarar WEB/SIF/INTRA completa o operativa fins a la construcció integral i les proves d'entorn.
