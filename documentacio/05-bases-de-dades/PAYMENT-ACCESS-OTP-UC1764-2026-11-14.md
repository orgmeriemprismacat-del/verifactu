# UC-1764 · Diccionari de dades — accés al pagament amb codi temporal

**Data:** 14/11/2026 · **Àmbit:** PAY/SIF — només `CURS`.  
**Font del DDL:** [migració additiva de la branca funcional `feat/payment-access-otp-uc1764-20261114`](https://github.com/orgmeriemprismacat-del/verifactu/blob/feat/payment-access-otp-uc1764-20261114/sif/database/migrations/2026_11_14_0001764_payment_access_otp.sql) i lectura de `PaymentAccessOtpService.php` / `api/payment-access/contact.php` de la mateixa branca.  
**Estat de traçabilitat:** la responsable informa que les tres taules ja s'han creat a la seva BD; **no** s'ha inspeccionat el `SHOW CREATE TABLE` físic ni les seves dades. La migració i el runtime OTP són encara **en branca, fora de `main`** en el tall d'aquesta fitxa. Aquest document explica el contracte versionat i diferencia els comportaments realment programats dels pendents. **No acredita activació, proves E2E, FTP ni PRE/PROD.**

## Objectiu i fronteres

L'usuari d'un enllaç de cobrament demana un codi per correu i, després de verificar-lo, pot passar a la confirmació fiscal i al pagament habitual. L'autorització és **per consultar i operar sobre un context concret de matrícula**, no una identificació censal del destinatari fiscal, ni una confirmació de pagament, ni una autorització per canviar imports. PAY/SIF revalida token, matrícula, contacte vigent, sessió i saldo amb dades del servidor.

- **WEB** continua sent la font acadèmica de `inscripcions`, `ID`, `IDPAG` i `CORREU`; no s'hi crea cap taula OTP.
- **SIF** és propietari de les tres taules noves i del servei de verificació; els identificadors de WEB són referències **lògiques inter-BD**, no claus foranes MySQL.
- **Intranet** pot autoritzar un pagador alternatiu amb permisos interns signats; no ha de modificar directament les tres taules.
- La persona/empresa que rep el codi **no es converteix automàticament en destinatari fiscal**. Les dades fiscals continuen subjectes a la pantalla de confirmació i al SIF.
- `SOURCE_TYPE` està restringit pel DDL a **`CURS`**. PACK/GRUP no estan coberts per aquestes taules mentre no hi hagi un disseny i una migració específics.

## 1. `payment_access_contact` — autorització de contacte alternatiu

Registre **versionat per historial** del pagador/representant que Secretaria autoritza a rebre un codi en lloc del correu acadèmic de WEB. **No és obligatori per a un alumne ordinari**: si no hi ha cap fila activa, s'utilitzen nom i correu de `WEB.inscripcions` en generar el desafiament.

| Camp | Tipus | Finalitat |
| --- | --- | --- |
| `UUID_AUTHORIZATION` | `CHAR(36)`, PK | Identificador immutable de la versió d'autorització |
| `SOURCE_TYPE` | `VARCHAR(12)` | Origen, ara només `CURS` |
| `ID_INSC` | `BIGINT UNSIGNED` | Matrícula de WEB a què s'autoritza el contacte |
| `IDPAG` | `BIGINT UNSIGNED` | Identificador de pagament de la matrícula; el servidor el resol a WEB |
| `PAYER_NAME` | `VARCHAR(150)` | Nom declarat del contacte autoritzat, no titular fiscal acreditat |
| `PAYER_EMAIL` | `VARCHAR(254)` | Correu complet de destinació, de lectura restringida |
| `EMAIL_SHA256` | `CHAR(64)` | Empremta per comprovar coherència/rotació de contacte |
| `AUTHORIZED_BY` | `VARCHAR(120)` | Identificador de l'operador intern que autoritza |
| `CHANGE_REASON` | `VARCHAR(255)` | Motiu obligatori del canvi |
| `STATUS` | `VARCHAR(12)` | `ACTIVE` o `REVOKED` |
| `CREATED_AT` | `DATETIME(6)` | Alta de la versió |
| `REVOKED_AT`, `REVOKED_BY` | `DATETIME(6)`, `VARCHAR(120)` | Quan/qui la revoca; obligatoris si queda revocada |
| `ACTIVE_ID_INSC` | `BIGINT` generat `STORED` | `ID_INSC` només quan `ACTIVE`; altrament `NULL`, per permetre historial |

**Restriccions:** PK `UUID_AUTHORIZATION`; únic `(SOURCE_TYPE, ACTIVE_ID_INSC)` ⇒ **com a màxim un contacte actiu per matrícula**; índexs d'historial `(SOURCE_TYPE, ID_INSC, CREATED_AT)` i per `(IDPAG, STATUS)`; `ID_INSC/IDPAG > 0`; integritat de l'estat de revocació.

**Operació implementada en candidata:** `READ/SET/REVOKE` mitjançant `POST /api/payment-access/contact.php` autenticat per API interna i permís `INTRANET_PAYMENT_LINK_REVOCATION_GRANTED`; `SET` revoca l'anterior, invalida challenges vius i crea una nova fila; `REVOKE` no crea una autorització nova. Es registra l'acció a `payment_access_audit`. Ni el nom ni el correu es lliuren per formulari públic.

## 2. `payment_access_challenge` — sol·licitud i verificació del codi

Una fila per petició de codi, amb **destinatari congelat**, sessió associada, estat SMTP i resultat de verificació. El correu acadèmic també produeix una fila, amb `UUID_AUTHORIZATION = NULL`.

| Camp | Tipus | Finalitat |
| --- | --- | --- |
| `UUID_CHALLENGE` | `CHAR(36)`, PK | Identificador del desafiament |
| `SOURCE_TYPE`, `ID_INSC`, `IDPAG` | `VARCHAR(12)`, `BIGINT`, `BIGINT` | Àmbit exacte de cobrament (només `CURS`) |
| `UUID_AUTHORIZATION` | `CHAR(36) NULL`, FK | Contacte alternatiu autoritzat, si existeix |
| `RECIPIENT_NAME` | `VARCHAR(150)` | Nom congelat en sol·licitar el codi |
| `RECIPIENT_EMAIL_SNAPSHOT` | `VARCHAR(254)` | Destinatari real de l'enviament, restringit |
| `RECIPIENT_SHA256` | `CHAR(64)` | Empremta utilitzada en les comparacions de vigència |
| `SESSION_BINDING_HASH` | `CHAR(64)` | Empremta de vinculació amb la sessió del navegador |
| `OTP_HASH` | `CHAR(64)` | `HMAC-SHA256(UUID_CHALLENGE + "|" + OTP, secret)`; **mai codi pla** |
| `STATUS` | `VARCHAR(24)` | Estat del cicle de vida |
| `FAILED_ATTEMPTS` | `TINYINT UNSIGNED` | Intents incorrectes (màxim 5) |
| `CREATED_AT`, `EXPIRES_AT` | `DATETIME(6)` | Creació i caducitat |
| `SMTP_ATTEMPTED_AT`, `SMTP_ACCEPTED_AT` | `DATETIME(6) NULL` | Evidència de l'intent SMTP i acceptació pel servidor |
| `SMTP_DESTINATION_EMAIL` | `VARCHAR(254) NULL` | Destinació SMTP efectiva (en DEV, correu QA), **diferent de `RECIPIENT_EMAIL_SNAPSHOT`**, que és el contacte previst |
| `PROVIDER_REF`, `ERROR_CODE` | `VARCHAR(120) NULL`, `VARCHAR(60) NULL` | Referència de transport / codi d'incidència |
| `VERIFIED_AT`, `INVALIDATED_AT` | `DATETIME(6) NULL` | Moment de verificació o invalidació |

**Restriccions:** PK `UUID_CHALLENGE`; **única FK física d'aquest mòdul:** `UUID_AUTHORIZATION → payment_access_contact.UUID_AUTHORIZATION`, opcional. Índexs per `(SOURCE_TYPE, ID_INSC, CREATED_AT)`, `(SESSION_BINDING_HASH, CREATED_AT)` i `(STATUS, EXPIRES_AT)`. `FAILED_ATTEMPTS <= 5` i `EXPIRES_AT > CREATED_AT`.

**Evolució del DDL:** la migració integrada a `main` incorpora `SMTP_DESTINATION_EMAIL` després de la primera documentació. Comprovar si la taula creada manualment a `sif_dev` té aquest camp; si no, no activar la funcionalitat sense una alteració additiva/versionada i contrast amb `sif_schema_migration`. Vegeu el [runbook DEV](../07-operacio-i-desplegaments/PAY-ACCESS-OTP-DEV-2026-11-14.md).

**Estats admesos al DDL:** `PREPARING`, `SENDING`, `SENT`, `FAILED`, `UNCERTAIN`, `VERIFIED`, `INVALIDATED`. El codi candidat observat passa habitualment `PREPARING → SENDING → SENT → VERIFIED`; una petició que substitueix l'anterior, una revocació o el cinquè error la deixa `INVALIDATED`. Un resultat SMTP indeterminat es registra com `UNCERTAIN`; **`SMTP_ACCEPTED_AT` no prova lliurament a la bústia**. `FAILED` està previst per l'esquema, però no es pot donar per acreditat com a transició executable en el codi inspeccionat.

**Controls implementats en candidata:** OTP numèric de **6 xifres**, durada **10 minuts**; límit de **5 verificacions fallides**; **1 sol·licitud cada 60 s i fins a 4/h per matrícula**; substitució del challenge anterior; serialització amb `GET_LOCK`; coincidència de la sessió amb challenge, token HMAC signat, matrícula, `IDPAG`, contacte vigent i hash del destinatari; concessió de sessió fins a **30 minuts com a màxim** i mai més enllà de la caducitat del token d'accés. Canviar o revocar un contacte invalida la concessió anterior en el següent control.

**Enviament actual candidat:** en DEV la configuració redirigeix l'enviament a `SIF_DEV_SMTP_TEST_RECIPIENT` i registra la destinació efectiva a `SMTP_DESTINATION_EMAIL`; el correu original previst es preserva en el snapshot.  directe mitjançant `CoursePaymentLegacySmtpProfile` + `NotificationPhpMailerTransport`, reutilitzant `WEB.params/autentificacioPagament` i redirecció de proves DEV; **no** usa un worker ni `notification_outbox`. En cas d'acceptació incerta, no donar per enviat ni fer un reintent cec.

## 3. `payment_access_audit` — registre d'esdeveniments d'accés

Taula **append-only** separada de les dades fiscals, dels intents Redsys i dels cobraments. Guarda traça mínima sense OTP, correu pla, DNI o adreça fiscal.

| Camp | Tipus | Finalitat |
| --- | --- | --- |
| `ID` | `BIGINT UNSIGNED AUTO_INCREMENT`, PK | Ordre local i identificador d'esdeveniment |
| `EVENT_CODE` | `VARCHAR(48)` | Acció d'accés registrada |
| `SOURCE_TYPE`, `ID_INSC`, `IDPAG` | `VARCHAR(12)`, `BIGINT`, `BIGINT` | Context lògic de la matrícula |
| `UUID_AUTHORIZATION`, `UUID_CHALLENGE` | `CHAR(36) NULL` | Correlació amb autorització/desafiament, **sense FK física** |
| `ACTOR_TYPE` | `VARCHAR(16)` | Tipus d'actor: navegador, SMTP o Secretaria en el codi revisat |
| `ACTOR_ID` | `VARCHAR(120) NULL` | Operador identificat en accions internes; normalment buit per navegador |
| `RECIPIENT_SHA256` | `CHAR(64) NULL` | Empremta de correlació, no correu pla |
| `CREATED_AT` | `DATETIME(6)` | Marca temporal d'auditoria |

**Índexs:** PK `ID`, `(SOURCE_TYPE, ID_INSC, ID)` i `(UUID_CHALLENGE, ID)`. `SOURCE_TYPE='CURS'`. No hi ha FK entre audit i contact/challenge, deliberadament no deduir integritat referencial a partir dels UUID de correlació.

**Esdeveniments a `main` abans d'aquesta correcció:** `CONTACT_CHANGED`, `CONTACT_REVOKED`, `OTP_REQUESTED`, `OTP_SMTP_ACCEPTED`, `OTP_VERIFIED`. **Ampliació en aquesta PR:** `OTP_REQUEST_RATE_LIMITED` (denegació per freqüència), `OTP_CODE_REJECTED` (cada OTP incorrecte de sis xifres), `OTP_ATTEMPTS_EXHAUSTED` (cinquè error), `OTP_CODE_EXPIRED` (primera verificació d'un challenge caducat, que queda invalidat) i `OTP_SMTP_UNCERTAIN` (resultat SMTP incert sense suposar lliurament). Tots els events fan servir `ID_INSC`, `IDPAG`, UUID i SHA-256 del contacte, **sense codis ni correus en clar**. La compleció d'auditoria no és universal: tokens malformats o peticions que no es poden associar a matrícula vàlida es rebutgen al router sense escriptura a la taula. Validació MySQL/HTTP real pendent. A més, aquesta traça **no** és l'auditoria fiscal AEAT ni una prova de cobrament.

