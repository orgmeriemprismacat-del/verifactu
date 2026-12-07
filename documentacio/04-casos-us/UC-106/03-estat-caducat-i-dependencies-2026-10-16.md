> **Increment de codi posterior, 16/10/2026:** [productors portal/secretaria, autenticació, dependències i proves](07-acces-portal-secretaria-2026-10-16.md). CURS individual implementat en aquesta candidata; selector adaptat dins del front propietari #1004, commit `bdcac772516511504e5c25a7f61389cf8b4d2011`. Ratificació indexada al front #983, commit `912c3d17e8e7e8981b3f9cb3c19201d5ed322b1f`, encara **EN BRANQUES**. **SUPERADA PER aquest increment** la manca dels productors segurs d'aquest abast i el pendent d'indexació del tall anterior. Es conserven els antecedents; integració del menú/portal instal·lat, altres models i proves finals continuen pendents. Cap merge ni desplegament.

> **Ratificació de les tres vies, 16/10/2026:** [correu, secretaria/intranet i cursos del portal](05-tres-vies-acces-pagament-2026-10-16.md). Es conserven totes tres; no cal escollir-ne una. Revisió original/codi-drive amb SHA i defecte d'autorització del generador del portal. #1004 substitueix #987 i ja implementa handoff USOC **en branca**; #990 ha avançat a `948475e2c53193938b207dc54d0fa2a4dfeb2087`. **SUPERADA PER aquest tall** qualsevol lectura de «handoff absent» com a absència global o decisió funcional pendent. El portal canònic complet encara no està promocionat. Proves d'entorn ajornades; UC-106 parcial.

> **Coordinació posterior del 16/10/2026:** #990 ja conté el journal connectat als tres writers i la revisió privada assistida, commit `e71f09b574ba5ba11803bb2d1c9baf7eed9e3707`, encara **EN BRANCA**. [Implementació, migració preparada i límits](https://github.com/orgmeriemprismacat-del/verifactu/blob/e71f09b574ba5ba11803bb2d1c9baf7eed9e3707/documentacio/04-casos-us/UC-106/04-journal-i-revisio-operativa-2026-10-16.md). **SUPERADA PER aquest increment** la manca de journal implementat indicada a continuació; es conserva el tall original. Continuen pendents el manifest, integració, esquema/configuració autoritzats i el handoff segur/UI al comprador. La CLI no reemet enllaços ni cobra.

# UC-106 · Estat de pagament caducat i continuació de la implementació

**Baseline:** `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`, 16/10/2026. Aquest lot és posterior a #988, ja integrada; no reobre original/codi-drive ni els lectors consolidats.
Regles reconsultades: AGENTS, registre canònic i protocol; es mantenen DEC-UC106 (matrícula persistent, UC-115 PAUSADA), DEC-UC107 (duplicat 0/1), DEC-IDPAG i contracte UTC de #984.

## Defecte resolt en aquesta candidata

`RedsysCoursePaymentStatusService::status()` retornava PENDING sense consultar EXPIRES_AT quan encara no hi havia notificació o aquesta no era terminal/validada. La creació/reutilització de la intenció ja comprovava el venciment. Això produïa estats contradictoris en la recuperació del pagament.

Ara els dos fallbacks passen per `pendingStatus()`:
- intenció PENDING amb venciment UTC futur: PENDING;
- data explícita vençuda, igual a l'instant actual, malformada o impossible: REVIEW;
- EXPIRES_AT explícitament NULL: PENDING, conservant el contracte històric sense venciment; no autoritza per si mateix la reutilització a PAY;
- camp absent: REVIEW, sense considerar dades incompletes una vigència acreditada;
- CANCELLED/REVIEW i notificacions ERROR/VALIDATED conserven la precedència anterior. Un cobrament ja materialitzat continua CONFIRMED encara que el rellotge hagi avançat.

S'usa el vocabulari REVIEW que ja consumeix el canal, no un estat públic nou. L'argument opcional `DateTimeImmutable $now` és intern per a prova determinista; l'API continua cridant amb tres arguments i no llegeix cap rellotge del navegador. No s'escriu STATUS a BD, no es renova DS_ORDER, no es crea cobrament/factura ni baixa acadèmica.

## Recorregut i recuperació real

