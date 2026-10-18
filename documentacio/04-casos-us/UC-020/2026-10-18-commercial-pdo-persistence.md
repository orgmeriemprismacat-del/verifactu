# UC-020 — consolidació de persistència comercial SIF (18/10/2026)

**Tall canònic de partida:** `main@2e896a69ed75921cf65d157b1264f8590341eec5`. **Lot candidat:** PR #1162, DRAFT, encara no integrat a `main`. **Abast:** dependències directes del checkout Alumne PrisMa entre `commercial_operation`, parts, línies i `operational_event`; no és una substitució del checkout de #1060 ni una revisió general de tot el SIF.

## Regla tècnica i recorregut

Conservar la decisió comercial versionada `ALUMNE_PRISMA_WEB_LEGACY_V2` i el preu ja congelat: el navegador no decideix el dret ni l'import. Un checkout AP autoritzat consulta l'historial WEB i la tarifa, revalida l'obligació/saldo al SIF i, sota lock i transacció propis del servei, consulta o crea l'operació comercial i participant/línia, valida `discount_validation`, crea intenció Redsys i afegeix una traça `operational_event`. L'API d'entrada és `sif/public/api/redsys/course-intent.php`. Ni aquest lot ni una consulta que falla creen una matrícula, un cobrament, factura, rectificativa o registre AEAT.

**Defecte de persistència revalidat a `main`:** en els repositoris comercials anteriors, `PDO::ERRMODE_SILENT` podia fer que `prepare/execute/fetchAll=false` semblés una operació comercial absent o una inserció realitzada, especialment en `findBySource`, `findByIntentUuid` i `append`. Quan PDO llança `PDOException`, cap detall SQL o de l'entorn ha de filtrar-se a HTTP; totes dues vies són indisponibilitat tècnica, no denegació AP o inexistència de la fila.

## Classificació exacta de fonts i fitxers

| Fitxer SIF | Blob `main` | Blob candidat | Classificació |
| --- | --- | --- | --- |
| `src/Repository/CommercialOperationRepository.php` | `7899f61db1eac5074719925edbf2002a4990b0c1` | `1c7ad52f058f7bf67820e6151ef3b8bc16e57928` | **ADAPTAT**, requereix `run/one/all/count/affected` verificats |
| `src/Repository/CommercialOperationPartyRepository.php` | `5e0235eb2fba6015fa323d591c4be248708669bf` | `6f757ed85e4f13ff13e518c72a5f54c271fa12cb` | **ADAPTAT**, `find`, `findByOperationAndRole`, `insert` |
| `src/Repository/CommercialOperationLineRepository.php` | `21e1b34cb82d23da3524c0793f56e5df82bbd388` | `0f529cc91834d91b5b254fbbc5f81bb4e41cbd3d` | **ADAPTAT**, `findByOperationAndOrder`, `insert` |
| `src/Repository/OperationalEventRepository.php` | `9e9ff9d94460d7b4d4a14b7711f13301d292d5d0` | `8765f00bce674af634fafb5d736d0d418094dbe9` | **ADAPTAT**, `append` no retorna UUID si no persisteix |
| `src/Repository/DiscountValidationRepository.php` | `3d542df687dd55359582a85f4c74cc24624bba8f` | `eff5f15d9e105df873b32e1cb81e3869768b4d56` | **JA COBERT PER #1162**, no modificat en aquest increment |
| `src/Service/PrismaStudentCourseCheckoutService.php` | `a13b4367e1ce4ac15c7ca38256e2b12e1e0ada48` | Sense canvi d'aquest lot | **PENDENT D'ALTRE FRONT** #1060 |

Els fitxers dels repositoris són codi SIF canònic nou, no promocions cegues de `codi-drive` ni `original`; aquestes fonts llegades no són el contracte de persistència comercial SIF. El manifest `sif/config/pay-domain-deployment.json` de `main`, blob `97af56ef41c3b03c002fc9d0aed8d137c8bb585b`, ja conté els quatre paths SIF exactament un cop. Per no crear una implementació competidora del manifest compartit amb altres PR, la classe auxiliar interna `CommercialPdoBoundary` queda **co-localitzada** en `CommercialOperationRepository.php`; els tres altres repositoris inclouen aquell fitxer amb `require_once`. No es crea cap ruta de PHP absent del manifest; l'autoload individual de part, línia i event s'ha provat.

## Detall dels canvis

