# UC-010 · Auditoria detallada reconciliada per lliurament · 2026-10-08

> **Annex històric portat des de la PR #320 (11/10/2026).** El contingut descriu el seu tall d'auditoria, UML i disseny candidat: les migracions, triggers, serveis i gates de la #320 **no s'han integrat** per aquest port. No és prova que l'estat FINAL estigui desplegat ni autorització de producció.


> **Procedència auditada · 2026-10-09:** text reconciliat des de PR #212 (head `f0557e789adb3468103e8e7a9a3e2ebfea4b1f31`) sobre `main` de 2026-10-09. Els passatges **FINAL** descriuen també canvis encara en revisió, no desplegats. **ACTUAL** quan es fa servir com a baseline històric no significa producció observada. Hardening UC-010 i E2E d'entorn **PENDENTS DE VALIDACIÓ**. No autoritza producció.


**Cas d'ús:** UC-010 — Gestionar configuració i versió del SIF  
**Repositori:** `orgmeriemprismacat-del/verifactu`  
**Base auditada:** `main` SHA `8beb42d9582febcaacebf6aea1b50a69f8478c92`  
**Branca de tancament:** `audit/uc-010-tancament-2026-10-08`  
**PR de tancament:** #212 (draft)  
**Antecedents integrats:** PR #139 i PR #165, tots dos fusionats a `main` el 2026-10-04.  
**Evidència automàtica antecedent:** head final PR #165 `786bfdf626986af299a3441d52f9c9ad55ce0491`, workflow UC-010 amb **29 passed / 0 failed** sobre MySQL 8.0, lint PHP i lint JavaScript.

## 1. Dictamen executiu

UC-010 **està implementat a `main`**. El circuit real inclou:

- launch HMAC anti-replay des de la intranet;
- sessió pròpia del panell amb TTL i CSRF;
- consulta de runtime observat;
- registre de candidata `DRAFT` amb valors server-authoritative;
- manifest físic del release i `ARTIFACT_HASH`;
- fingerprint de configuració;
- verificació de ledger/esquema i guards UC-010;
- declaració física aprovada i hash dels bytes;
- preflight fail-closed;
- activació serialitzada amb singleton + locks;
- exclusivitat física d'una sola `ACTIVE`;
- journal immutable d'activació;
- audit i operational events;
- verificador read-only d'evidència postactivació.

El head final del PR #165 està verificat automàticament. Això **no equival** a tenir el `main` actual ni la preproducció verificats, perquè des de llavors s'han incorporat nous commits, configuració i migracions.

### Estat per entrega

| Àrea | Estat |
| --- | --- |
| Documentació funcional | ACTUALITZADA EN PR #212 |
| Implementació UC-010 | IMPLEMENTADA A `main` |
| CI head final PR #165 | VERD · 29/0 |
| CI del PR #212 | PENDENT EN AQUEST TALL |
| E2E `sif_test*` / preproducció | PENDENT |
| Evidència real de declaració | PENDENT D'ENTORN |
| Evidència UC-85 | DEPENDÈNCIA NO TANCADA |
| Producció | NO AUTORITZADA |

## 2. Fitxa funcional contra codi real

### Runtime i candidata

**DOCUMENTAT:** la UI només aporta `VERSION_CODE` i metadades d'operació.

**IMPLEMENTAT:** `SifVersionService::registerCurrentRuntime()` obté Git declarat, artifact hash, config fingerprint i database version des de `RuntimeVersionInspector`.

**VERIFICAT:** cobertura automàtica positiva al head final PR #165.

**ENDURIT AL PR #212:** `SIF_RUNTIME_GIT_REVISION` continua sent declarada pel procés de runtime/deploy, però `ReleaseManifestBuilder` la congela com a `git_revision`, `ReleaseManifestVerifier` n'exigeix el format i `RuntimeVersionInspector` falla tancat si manifest i runtime difereixen. Això elimina mismatches accidentals commit↔artefacte. **Límit residual:** no és una prova criptogràfica que la SHA provingui d'un checkout Git concret; aquesta procedència continua sent responsabilitat del build/deploy.

