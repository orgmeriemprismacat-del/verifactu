# UC-020b · Matrícula WEB provisional sense cobrament

**Data:** 17/10/2026 · **PR #973 (DRAFT)** · **main consultat:** `489c2bcff4a1dae1b95c369c171e817f199a1142`.

## El forat que es cobreix

El writer canònic `web/ajax/enviarInscripcio.php` rebutja 5–8 abans d'obrir BD. No es pot simplement retirar el 503 perquè la mateixa ruta reserva `IDPAG`, genera un token de pagament, envia diversos SMTP (amb literals personals sensibles) i només després persisteix `inscripcions`. Aquesta PR aporta un **camí separadament autoritzat** que crea una matrícula inicial PENDENT sense passar mai pel bloc IDPAG/SMTP o pel mecanisme de cobrament del llegat.

## Nova implementació

- `web/inc/UC020bPendingEnrollmentWriter.php`: writer real basat en PDO/WebDatabaseConfig. La petició conté identificació acadèmica i dades necessàries, però no accepta evidència ni motiu intern; fa la lectura d'`informacio`, edició de `curs`, `preu` i `descomptes` al WEB per determinar l'import exactament en cèntims. El navegant només aporta un preu per detectar desactualització, mai per autoritzar-lo. Tipus 5–8 només si consten per codi de curs al JSON de política **expressament configurat**.
- Cap categoria o producte habilitats per defecte. Exigeix `SIF_ENV=development`, `WEB_DB_NAME=web_dev` i `WEB_UC020B_PENDING_ENROLLMENT_DEV_ENABLED=1`, a més de `WEB_UC020B_PENDING_CATALOG_JSON` no buit amb llistes concretes, decidides fora del codi. L'endpoint també limita el host a `web-dev.prisma.cat` i exigeix la mateixa política d'origen AJAX que la WEB normal.
- Utilitza exactament el **mateix academic GET_LOCK UC-107**, identificat a partir de DNI/curs/any/mes normalitzats i esquema `web_dev`. Amb el lock adquirit, comprova InnoDB sobre `inscripcions` i el nou rebut, rellegeix tarifes autoritatives, evita duplicats, insereix una matrícula i en la **mateixa transacció WEB** una fila de `uc020b_pending_enrollment_request`. La reserva de la matrícula es tanca abans d'alliberar el mutex.
- `web/database/migrations/2026_10_17_uc020b_pending_documentary_enrollment.sql`: DDL WEB additiu només preparat. `REQUEST_HASH`, `ACADEMIC_KEY` i ID_INSC únics; guarda hash de proposta, categoria i import (cap DNI, nom, email, causa ni bytes). L'ID acadèmic `USUARI=0` no concedeix accés Moodle.
- A WEB es persisteix només una inscripció amb `VALID_DESC=0`, `IDPAG=0`, `PAGAMENT=0`, import provisional, **sense SMTP ni reserva de plaça**. Retorna `PENDING_SIF` amb `sif_case_created=false`, `payment_enabled=false`, `mail_sent=false` i `place_reserved=false`. No crea intenció Redsys, fact_rels, factura ni document fiscal.
- El writer públic existent només desvia el POST 5–8 **quan totes tres condicions DEV/DB/flag són explícites** i host `web-dev.prisma.cat`; amb la flag desactivada continua operant el **503** original de la primera barrera. El desviament és anterior a connexió legacy WEB, inici de UC107, reserva IDPAG i correu.

## Idempotència i recuperació

La mateixa capacitat aleatòria `requestToken` de 64 hex s'emmagatzema exclusivament com a SHA-256. Un reintent amb mateix token verifica l'ID original, matrícula, dades d'identitat, import, estat pendent i digest de tarifa: retorna la mateixa ID sense duplicar. Una petició nova sobre la mateixa identitat acadèmica o un replay amb dades/quotes canviades retorna 409, no crea una segona matrícula. Errors a INSERT de matrícula o rebut fan rollback de tot WEB. Un COMMIT ambigu no es comunica com a èxit i exigeix conciliar el rebut abans de reintentar. Un unlock GET_LOCK incert tampoc és un èxit.

## Tests executats

PHP 8.4.24 CLI: **39/39 PASS, 0 FAIL** a `web/tests/uc020b_pending_enrollment_writer_fakepdo.php`; `php -l` del servei, endpoint i runner **3/3 PASS**. Els tres blobs nous i la migració s'han contrastat byte a byte amb GitHub: `UC020bPendingEnrollmentWriter.php` `6b8fbb6fddc8e257552fb0b1291dcbb939498572`, endpoint `588d5a29f18bd1544a93067f72bd46878f3450fe`, runner `7332dfb6f8fa991371fa8d25d66ef1b92a45c77d`, DDL `d749b0e6d0031f772ff0455694e853f7fca4da2d`. L'execució local usa FakePDO i dobles exactes de les funcions necessàries d'UC107 i CourseRegistrationPriceGuard; **encara cal executar la prova amb les classes completes al checkout real**.

La comprovació estàtica de la branca GitHub confirma que el desviament és després de l'autorització d'origen i abans dels dos guards sensibles, connexió WEB legacy, IDPAG i SMTP. No s'ha executat el camí HTTP ni el navegador.

## Integració encara pendent (NO-GO)

Aquest writer resol la persistència WEB **sense cobrament**, però **encara no crea `SIF.commercial_operation`, `commercial_operation_party`, el grant d'operació ni `discount_validation.PENDING`**. Es necessita un bridge HMAC servidor-servidor que revalidi la fila WEB i el rebut durable, escrigui SIF idempotentment i conciliï caigudes; fins llavors el retorn és `PENDING_SIF`, no una aprovació documental. Un actor de Secretaria pot continuar fent intake sobre operacions SIF prèviament existents, amb concessió explícita i UC116.

També resta pendent la connexió UX del formulari per interpretar el JSON de PENDING sense mostrar una confirmació ordinària, el payment fence global #996 per després de l'aprovació, la unió de PR #958/#972, les decisions de catàleg, elegibilitat, retenció, relació jurídica i fiscalitat, i les proves MySQL/DEV/E2E. **No activar el flag ni aplicar el DDL sense aquestes decisions i dependències.**

**Estat:** codi de matrícula pendent implementat en branca, tancat per defecte. UC-020b completa segueix PARCIAL / NO-GO, sense merge ni desplegament.
