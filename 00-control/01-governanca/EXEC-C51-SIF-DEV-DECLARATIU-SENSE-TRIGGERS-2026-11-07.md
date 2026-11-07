# C51 · Lliurament alternatiu: migració declarativa sense triggers (SIF-DEV)

**Data:** 07/11/2026 · **Estat:** paquet generat i provat localment; **NO EXECUTAT** a Comvive · **Destí:** `sif_dev` únicament, UUID `3d870c36-e324-11e4-9158-002590e1d9aa`.

## Motiu

La responsable indica que no pot crear triggers i demana continuar sense triggers. La migració canònica del SIF és de **149 fonts**; després de l'error de `APPLY_CANONICAL_PREFIX90`, el ledger continuava en **59** i les dues definicions de trigger revisades no apareixien en la consulta SQL aportada. El permís original del lot90+hold91 queda **INVALIDAT PER A AQUESTA RUTA** i no es pot reutilitzar.

## Paquet d'operador generat

**Fitxer:** `C51-SIF-DEV-SENSE-TRIGGERS-DECLARATIU.zip` · **SHA256:** `d32ddd0e313cf98d88d98ad23ff047aac0aae6530bcababed8d536926d1b8338` · ZIP CRC: PASS.

Arxius del paquet:

- `c51-triggerless/c51-triggerless-schema.php` · SHA256 `3ae38ba76ad599c71d344ae494fc230c2260565a3aa7e9830757cfbc6478c4ca`
- `c51-triggerless/c51-triggerless-actions-manifest.json` · SHA256 `dd207a8ebfd6b3cc779f3097be539db9a358757dad9a0d91799b94e9c2086b04`
- `ACTIVAR_DESPRES_DE_REVISAR/c51-triggerless-APPLY.json` (activació voluntària separada, exigeix backup i aturada d'escriptors)
- `LLEGEIX-ME-C51-SENSE-TRIGGERS.txt` (guia en català).

### Efecte exactament previst

Els SQL canònics i el review original de 90 SHA-pinat s'han comparat sense alteracions. S'han extret **110 fragments estructurals**: 81 `CREATE TABLE`, 29 `ALTER TABLE`. El manifest qualifica **97 accions candidates** (79 `CREATE TABLE` i 18 `ALTER TABLE` additius); **13** són `DEFERRED` per versions de CREATE superades o transitions de `CHECK/MODIFY` que requereixen predecessor físic exacte. A més, **12 fonts canòniques del prefix** que incorporen triggers i la font final hold91 **no es registren al ledger**: només es consideren els 4 ALTER declaratius d'aquells fitxers que tenen fragments separables i verificables.

**Qualificar una acció no significa que s'executi:** en temps d'execució cal validar l'estat físic de la taula, els tipus de columnes, noms d'índexs, FK i CHECK, el destí i el hash de SQL. Un `CREATE TABLE` només s'executa si la taula és absent; les taules existents s'accepten només després d'una comparació del subconjunt de metadades. L'`ALTER TABLE` només executa clàusules additives pendents; `DROP CHECK` i `MODIFY` es difereixen. La validació dels `CHECK` ja presents és de nom i `ENFORCED`, **no comprova equivalència semàntica completa de l'expressió**; el rebut no certifica l'esquema integral.

**No executa:** `CREATE/DROP TRIGGER`, `INSERT/UPDATE/DELETE` de negocis, migració UC-011 de dades històriques, seeds, creació de noves bases de dades, DDL de PRE/PROD, ni INSERT manual a `sif_schema_migration`.

### Controls i recuperació

- Config privada PAY-DEV en `htdocs/config/sif.php`, entorn `development`, DSN `sif_dev`, MySQL `8.0.40`, UUID exacte.
- Revisió global original: SHA de bytes `e384bb74a1a4074041dd165f0d1a94b5aa427ef8c3c2c30375bee3fe8353ad3d`; 59 files del ledger amb SHAs coneguts.
- Revisió de fonts originals del staging local `c51-review-sif-exact-v10` i del manifest de 110 accions, totes verificades abans d'obrir cap escriptura.
- Comprovació prèvia d'absència de dades de governança UC-010 i d'un únic `sif_version_state` inicial quan s'activa APPLY.
- Preflight complet de metadades existents **abans d'escriure cap DDL**; `GET_LOCK` del migrador canònic abans d'activar.
- L'arxiu d'activació `c51-triggerless-APPLY.json` és opcional i té abast de **schema-only**, no del ledger canònic. Sense aquest fitxer, només PLAN (lectura).
- En APPLY, marcador únic `c51-triggerless-apply.executed`, checkpoint privat `c51-triggerless-checkpoint.php` per cada acció i informe `c51-triggerless-apply-result.php`.
- Errors PDO reporten identificador d'acció, `SQLSTATE`, `mysql_errno` si és disponible i fingerprint, sense divulgar dades fiscals.
- MySQL DDL té `COMMIT` implícit; si el cron falla pot haver-hi DDL parcial. **No repetir a cegues ni eliminar el marcador.**

### Tests locals

`php -l c51-triggerless-schema.php`: PASS amb PHP 8.4.24. `php c51-triggerless-schema.php --self-test`: PASS, escaneig de 81 CREATE/29 ALTER, tots els SHA del manifest, parser de comes i strings, i rebuig explícit de DDL de triggers. ZIP `testzip`: PASS. Smoke de dependència privada absent: falla amb `BLOCKED_REVIEW_REQUIRED`, codi de sortida 2, 0 connexió/DDL/marcador.

**NO TESTAT:** MySQL 8.0.40 E2E en Comvive, temps real de DDL i equivalència amb l'esquema fiscal canònic. **Cap canvi real aplicat a `sif_dev` en aquesta feina.**

### Instruccions d'operador

1. Descomprimir el ZIP i pujar la carpeta `c51-triggerless` amb el PHP i el manifest a `htdocs/scripts/c51-triggerless/`.
2. Per executar **canvis reals**, verificar backup actual de l'estat 59 i escriptors aturats, i moure **expressament** `ACTIVAR_DESPRES_DE_REVISAR/c51-triggerless-APPLY.json` dins `htdocs/scripts/c51-triggerless/`.
3. Executar una sola vegada el PHP amb PHP CLI 8.4, desactivar la tasca i aportar `c51-triggerless-apply-result.php`; en cas de tall, també `c51-triggerless-checkpoint.php`.
4. Si es vol només PLAN, ometre el fitxer `APPLY`. **No** executar ni reutilitzar el cron/permís canònic anterior.

### Què resta fora

La ruta resultant **NO equival** a `149/149` ni a una instal·lació VeriFactu certificada: falten 12 fonts prefix amb triggers, hold91 amb 2 triggers, DDL especial deferred (13 fragments), la projecció tècnica UC-011 i les garanties d'immutabilitat en serveis PHP i privilegis de MySQL. El perfil declaratiu no acredita immutabilitat ni cadena fiscal en comptes SQL amb escriptura directa. Aquesta distinció és obligatòria en els informes.

## Incident 004 — Resolució de l'error MySQL 1064 i represa controlada (07/11/2026)

**Rebuts reals:** `c51-triggerless-apply-result.php` i `c51-triggerless-checkpoint.php`, amb SHA256 de bytes d'export `99fba7b8d9acecc8854a08ebbfb6d22e5cbe9690c54e0322795c3ba17d89e880`, idèntics. Informe del servidor: `BLOCKED_REVIEW_REQUIRED`, **error 1064, SQLSTATE 42000, PDOException**, empremta `ea6b1fd7861c05dd9104`, **acció 004** `2026_10_04_000033_serialize_usoc_validation_by_inscription.sql` sobre `usoc_validation_decision`. 3 accions prèvies `EXISTS_VERIFIED`; `schema_actions_executed=0`, `trigger_ddl_executed=0`, `business_dml_executed=0`, ledger 59 abans/després.

**Causa identificada reproduïda en codi:** el primer `c51-triggerless-schema.php` generava `ALTER TABLE `...`\\n    ADD ...` amb un **backslash + n literal** en una concatenació PHP entre cometes simples, no un salt de línia real; MySQL rebutja la sintaxi. L'SQL del manifest original és sintàcticament coherent. La versió corregida genera un salt de línia real i valida tots els SQL reconstituïts al preflight abans de crear cap marcador o executar DDL.

**Fitxer corrector** `C51-SIF-DEV-SENSE-TRIGGERS-CORRECCIO-REPRENDRE.zip`, SHA256 **`cc6f18cc8b226723485ff952d180d8f6c2b833bfc2173e6ec6709c948cd2f6e1`**. Conté només `c51-triggerless/c51-triggerless-schema.php` SHA256 **`1db441a8df403469ad0acf6520a2214c4168995673cfd304bf78a1195f147d4e`** i una guia.

**Represa NO cega d'un sol intent** (mateix script i manifest):
- Manté intactes `c51-triggerless-apply.executed` i l'informe original `c51-triggerless-apply-result.php`.
- Exigeix un `c51-triggerless-checkpoint.php` i un informe original **estructuralment idèntics**, exactament error 1064 de la font 004, tres proves existents i zero DDL/DML.
- Revalida server UUID, `sif_dev`, ledger 59, tots els hashes, l'estat físic de les 110 accions, la manca de columna i índex de la font 004 i cap duplicat actiu d'inscripció.
- Si aquestes condicions passen, crea un marcador independent `c51-triggerless-resume-004.executed` (mai elimina l'original) i escriu el nou resultat a `c51-triggerless-resume-result.php`. Si falla, deixa el checkpoint per inspecció i bloqueja un segon reintent.
- La correcció NO canvia el manifest SQL canònic, NO exigeix tornar a crear el permís d'activació `c51-triggerless-APPLY.json` i NO canvia `sif_schema_migration`.

**Tests locals PASS:** `php -l` (PHP8.4), `--self-test` dels 110 fragments SHA, FakePDO sobre tots els ALTER additius, SQL 004 reconstruït amb salt real, report/checkpoint literals del servidor aprovats pel guard de represa, report manipulant `schema_actions_executed=1` rebutjat, còpia de ZIP CRC íntegra. Prova de denegació abans de connexió MySQL en staging absent: exit 2, cap marcador nou i checkpoint original intacte. **Cap E2E MySQL real ni execució del corrector sobre Comvive**.

**Passos per a l'operadora:** sobreescriure per FTP només `htdocs/scripts/c51-triggerless/c51-triggerless-schema.php`; conservar JSON, fitxers de resultat i tots dos marcadors; executar una sola vegada el mateix script PHP amb escriptors aturats i backup actual; després aportar `c51-triggerless-resume-result.php` i `c51-triggerless-checkpoint.php`. No executar de nou si falla. Estat final de 149 migracions **NO certificat**.

## 07/11/2026 04:58 UTC — falsa discrepància SHA pel format CRLF/LF i represa 044 V2

La responsable ha executat la primera represa 044 i ha aportat `c51-triggerless-resume-044-result.php`. El servidor informa `BLOCKED_REVIEW_REQUIRED`, excepció `RuntimeException`, `C51_TRIGGERLESS_RESUME044_PREVIOUS_REPORT_AND_CHECKPOINT_SHA_MISMATCH`, sense accions DDL, sense comprovacions BD i **sense nou marcador de 044**; conserva les 29 accions de l'intent anterior.

**Causa provada:** els informes pujats al xat (`c51-triggerless-resume-result.php` i `c51-triggerless-checkpoint(1).php`) tenen **215 seqüències CRLF** i SHA256 `30d289bd20d32b3a2fdd873f1950cb8d457949d6df455f2d1252273612d0a2a4`. El PHP del servidor havia escrit amb `"\\n"` (LF). Els mateixos bytes amb salts normalitzats a LF tenen SHA256 `cdbba6507949ccd3955263a42db952c64316ac82a88244c712887fe3cee82385`. El resultat de bloqueig 044 normalitzat a LF és `f6b404527506940e161cedf3e6a7dc87124c7f308f8a382f973dd9a53642b4db`. No hi ha indicis de mutació de camps JSON.

**Correcció lliurada al xat, sense executar a Comvive:** `C51-SIF-DEV-REPRENDRE-044-V2-CRLF-FIX.zip`, SHA256 `81e1bba1dab097bdb34a549c2e3438799c1aa91fe7aeae9dcea64bfb5c22927e`; inclou `c51-triggerless/c51-triggerless-schema.php`, SHA256 `d7ebaf0b12a6505cc442d5fabf55b9d214c3148022965865a3b3529c2efc071e`, i instruccions.

La correcció accepta **únicament** CRLF/LF a les mateixes proves SHA, rebutja un `CR` solitari i qualsevol alteració de bytes, i valida semànticament el report 044 pre-DB (zero accions, error exacte i fingerprint). Manté els dos outbox amb la correcció FK 044/045 **sense canviar manifest ni DDL originals**. La nova fase utilitza **fitxers diferents**: `c51-triggerless-resume-044-v2.executed`, `c51-triggerless-resume-044-v2-result.php`, `c51-triggerless-resume-044-v2-checkpoint.php`. El fitxer `c51-triggerless-resume-044-result.php` anterior s'ha de **conservar**; si hi ha marcador `c51-triggerless-resume-044.executed`, bloquejar.

**Tests:** PHP 8.4 lint i self-test 110 accions, compatibilitat FK original 044/045, proves exactes en LF/CRLF/mixt, rebuig de tamper/second-marker i smoke pre-MySQL amb checkpoint antic intacte; ZIP CRC PASS. **Cap execució real nova de MySQL**; no tornar a usar la versió v3.

**No confondre:** 29 accions DDL prèvies aplicades segons l'informe del servidor; 0 aplicades pel bloqueig SHA del 04:58. Ledger canònic continua en 59/149 segons l'últim rebut que sí va consultar MySQL, no pas per una nova consulta.