### Declaració

**DOCUMENTAT:** document físic sota storage privat, hash SHA-256 i aprovador servidor.

**IMPLEMENTAT:** path traversal bloquejat, root fora del release, hash dels bytes, candidata `DRAFT` obligatòria abans i dins transacció.

**VERIFICAT:** integració positiva.

**IMPLEMENTAT AL PR #212:** `sif_declaration` és append-only també físicament amb triggers `NO UPDATE` / `NO DELETE`, verificats per `RuntimeVersionInspector` i per regressió SQL directa.

### Preflight

**IMPLEMENTAT:** activation flag, runtime, Git, artifact, config, DB version, schema, declaració, coherència singleton/ACTIVE i backup quan s'exigeix.

**ENDURIT AL PR #212:** UC-010 continua sense substituir UC-85, però ja no accepta una fila mínima només per `SUCCESS` + `OK`. El gate exigeix també `BACKUP_REFERENCE`, `BACKUP_HASH` SHA-256, `SCOPE_JSON` vàlid/no buit, RPO/RTO no negatius i interval `STARTED_AT`→`FINISHED_AT` coherent. `BACKUP_HASH` queda congelat al snapshot d'activació. **PENDENT:** UC-85 continua sent necessari per acreditar que aquests valors provenen d'una execució real de backup/restauració.

### Activació

**IMPLEMENTAT:** preflight inicial, `BEGIN`, lock de `sif_version_state(ID=1)`, replay autoritatiu sota lock, candidata `DRAFT`, locks d'ACTIVE, re-preflight, `SUPERSEDED` anterior, `ACTIVE` candidata, singleton, journal, audit i operational event.

**VERIFICAT:** replay, guards SQL, incoherència del pointer i drift de bytes tenen cobertura.

**IMPLEMENTAT AL PR #212:** prova de concurrència real amb dos processos PHP i dues connexions MySQL. Dues candidates DRAFT competeixen per activar-se; el test exigeix serialització coherent, dos journals `ACTIVATED`, una sola `ACTIVE`, una `SUPERSEDED`, singleton apuntant a l'última activació i `PREVIOUS_UUID_VERSION` encadenat. **Pendent només la CI efectiva del PR #212 i l'E2E de preproducció.**

## 3. Hardening aplicat en aquest tancament

### UC010-AUD-32 · Builder i verifier discrepaven sobre symlinks

**Severitat:** Alta.

**Abans:** `build-release-manifest.php` ignorava symlinks amb `continue`, mentre `ReleaseManifestVerifier` els considerava `UNEXPECTED_SYMLINK`.

**Correcció:** nou `ReleaseManifestBuilder` compartit. El builder falla tancat si troba qualsevol symlink dins els roots governats.

### UC010-AUD-33 · Ubicació del manifest inconsistent

**Severitat:** Alta.

**Abans:** el builder només prohibia el manifest sota `public/`; el verifier exigia que fos fora de tot l'arbre del release SIF.

**Correcció:** el builder exigeix ara la mateixa regla que el verifier: `SIF_RELEASE_MANIFEST_PATH` ha de resoldre fora de tot l'arbre `sif/`.

### UC010-AUD-34 · Builder no tenia proves pròpies

**Severitat:** Mitjana.

**Correcció:** `ReleaseManifestBuilderTest` cobreix:

1. builder → manifest → verifier OK;
2. symlink governat → error fail-closed;
3. manifest dins del release → error fail-closed.

La suite selectiva UC-010 i el workflow observen ara tant el component com aquestes proves.

## 4. Config fingerprint

`RuntimeConfigFingerprint` no publica secrets. Les claus sensibles es normalitzen a presència `SET/EMPTY`.

Per tant:

- una rotació de secret no altera el fingerprint;
- passar de secret configurat a buit sí l'altera;
- canvis funcionals no sensibles sí l'alteren;
- `runtime_git_revision`, `release_manifest_path` i `activation_enabled` queden fora del fingerprint.

