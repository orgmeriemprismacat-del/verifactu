# UC-020 / UC-014 / UC-016 — PAY Redsys, curs ordinari i USOC: PDO, transaccions i factura prèvia

**Tall:** 20/10/2026. **Repositori:** `orgmeriemprismacat-del/verifactu`, **main consultat:** `2e896a69ed75921cf65d157b1264f8590341eec5`. **Font propietària:** [PR #976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976), branca `integration/uc016-grup-unificat-20261016` encara DRAFT; HEAD previ al canvi `b8c80221987e671bd1da4263936500a2bb272b51`. **NO MERGE NI DESPLEGAMENT.**

## Problema observat a la ruta del pagament

`sif/public/api/redsys/course-intent.php` utilitza `RedsysCoursePaymentIntentService::createForPayCheckout()`, que coordina una reserva GET_LOCK/RELEASE_LOCK per matrícula abans del checkout AP, ordinari o USOC. Aquest servei manté l'orquestració i la selecció del cobrament; és compartit amb UC-014/016 i UC-116, de manera que **no s'ha reimplementat a #1162 ni en un altre fitxer**.

A la versió de la branca #976, `sif/src/Service/RedsysCoursePaymentIntentService.php` (blob `120b9152edd9351a20370314e3f23589eb877171`), els dos `SELECT GET_LOCK/RELEASE_LOCK`, la consulta d'una factura F1 prèvia, la lectura de línies i assignacions, i els **4** commits dels camins ordinari i USOC no comprovaven tots els retorns `false` de PDO. Amb `PDO::ERRMODE_SILENT`, un `commit() === false` podria tornar la resposta com si la intenció Redsys i operació comercial s'haguessin consolidat. També `fetchAll() === false` d'assignacions podria semblar zero cobrat o provocar TypeError/warning en lloc d'un 503 tècnic.

**El defecte és de codi/contracte PDO; no s'ha reproduït un pagament incorrecte real.**

## Implementació selectiva

| Element | SHA blob |
| --- | --- |
| `RedsysCoursePaymentIntentService.php` a #976 abans | `120b9152edd9351a20370314e3f23589eb877171` |
| `RedsysCoursePaymentIntentService.php` nou candidat | `ce2c3f575cd80a903fabb78bef43b91fcb20373d` |
| Runner `sif/tests/run-uc020-course-intent-owner-pdo-offline.php` | `1f86c108f804d19e1fa22650091c9d81e4dd489d` |

- **GET_LOCK**: 1 permet continuar, 0 és conflicte de concurrència `409`, fals/null/SQLSTATE tècnic és `503`. Manté `SELECT GET_LOCK(?, 8)` i la mateixa clau `sif:uc014:course:<ID>`. `RELEASE_LOCK` ha d'acreditar 1, no exposar paths/SQL del hosting.
- **4 commits i 2 inicis de transacció**: exigeixen `PDO::commit()/beginTransaction() === true`; si és fals o llança `PDOException`, generen `SifException::unavailable(503)`. El resultat del commit pot ser ambigu: abans de reintentar el DS_ORDER cal conciliació SIF/banc, no crear una altra ordre com a fallback. **2 rollbacks** ara comproven el resultat; el servei no respon èxit davant fallada de revertir.
- **Factures F1 ja emeses:** relectura sota `FOR UPDATE` amb el mateix SQL i scopes, línies immutable i assignacions `payment_allocation` confirmades. `prepare/execute/fetchAll=false` són 503; un SELECT executat correctament sense factura continua conflicte `409`, mai permís de crear una F1 nova. Es conserva la comprovació d'un únic producte de la mateixa matrícula, el descompte negatiu reconciliable, suma exacta, `CHARGE/COMPENSATION/REFUND` i el saldo pendent abans de crear la intenció.
- **Helpers privats** `queryRequired/columnRequired/rowsRequired/beginRequired/commitRequired/rollBackRequired`: diferencien absència legítima SQLSTATE `00000/02000` d'indisponibilitat, sense alterar snapshots, tarifes, tipus USOC o propietats fiscals.

**Solapament important:** [#1098](https://github.com/orgmeriemprismacat-del/verifactu/pull/1098) també modifica `RedsysCoursePaymentIntentService.php` però amb un blob diferent (`19e580a2b2f498b14c5dd2e8133e8c6194d81bd6`) i no està integrat. Aquest patch s'ha fet **sobre el fitxer propi de #976**, no a `main` ni a #1098; cal reconciliar els dos deltes quan s'integri UC-116, sense promocionar tota una branca antiga.

## Evidència executable, limits

PHP 8.4.24, sense MySQL o serveis. S'ha executat **56/56 PASS** i `php -l` de l'extracte i del runner **PASS** amb mètodes privats byte-idèntics al nou blob: `assertPreissuedCourseInvoiceAllocatable` 3600 bytes, checksum determinista 131 `2ac6e018`; els sis helpers 2784 bytes, checksum `2c72af71`. El runner es publica sense aliases: via `src/autoload.php` crea el servei real amb `ReflectionClass::newInstanceWithoutConstructor` i prova les mateixes funcions en CI. **El test local usa només els mètodes exactes i un `cents()` equivalent de fixture; no s'ha executat localment el fitxer complet de 1.1k línies ni tota l'orquestració.** Per això, el `php -l` del fitxer complet i el runner contra la classe completa encara són **NO EXECUTATS** i s'han afegit al workflow; no atribuir un PASS fins a veure passos.

Escenaris: transaccions `begin/commit/rollback` falses i excepcionals, falsos/SQLSTATE al SELECT, cua de resultats, `FOR UPDATE`, rebut F1 80€ amb un producte 100€ i línia de descompte -20€, 30€ confirmats i sol·licitud fins a 50€, excedent per un cèntim, matrícula equivocada, F1 absent, assignació ja coberta, tipus de pagament invàlid i errors PDO a les tres consultes de la factura.

[Workflow sense BD](../../../.github/workflows/uc020-course-intent-owner-pdo-offline.yml). **NO EXECUTAT:** MySQL, locks de dues sessions, pagament Redsys, HMAC, WEB, callback, SIF factura real/PDF/QR/AEAT, privadesa documental, PRE/PROD, permisos/DDL i desplegament.

**Estat:** IMPLEMENTAT EN BRANCA PROPIETÀRIA, PROVAT PARCIALMENT OFFLINE, NO VERIFICAT E2E, UC-020 global **PARCIAL/NO-GO**. No merge, flags, FTP, dades o facturació real.