- **`run()`**: exigeix `prepare` i `execute` completats, diferencia error tècnic 503 d'un SQL vàlid sense files, captura `PDOException` sense exposar SQL.
- **`one()` / `all()`**: el resultat de `fetch=false` només és absència si SQLSTATE és `00000` o `02000`; `fetchAll=false` o error del driver és 503, mai `[]`.
- **`count()`**: la relació fiscal `operation_line_invoice_link` exigeix un recompte enter vàlid; no tracta `false` o un valor malformat com a zero legítim.
- **`affected()`**: els `UPDATE` de `UUID_INTENT`, `UUID_FACTURA` i `STATUS` preserven CAS, `FOR UPDATE`, la comprovació de concurrència i els reintents idempotents. Un error a `rowCount()` és 503; zero files continua activant la mateixa revisió de l'estat.
- **Operació, part, línia i esdeveniment**: mantenen els mateixos SQL, 21/11/22/20 bindings, `PRICE_SNAPSHOT_JSON`, `RULE_VERSION`, UUID originals i hash SHA-256 de l'event. Una fallada d'escriptura no s'interpreta com a inserció confirmada.

**SUPERADA PARCIALMENT PER AQUESTA BRANCA** la qualificació anterior del [comentari #1162](https://github.com/orgmeriemprismacat-del/verifactu/pull/1162#issuecomment-6254473705) que considerava encara pendents aquests quatre repositoris. No queda superat cap gate de MySQL/entorn, ni el servei compartit del front #1060.

## Proves, recuperació i límits

[Resultats natius, fixtures, hashes i ordres reproduïbles](../../05-proves-i-evidencies/UC-020/2026-10-18-commercial-pdo-110-pass.md). **PHP 8.4.24 sense base de dades: 110/110 PASS**, cinc `php -l` PASS; tres proves independents de càrrega directa Party/Line/Event PASS. Els bytes dels quatre fitxers de producció i del runner executat coincideixen amb els Git blobs publicats. El runner comprova error `prepare`, `execute`, `fetch`, `fetchAll`, `fetchColumn`, `rowCount`, `PDOException`, casos legítims buits, duplicats, imports i snapshots, la no-duplicació de claus d'intenció i la conservació de `FOR UPDATE`.

**Recuperació:** qualsevol indisponibilitat ha de propagar-se fins al servei perquè cancel·li la seva transacció i es tramiti reintent idempotent o conciliació; no tornar a crear un pagament o regenerar factura sense ledger/lock. Aquest lot prova els repositoris, **no** ha executat l'orquestració completa del checkout.

**Altres propietaris (sense codi competidor):** #1060 `PrismaStudentCourseCheckoutService`, #1156 lectors mysqli WEB, #963 preview HTTP 503, #1052 `CourseRegistrationPriceGuard` i `UsocSecretaryDenialOffer`, #973 documental sensible, #1089 promocions. No modificar P05 o activar el circuit documental mentre faltin decisions funcionals/fiscals.

**NO EXECUTAT expressament:** MySQL real i transaccions de dues sessions, migracions/GRANTs, HTTP/SOAP/Carnet Jove, SMTP, Redsys, SIF facturació i PDF/QR/AEAT, DEV/PRE/PROD. `main` no està modificat per aquesta PR, sense merge, flags, FTP ni desplegament. **Estat global UC-020: PARCIAL / NO-GO**.

## Contrast de procedència i revalidació de CI

Contrast de les quatre rutes exactes `codi-drive/pay-prisma-cat-canvis-verifactu/src/Repository/{CommercialOperationRepository,CommercialOperationPartyRepository,CommercialOperationLineRepository,OperationalEventRepository}.php` a `main@2e896a69ed75921cf65d157b1264f8590341eec5`: **NOT_FOUND** per a totes quatre. `original/web/inc/buscarAlumnePrisMa.php` existeix (blob `5f2639ba7f60ce243bd48b128cb3875410ee628f`) però és el lector AP històric, **no** un repositori SIF comercial que es pugui promocionar. Les correccions són adaptacions dels repositoris SIF canònics, sense copiar fonts històriques ni canviar la frontera fiscal.

**CI del commit** `f169968c4e54a4d66af9d7c4a1fac1d68fdebf84`: el [run 39169691707](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39169691707) conclou `failure`, però el job `117799978044` informa **0 passos**; classificació de la prova **NO EXECUTADA / NO VERIFICABLE**, no fallada funcional reproduïda. [Evidència ampliada](../../05-proves-i-evidencies/UC-020/2026-10-18-commercial-pdo-110-pass.md). Estat de la PR: DRAFT, sense merge ni desplegament.