**Interpretació correcta per documentació:** és un **fingerprint funcional de configuració amb secrets reduïts a presència**, no un hash byte-a-byte de tota la configuració efectiva.

## 5. PHP/JS i superfícies

| Superfície | Estat real |
| --- | --- |
| `codi-drive/intranet-actual/sif-verifactu.php` | accés al panell UC-010 |
| `js/sif-verifactu.js` | launch `versions` allowlisted |
| `ajax/sif/sifPanelLaunch.php` | sessió intranet + CSRF + target allowlist |
| `SifPanelLaunchToken.php` | HTTPS + host/path strict + UUIDv4 + HMAC |
| `/sif/versions/index.php` | panell runtime/candidata/declaració/preflight/activació |
| `/sif/versions/actions.php` | POST-only + sessió + CSRF + servei |
| `/sif/versions/app.js` | UX, idempotència, confirmació i retries |
| `build-release-manifest.php` | delega a `ReleaseManifestBuilder` |
| `preflight-version-governance.php` | gate tècnic read-only |
| `verify-version-governance-evidence.php` | verificació read-only postactivació |

## 6. Persistència i invariants

### Implementats

- `sif_version`: candidata i estat;
- `sif_version_state`: singleton serialitzable;
- `sif_version_activation`: journal;
- idempotency keys + payload hashes;
- unique guard físic per una sola `ACTIVE`;
- CHECKs d'estats UC-010;
- triggers no-update/no-delete del journal;
- trigger no-delete del singleton;
- backfill segur del pointer si existia exactament una ACTIVE.

### Immutabilitat de declaració

El contracte executable actual només crea declaracions `APPROVED` noves i després les llegeix/verifica. El PR #212 afegeix:

- `trg_sif_declaration_no_update`;
- `trg_sif_declaration_no_delete`;
- comprovacions corresponents a `RuntimeVersionInspector::uc010DatabaseHardeningChecks()`;
- proves de SQL directe que han de fallar.

Qualsevol nova aprovació o correcció s'ha de representar amb una nova fila; no es reescriu una declaració ja aprovada.

## 7. Proves i evidència

### Evidència confirmada PR #165

Workflow `UC-010 SIF version governance checks`:

- PHP 8.4;
- MySQL 8.0;
- lint PHP;
- lint JavaScript;
- suite selectiva;
- **29 passed / 0 failed**.

Inclou registre, declaració, preflight, activació, replay, drift, guards SQL, sessió TTL, HMAC, anti-replay, host/path, UI contract i evidència CLI.

### PR #212

Afegeix proves del builder i queda subjecte a una nova CI abans de considerar aquest hardening integrable.

## 8. Traçabilitat requisit → codi → prova

| Invariant | Codi | Prova | Estat |
| --- | --- | --- | --- |
| Runtime server-authoritative | `RuntimeVersionInspector`, `SifVersionService` | `SifVersionServiceTest` | COBERT |
| Bytes release | `ReleaseManifestVerifier` | `ReleaseManifestVerifierTest` | COBERT |
| Builder fail-closed | `ReleaseManifestBuilder` | `ReleaseManifestBuilderTest` | NOU PR #212 |
| Candidata DRAFT | servei + repositori | integració | COBERT |
| Declaració física | `inspectDeclarationFile` | integració | COBERT |
| Una sola ACTIVE | unique guard + locks | integració | COBERT |
| Activacions concurrents reals | singleton `FOR UPDATE` | dos workers/processos MySQL | NOU PR #212 |
| Journal immutable | triggers SQL | integració | COBERT |
| Una activació per versió | `uq_sif_version_activation_once` + evidence count | SQL directe + verifier | NOU PR #212 |
| Declaració immutable | triggers SQL | SQL directe UPDATE/DELETE | NOU PR #212 |
| Idempotència | `PayloadIdempotencyValidator` | integració | COBERT |
| Launch HMAC | token + authenticator | `PanelLaunchSecurityTest` | COBERT |
| Sessió/TTL/CSRF | session + HTTP | unit/UI contract | COBERT |
| Evidència postactivació | `SifVersionEvidenceVerifier` | UI contract + ús E2E pendent | PARCIAL |
| Backup mínimament acreditable | `BackupRestoreEvidenceRepository` + snapshot | unit/integració | NOU PR #212 |
| Recuperabilitat real | UC-85 | E2E UC-85 | BLOQUEJAT |