PAY conserva la capacitat de lectura a `PayCourseReturnContext`; `PayCourseStatusClient` i l'API interna `POST /api/redsys/course-status.php` consulten SIF amb DS_ORDER/IDPAG. L'API exigeix autenticació interna i rol PAYMENT_CHANNEL, i retorna no-store. El servei comprova el mateix origen CURS/IDPAG abans de consultar la notificació.
Aquesta correcció acaba la incoherència de presentació del TTL. REVIEW significa revisió/reconciliació del mateix expedient; no autoritza repetir alta ni càrrec. La resolució de callback tardà i el worker conserven les seves polítiques.

## Coordinació: dependències en desenvolupament

| Peça | Tall consultat | Responsabilitat i límit |
| --- | --- | --- |
| #988 | MERGED `ac7ca979e6e9019bf425f60054038c9f60a8b6d4` | Text de plaça, quatre lectors SQL i dossier integrats |
| #990 | OPEN, head `08c400e4e46245624f2dd14488b4af8942273926` | Mutex als writers ordinari/USOC/TALLER, cleanup Throwable i token al final; **no integrat a main** en aquest tall |
| #989 | Lot CI/documentació UC-112 | No modifica el servei d'estat; aquesta correcció no competeix amb aquell lot |
| #957/#963 | JS d'inscripció compartit | No es crea un tercer canvi del JS de preview/preu/recuperació |
| #874/#885 | Client/candidata UC-014 | Recuperació PAY i circuit complet als fronts corresponents |

S'han llegit el helper `Uc107EnrollmentWriteScope` i els writers ordinari/USOC exactes de #990: lock pre-IDPAG, verificació de propietat, commit/confirmPersisted i resposta neutral d'error. No se'n copia el codi aquí.
El seu dossier encara deixa **journal durable d'errors/SMTP i recuperació autenticada pendents**. Un missatge de consultar secretaria és contenció manual; no s'ha de presentar com a saga automàtica implementada.
Cal preservar el text corregit per #988 quan #990 es reconciliï amb main, i incorporar els helpers al manifest a través del seu front propietari.

**SUPERADA PER aquest lot**, només quan s'integri, l'afirmació del dossier anterior que la consulta d'estat CURS encara no valida el venciment. El pendent de wiring de main continua vigent mentre #990 no s'integri.

## Proves realment executades

PHP CLI **8.3.6**, servei i repositoris reals carregats per l'autoload del projecte; PDO/PDOStatement de prova que només admeten tres SELECT coneguts, sense drivers de BD:
- Mateix runner sobre el servei original de main: **51 PASS / 30 FAIL**, exit 1.
- Servei corregit: **81 PASS / 0 FAIL**, exit 0; 27 escenaris per UTC, Europe/Madrid i Asia/Tokyo.
- Inclou futur, passat, frontera exacta, NULL històric, data invàlida, bytes NUL, tipus incorrecte, notificació pendent/validada/rebutjada, cua incompleta/incident, cobrament confirmat després del TTL, identitat incorrecta i rellotge per defecte dels cridadors de tres arguments.
- `php sif/tests/run-uc106-persistent-enrollment-offline.php`: **9/9 PASS**, seguit dels 81 casos d'estat, ara connectats al runner establert.
- `php web/tests/uc106_deferred_course_payment_policy_test.php`: **8/8 PASS**.
- `php -l`: servei, dos runners i test d'integració modificats, **4/4 PASS**.

**Prova MySQL preparada, NO EXECUTADA:** `RedsysCoursePaymentStatusServiceTest::testExpiredUnnotifiedIntentIsReviewWithoutMutatingStoredIntent` comprova REVIEW en lectura i la mateixa intenció encara PENDING amb el venciment original a BD. Només el test canvia la data per construir la fixture.
NO EXECUTAT: MySQL, concurrència, HTTP/HMAC real, navegador, SMTP, Redsys, PDF/QR/AEAT i E2E/hosting. Es respecta l'ajornament fins al final del desenvolupament. No s'hereta CI verd.

Ordre de regressió: `php sif/tests/run-uc106-course-status-no-db.php`. Fonts, resultats i límits: [evidència](../../05-proves-i-evidencies/UC-106/2026-10-16-course-status-no-db.json).

## Estat de desenvolupament

Aquest lot resol el pendent executable d'estat caducat de la frontera UC-106/112. **La UC global encara no està acabada**: la connexió d'escriptors i la recuperació durable estan al front #990/UC-107 i UC-014, i no és lícit duplicar-ne la implementació.
Integrar components, implementar recuperació i provar l'entorn són passos diferents. Les proves finals ajornades no són una decisió funcional absent. Sense merge, desplegament, FTP, migracions ni flags en aquesta candidata.

