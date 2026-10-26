# UC-008 · Prova HTTP local amb sessió i MySQL reals

Continuació expressa «continua», 26/10/2026, sobre la PR #1336 a
`49b7d2a2539cbe52947e3d60fb2f9b01896d5301`. Mateix contracte d'incidències i
permisos; cap decisió sobre el ledger experimental ni activació.

## Defecte reproduït i reparació

El catch d'`sif/public/sif/incidencies/actions.php` delegava qualsevol Throwable
al JsonResponse compartit, que retorna el missatge de l'excepció. Una connexió
PDO fallida podia retornar diagnòstics SQL/nom de BD al client autenticat.

Control negatiu HTTP: 13 comprovacions completes passen, però la comprovació
següent rep **500 en lloc de 503** davant d'una BD sintètica inexistent.
La correcció és local a aquest endpoint: conservar només denegacions explícites
SifException 400/401/403/404/409/422; per als altres errors retornar 503,
`ok=false`, missatge genèric. No modifica JsonResponse, altres canals, classes,
configuració o manifest compartit. També protegeix l'obertura manual.

## Prova executada

`node sif/tests/browser/incident-panel-http.cjs`, Node 24.19.0 + Chromium,
PHP 8.4 i MySQL 8.4.13: **17 PASS / 0 FAIL**.

Els dos servidors PHP locals comparteixen només un directori temporal de
sessions: el principal apunta a `sif_test_uc008_http` amb migracions/seed actuals,
i el segon apunta a una BD de test deliberadament inexistent. Cap resposta,
ruta PHP, sessió ni consulta d'aquesta prova s'ha mockejat. L'inici de sessió
utilitza un POST signat HMAC a l'entrada real del panell, amb claus i actors
sintètics, i el navegador consumeix HTML/JS/CSP reals. No hi ha ruta de login
de proves afegida a producció.

Cobertura:

1. Anònim 401, GET d'accions 405, signatures caducades/manipulades 401.
2. Launch HMAC vàlid 303, cookie HttpOnly/SameSite Strict/path /sif/; replay 409.
3. Rol lector sense formularis de gestió; una falsificació de rol/actor al JSON
   no autoritza l'alta. CSRF incorrecte 403; JSON malformat 422.
4. Alta des del formulari, OPEN amb actor/rol real de sessió i un únic journal;
   replay mateix payload reutilitzat i payload divergent 409.
5. Assignació/evidència/resolució des dels formularis, criteri conservat i hash
   validat; criteri divergent 409; reobertura i replay de resolució antic 409.
6. Lector pot consultar el journal, sense claus/hashes interns.
7. Connexió fallida 503 sense SQLSTATE, nom de BD, PDO o diagnòstics del driver.
8. Resposta autenticada no-store; logout amb CSRF i posterior 401; cap error JS.

L'origen del runner queda restringit a HTTP de loopback, sense credencials a
URL. Les claus publicades són exclusivament fixtures sintètiques. Les sessions
es retiren després de parar els dos servidors; no s'inclouen als artefactes.

## Reproducció i CI preparada

El workflow `.github/workflows/uc008-http.yml` crea MySQL 8.4 amb
`sif_test_uc008_http`, instal·la PHP/Playwright, aplica el bootstrap segur
`TestDatabase::fresh()` i arrenca dos servidors PHP en loopback amb sessions
temporals. El mateix runner s'invoca amb:

```sh
UC008_HTTP_TEST_ORIGIN=http://127.0.0.1:18087 \
UC008_HTTP_UNAVAILABLE_ORIGIN=http://127.0.0.1:18088 \
node sif/tests/browser/incident-panel-http.cjs
```

Per usar Chromium del sistema, afegir
`PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH=/usr/bin/chromium`. Els servidors han de
rebre SIF_ENV=test, rols AUDITOR_FISCAL/SIF_ADMIN i fixtures de launch del workflow.
La prova local s'ha executat amb els mateixos processos PHP en dos contenidors
locals, no amb un runner de GitHub. YAML validat i JS/PHP lintats; aquest resultat
no acredita que GitHub Actions hagi executat el workflow.

## Límits que continuen oberts

No s'ha validat TLS/cookies Secure del hosting, el login/RBAC real d'Intranet,
menú de BD, transport entre hosts DEV/PRE, ni desplegament. El productor HMAC
és sintètic: el consumidor i la sessió PAY són reals, però això no certifica
la identitat/RBAC operativa de la intranet. El protocol durable #1176, les seves
polítiques de revisió/retenció/hash i el projector continuen separats i pendents.
CI i accés al hosting continuen bloquejats segons els registres del dossier 26.

[Evidència amb hashes](../../05-proves-i-evidencies/UC-008/2026-10-26-http-real-local.json).