## 9. UML i documentació

En aquest PR es reconcilien:

- estat de la fitxa: ja no “implementat en branca”;
- PR #139/#165 com a antecedents ja fusionats;
- classes FINAL amb builder, evidence verifier, idempotency validator i launch token;
- seqüències FINAL per launch HMAC i evidence CLI;
- activitats FINAL per builder fail-closed i evidence CLI;
- configuració: manifest fora de tot el release i semàntica real del config fingerprint.

Els diagrames ACTUAL es mantenen com a baseline històric; els FINAL representen l'arquitectura entregable.

## 10. Dependències amb altres UC

- **UC-38:** configuració/certificat/secrets encara té fitxa pròpia no tancada.
- **UC-46:** activació/declaració formal encara figura `NOT_COMPLETE`; no ha de crear un writer paral·lel.
- **UC-60:** monitorització ha de consumir estat read-only.
- **UC-83:** registrar/activar versió i declaració continua `NOT_COMPLETE`; ha de reutilitzar el writer UC-010.
- **UC-85:** backup/restauració continua `NOT_COMPLETE / DISSENY-BLOQUEJANT`; és la dependència principal del gate de backup.

## 11. Pendent real abans de tancar

1. CI verd del PR #212 sobre el head final.
2. Executar en `sif_test*` o preproducció els E2E ja incorporats al PR #212:
   - `e2e-version-panel.php` per launch HMAC/sessió/CSRF/runtime/list/logout, read-only;
   - `e2e-version-governance-preproduction.php ...` primer dry-run i, només amb `--execute` + `SIF_UC010_E2E_MUTATION_ENABLED=1`, candidata/declaració/preflight/activació/replay/evidència;
   - la regressió de drift continua automatitzada a la suite i no requereix adulterar manualment un release real.
3. Executar i guardar JSON de `verify-version-governance-preproduction.php UUID_VERSION`, que agrega preflight + E2E HTTP read-only + `verify-version-governance-evidence.php`.
4. Decidir el valor operatiu de `SIF_VERSION_REQUIRE_MAKER_CHECKER` per entorn; el suport tècnic ja està implementat i provat al PR #212.
5. Tancar el contracte UC-85.
6. Conservar evidència externa de procedència del build/deploy (checkout/release); dins UC-010, SHA declarada i manifest ja queden vinculats i verificats.
7. Decisió productiva separada.

## 12. Classificació final

### DOCUMENTAT

**Sí en el PR #212**, una vegada fusionades les actualitzacions de fitxa/UML/auditoria.

### IMPLEMENTAT

**Sí a `main`**, amb hardening addicional pendent d'integrar via PR #212.

### VERIFICAT

**Automàticament sí per al head final PR #165.**  
**El hardening PR #212 necessita la seva pròpia CI.**  
**L'entorn/preproducció continua pendent.**

### PENDENT

CI final executable, E2E/evidència d'entorn, UC-85, valor maker-checker per entorn i decisió productiva.

**UC-010 no autoritza producció.**


## 13. Continuació 2026-10-08 · concurrència i immutabilitat

| ID | Severitat | Troballa | Correcció PR #212 |
| --- | --- | --- | --- |
| UC010-AUD-35 | Alta | La serialització d'activació estava provada per guards/flux, però no amb dues activacions reals simultànies | dos workers PHP amb connexions MySQL independents i barrera comuna; s'exigeix cadena d'activacions coherent |
| UC010-AUD-36 | Alta | `sif_declaration` era immutable només per contracte de repositori; SQL directe podia UPDATE/DELETE | migració `2026_10_08_000001_harden_uc010_declaration_immutability.sql` amb triggers no-update/no-delete + schema checks + regressió |

