# UC-058 — Gate de publicació de l'inspector privat · 18/10/2026

> **GATE PAY RECUPERAT EN BRANCA #1020 · 21/10/2026:** aquest candidat parteix de `main@c9b69d6da6f746131402725da030fc81cc83a681`; el manifest PAY de main (blob `97af56ef41c3b03c002fc9d0aed8d137c8bb585b`, 964 entrades SIF) és preservat íntegrament i incorpora **només 2 rutes privades** (966 en branca, exactament 1 cadascuna) per a l'inspector: `scripts/inspect-notification-outbox.php` i `src/Service/NotificationOutboxStatusInspector.php`. Les referències més avall al bloqueig `0/2` descriuen el **main històric i són SUPERADES PER** aquest tall de branca; el gate de manifest queda PASS estructural **a la candidata**, no a main. Cap builder PAY, PHP/Node natiu, permisos d'host ni E2E executats; sense merge, flags, DDL, FTP ni deploy. El manifest és compartit amb #976/#1099/#1115: abans de fusionar cal reconciliar qualsevol modificació concurrent, sense perdre cap ruta.

> **MANIFEST VIGENT 20/10/2026 · `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`:** blob `97af56ef41c3b03c002fc9d0aed8d137c8bb585b`, 964 rutes `sifFiles` úniques; continuen absents `src/Service/NotificationOutboxStatusInspector.php` i `scripts/inspect-notification-outbox.php` (**0/2**). Els blobs/recomptes previs són **SUPERATS PER** aquest tall. La mateixa #1020 incorpora el test de contracte, però la incorporació additiva de les rutes és del front propietari del manifest [#1165](https://github.com/orgmeriemprismacat-del/verifactu/issues/1165). Sense patch competidor, builder executat, FTP o deploy; runner Node/PHP ajornats.

> **REVALIDACIÓ MANIFEST 18/10/2026 · `main@4373d23079c819a4cda4d4c48468ed105eaf46a3`:** el blob de manifest actual és `cb9ebd762c54d9fe8ab5ed67f104870d9acdeff7` (no el `2baaa37e` històric): **963** `sifFiles` úniques i **0/2** rutes de l'inspector. Cal afegir-les additivament sobre el manifest que sigui vigent **dins del front propietari**, no dins d'aquesta #1020. Les referències inferiors a l'antic blob són història **SUPERADA PER** aquesta revalidació. El contracte Node està versionat però **NO EXECUTAT**; no fer builder, FTP ni activacions.

**Main auditat:** `2d5d100555bb26e1e9e84a96ce5d5136bb31c919`. **Manifest canònic:** `sif/config/pay-domain-deployment.json`, blob `2baaa37e0c4ff285035df63fb8f01d74091ce966`. Aquesta comprovació és additiva i no edita el manifest ni cap propietat d'altres PR.

## Troballa contrastada

El manifest a main declara `scripts/process-course-notification-outbox.php` i `scripts/run-payment-notifications.php`, però **NO** conté les dues rutes noves de la [PR #1020](https://github.com/orgmeriemprismacat-del/verifactu/pull/1020):

1. `src/Service/NotificationOutboxStatusInspector.php`
2. `scripts/inspect-notification-outbox.php`

La classe i el CLI estan implementats només a la branca #1020. **Resultat del control actual de declaracions: FAIL/BLOCKED (0 de 2)**. Afegir-los al manifest compartit correspon al front propietari del manifest quan aquest es reconciliï; no es crea una versió competidora del fitxer.

## Test/contracte versionat

`node sif/tests/run-uc058-inspector-release-manifest-no-db.cjs` comprova que les dues rutes apareguin exactament una vegada al manifest i que la font existeixi al checkout. Inclou sis fixtures sintètiques que han de distingir absència, duplicació i estructura invàlida. No connecta a BD, SMTP, Redsys, hosting ni llegeix secrets.

**Estat d'evidència:** validació estructural V8 de les entrades del manifest real, amb control sintètic que passa afegint les dues rutes: revisió de contracte, **no execució nativa Node d'aquest script**. `php -l`, runners PHP, MySQL i E2E segueixen expressament ajornats.

**Seguiment formal:** [issue #1165 · les dues rutes a l'inventari PAY compartit](https://github.com/orgmeriemprismacat-del/verifactu/issues/1165). La incidència documenta fitxers, prova de regressió i dependència del front propietari, sense implementar una via rival.

## Requisits de coordinació

Per resoldre el bloqueig cal incorporar **de manera additiva** els dos paths al `sifFiles` actual, sense perdre cap de les 963 entrades observades al tall, i tornar a executar el test, el builder real PAY i els preflights de release **quan se n'autoritzi la verificació**. La presència al manifest és necessària però no prova còpia efectiva, permisos de CLI, configuració privada, seguretat del hosting ni aptitud productiva.

**Semàntica:** la lectura `SENT` només significa acceptació pel canal, no recepció; `SENDING` ambigu mai autoritza replay SMTP. L'inspector és privat i read-only. Cap merge, FTP, DDL, flag ni desplegament.