## Relacions i autoritat

| Relació | Implementació |
| --- | --- |
| `contact (1) → challenge (0..N)` | FK opcional `UUID_AUTHORIZATION`; si no hi ha autorització, s'utilitza el contacte acadèmic |
| `challenge → audit` | `UUID_CHALLENGE` com a referència lògica, **sense FK** |
| `contact → audit` | `UUID_AUTHORIZATION` com a referència lògica, **sense FK** |
| `WEB.inscripcions → contact/challenge/audit` | `ID_INSC` i `IDPAG` resolts al backend; **sense FK entre BDs** |
| `challenge → factura/payment_transaction/redsys` | **Sense relació fiscal directa**; el grant habilita el pas a checkout, no el cobrament |

## Seguretat, dades personals i operació

1. `PAYER_EMAIL` i `RECIPIENT_EMAIL_SNAPSHOT` contenen dades personals en clar: SQL amb privilegis mínims, sense exposar-los en HTML previ a la verificació ni als logs.
2. `EMAIL_SHA256`/`RECIPIENT_SHA256` **no són anonimització garantida** (correus endevinables per diccionari); protegir-los igualment.
3. `OTP_HASH` depèn del secret privat `SIF_PAYMENT_ACCESS_OTP_SECRET` (mínim 32 caràcters al servei); el token de checkout requereix `UC014_COURSE_CHECKOUT_HMAC_SECRET`. No guardar secrets al repositori.
4. El codi inspeccionat només s'habilita amb `SIF_PAYMENT_ACCESS_OTP_ENABLED=1` **i** `SIF_ENV=development`. Un DDL present no implica que cap endpoint públic estigui actiu.
5. Cookie de sessió `PRISMA_PAY_ACCESS`: `Secure`, `HttpOnly`, `SameSite=Strict`, reemissió de l'ID de sessió després de verificació. No confondre-la amb la cookie de transport de vistes del projecte independent de correcció 431.
6. **Pendent definir i verificar** el termini de retenció/purga, autoritzacions SQL reals, registre d'errors d'accés, compatibilitat multi-pestanya/cookies, integració efectiva de les pàgines privades i proves de concurrència/caducitat.
7. Cap alteració de `factura`, `payment_transaction`, `payment_allocation`, `notification_outbox`, `fiscal_queue` ni de les regles AEAT a causa de les tres taules.