Amb aquests dos canvis, els pendents tècnics de codi queden reduïts principalment a **obtenir CI executable del head final** i a l'evidència d'entorn/preproducció.


## 14. Continuació 2026-10-08 · gate de backup

| ID | Severitat | Troballa | Correcció PR #212 |
| --- | --- | --- | --- |
| UC010-AUD-37 | Alta | `isAcceptable()` acceptava una fila amb mateix entorn + SUCCESS/OK sense exigir hash, finalització ni RPO/RTO | gate fail-closed amb hash SHA-256, referència, scope JSON, RPO/RTO i temps coherent |
| UC010-AUD-38 | Alta | el snapshot d'activació no congelava `BACKUP_HASH`; un hash podia canviar després sense trencar la comparació del snapshot | `BACKUP_HASH` incorporat al resum/snapshot i prova de mutació posterior |

Això redueix el risc d'acceptar evidència incompleta, però **no converteix UC-85 en implementat** ni acredita una restauració real.


## 15. Continuació 2026-10-08 · maker-checker

| ID | Severitat | Troballa | Correcció PR #212 |
| --- | --- | --- | --- |
| UC010-AUD-39 | Governança | El mateix rol `manage` podia aprovar declaració i activar; no existia capacitat tècnica de segregació | `SIF_VERSION_REQUIRE_MAKER_CHECKER=1` afegeix check de separació per actor a preflight i activació; default 0 per no imposar política |

La decisió pendent ja no és de programació, sinó de **configuració per entorn**.


## 16. Continuació 2026-10-08 · vinculació Git/manifest i evidència agregada

| ID | Severitat | Troballa | Correcció PR #212 |
| --- | --- | --- | --- |
| UC010-AUD-40 | Alta | `SIF_RUNTIME_GIT_REVISION` i `ARTIFACT_HASH` eren evidències separades sense cap camp de manifest que les vinculés | el builder exigeix SHA de 40 hex, l'escriu com `git_revision`, el verifier la valida i el runtime exigeix coincidència exacta |
| UC010-AUD-41 | Operativa | el tancament de preproducció exigia executar i conservar separadament preflight i verifier d'evidència | `verify-version-governance-preproduction.php UUID_VERSION` els orquestra read-only en `test/preproduction`, agrega checks i retorna sempre `production_authorized=false` |

El nou orquestrador **no registra, no activa i no desplega**; només valida una activació ja feta de manera controlada.


## 17. Continuació 2026-10-08 · E2E de preproducció preparat

| ID | Severitat | Troballa | Correcció PR #212 |
| --- | --- | --- | --- |
| UC010-AUD-42 | Operativa | el launch real HMAC/sessió del panell només tenia integració automatitzada, no una prova HTTP d'entorn reutilitzable | `e2e-version-panel.php` read-only: 303, cookie, CSRF, runtime, list, logout i invalidació |
| UC010-AUD-43 | Operativa | candidata→declaració→activació/replay de preproducció depenia d'una checklist manual | `e2e-version-governance-preproduction.php` amb guard reforçat: env test/preproduction + `--execute` + `SIF_UC010_E2E_MUTATION_ENABLED=1` + BD esperada exacta; dry-run per defecte i `RUN_ID` idempotent |

Després d'aquests canvis, el pendent E2E és **executar** les eines sobre l'entorn real i custodiar els JSON, no desenvolupar el recorregut.


## 18. Continuació 2026-10-08 · invariants físics finals

| ID | Severitat | Troballa | Correcció PR #212 |
| --- | --- | --- | --- |
| UC010-AUD-44 | Alta | el verifier bloquejava symlink de fitxer, però un root governat complet (`src/`, `config/`…) necessitava detecció explícita, fins i tot si apuntava dins del release | verificació de symlink en cada segment del path + inventari de root symlink + regressió `SYMLINK_NOT_ALLOWED` / `UNEXPECTED_SYMLINK` |
| UC010-AUD-45 | Alta | el servei només permet activar una versió una vegada, però SQL directe podia afegir un segon journal per la mateixa `UUID_VERSION` | índex únic `uq_sif_version_activation_once`, schema check, evidence check `single_activation_for_version` i regressió `INSERT ... SELECT` directa |

