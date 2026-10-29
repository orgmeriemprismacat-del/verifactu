# UC-106/34 · Identificació automàtica original Moodle.username → WEB.inscripcions.USUARI

**Data:** 17/10/2026. **Tall original revisat:** `main@f76463b7fedddbd566518c9fcb2b9967f3ba12f6`. **Aprovació funcional de la responsable:** «Secretaria no ha de fer cap vinculacio ni verifacio. es fa automatic a partir del inscripcions.USUARI». **Decisió canònica nova:** [DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02](../../../00-control/01-governanca/DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02.md), incorporada al [registre](../../../00-control/01-governanca/registre-decisions.md).

## El que existia realment (SHAs originals)

| Codi històric immutable | SHA original revisat | Recorregut |
| --- | --- | --- |
| `original/intranet-alumne/inc/comprovarSessio.php` | `26a4ea1a1cbb6594376dca0ca4110261cdd03bb8` | `isloggedin()` Moodle i `$USER->username` identificador acadèmic de la sessió; `$USER->id` és un camp diferent |
| `original/intranet-alumne/IntranetAlumne.php` | `cd54ba1ef2b36a1b320e71c11ca82ba1ad9c2ac4` | Consulta de cursos `WHERE i.USUARI = ?` amb username Moodle; el `bind_param('d',…)` antic feia coerció a float que la nova implementació **no** restaura |
| `original/web/ajax/enviarInscripcio.php` | `2c730d9193ff36b698d341e329a8f77273e3f089` | Inscripció persisteix `USUARI` des dels dígits del document i manté matrícula / IDPAG propis |

**Fet:** consulta automàtica del portal per `Moodle.username` ↔ `inscripcions.USUARI`. Ni alta manual de vinculació, ni validador per matrícula, ni taula `VERIFIED`. Els fitxers `original/` i `codi-drive/` són només fonts de contrast, no modificats.

## Divergència de la reimplementació i resolució

La PR #1048 havia introduït el requisit addicional `uc106_campus_enrollment_binding.STATUS='VERIFIED'`, comprovació manual de cada matrícula i la seva migració encara no aplicada. Aquesta obligació **no estava aprovada funcionalment**, i feia que el portal nou fallés en absència de files `VERIFIED` encara que el compte Moodle tingués cursos al WEB original.

**SUPERADA PER la DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02** l'anterior `PROP-UC106-IDENTITAT-2026-10-17-01`, ja marcada `PROPOSADA/SUPERADA` al registre. **Secretaria no ha de crear, comprovar ni revocar cap nova vinculació Moodle–matrícula.** Secretaria continua amb la seva via històrica d'enllaç a la matrícula original i amb els seus permisos habituals per a altres actuacions, sense assumir tasques de vincle de comptes.

La classe `web/inc/Uc106VerifiedCampusAccess.php` conserva **nom canònic històric per compatibilitat** amb els seus callers, però ara delega el llistat i token a `ExistingCoursePaymentAccess` amb **el username de Moodle reautenticat**, no la ID Moodle ni dades del navegador. Conserva selectors preparats, postcomprovació literal de `USUARI`, IDPAG únic globalment, saldos, estat i tipus, i token HMAC de la matrícula original. Per prudència, es rebutgen usernames `0`, amb zeros inicials, floats, exponents, espais, text alfanumèric o fora del rang enter; no recuperar el `bind_param('d')` flotant.

**UC-107 V2**: `assertBoundEnrollment($db,$principal,$id,true)` ara revalida `inscripcions.ID + inscripcions.USUARI` sota `FOR UPDATE` del WEB **dins la transacció existent**, abans de generar el comprovant i el registre d'auditoria. `Moodle.user.id` i origen segueixen signats per identificar l'actor de la petició HMAC, però **no** són `USUARI` ni exigeixen una taula de vinculacions. El preflight/issuer UC107 requereix InnoDB en `inscripcions` i `uc107_confirmation_reissue_audit`, el seu `REQUEST_HASH` únic, flags i claus pròpies, sense `uc106_campus_enrollment_binding`. Secretaria conserva la recuperació separada amb sessió/rol/CSRF; no obté cap nova funció d'identificació de Moodle.

**SQL històric:** `web/database/migrations/2026_10_17_uc106_verified_campus_binding.sql` i `web/database/diagnostics/UC106_VERIFIED_BINDING_PREFLIGHT_READ_ONLY.sql` preservats com a **comentaris inerts** amb capçalera `SUPERADA / NO APLICAR`; cap `CREATE TABLE` operatiu, `DROP`, backfill o modificació física de la BD. Per diagnosticar eventuals col·lisions de documents/dígits sense mostrar persones es conserva `web/database/diagnostics/UC106_LEGACY_ACCOUNT_COLLISIONS_READ_ONLY.sql`, que no s'ha executat.

