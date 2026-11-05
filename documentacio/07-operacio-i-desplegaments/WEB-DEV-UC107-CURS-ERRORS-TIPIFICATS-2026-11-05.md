# UC-107 · CURS · revisió d'errors i enviament de matrícula (05/11/2026)

**Estat:** correcció integrada a `main` per [PR #1589](https://github.com/orgmeriemprismacat-del/verifactu/pull/1589), squash `d202c3192d1435903644bdf64ecc14cf2c109523`. **Sense proves HTTP/MySQL/SMTP reals, sense desplegament FTP ni conciliació de dades.** No modifica PACK ni PAY/SIF.

## Evidència del servidor

El 05/11 el POST d'un curs havia deixat un rebut `ID_RESERVED`, IDPAG reservat, sense matrícula vinculada a aquell IDPAG, i un journal UC-106 `REVIEW_REQUIRED` amb `mysqli_sql_exception`. Els reintents retornen `UC107_ATTEMPT_REVIEW_REQUIRED` i HTTP 409. Una consulta posterior restringida a l'IDPAG 2000005 no ha retornat files; això **no prova** que no hi hagi altres rebuts pendents de la mateixa identitat acadèmica. No s'ha de deduir cap reintent segur d'un recompte per un únic IDPAG.

La BD MySQL 8.0.40 ha passat les comprovacions d'esquema de `inscripcions`: cap columna de l'INSERT absent, cap NOT NULL sense default omès, ID AUTO_INCREMENT, sense triggers. `performance_schema` no és accessible per l'usuari WEB (#1142); no ampliar privilegis.

## Auditoria de la seqüència executable

1. **Entrada i guards:** documents UC-087, descomptes, valors de preu i base WEB abans del lock.
2. **Mutex/rebut:** sota GET_LOCK acadèmic, consultar UC-107; replay compromès sense nova matrícula ni correu; comprovar duplicat real amb DNI/CURS/ANY/MES i estat 0/1.
3. **Reserva durable:** crear STARTED UC-107/UC-106, reservar IDPAG amb connexió independent, persistir la referència als diaris.
4. **Preparació i correus previs:** consultar params de l'alerta i credencials SMTP, enviar missatges abans del BEGIN de negoci. Qualsevol error pot deixar ID_RESERVED/REVIEW_REQUIRED; els correus previs poden haver estat emesos. No fer reintents cecs.
5. **Negoci:** BEGIN, revisar promocions, INSERT inscripcions, snapshots, confirmació UC107 i COMMIT.
6. **Post-commit:** marcar journal UC106 PERSISTED i alliberar lock; després altres emails i operacions auxiliars de mailing/poblacions. Un error després del COMMIT no desfà la matrícula.
7. **Resposta:** token V2 o error HTTP; el JS no ha d'interpretar HTTP 200 amb cos d'error com un èxit ni repetir automàticament el POST.

### Problemes de codi detectats

- Reexecució de `SELECT params` amb resultats mysqli no consumits: corregida a main per #1587 (`store_result`/`free_result`). Això elimina un defecte potencial, però el SQL errno original de DEV no es conserva.
- `TELEFON` era vinculat com `d` (double) tot i ser `VARCHAR(20)`; aquest canvi el vincula com `s` per no perdre zeros o prefixos.
- El mateix HTTP 409 agrupava pending receipt, SQL, SMTP i postcommit; aquest canvi genera codis segurs per navegador i registre privat amb fase, classe d'excepció, errno i SQLSTATE quan existeix.
- `ORDER BY ?` del SELECT d'alertes ordena per constant, no per nom de columna. Queda identificat per revisió específica, sense alterar l'ordenació en aquest diagnòstic.
- SMTP anterior al COMMIT i tasques auxiliars postcommit no són atòmiques entre si. Caldria una revisió arquitectònica d'outbox/confirmació per no dependre de reintents del navegador; **no** es canvia l'ordre d'aquestes operacions sense contracte i proves funcionals.

## Categories visibles i tractament

| Codi | Interpretació | Gestió |
| --- | --- | --- |
| `CURS_PENDING_REVIEW` | Intenció anterior sense reconciliar | HTTP 409, no repetir |
| `CURS_ACADEMIC_CONFLICT` | Possible coincidència acadèmica (resposta neutra) | HTTP 409, secretaria |
| `CURS_SQL_ALERT`, `CURS_SQL_SMTP_CONFIG` | SQL de paràmetres/alerta | HTTP 409, revisar log |
| `CURS_SQL_RESERVATION`, `CURS_SQL_RECEIPT` | Reserva / journal de rebut | HTTP 409, conciliació |
| `CURS_SQL_INSERT`, `CURS_SQL_PRICE` | INSERT o snapshots comercials | HTTP 409, revisar log |
| `CURS_SQL_COMMIT`, `CURS_COMMIT_UNCERTAIN` | COMMIT incert | HTTP 409, no repetir |
| `CURS_SMTP_UNCONFIRMED` | L'SMTP no ha confirmat un enviament | HTTP 409, revisar correus |
| `CURS_POSTCOMMIT_UNCERTAIN` | Error després del COMMIT | HTTP 409; matrícula pot existir |
| `CURS_JOURNAL_FAILURE`, `CURS_DATABASE_PREFLIGHT` | Diaris/DDL/preflight | HTTP 409, revisió tècnica |
| `CURS_LOCK_UNCERTAIN`, `CURS_ENROLLMENT_GUARD` | Lock o protecció UC107 | HTTP 409, no reintentar |
| `CURS_PREPARATION_FAILURE`, `CURS_INTERNAL_FAILURE`, `CURS_SQL_OTHER` | Altres causes | Referència al registre |

Tots els codis són **noms fixes**, no són el missatge cru d'una excepció. El log privat mostra:
```text
UC107_COURSE_FAILURE ref=<16hex> code=CURS_SQL_INSERT stage=INSCRIPCIONS_INSERT_EXECUTE exception=mysqli_sql_exception committed=0 mysql_errno=<numeric> sqlstate=<5char>
```
Les dues referències de l'exemple són etiquetes; **no hi ha cap errno real acreditat**. No es registra SQL, payload, document, correu, requestToken, hash, bearer ni secrets.

El navegador llegeix únicament els headers `X-Prisma-Enrollment-Error` i `X-Prisma-Enrollment-Incident`; el contingut del cos d'error no es posa a `innerHTML`. L'error mostra el codi i la referència depurats abans de la interpolació. Ni el client ni el PHP generen una nova petició per un error.

## Arxius per pujar per FTP després de la fusió i verificació

Partint de WEB-DEV DocumentRoot `htdocs/public/`:

| Repositori GitHub | FTP WEB-DEV |
| --- | --- |
| `web/app/inc/Uc107CourseFailureDiagnostic.php` | `htdocs/app/inc/Uc107CourseFailureDiagnostic.php` |
| `web/public/ajax/enviarInscripcio.php` | `htdocs/public/ajax/enviarInscripcio.php` |
| `web/public/js1619773569/mostrarInscripcions.min.js` | `htdocs/public/js1619773569/mostrarInscripcions.min.js` |
| `web/public/pagina_inscripcions.php` | `htdocs/public/pagina_inscripcions.php` |

L'últim arxiu canvia el paràmetre `?ver=` del JS per evitar cache antiga. No pujar tests, SQL o secrets. **Pujar els quatre arxius conjuntament**: el PHP ara requereix la classe nova, i sense JS+versió el navegador continuarà mostrant el mateix 409 genèric.

Recomanació d'ordre FTP sense accés SSH: còpia de seguretat local fora del DocumentRoot, nou helper privat primer, JS després, pàgina amb cache-bust, controlador PHP l'últim. Evitar un període de deploy parcial en hores de matrícula.

## Verificacions i límits

- PHP 8.4 CLI local: lint de la classe nova i test pur del classificador, **65 comprovacions PASS** amb doble de `mysqli_sql_exception` perquè l'extensió no està disponible al CLI local.
- V8 sobre els blobs de GitHub: 90 comprovacions de contracte existents (mysqli, fases i UI) PASS, JS complet compila en V8.
- Pendents: lint natiu del controlador complet, MySQL 8 runtime, HTTP real, SMTP, sessió navegador, protecció idempotent i recorregut E2E. Les suites GitHub no són un PASS acreditat.
- En absència d'execució E2E i de conciliació dels intents anteriors, el guard UC107 continuarà retornant `CURS_PENDING_REVIEW` quan existeixi un rebut pendent. **No intentar anul·lar amb DELETE/UPDATE**, ni fer un nou POST fins a reconciliació auditada.

Per consultar una foto agregada sense PII: `web/database/diagnostics/UC107_CURR_PENDING_AGGREGATE_READ_ONLY_20261105.sql`. El reconciliador CLI existent denega expressament `--commit-abort` mentre hi ha journal UC-106 `REVIEW_REQUIRED`, per la qual cosa una reconciliació de DEV amb PHP/browser sense SSH és una tasca independent amb autorització i controls.