Aquests controls porten a BD els invariants que ja imposava el servei i eviten que una escriptura SQL externa fabriqui una història d'activació incompatible amb el model d'estats.


## 19. Continuació 2026-10-08 · identitat segura dels targets E2E

| ID | Severitat | Troballa | Correcció PR #212 |
| --- | --- | --- | --- |
| UC010-AUD-46 | Alta | `e2e-version-panel.php` només bloquejava explícitament el host productiu quan `SIF_ENV=preproduction`; un `SIF_ENV=test` mal configurat podia apuntar a producció | `SIF_E2E_VERSION_EXPECTED_HOST` passa a ser obligatori sempre, el host ha de coincidir exactament i ha de ser diferent de `SIF_PRODUCTION_HOST` |
| UC010-AUD-47 | Crítica | el mode mutador controlava `SIF_ENV`, `--execute` i feature flag, però no la identitat física de la BD; un entorn mal etiquetat podia apuntar a una BD no prevista | `SIF_UC010_E2E_EXPECTED_DB` obligatori + `SELECT DATABASE()` + coincidència exacta abans de qualsevol mutació |

Aquests guards converteixen el mode mutador en **quàdruple gate**: entorn admès + `--execute` + feature flag + identitat exacta de BD.


## 20. Continuació 2026-10-08 · estat canònic de declaració

| ID | Severitat | Troballa | Correcció PR #212 |
| --- | --- | --- | --- |
| UC010-AUD-48 | Alta | la taula històrica `sif_declaration` tenia `STATUS DEFAULT 'ACTIVE'`, però el repositori/preflight UC-010 només reconeix `APPROVED`; una fila antiga podia quedar invisible al contracte actual | migració `2026_10_08_000003_normalize_uc010_declaration_status.sql`: desactiva temporalment triggers, normalitza `ACTIVE→APPROVED`, fixa default `APPROVED`, afegeix `CHECK (STATUS='APPROVED')` i restaura immutabilitat |

La regressió intenta inserir directament una nova fila `ACTIVE` i exigeix error SQL.


## 21. Continuació 2026-10-08 · state machine física de versió

| ID | Severitat | Troballa | Correcció PR #212 |
| --- | --- | --- | --- |
| UC010-AUD-49 | Alta | el singleton detectava incoherències en preflight, però SQL directe encara podia apuntar-lo a una `DRAFT` o deixar-lo `NULL` mentre existia una `ACTIVE` | `trg_sif_version_state_validate_pointer` exigeix pointer NULL només sense ACTIVE i pointer no NULL cap a una versió `ACTIVE` |
| UC010-AUD-50 | Crítica | `sif_version` es descrivia com identitat/evidència immutable, però SQL directe podia reescriure Git/artifact/config/database/idempotència o esborrar una DRAFT | triggers d'INSERT/UPDATE/DELETE: alta només DRAFT, camps d'identitat/evidència immutables i no-delete |
| UC010-AUD-51 | Alta | el `CHECK` limitava els noms d'estat però no les transicions; SQL directe podia fer `DRAFT→SUPERSEDED` o altres salts | `trg_sif_version_validate_update` només admet `DRAFT→ACTIVE→SUPERSEDED` i exigeix `ACTIVATED_AT` quan entra a ACTIVE |

La prova de corrupció de pointer continua existint com a defensa en profunditat: elimina el trigger només dins la BD efímera de test, força una incoherència legacy i comprova que el preflight també la detecta.


## 22. Continuació 2026-10-08 · INSERT autoritatiu físic

