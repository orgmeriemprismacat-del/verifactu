# UC-058 — Inspector privat de notificacions, reconciliació de #1020

> **GATE PAY RECUPERAT EN BRANCA #1020 · 21/10/2026:** aquest candidat parteix de `main@c9b69d6da6f746131402725da030fc81cc83a681`; el manifest PAY de main (blob `97af56ef41c3b03c002fc9d0aed8d137c8bb585b`, 964 entrades SIF) és preservat íntegrament i incorpora **només 2 rutes privades** (966 en branca, exactament 1 cadascuna) per a l'inspector: `scripts/inspect-notification-outbox.php` i `src/Service/NotificationOutboxStatusInspector.php`. Les referències més avall al bloqueig `0/2` descriuen el **main històric i són SUPERADES PER** aquest tall de branca; el gate de manifest queda PASS estructural **a la candidata**, no a main. Cap builder PAY, PHP/Node natiu, permisos d'host ni E2E executats; sense merge, flags, DDL, FTP ni deploy. El manifest és compartit amb #976/#1099/#1115: abans de fusionar cal reconciliar qualsevol modificació concurrent, sense perdre cap ruta.

**Base:** `main@4373d23079c819a4cda4d4c48468ed105eaf46a3`, 18/10/2026. **Font intacta:** PR [#1020](https://github.com/orgmeriemprismacat-del/verifactu/pull/1020) @ `98f5e7eb8cb8bb6e19eead3a8b21ddf99293267c`; còpia anterior a `archive/uc058-inspector-pre-reconcile-20261018-98f5e7eb`. **Estat:** candidata sense merge ni desplegament.

## Prova de propietat i procedència

Els 8 paths nous propis de #1020 no coincideixen amb cap dels 198 paths de main canviats des de la base antiga `2d5d1005`; per tant la reconstrucció els afegeix sobre el main nou sense suplantar cap fitxer de l'altre front. Els dos PHP runtime i els dos runners de proves, així com les dues evidències V8, es preserven **amb els mateixos blobs** que #1020. Els dos dossiers de #1020 reben només una nota inicial de vigència; l'històric i els `SUPERADA PER` anteriors es conserven.

## Recorregut observacional

`sif/scripts/inspect-notification-outbox.php UUID_NOTIFICATION` només des de CLI privat → `ConnectionFactory::make` de SIF → `NotificationOutboxStatusInspector::inspect` → `SELECT` parametritzat d'`notification_outbox` → `SELECT` parametritzat dels últims cinc `notification_delivery_attempt` → resposta JSON reduïda, sense destinatari, payload, hash, referència completa del proveïdor ni credencials.

`SENDING` o `FAILED` exigeixen revisió manual, sense autoritzar cap `claim`, `complete`, `requeue`, `send` ni recreació fiscal. `SENT` acredita únicament l'acceptació del **canal**, no la recepció efectiva del destinatari. Les dues lectures no formen una instantània transaccional consistent i poden veure un canvi concurrent: `consistent_snapshot=false`. L'eina d'inspecció no és el worker CURS de #969 ni el suplementari PACK/REGAL/GRUP integrat; tampoc és una API HTTP ni el panell INTRANET.

## Manifest PAY i bloqueig de publicació

El `sif/config/pay-domain-deployment.json` de main fixat, blob `cb9ebd762c54d9fe8ab5ed67f104870d9acdeff7`, conté 963 rutes `sifFiles` úniques i no declara `src/Service/NotificationOutboxStatusInspector.php` ni `scripts/inspect-notification-outbox.php` (**0/2, FAIL/BLOCKED esperat**). Afegir-les additivament al manifest **és responsabilitat del front compartit de release**, segons [issue #1165](https://github.com/orgmeriemprismacat-del/verifactu/issues/1165); cap nova versió de manifest en aquesta candidata.

La prova `sif/tests/run-uc058-inspector-release-manifest-no-db.cjs` exigeix dues declaracions úniques i fitxers físics al checkout. Això és un gate de composició, no prova l'overlay efectiu del hosting. El lliurament privat ha de quedar fora de `sif/public/` i restringit a operadors autoritzats.

## Proves i pendent d'entorn

**PASS revisió estàtica:** lectura de codi i blobs per confirmar 2 SELECTs limitats, paràmetres de UUID, exclusió de dades personals/sensibles i cap mutació ni SMTP; 8 paths de font disponibles en la candidata. Aquest PASS no és l'execució de la suite PHP ni del runner Node.

**NO EXECUTAT per ajornament:** lint/runner PHP, Node natiu, MySQL, simultaneïtat, transport SMTP, builder real PAY, paquet complet, permisos d'host, observació de dades i E2E. Les evidències V8 heretades són fotografies dels blobs originals, no substitueixen aquests controls.

**Dependències:** #969 és propietària de CURS/lot/rebut; #903 rebut manual; #976 GRUP; els transports principals PACK/compra REGAL estan ja integrats a main des de #902. No s'han modificat `original/`, `codi-drive/`, secrets, migracions, flags o escriptors fiscals.

**Conclusió:** inspector implementat com a candidat, **no integrat**, bloqueig de packaging formal i entorn no qualificat. UC-058 global continua PARCIAL/NO-GO.
