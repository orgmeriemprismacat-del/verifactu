# UC-058 · Inspecció privada de només lectura sobre main@0e2d556e

> **GATE PAY RECUPERAT EN BRANCA #1020 · 21/10/2026:** aquest candidat parteix de `main@c9b69d6da6f746131402725da030fc81cc83a681`; el manifest PAY de main (blob `97af56ef41c3b03c002fc9d0aed8d137c8bb585b`, 964 entrades SIF) és preservat íntegrament i incorpora **només 2 rutes privades** (966 en branca, exactament 1 cadascuna) per a l'inspector: `scripts/inspect-notification-outbox.php` i `src/Service/NotificationOutboxStatusInspector.php`. Les referències més avall al bloqueig `0/2` descriuen el **main històric i són SUPERADES PER** aquest tall de branca; el gate de manifest queda PASS estructural **a la candidata**, no a main. Cap builder PAY, PHP/Node natiu, permisos d'host ni E2E executats; sense merge, flags, DDL, FTP ni deploy. El manifest és compartit amb #976/#1099/#1115: abans de fusionar cal reconciliar qualsevol modificació concurrent, sense perdre cap ruta.

**Data 20/10/2026.** **Main fixat:** `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. **Font de la PR propietària [#1020](https://github.com/orgmeriemprismacat-del/verifactu/pull/1020):** `5be80ee8473df103b2a25dc8d319cac59b41d781`; preservada a `archive/uc058-inspector-pre-rebase-20261020-5be80ee8`. Candidat exclusivament d'inspecció: no és un worker alternatiu ni una API HTTP.

## Implementació i paritat de fitxers

Els dos PHP executables, les dues regressions i les tres fonts de prova/històric no afectades per main s'han preservat del HEAD anterior. Les dues fitxes que contenen SHA antics guanyen una nota superior amb el nou manifest, mantenint el text preexistent, les decisions i les referències `SUPERADA PER`.

- `sif/src/Service/NotificationOutboxStatusInspector.php` @ `6b058ed2cd57db17af7dff7887e085c803e090ef`: estrictament dos SELECTs preparats, lectura per UUID, metadades d'un outbox i com a màxim cinc intents de lliurament, sense fer `claim`, `complete`, `requeue`, `cancel`, `send` o UPDATE.
- `sif/scripts/inspect-notification-outbox.php` @ `5440b7a9dc4e19a163541d45338d6b6eff286226`: CLI privat, un sol UUID, JSON sense payload, destinatari, hash, secret ni identificador íntegre del proveïdor.
- `sif/tests/run-uc058-status-inspector-pure.php` @ `1bd9f647a4d8be2b88262f54d71d0cc0533567d2`: fixture PDO només amb SELECT.
- `sif/tests/run-uc058-inspector-release-manifest-no-db.cjs` @ `0e5465192b744be49e7c427d5001b97f7f9c6aeb`: 6 fixtures sintètiques del contracte de composició; exigeix ruta única i font existent al checkout.

El resultat `SENT` significa **acceptació pel canal**, no lliurament ni recepció final del correu; `SENDING` és ambigu i exigeix investigació, mai reintent automàtic. `consistent_snapshot=false`: les dues SELECTs poden intercalar-se amb `claim`/compleció d'un altre procés. Aquesta limitació és visible al resultat.

## Bloqueig real de publicació

`sif/config/pay-domain-deployment.json` és compartit entre fronts i el seu blob en el main revisat és `97af56ef41c3b03c002fc9d0aed8d137c8bb585b` amb **964 `sifFiles`** i 0 rutes de l'inspector. Cal incorporar additivament:
1. `src/Service/NotificationOutboxStatusInspector.php`
2. `scripts/inspect-notification-outbox.php`

**Responsable del manifest:** front que efectuï la pròxima reconciliació de release; incidència [#1165](https://github.com/orgmeriemprismacat-del/verifactu/issues/1165). Les rutes han d'estar al paquet privat PAY, no a `sif/public/` (DocumentRoot HTTP). No se'n crea un manifest alternatiu ni s'editen les versions d'altres PR. El test de composició ha de continuar **FAIL/BLOCKED** mentre les dues rutes faltin: no ocultar-ho amb un skip.

## Límits i proves

**PASS revisió estructural:** dos SELECTs parametritzats, límit de cinc intents, ocultació de dades sensibles, estats informatius, rutes privades i paritat de fonts inspeccionades. És comprovació de text/blobs, no execució de PHP/Node.

**NO EXECUTAT expressament:** PHP lint, PDO sintètic natiu, Node contract natiu, builder/preflight PAY, MySQL8, permisos reals d'operador, simultaneïtat, SMTP, PDF, Redsys, AEAT, entorn i E2E.

Dependències separades: #969 worker CURS i rebut històric; #903 `MANUAL_COURSE_RECEIPT`, #976 GRUP, transport PACK/REGAL ja integrat. `DashboardNotificationService` és una safata SIF/INTRANET i no el lector d'intents SMTP.

**Estat:** implementació de lector i regressions **en branca #1020**, release bloquejada per manifest extern, entorns pendents. Sense merge, flags, DDL, FTP ni desplegament. UC-058 global continua parcial.