| ID | Severitat | Troballa | Correcció PR #212 |
| --- | --- | --- | --- |
| UC010-AUD-52 | Alta | tot i ser append-only, SQL directe podia inserir una declaració `APPROVED` sobre una versió ja ACTIVE/SUPERSEDED | `trg_sif_declaration_validate_insert`: exigeix versió DRAFT, estat APPROVED, hash/document/actor/idempotència amb format vàlid |
| UC010-AUD-53 | Crítica | SQL directe podia intentar fabricar un journal `ACTIVATED` que no coincidís amb l'ACTIVE, el singleton o la declaració, deixant la detecció només al verifier posterior | `trg_sif_version_activation_validate_insert`: exigeix runtime = fila ACTIVE, singleton = versió, declaració APPROVED de la mateixa versió, previous SUPERSEDED i backup del mateix entorn |

La suite prova explícitament INSERTs directes incoherents i exigeix error SQL.


## 23. Continuació 2026-10-08 · traça 1:1 amb el journal

| ID | Severitat | Troballa | Correcció PR #212 |
| --- | --- | --- | --- |
| UC010-AUD-54 | Alta | el verifier acceptava qualsevol `sif_audit_event`/`operational_event` d'activació de la versió amb `COUNT>0`, encara que actor, rol, motiu o correlació no coincidissin amb el journal | el verifier exigeix exactament un event de cada tipus i un únic match amb `ACTOR_ID`, `ACTOR_ROLE`, `REASON_CODE`, `CORRELATION_ID`; audit també compara `SOURCE_ENVIRONMENT`, i operational exigeix impactes `NONE` |
| UC010-AUD-55 | Alta | un duplicat directe d'event podia continuar complint `COUNT>0` | checks `audit_activation_single` / `operational_activation_single`; la regressió duplica ambdós events i exigeix NO-GO |

No s'han afegit triggers globals a les taules transversals perquè són compartides amb altres UC; UC-010 reforça la seva pròpia evidència sense imposar una política global no auditada.


## 24. Continuació 2026-10-08 · rellotge autoritatiu i ordre temporal

| ID | Severitat | Troballa | Correcció PR #212 |
| --- | --- | --- | --- |
| UC010-AUD-56 | Alta | `APPROVED_AT` i els events UC-010 usaven rellotge PHP `Europe/Madrid`, mentre `ACTIVATED_AT` i el journal usaven `NOW(6)` de MySQL; amb MySQL UTC la història podia quedar aparentment fora d'ordre | `SifVersionService` llegeix el temps autoritatiu de la BD; migració `2026_10_08_000007_harden_uc010_authoritative_clock.sql` força els timestamps crítics amb `NOW(6)` |
| UC010-AUD-57 | Alta | no es verificava formalment l'ordre temporal versió→declaració→activació→journal→events | `SifVersionEvidenceVerifier` incorpora `temporal_chain_coherent`, `audit_not_before_activation` i `operational_not_before_activation`; regressió amb sessió MySQL `+00:00` |

Això elimina la dependència de la timezone del procés PHP per reconstruir la cronologia UC-010.


## 25. Continuació 2026-10-08 · artefacte fiscal complet i seeds versionats

| ID | Severitat | Troballa | Correcció PR #212 |
| --- | --- | --- | --- |
| UC010-AUD-58 | Crítica | `ARTIFACT_HASH` no incloïa `sif/resources/`; els XSD/WSDL AEAT carregats per `XmlCodec` podien canviar sense drift UC-010 | `resources` s'afegeix als roots governats; regressió modifica `resources/aeat/SuministroLR.xsd` i exigeix `HASH_MISMATCH` |
| UC010-AUD-59 | Alta | `database/seeds` és executable per `MigrationRunner`, però no formava part del manifest de release | `database/seeds` entra als roots governats i té regressió de drift |
| UC010-AUD-60 | Crítica | els seeds s'executaven sense ledger persistent; UC-010 podia acreditar migracions correctes sense demostrar quina versió del seed s'havia aplicat | migració `000008` crea `sif_seed_migration`; `MigrationRunner` registra SHA-256, `inspect()` l'integra a `schema_verified` i rebutja seed canviat/desaparegut |
| UC010-AUD-61 | Alta | una validació de seed feta només al final de `migrate()` podia detectar tampering després d'aplicar DDL pendent | si el ledger ja existeix, es valida abans de qualsevol migració pendent; `seed()` també valida sempre abans d'executar |

