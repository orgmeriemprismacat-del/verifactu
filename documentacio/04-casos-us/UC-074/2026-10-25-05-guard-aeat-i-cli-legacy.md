# UC-074 · Barrera d'origen AEAT i retirada controlada de l'antic CLI · 25/10/2026

**Base de la candidata:** `main@175bb506144a2b13223f310a83e5a79e8eb4536f`; PR #1316. **Estat:** codi corregit en branca, NO integrat, NO desplegat.

## Defectes verificats

### UC074-RECORD-SOURCE-01 — no inventar un registre fiscal sense `aeat_original`

En `FiscalRecordPayloadBuilder::basePayload()`, si el registre anterior no conté un snapshot `aeat`, no es genera `aeat_original`. `FiscalRecordTransitionValidator` té un retorn primerenc quan aquesta dada manca. El motor antic pot crear una entrada fiscal merament local sense el XML AEAT real. És incompatible amb el circuit nou d'aprovació UC074 com a prova d'una anul·lació/subsanació registral autèntica.

**Correcció:** `FiscalRecordUc074AeatOriginGuard::assertOfficial()` exigeix `RegistroAlta`, `header`, `record.IDFactura` i `record.SistemaInformatico` no buits. S'invoca en `FiscalRecordUc074ApprovalService` abans de registrar una aprovació i en la **creació nova** de `FiscalRecordService` abans de validar/crear el registre, sempre dins del `FOR UPDATE` de la factura/registre. Els reintents idempotents que ja havien tornat un registre amb UUID d'aprovació exacte continuen recorrent el camí de reús; el guard no exigeix l'ALTA anterior quan l'últim registre ja és el nou registre fiscal aprovat.

**No s'ha tocat** el builder ni el transition validator històrics ni el worker AEAT.

### UC074-CLI-CUTOVER-01 — el script llegat no exigia aprovació

`sif/scripts/process-fiscal-record.php` construïa directament `FiscalRecordService` amb mètodes legacy `createCancellationBy...` / `createSubsanationBy...`. Bloquejava `SIF_ENV=production`, però no requeria classificació UC074 a DEV/TEST/PRE i podia arribar al writer sense decisió humana.

**Correcció:** `FiscalRecordLegacyCliWriteGate` falla tancat amb 403 per defecte **abans de parsejar arguments i abans d'obrir connexió**. Només admet `SIF_ENV=test`, `SIF_UC074_LEGACY_CLI_TEST_OPT_IN=1` i una DSN `mysql:` en localhost/127.0.0.1 amb BD que coincideix amb `sif_test*`. Rebutja `factures`, `sif_dev`, remots, socket explícit i claus DSN duplicades. El bloqueig previ de producció, amb el seu missatge, es conserva. `preview-fiscal-record.php` segueix sent una previsualització sense mutació i no requereix aquest opt-in.

`FiscalRecordCliTest::run()` passa expressament l'opt-in només al subprocessador `process` de l'entorn de proves i inclou regressió sense autorització. Aquesta excepció de proves **no** és un permís per desplegar o executar scripts legacy amb dades reals.

**Límit:** queden mètodes públics legacy al servei per als tests i possibles callers interns no inventariats. No s'ha certificat el tall de tots els entrypoints; falta rastrejar els callers reals abans del GO. No s'ha activat cap via nova d'AEAT.

## Evidència executada

**PHP 8.4.24, container local, còpies byte-exactes dels tres blobs GitHub executables:**

| Fitxer | Blob SHA Git | Resultat |
| --- | --- | --- |
| `FiscalRecordUc074AeatOriginGuard.php` | `785c26f869c6c34acfb9d6419a2a1adfd96d460e` | `php -l` PASS |
| `FiscalRecordLegacyCliWriteGate.php` | `5bb174394d48e646ddf42e5cf4828fbe3d29d385` | `php -l` PASS |
| `process-fiscal-record.php` | `356bd67f13363e251fff747213120a650f1b1bcb` | `php -l` PASS |

- Harness local d'origen AEAT sobre el guard exacte: **9/9 PASS / 0 FAIL**; inclou absència d'original, `RegistroAnulacion` incorrecte, `header` buit, registre malformat, `IDFactura` i `SistemaInformatico` absents.
- Harness local d'autorització CLI sobre el guard exacte: **18/18 PASS / 0 FAIL**; inclou test explícit, DEV/PRE/PROD, DSN remota, BD `factures`, `sif_dev`, SQLite, host duplicat i socket.
- Execució real del script CLI exacte amb autoload/config **sintètics locals**: flag OFF + DSN invàlida → JSON 403, sense BD; flag ON + remote DSN → JSON 403, sense BD; `SIF_ENV=production` → missatge de refús anterior i exit 1.
- Fitxers `sif/tests/run-uc074-aeat-origin-no-db.php` i `run-uc074-legacy-cli-gate-no-db.php` també publicats. Els harness locals utilitzen una excepció mínima i un autoload temporal: **no són la suite de checkout sencera**.

**NO EXECUTAT:** totes les proves amb MySQL, la suite `FiscalRecordUc074BoundaryTest` completa, la suite `FiscalRecordCliTest` sobre BD test real, subprocesos amb credencials reals, HMAC/HTTP, AEAT TEST, PDF/QR, navegació, concurrència, cutover complet de callers, DEV/PRE/PROD o desplegament. Sense DDL, migracions, flags ni FTP.

## Altres PR i decisions

- #1296: guard de versió de política `rectify.php` i confirmació rols; **no integrada**.
- #1313: productor `NO_FISCAL_EFFECT`, requireix verificador real; **no integrada**.
- #1316: productor de decisions registrals i API signada; aquest lot en reforça el guard i bloqueja el processador CLI antic, **no integrada**.

**SUPERADA PARCIALMENT PER AQUESTA ADDENDA:** la referència de la primera versió de #1316 que descrivia el CLI històric com una via de mutació sense control de cutover. Ara queda bloquejat fora d'una BD de proves local opt-in; encara no s'ha auditat exhaustivament tot callable PHP intern ni s'ha certificat el nou endpoint HTTP. **UC-074 GLOBAL = PARCIAL / NO-GO.**
