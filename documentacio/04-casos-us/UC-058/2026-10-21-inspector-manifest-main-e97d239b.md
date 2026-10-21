# UC-058 · Inspector privat i manifest PAY sobre main e97d239b

**Data de tall:** 21/10/2026. **Main revalidat:** `e97d239b3d015990aad70b7411b7ee55629d55ae`; **candidata:** [#1020](https://github.com/orgmeriemprismacat-del/verifactu/pull/1020), font prèvia `8aed024a387b069f8d3ec08870d5258ba0772fe1`, arxivada a `archive/uc058-inspector-pre-rebase-20261021-8aed024a`.

## Resolució de codi, no de desplegament

El manifest PAY de main `sif/config/pay-domain-deployment.json` blob `5472b4dcab7afdc9d0f47d026742b43758fb6b7d` consta de **965 rutes SIF úniques** i no inclou l'inspector. La candidata de #1020 conserva íntegrament les 965 rutes en ordre i totes les propietats JSON, i afegeix **exactament una vegada**:

- `scripts/inspect-notification-outbox.php`
- `src/Service/NotificationOutboxStatusInspector.php`

Manifest de la candidata blob `b4e86dd775ce5dc54ef1a28db87711ef7f25f5ec`, **967 rutes SIF úniques, 2/2 inspector**. No es torna a copiar el manifest antic de 966 rutes que ha quedat obsolet per un altre front. El codi PHP, CLI privat i regressions de #1020 es porten exactes, sense crear cap worker alternatiu ni fitxer en `public/`.

## Comportament preservat

`NotificationOutboxStatusInspector` només executa dos `SELECT` per UUID amb últims cinc intents, sense destinatari, payload, hash ni referència íntegra de proveïdor. `SENDING` és ambigu i requereix revisió; `SENT` acredita acceptació del canal, no recepció. `consistent_snapshot=false` reflecteix que no hi ha transacció lectora consistent amb els escriptors. El CLI `inspect-notification-outbox.php` només es pot executar en privat; no és una ruta HTTP.

## Propietat concurrent, comprovacions i NO-GO

El manifest és compartit amb altres PR, especialment #976, #1099 i #1115; cap dels HEAD comparats incorporava les dues rutes de l'inspector. Abans de qualsevol merge, el front que actualitzi el manifest haurà de preservar additivament tots els canvis en `main` posteriors a aquest tall. [Issue #1165](https://github.com/orgmeriemprismacat-del/verifactu/issues/1165) documenta el gate de release, ara **resolt en la declaració de codi en branca**, no qualificat al servidor.

**PASS estructural:** paritat exacta de rutes de main, unicitat i 2/2 en manifest candidat, 2 SELECT parametritzats, cap escriptura, límits de visibilitat i invocació. **NO EXECUTAT per ajornament:** runner Node `sif/tests/run-uc058-inspector-release-manifest-no-db.cjs`, PHP `run-uc058-status-inspector-pure.php`, PHP lint, builder real PAY, MySQL, permisos d'operador, concurrència, host/FTP, SMTP i E2E.

**Estat:** #1020 amb codi/packaging candidat complet, OPEN/DRAFT, sense merge, DDL, flags, FTP ni desplegament. `main` encara no porta l'inspector. Cap `original/` o `codi-drive/` modificat.