Amb això, els recursos fiscals locals i els seeds que afecten l'estat funcional formen part tant de l'artefacte físic com de l'evidència de BD.


## 26. Continuació 2026-10-08 · release parcial bloquejat

| ID | Severitat | Troballa | Correcció PR #212 |
| --- | --- | --- | --- |
| UC010-AUD-62 | Crítica | builder i verifier ignoraven silenciosament un root governat absent; era possible construir/acreditar un release parcial sense `resources`, `database/seeds`, scripts o una altra superfície governada | els 7 roots governats passen a ser obligatoris; builder falla amb `Required SIF release root is missing`, verifier retorna `MISSING_ROOT`; regressions específiques builder/verifier |

Els directoris `tests/` i `tools/` queden fora perquè no formen part del runtime productiu; `database/permissions/` continua com plantilla administrativa manual i s'ha d'evidenciar per grants reals d'entorn, no via `ARTIFACT_HASH`.


## 27. Continuació 2026-10-08 · definició real dels guards SQL

| ID | Severitat | Troballa | Correcció PR #212 |
| --- | --- | --- | --- |
| UC010-AUD-63 | Crítica | `schema_verified` acceptava índex/check/trigger només pel nom i tipus; un objecte homònim però funcionalment buit podia passar el gate | `RuntimeVersionInspector` valida columnes exactes dels índexs, expressió del generated column, clàusules CHECK i tokens funcionals de `ACTION_STATEMENT` |
| UC010-AUD-64 | Alta | la suite no demostrava que el detector distingís un objecte homònim fals | regressions que recreen temporalment el trigger del pointer amb cos innocu i `uq_sif_version_activation_once` sobre `ID`; tots dos han de produir `schema_verified=false` i es restauren al final |
| UC010-AUD-65 | Mitjana | en fer obligatoris els 7 roots, el fixture d'integració encara fabricava manualment un release només amb `src/` | el helper de `SifVersionServiceTest` crea els 7 roots i genera el manifest amb el `ReleaseManifestBuilder` productiu |

Això evita que el propi test suite quedi desalineat del contracte de release que està validant.


## 28. Continuació 2026-10-08 · cadena d'activació i límits de deploy

| ID | Severitat | Troballa | Correcció / estat |
| --- | --- | --- | --- |
| UC010-AUD-66 | Alta | `LOCK_VERSION` podia alterar-se independentment del pointer | trigger reforçat: cada UPDATE del singleton ha de canviar `ACTIVE_UUID_VERSION` i fer `LOCK_VERSION = OLD + 1`; regressió `+5` rebutjada |
| UC010-AUD-67 | Mitjana | un test de corrupció legacy eliminava el trigger del singleton i no el restaurava, contaminant potencialment la resta de la suite | helper únic `restoreStatePointerTrigger()` usat pels tests que manipulen el trigger |
| UC010-AUD-68 | Alta | `PREVIOUS_UUID_VERSION` només havia de referenciar alguna `SUPERSEDED`, no necessàriament la versió immediatament anterior | `trg_sif_version_activation_validate_chain` + verifier `activation_previous_matches_history`; concurrència A→B exigeix `B.PREVIOUS=A` i `LOCK_VERSION=2` |
| UC010-AUD-69 | Alta | una ACTIVE legacy adoptada pel singleton podia tenir `LOCK_VERSION=0` i cap journal, fent incompatible la primera activació posterior | migració `000011`: només normalitza `lock=0 + pointer no nul + zero journals` a `LOCK_VERSION=1`; qualsevol altre cas queda sense autoreparar |
| UC010-AUD-70 | Operativa | `ARTIFACT_HASH` acredita bytes al disc però no pot demostrar per si sol que PHP-FPM/OPcache ja no executa bytecode d'un release anterior | **PENDENT D'ENTORN**: conservar evidència de reload/restart del procés PHP o política de revalidació equivalent junt amb el deploy |

El punt OPcache no s'eleva artificialment a `VERIFIED`: és una evidència de desplegament, no una propietat demostrable només amb Git + BD.
