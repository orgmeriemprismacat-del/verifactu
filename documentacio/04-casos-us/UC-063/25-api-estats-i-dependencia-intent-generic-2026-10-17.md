# UC-063/25 · Errors segurs de l'API d'estat, estats desconeguts i dependència del creador genèric

**Data:** 17/10/2026. **Repositori:** `orgmeriemprismacat-del/verifactu`. **Candidat únic propi:** [PR #1019](https://github.com/orgmeriemprismacat-del/verifactu/pull/1019), branca `audit/uc063-status-request-identity-20261016`. **Main revalidat abans de començar:** `e3d5c96187f775ad2e154fab5a8975ff9ccbfcda`. No hi ha autorització de merge, migració, dades reals, FTP, activació de flags o desplegament.

> **AMPLIA I SUPERA PARCIALMENT** l'estat de codi/proves de [UC-063/24](24-concordanca-economica-i-resultat-worker-2026-10-17.md) únicament per la seguretat de l'entrada HTTP i els estats terminals desconeguts. No altera l'històric i no converteix cap comprovació estàtica o prova sintètica en prova E2E.

## Recorregut conservat

El servidor PAY obté una intenció CURS/USOC mitjançant l'API autenticada; el formulari bancari es prepara només després de revalidar import i estat de la inscripció. Les respostes de navegador no liquiden ingressos. El callback servidor–servidor verifica firma/comerciant, preserva journal signat i alimenta `redsys_notifications` i `redsys_callback_queue`. El retorn CURS/USOC del navegador consulta un selector de sessió privada; `PayCourseStatusClient` signa POST HMAC cap a `/api/redsys/course-status.php`. L'endpoint valida actor amb `PAYMENT_CHANNEL`, DS_ORDER i IDPAG, i delega la lectura `SELECT-only` al lector canònic.

**Regles vigents consultades:** AGENTS, registre de decisions, DEC-GOV-2026-10-11-01, DEC-FRAC-2026-10-11-01..06 i DEC-UC112-RENEWAL-2026-10-16-01. Una intenció no és cobrament/factura. Caducitat i callback absent no acrediten impagament ni autoritzen una ordre nova. No es toquen les decisions de factura, pagador, USOC, PACK, GRUP ni REGAL.

## Correccions executables pròpies de #1019

### 1. Estat desconegut = REVIEW, no espera normal

`sif/src/Service/RedsysCoursePaymentStatusService.php` ara accepta com a cicle de vida del registre d'intent `PENDING`, amb `CANCELLED` i `REVIEW` tractats explícitament abans; qualsevol altre estat intern es projecta `REVIEW`. Les notificacions bancàries acceptades són `RECEIVED`, `VALIDATED`, `ERROR` i el `REVIEW` explícit; estat desconegut → `REVIEW`. Després d'un callback validat, només `QUEUED`, `RETRY` o `PROCESSING` mantenen la projecció `PROCESSING`; `INCIDENT` o estats desconeguts → `REVIEW`. Un job `PROCESSED` només és `CONFIRMED` amb signatura, import, ordre, relació de cua i resultat econòmic consistent; si `RESULT_JSON.status` apareix, ha de ser `PROCESSED`, buit o nul segons el contracte ja admès pel classificador. Els UUIDs no es publiquen en `REVIEW`.

### 2. Errors segurs de l'API interna

`sif/public/api/redsys/course-status.php` carrega autoload i configuració dins del `try`, comprova l'existència de dependències privades i restringeix el cos a 4096 bytes abans de fer cap consulta HMAC/BD. Autenticació, rol, identitat literal, consulta i resposta d'èxit continuen amb la mateixa ruta i estructura. Un error inesperat de bootstrap, PDO, configuració o codi produeix un JSON constant `REDSYS_COURSE_STATUS_UNAVAILABLE` (500; 503 si una `SifException` tipificada ho demana), sense exposar secrets, host, DSN o traces; els 4xx deliberats de validació/autorització conserven codi i missatge. Hi ha fallback natiu encara que `JsonResponse` no s'hagi pogut carregar.

**Cap nou endpoint, dret, escriptura fiscal, consulta bancària, flag ni contracte de pagament.** El límit de 4096 bytes és només per la petita consulta signada d'estat, no pel checkout econòmic.

## Fitxers, proves i evidència

| Fitxer | Acció |
| --- | --- |
| `sif/src/Service/RedsysCoursePaymentStatusService.php` | **ADAPTAT** dins de #1019: llista tancada d'estats i coherent `RESULT_JSON.status`; resta de guards i journal preservats. |
| `sif/public/api/redsys/course-status.php` | **ADAPTAT** dins de #1019: bootstrap segur, mida de body i sanitització 5xx. |
| `sif/tests/run-uc063-course-status-offline.php`, `run-uc063-signed-status-probe.php` | **ADAPTATS**: estats d'intent/notificació/cua desconeguts i JSON terminal contradic­tori. |
| `sif/tests/Integration/RedsysCoursePaymentStatusServiceTest.php`, `run-uc063-mysql-races.php` | **ADAPTATS**: dues regressions noves sobre la BD local aïllada; total 15 proves preparades, no executades. |
| `sif/tests/run-uc063-course-status-boundary-no-db.php` | **NOU**: inclou una còpia real del fitxer HTTP en un directori temporal, amb dependències sintètiques, sense MySQL/hosting; esborra els temporals i verifica nou resultats d'error/mètode/rol. |
| `.github/workflows/uc063-offline-idempotency.yml` | **ADAPTAT**: nou runner de frontera amb lint i execució dins de la matriu PHP 8.2/8.4; conserva les proves UC-063/106/112 i MySQL aïllat. |

**PHP natiu executat localment, no reproducció manual de la lògica de negoci:** el fitxer complet `course-status.php` (blob Git `14c6eb52658cbb749ed2da705df2b5977558b4a8`) s'ha materialitzat amb SHA Git idèntic i ha passat `php -l`. El runner nou (blob Git `e76f1ed14912e72b3b5713cb2b2909da15822367`) també coincideix byte a byte amb el fitxer local: PHP 8.4.24, `php -l` PASS i **9/9 PASS, 0 FAIL** amb dependències sintètiques i autoload/config d'un sol ús. Casos: absència d'autoload, absència de config, excepció d'autoload, PDO amb un marcador fals de secret, SifException 503, mètode GET, autenticació 401, rol 403 i JSON invàlid 422. **No valida l'autenticador HMAC real, MySQL ni HTTP de hosting.**

La revisió estàtica sobre 8 blobs del nou lot és **28/28 PASS**, sense substituir cap prova executiva. L'evidència estructurada específica és a [UC-063/25](../../05-proves-i-evidencies/UC-063/2026-10-17-course-status-api-boundary.json).

## Defecte del creador genèric propietat d'altres fronts (pendent, NO implementat aquí)

S'ha rellegit `RedsysPaymentIntentService.php@4c6af7971804e6a61b8742a035d6cc7db5e5b02a` tant a main com als HEAD dels fronts #852 (`93f879c02d7b0eee68340fadcd65c004bb42fe1c`) i #976 (mateix blob de main). El mètode privat `dsOrder(mixed)` converteix un enter JSON `1234` en cadena; `optionalPositiveInt(mixed)` aplica `trim((string))` i cast a `int`, de manera que `"0012"`, `" 12 "`, `12.0`, `true` o una cadena decimal desbordada poden normalitzar-se a un altre IDPAG. El lector d'estat de #1019 **ja** valida el seu POST estrictament, però això **no corregeix** l'entrada del creador genèric. No es pot considerar complet el contracte transversal d'identitat mentre aquesta frontera continuï així.

**Dependència i prova exigible:** deixar tests amb el servei real i dobles sense SQL que exigeixin 422 *abans* de consulta/INSERT per DS_ORDER no cadena, IDPAG booleà/float/espais/zeros/desbordament, preservant `NULL` únicament en els canals permesos i els enters/decimals canònics. Revisar `sameIntent()/nullableInt()` sota col·lació permissiva. Els defectes i tests s'han notificat a les PR propietàries #852 i #976; aquest front no substitueix ni escriu `RedsysPaymentIntentService.php`. `intents/create.php` també pertany al front #968; no es duplica.

## Límits i qualificació

La PR #1019 continua DRAFT sense merge. **PASS:** nou endpoint PHP real amb 9 proves de frontera sintètica, dos lint exactes i 28 controls estàtics; els PASS d'altres documents pertanyen als seus SHAs històrics. **NO EXECUTAT:** lector complet amb PDO real/fakes del checkout, MySQL 8/dues sessions (15 casos preparats), HTTP HMAC real, Redsys sandbox, worker econòmic, SMTP/PDF/AEAT, E2E DEV/PRE/PROD. **CI amb `steps=null`:** cal revalidar al HEAD del lot; no equival a tests de PHP realment fallits. **DESPLEGAMENT:** no realitzat.

**Conclusió:** el codi de la consulta CURS/USOC i de l'API d'estat s'ha ampliat i provat acotadament, però hi ha almenys una dependència de codi genèric compartit oberta en altres PR; no declarar la UC-063 transversal com a acabada ni GO.

## Addenda de prova executable exacta — 17/10/2026

La revisió final de l'API ha preservat la mateixa ruta, HMAC i contracte de resposta i ha afegit `@require` a la càrrega de l'autoload i de la configuració, després de la comprovació `is_file`, per no imprimir avisos PHP amb rutes en una fallada de lectura de fitxer que es produeixi després de la comprovació.

Els blobs **finals** són `sif/public/api/redsys/course-status.php@899a4792bc6b3bb5abe986a217b1a0d568fcba68` i `sif/tests/run-uc063-course-status-boundary-no-db.php@3cd7a4721774adb0a941b178cf2559d35bfaf155`; cadascun s'ha comparat byte a byte amb el fitxer PHP executat localment mitjançant `git hash-object`, amb coincidència exacta i `php -l` PASS. La suite local PHP 8.4.24 ha passat **10/10, 0 FAIL**: els nou casos anteriors més configuració que retorna un tipus incorrecte (`invalid-config`), que no provoca exposició de detalls interns. [Evidència JSON actualitzada](../../05-proves-i-evidencies/UC-063/2026-10-17-course-status-api-boundary.json).

**SUPERADA PER aquesta addenda, exclusivament a la qualificació de la prova:** la xifra històrica 9/9 de més amunt. Ni aquesta prova de frontera sintètica ni el nou guard converteixen en PASS les proves natives del lector complet, MySQL, HMAC de hosting o Redsys bancari. El defecte compartit del creador genèric de #852/#976 continua obert.
