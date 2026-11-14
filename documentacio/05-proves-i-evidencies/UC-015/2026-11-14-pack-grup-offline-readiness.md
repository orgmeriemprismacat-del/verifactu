# UC-015 / UC-118 — validació segura de PACK i GRUP (14/11/2026)

**Estat de la tasca:** PROVAT PARCIALMENT (offline natiu i contractes); **NO VERIFICAT** al hosting ni E2E. No DDL/DML, no Redsys, no correus SMTP, no insercions de matrícula, no invoices, no AEAT. Les proves no autoritzen cap activació PRE/PROD.

## Codi i decisions
- `main` original: SMTP de les inscripcions WEB, `WEB.params` per `autentificacioInscripcioCopiaInscripcionsFormacio` i `autentificacioInscripcio`. No substituir credencials per variables d'entorn; `MailSMTPComvive` conserva el transport.
- PACK: mateix `IDPAG` per N inscripcions; requestId+fingerprint i replay controlat, assignació del preu en cèntims, 3 avisos interns pre-INSERT (recuperació històrica aprovada) i 3 post-COMMIT. Cap reenviament automàtic si el transport no és concloent.
- GRUP: curs, preu i oferta revalidats; `group_enrollment_attempts` i `UC091/UC107` durant transacció, SMTP post-COMMIT; recuperació només lectura i `REVIEW_REQUIRED` si un dels enviaments falla. De 3 a 500 participants, **6 + 4 × N** SMTP síncrons; el timeout amb grups grans és un risc pendent (no és un error reproduït al hosting).

## Execució nativa local (còpies de fitxers idèntics)
S'ha utilitzat **PHP 8.4.24 CLI**. Els fitxers executats s'han comparat per `git hash-object` amb el SHA real dels blobs de GitHub `main`, i s'ha passat `php -l` on indica la llista. Proves offline, sense MySQL o SMTP real:

| Prova nativa | Blob Git SHA | Resultat |
| --- | --- | --- |
| `web/app/inc/PackEnrollmentMoneyAllocator.php` | `0f03cffc5c9f12b969073a84ad841fbc7b1e3b32` | `php -l` PASS |
| `web/tests/uc015_pack_enrollment_money_property_no_db.php` | `082e9f049b1170d9a43058606c059a3fa61c6b4f` | **10.000/10.000 PASS**; `php -l` PASS |
| `web/app/inc/PackEnrollmentPostCommitMailer.php` | `0ded50f3ec02866a225011615ba5488b4166cb4c` | `php -l` PASS |
| `web/tests/uc015_pack_postcommit_mail_no_db.php` | `cd9ed82e71f5f3f9527f096b51ba18a38a52c340` | **20/20 PASS**; `php -l` PASS |
| `web/app/inc/Uc118GroupSmtpCredentialsReader.php` | `70c3b26b3e2212d60a356b1885ed4d4b4a07d67e` | `php -l` PASS |
| `web/tests/uc118_group_smtp_credentials_fake_mysqli_no_db.php` | `33a1eac4be979bc544a8725560971428e982585a` | **25/25 PASS** amb `php -n` |

Els casos de `uc118_group_smtp_credentials_fake_mysqli_no_db.php` inclouen fila absent/duplicada, clau antiga rebutjada, format invàlid, errosos en `prepare/bind_param/execute/bind_result`, `fetch=false` amb errno zero i no zero, i EOF erroni. Aquesta prova mock no valida el compte SMTP ni les files efectives de `web_dev.params`.

## Contractes de font (V8 sense `node` ni E2E)
Revisats contra blobs de la branca amb un `require/fs` sintètic, sense DB ni SMTP:

| Test | Comprovacions |
| --- | ---: |
| `web/tests/uc015_uc118_dev_readiness_contract_no_db.cjs` | 34 PASS |
| `web/tests/uc015_pack_enrollment_writer_contract.cjs` | 40 PASS |
| `web/tests/uc015_pack_smtp_credentials_diagnostics_no_db.cjs` | 26 PASS |
| `web/tests/uc118_group_smtp_parity_no_db.cjs` | 41 PASS |
| `web/tests/uc118_group_postcommit_smtp_contract.cjs` | 17 PASS |
| `web/tests/web_enrollment_mail_formacio_no_db.cjs` | 61 PASS |
| `web/tests/web_enrollment_auxiliary_mysql_smtp_hygiene_no_db.cjs` | 36 PASS |
| **TOTAL** | **255/255 PASS** |

Aquests són contractes de font, **no** una verificació de MySQL, navegació, HTTP, usuaris, correus reals o PAY.