## Validació read-only de l'esquema físic (phpMyAdmin, BD SIF de l'entorn corresponent)

~~~sql
SELECT TABLE_NAME, ENGINE, TABLE_ROWS
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('payment_access_contact',
                     'payment_access_challenge',
                     'payment_access_audit')
ORDER BY TABLE_NAME;

SHOW CREATE TABLE payment_access_contact;
SHOW CREATE TABLE payment_access_challenge;
SHOW CREATE TABLE payment_access_audit;

SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE,
       COLUMN_DEFAULT, EXTRA
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('payment_access_contact',
                     'payment_access_challenge',
                     'payment_access_audit')
ORDER BY TABLE_NAME, ORDINAL_POSITION;
~~~

Les consultes **no** creen ni alteren registres. Comparar els resultats amb la migració de procedència abans d'activar el flag. El DDL ja aplicat manualment a DEV no s'ha de tornar a executar sense revisar la taula de migracions i la seva idempotència.

**Contracte actualitzat per al circuit complet:** [UC-1764 funcional](../04-casos-us/UC-1764/README.md) · [HTTP WEB/PAY/Intranet](../03-contractes-i-integracions/PAY-ACCESS-OTP-CONTRACTE-2026-11-14.md) · [matriu de proves](../04-casos-us/UC-1764/02-matriu-proves-i-traçabilitat-2026-11-14.md).

**Documents relacionats:** [decisió](../../00-control/01-governanca/DEC-PAY-ACCESS-OTP-2026-11-14-01.md) · [UML integrat UC-014 / UC-1764](../04-casos-us/UC-014/21-uml-acces-codi-temporal-2026-11-14.md) · [repositori de migracions](../../sif/database/README.md).