## Fonts de codi i evidència executada

| Codi canònic adaptat | Blob revisat en aquest lot |
| --- | --- |
| `web/inc/Uc106VerifiedCampusAccess.php` | `c85f7889474f5794f1c57cba3b6a7ee28d47cec5` |
| `web/inc/Uc107ConfirmationRecovery.php` | `991866b91c9ab70387aa068f64257fe0eeedc495` |
| `web/scripts/preflight-uc107-readonly.php` | `38705aa82e98dcac7385948ff6c9a9c6099596ef` |
| `intranet-alumne/pagaments-cursos.php` | `2b1f75ad487231f6587f6e9de5da7abf245dad60` |
| `web/database/migrations/2026_10_17_uc106_verified_campus_binding.sql` | `5757aad358cf296faca28c7176291040fbab2ca5` |

**PASS executat localment** en PHP 8.4.24, Python 3 i V8 (sense xarxa ni dades reals):
- **27/27 PHP natius**: classe exacta `Uc106VerifiedCampusAccess.php` (blobs verificats amb `git hash-object`), amb dobles del lector/mysql; GET owner correcte, confirmació `FOR UPDATE`, users aliens, identifiers no canònics, IDPAG duplicat, curs inactiu i denegació d'un cast numèric SQL.
- **19/19 PHP natius**: emissor exacte `Uc107ConfirmationRecovery.php` (SHA verificat), amb dobles de transacció/DB, token V2 fictici de prova i lectura original real del codi UC106; comprova issuer V2, auditories per compte Moodle, InnoDB, rollback si falla auditoria, original username amb Moodle ID diferent, TALLER, Secretaria independent, flag OFF. **No executa la implementació real de xifrat del token**, només el productor real i un doble de la classe criptogràfica; no és evidència de tot el crypto.
- **20/20 SQLite**: model sintètic `web/tests/uc106_verified_binding_sqlite_model_test.py` executat amb el **blob exacte `e9d5e5b2c7456aab9dda0886a8b95405eda39f53`**, múltiples matrícules mateix `USUARI`, altres usuaris, IDPAG duplicat incloent matrícula inactiva, no-tables `VERIFIED`.
- **26/26 V8**: nou contracte `web/tests/uc106_automatic_original_owner_contract_test.cjs` sobre fonts exactes: enllaç WEB i UC107, no manual DB, DDL inert, preflight i manifest.
- **42/42 contractes estructurals UC107 metadata**: execució V8 de `web/tests/uc107_preflight_schema_contract_test.cjs` amb el blob del preflight (48 asserts interns comptats, 42 proves declarades).
- **67/67 V8 UC107 navegació / broker** sobre els 11 fitxers originals d'aquesta branca. Els dos últims són tests estàtics, no PHP natiu, ni execució de Node CLI.

**NO EXECUTADES en aquest tall:** suites completes de PHP/Node/Python del checkout integrat, `course_payment_verified_binding_test.php`, `course_payment_runtime_test.php`, UC107 `confirmation_recovery_no_db.php` amb el seu model complet, Actions. Les seves fixtures i asserts queden actualitzats i versionats, però no s'hereten els PASS dels HEAD anteriors. **NO EXECUTAT AMB INTERVENCIÓ DE L'USUARI:** sessions Moodle amb usernames reals, verificació que tots els `USUARI` numèrics són coherents, MySQL 8/charset/col·lisions, DDL/grants actuals, banc Redsys, SIF/AEAT, SMTP, navegador/E2E, flags/FTP/desplegament.

## Riscos i estats

Una mateixa xifra numèrica de `USUARI` que hagi estat assignada històricament a **persones diferents** no permet distingir-les només per aquest camp: és una anomalia de dades potencial i s'ha de quantificar mitjançant el diagnòstic d'agregats abans del GO físic. Això **no** implica que Secretaria hagi d'acreditar rutinàriament vinculacions de Moodle; el contracte funcional d'autoconsulta no necessita cap registre extra. Username Moodle no canònic es denega de forma conservadora, mai es normalitza de manera silenciosa.

**DECISIÓ:** ACORDADA i al registre versionat en branca. **IMPLEMENTACIÓ:** codi UC106 + UC107 + manifest + tests actualitzats en aquesta PR, pendent de merge. **PROVAT:** comprovacions locals aïllades anteriors. **VERIFICAT** en entorns reals: NO. **DESPLEGAT:** NO. Sense `CREATE/ALTER/DROP`, dades personals, credencials, flags, FTP o cobrament. **UC106 global PARCIAL / NO-GO operatiu** fins a la validació física i dependències econòmiques d'altres fronts.