## Preflight segur d'acceptació WEB-DEV
S'amplia el **mateix endpoint autenticat existent**, no es crea una nova URL pública:
`https://web-dev.prisma.cat/ajax/dev-course-preflight.php`

Un GET mostra únicament el formulari. El POST exigeix el secret `WEB_DEV_PREFLIGHT_TOKEN` que **només** es posa al formulari de WEB-DEV, mai a URL, GitHub o logs. El PHP `web/app/scripts/preflight-course-dev.php`:
- Continua refusant qualsevol host diferent de `web-dev.prisma.cat` o `SIF_ENV!=development`.
- Sense alterar dades, comprova l'existència d'assets `PACK/GRUP`, `packs/info_pack`, `group_enrollment_attempts`, `respGrups`, `inscripcions`, InnoDB, `idpag_sequence` i que el comptador IDPAG no és inferior als històrics.
- Només fa `SELECT TIPUS, COUNT(*)` per als dos perfils de `WEB.params`: una fila vigent per `autentificacioInscripcioCopiaInscripcionsFormacio` i per `autentificacioInscripcio`, sense retornar `VALOR`, contrasenya ni email.
- Nous booleans `gates.GO_PACK_GROUP_READONLY_PREREQUISITES_DEV` i `gates.GO_PACK_GROUP_SMTP_QA_CONFIGURATION_ONLY`. El segon requereix `WEB_DEV_SMTP_MODE=redirect` a una bústia QA privada, però **no demostra** credencials vàlides de SMTP ni recepció del missatge.
- Conserva `GO_PRODUCTION=false`. No executa `issueInvoice`, cap operació de Redsys ni SMTP.

## Límit confirmat del mode MOCK al GRUP
`groupRequireSmtpAccepted()` exigeix `MailSMTPComvive::enviat() === true`; en `WEB_DEV_SMTP_MODE=mock`, el transport retorna `false` per disseny, de manera que el GRUP talla l'enviament de notificacions al primer punt i acaba en `REVIEW_REQUIRED`, amb capçalera DEV `NOT_SENT`. Aquesta és la semàntica del codi a `main`, no una fallada real de SMTP. Per comprovar **tots** els correus sense enviar als alumnes cal `redirect` a la bústia QA privada; `mock` és vàlid únicament per provar l'alta acadèmica. No es canvia aquesta política ni es fa passar un missatge simulat per `SMTP_ACCEPTED`.

## Pendent per declarar E2E VERIFICAT
1. Executar en un checkout complet `bash web/tests/run-uc015-uc118-offline.sh`; això prova els lints PHP dels writers reals i la resta de contractes PHP/Node. Les suites del runner no s'han executat nativament en conjunt per falta de checkout complet al contenidor actual.
2. Desplegar selectivament el fitxer de preflight i, només després de revisió, obrir el formulari autenticat existent en WEB-DEV i inspeccionar resultats **no sensibles**. Faltarà verificar les dues files de `params` amb estructura `username|password|nameUser` i el permís SMTP *send-as*, sense publicar secrets.
3. Conciliar els IDPAG i matrícules **ja existents**. No repetir cap POST sobre inscripcions ja persistides per provar correus o fer pagaments.
4. Solament quan la prova controlada sigui segura: confirmar un PACK i un GRUP nous autoritzats amb dades sintètiques, verificar HTTP, persistència, un únic IDPAG, els correus a la bústia QA, recuperació d'un error/duplicat i estat PAY-DEV. Sense accés al hosting ni Redsys TEST operatiu no es pot declarar la part de pagament E2E superada.

**Conclusió:** s'han validat nativament els components monetaris/SMTP de prova indicats, amb 255 contractes de codi PASS; l'acceptació integral de PACK/GRUP continua bloquejada per desplegament i evidència real del servidor, no per un error reproduït en aquestes proves.

## Actualització: preflight real 20:55 UTC (14/11/2026)

La responsable ha facilitat el JSON autenticat de `web-dev` amb connexió correcta a `web_dev`. La versió del preflight de PR #1780 es troba desplegada: els dos gates `GO_PACK_GROUP_...` hi apareixen.

**PASS:** `pack_writer_exists`, `group_writer_exists`, `group_post_endpoint_exists`, `group_smtp_reader_exists`, `pack_group_mail_transport_exists`, `pack_catalog_tables_present`, `group_responsible_innodb`, `pack_group_enrollments_innodb`, els dos perfils SMTP `autentificacioInscripcioCopiaInscripcionsFormacio` i `autentificacioInscripcio` amb exactament una fila activa, i mode DEV `redirect` a QA. `idpag_sequence` existeix i no queda darrere l'històric.

**NO-GO confirmat:** `group_attempt_journal_innodb=false` i, per dependència, `GO_PACK_GROUP_READONLY_PREREQUISITES_DEV=false` i `GO_PACK_GROUP_SMTP_QA_CONFIGURATION_ONLY=false`. La causa exacta és **taula absent o motor incorrecte**; l'únic boolean de la versió anterior no els distingia. No afirmar que les migracions siguin absents o aplicades sense consultar `information_schema`.

**Independents:** `redsys_sandbox_host_configured=false` (test TPV bloquejat per configuració distinta del sandbox; no activar ni canviar endpoint unilateralment); `price_snapshot_migration_source_exists=false` indica absència d'arxiu de font al desplegament, no prova absència de taula (`promo_web_tables_innodb=true`).

La validació del writer `Uc118GroupStorageEngineGuard` exigeix **vuit** taules InnoDB: `respGrups`, `inscripcions`, `poblacions_validar`, `group_enrollment_attempts`, `curs`, `preu`, `descomptes_grup`, `uc091_group_quote_snapshot`. S'amplia el preflight per comprovar-les totes i emetre `group_attempt_journal_present` (booleà nou), `group_all_required_tables_innodb` i un booleà per taula. SQL auxiliar només lectura, sense dades d'alumnes ni `params.VALOR`: [`web/database/diagnostics/2026_11_14_group_enrollment_engine_readonly.sql`](../../../web/database/diagnostics/2026_11_14_group_enrollment_engine_readonly.sql). Contrasta també l'estructura i els índexs del journal.

**Migració canònica:** `web/database/migrations/2026_10_14_group_enrollment_idempotency.sql`. **No executar encara**: si falta la taula, fer primer backup/revisió de l'entorn i després migració autoritzada; si existeix amb motor no-InnoDB, `CREATE TABLE IF NOT EXISTS` no soluciona res i cal analitzar la conversió. Ni tornar a POST de matrícula ni crear IDPAG per provar el cas.

**Nova verificació estàtica:** `web/tests/uc015_uc118_dev_readiness_contract_no_db.cjs` **54/54 PASS** en V8 sintètic. El preflight ampliat encara necessita desplegament selectiu i nova resposta autenticada per conèixer l'estat físic de les vuit taules. No hi ha E2E d'inscripció, correus, Redsys ni AEAT.

## Validació directa a phpMyAdmin: 8/8 taules InnoDB (14/11/2026)

S'ha rebut el resultat de la consulta de diagnòstic amb les vuit taules de `Uc118GroupStorageEngineGuard`. La comprovació s'havia sol·licitat amb la base `web_dev` seleccionada (el resultat retornat només conté taula, motor i estat; no inclou una columna `DATABASE()`).

| Taula | Motor | Estat |
| --- | --- | --- |
| `respGrups` | InnoDB | OK |
| `inscripcions` | InnoDB | OK |
| `poblacions_validar` | InnoDB | OK |
| `group_enrollment_attempts` | InnoDB | OK |
| `curs` | InnoDB | OK |
| `preu` | InnoDB | OK |
| `descomptes_grup` | InnoDB | OK |
| `uc091_group_quote_snapshot` | InnoDB | OK |

**EVIDÈNCIA 8/8 PASS del motor, sense error detectat ni ALTER/CREATE.** Amb el preflight autèntic del 14/11/2026 a les 21:21:39 UTC, `GO_PACK_GROUP_READONLY_PREREQUISITES_DEV=true`, `GO_PACK_GROUP_SMTP_QA_CONFIGURATION_ONLY=true`, dues files SMTP actives úniques, IDPAG persistent i configuració de redirecció QA, el bloqueig anterior de motors queda resolt.

**Límit d'aquesta evidència:** no acredita per si sola les columnes, les PK/UNIQUE, ni l'estat del pagament, SMTP real o HTML/HTTP de confirmació. El SQL de diagnòstic que es manté a `web/database/diagnostics/2026_11_14_group_enrollment_engine_readonly.sql` afegeix comprovació només lectura d'estructura i índexs dels journals `group_enrollment_attempts` i `uc091_group_quote_snapshot`. Següent comprovació després d'aquesta: 4 índexs `OK` i els camps previstos per migracions canòniques; no repetir inscripcions ni executar migracions sense necessitat. El gate Redsys sandbox continua `false`, independent.
