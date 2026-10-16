# Fitxa funcional — UC-010 — Gestionar configuració i versió del SIF

<!-- functional-review-139:2026-10-16 -->
> **Revisió funcional parcial 16/10/2026 · UC-010.** El servei de versions i les rutes del panell existeixen. Registrar runtime, adjuntar declaració, comprovar evidències i activar són passos diferents; una activació en BD no prova el codi servit al hosting.
> [Contrast, UML, fonts i criteri específic](revisio-funcional-2026-10-16.md). Tall `5693958af0e6f79311f35b75797d9f0b5db231cd`; no certifica totes les afirmacions de la fitxa ni proves/producció. Els estats antics es conserven com a antecedents del seu tall.
<!-- /functional-review-139 -->

> **Annex històric portat des de la PR #320 (11/10/2026).** El contingut descriu el seu tall d'auditoria, UML i disseny candidat: les migracions, triggers, serveis i gates de la #320 **no s'han integrat** per aquest port. No és prova que l'estat FINAL estigui desplegat ni autorització de producció.


> **Procedència auditada · 2026-10-09:** text reconciliat des de PR #212 (head `f0557e789adb3468103e8e7a9a3e2ebfea4b1f31`) sobre `main` de 2026-10-09. Els passatges **FINAL** descriuen també canvis encara en revisió, no desplegats. **ACTUAL** quan es fa servir com a baseline històric no significa producció observada. Hardening UC-010 i E2E d'entorn **PENDENTS DE VALIDACIÓ**. No autoritza producció.


**Versió de la fitxa:** 2.3  
**Data d'auditoria:** 2026-10-08  
**Estat documental:** `AUDITED_CASE_SPECIFIC_RECONCILED`  
**Estat d'implementació:** `IMPLEMENTED_ON_MAIN_HARDENING_PR212_PENDING_CI_AND_ENV_EVIDENCE`  
**Base actual:** `main` (PR #139 i #165 fusionats)  
**Branca de tancament:** `audit/uc-010-tancament-2026-10-08`  
**PR de tancament:** #212 (draft)  
**Domini:** governança, desplegament, configuració i evidència operativa.

## 1. Objectiu

Registrar de forma auditable quina versió del SIF està **realment desplegada i observada**, vincular-la amb:

- commit declarat de runtime;
- hash dels bytes físics del release;
- hash de configuració efectiva;
- versió/esquema de base de dades;
- declaració responsable aprovada i document físic;
- evidència de backup/restauració quan la política ho exigeix;

i serialitzar la decisió d'activació sense confondre “desplegar”, “tenir una fila SQL” o “tenir una branca Git” amb “versió activa verificada”.

## 2. Actors

| Actor | Permís |
| --- | --- |
| Responsable tècnica / administració SIF | consulta + alta candidata + declaració + preflight + activació |
| Direcció/aprovador autoritzat | entra al mateix circuit amb rol manage quan ha d'aprovar la declaració |
| Auditor / consulta | lectura de runtime, candidates, declaracions i journal |
| Sistema SIF | verifica bytes/config/esquema, aplica locks i escriu evidència |

Els rols són configurables i **no tenen defaults permissius**.

## 3. Canals

### Canal principal

Intranet PrisMa → launch HMAC signat → `pay.prisma.cat/sif/versions/`.

### Canal tècnic

CLI:

- `sif/scripts/build-release-manifest.php`;
- `sif/scripts/preflight-version-governance.php`;
- `sif/scripts/verify-version-governance-evidence.php`;
- `sif/scripts/verify-version-governance-preproduction.php`;
- `sif/scripts/e2e-version-panel.php` (HTTP read-only);
- `sif/scripts/e2e-version-governance-preproduction.php` (dry-run per defecte; mutacions amb quàdruple gate: entorn + `--execute` + flag + BD exacta).

No existeix una ruta pública que permeti activar una versió sense sessió/rol/CSRF.

## 4. Preconditions

Per consultar:

1. actor autenticat per launch HMAC anti-replay;
2. rol en `SIF_VERSION_READ_ROLES` o `SIF_VERSION_MANAGE_ROLES`.

Per registrar candidata:

1. rol manage;
2. `SIF_RUNTIME_GIT_REVISION` vàlid;
3. manifest privat disponible;
4. tots els bytes del manifest concordants;
5. ledger de migracions íntegre i esquema complet, inclòs ledger SHA-256 de migracions i de seeds executables.

Per activar:

1. tot l'anterior;
2. candidata DRAFT existent;
3. declaració `APPROVED` amb bytes físics verificats;
4. `SIF_VERSION_ACTIVATION_ENABLED=1`;
5. evidència UC-85 acceptable si `SIF_VERSION_REQUIRE_BACKUP_EVIDENCE=1`: mateix entorn, estat/integritat satisfactoris, `BACKUP_HASH` SHA-256, referència, scope JSON, RPO/RTO i finalització coherent;
6. si `SIF_VERSION_REQUIRE_MAKER_CHECKER=1`, l'actor d'activació ha de ser diferent de `APPROVED_BY`;
7. cap inconsistència de singleton/ACTIVE;
8. candidata igual al runtime observat **en aquell moment**.

## 5. Entrades

### 5.1. Registrar candidata

Client:

- `version_code`;
- `request_id`;
- `correlation_id`;
- `idempotency_key`;
- `reason_code`.

Servidor:

- `GIT_REVISION`;
- `ARTIFACT_HASH`;
- `CONFIG_HASH`;
- `DATABASE_VERSION`.

Els quatre valors server-authoritative **no són inputs del navegador**.

### 5.2. Vincular declaració

- `uuid_version`;
- `declaration_version`;
- `storage_key` relatiu al root privat;
- ids operacionals i motiu.

`APPROVED_BY`, `APPROVED_AT` i `DOCUMENT_HASH` es deriven al servidor.

### 5.3. Activar

- `uuid_version`;
- `backup_evidence_uuid` quan correspongui;
- ids operacionals i motiu.

## 6. Sortides

### Consulta runtime

- entorn;
- Git revision;
- artifact hash;
- config hash;
- database version;
- `schema_verified`;
- resum del manifest;
- errors de verificació sense secrets.

### Candidata

Fila `sif_version` amb estat DRAFT.

### Declaració

Fila `sif_declaration` amb estat explícit APPROVED.

### Activació

- actualització del singleton `sif_version_state`;
- estat ACTIVE de la candidata;
- SUPERSEDED de l'anterior;
- fila immutable `sif_version_activation`;
- `sif_audit_event`;
- `operational_event`.

## 7. Regles de negoci

### UC010-R01 · Un sol writer

`SifVersionService` és el writer canònic de versions/declaracions/activacions. UC-46 i UC-83 han de reutilitzar aquest contracte.

### UC010-R02 · Git + manifest + bytes

Una revision Git registrada no és suficient. El builder incorpora la `git_revision` declarada dins del manifest; el verifier n'exigeix el format i `RuntimeVersionInspector` obliga que coincideixi amb `SIF_RUNTIME_GIT_REVISION`. Els bytes del manifest es tornen a verificar i produeixen `ARTIFACT_HASH`. Els roots governats inclouen codi/config/scripts, migracions, **seeds executables** i `resources/` (incloses XSD/WSDL AEAT). Tots set roots són obligatoris al release: un directori absent és `MISSING_ROOT` i el builder falla abans de generar el manifest. Aquesta vinculació evita mismatches accidentals commit↔artefacte, tot i que la procedència criptogràfica del commit continua sent responsabilitat del procés de build/deploy.

### UC010-R03 · No acceptar hashes de client

Els hashes/versió BD de candidata només provenen de `RuntimeVersionInspector`.

### UC010-R04 · Config hash

Es calcula canònicament sobre la configuració carregada en memòria. Les claus sensibles es redueixen a presència `SET/EMPTY`: una rotació del valor secret no modifica el fingerprint, però passar de configurat a buit sí. No es persisteix ni retorna la configuració sencera. S'exclouen `runtime_git_revision`, `release_manifest_path` i `activation_enabled`: Git/artefacte tenen identitat pròpia i el gate operatiu es pot habilitar després de registrar una candidata sense provocar un fals drift. Per tant, `CONFIG_HASH` és un fingerprint funcional, no un hash byte-a-byte de tots els secrets efectius.

### UC010-R05 · Declaració física

`STORAGE_KEY` sense fitxer no és evidència. El fitxer ha d'estar sota root privat i el SHA-256 ha de concordar en preflight.

### UC010-R06 · Activació no és desplegament

UC-010 no fa FTP, checkout, rsync, restart ni rollback físic. Només registra una versió que **ja coincideix** amb el runtime.

### UC010-R07 · Exclusivitat ACTIVE

L'activació obté `FOR UPDATE` sobre `sif_version_state(ID=1)` i sobre les files ACTIVE. Múltiples ACTIVE o un pointer incoherent bloquegen. A nivell SQL, un trigger impedeix que el singleton apunti a una versió no `ACTIVE` o quedi `NULL` mentre existeix una `ACTIVE`; cada canvi ha de modificar el pointer i incrementar `LOCK_VERSION` exactament en 1.

### UC010-R08 · Preflight revalidat sota lock

Abans d'escriure ACTIVE es torna a inspeccionar el runtime.

### UC010-R09 · Idempotència

Mateixa key + mateix payload → reutilització.  
Mateixa key + payload diferent → 409.

### UC010-R10 · No mutació fiscal retroactiva

Canviar versió/configuració no modifica factures, numeració, hash chain, pagaments, callbacks ni registres AEAT ja existents.

### UC010-R11 · Fail-closed

- rols buits → denegat;
- activation flag absent/0 → NO-GO;
- manifest absent → runtime incomplet;
- declaració absent → NO-GO;
- backup obligatori absent/no íntegre → NO-GO.

## 8. Flux principal A — registrar candidata

1. Usuari obre el panell des de la intranet.
2. HMAC launch valida actor/rol/path/request i crea sessió.
3. Usuari introdueix només `VERSION_CODE`.
4. Backend inspecciona runtime.
5. Manifest verifier recalcula hashes dels fitxers.
6. Config fingerprint calcula hash efectiu.
7. MigrationRunner verifica ledger i esquema.
8. Si tot és complet, INSERT DRAFT idempotent.
9. Es registra audit/operational event.
10. UI refresca la candidata.

## 9. Flux principal B — declaració

1. Usuari selecciona candidata.
2. Informa versió documental + `STORAGE_KEY`.
3. Backend resol el fitxer dins del root privat.
4. Rebutja traversal/symlink fora de root/fitxer absent.
5. Calcula `DOCUMENT_HASH`.
6. Registra l'actor autenticat com aprovador.
7. INSERT APPROVED idempotent.
8. Registra auditoria.

## 10. Flux principal C — preflight

Comprova:

1. activation flag;
2. runtime complet;
3. Git declarat = `git_revision` del manifest;
4. artifact hash;
5. config hash;
6. database version;
7. schema;
8. declaració;
9. bytes/hash declaració;
10. backup evidence quan correspongui.

Retorna `failed[]` explícit.

## 11. Flux principal D — activació

1. Comprovar replay idempotent.
2. Executar preflight.
3. BEGIN.
4. Lock candidata.
5. Lock singleton.
6. Lock ACTIVE rows.
7. Validar coherència.
8. Reexecutar preflight sota lock.
9. Marcar anterior SUPERSEDED.
10. Marcar candidata ACTIVE.
11. Actualitzar singleton.
12. Append activation journal.
13. Append audit + operational event.
14. COMMIT.

## 12. Fluxos alternatius i errors

| Codi | Situació | Resultat |
| --- | --- | --- |
| UC010-E01 | actor sense read/manage | 403 |
| UC010-E02 | CSRF incorrecte | 403 |
| UC010-E03 | launch replay/signatura | 401/409 |
| UC010-E04 | manifest absent/invàlid | 503 en alta; NO-GO en preflight |
| UC010-E05 | byte drift | NO-GO |
| UC010-E06 | schema/migration drift | NO-GO |
| UC010-E07 | mateixa VERSION_CODE diferent | 409 |
| UC010-E08 | storage traversal | 422 |
| UC010-E09 | document absent | 404 |
| UC010-E10 | document modificat després d'aprovar | NO-GO |
| UC010-E11 | backup obligatori absent | NO-GO |
| UC010-E12 | backup d'un altre entorn o evidència incompleta (hash/scope/RPO/RTO/finalització) | NO-GO |
| UC010-E13 | múltiples ACTIVE | 409 |
| UC010-E14 | state pointer inconsistent | 409 |
| UC010-E15 | idempotency payload conflict | 409 |
| UC010-E16 | runtime canvia entre preflight i lock | rollback / 409 |

## 13. Persistència

### `sif_version`

Identitat immutable de candidata + evidència observada. La BD obliga INSERT inicial `DRAFT`, bloqueja canvis de `VERSION_CODE`/Git/artifact/config/DB/actor/idempotència, limita les transicions a `DRAFT → ACTIVE → SUPERSEDED`, exigeix `ACTIVATED_AT` en activar i bloqueja `DELETE`.

### `sif_declaration`

Metadades d'aprovació + hash dels bytes. Un trigger d'INSERT exigeix que la versió referenciada continuï `DRAFT` i que les metadades/hashes/idempotència tinguin format autoritatiu. L'estat canònic és exclusivament `APPROVED`: la migració de tancament normalitza qualsevol fila històrica `ACTIVE`, canvia el default i afegeix `CHECK (STATUS='APPROVED')`. Després és append-only físicament: triggers de BD bloquegen `UPDATE` i `DELETE`; una nova aprovació/correcció genera una nova fila.

### `sif_version_state`

Singleton de coordinació, no historial.

### `sif_version_activation`

Journal immutable i principal evidència d'activació. `PREVIOUS_UUID_VERSION` forma una cadena estricta: la primera activació és `NULL`; les següents han d'apuntar exactament a la `SUPERSEDED` més recent. Els timestamps autoritatius UC-010 provenen de MySQL (`NOW(6)`), no del rellotge PHP. `UUID_VERSION` és única: una mateixa versió no pot tenir dues activacions ni via SQL directe. Un trigger d'INSERT exigeix que versió/runtime, singleton i declaració siguin coherents; si hi ha `PREVIOUS_UUID_VERSION`, ha d'estar `SUPERSEDED`, i una evidència de backup referenciada ha de pertànyer al mateix entorn.

### `backup_restore_evidence`

Font UC-85; UC-010 només llegeix i aplica un gate mínim fail-closed. L'activació congela també `BACKUP_HASH` al snapshot per detectar mutacions posteriors.

### `sif_audit_event` / `operational_event`

Traça transversal. La verificació UC-010 exigeix exactament un event `VERSION_ACTIVATED` de cada tipus per versió i que coincideixi amb el journal d'activació en actor, rol, motiu i correlació; l'audit també ha de coincidir en entorn.

## 14. Seguretat

- POST per mutacions;
- sessió segura;
- CSRF;
- HMAC launch anti-replay;
- rols backend;
- storage privat;
- no secrets al client;
- no hashes autoritatius del client;
- activació disabled per defecte;
- path traversal bloquejat;
- cap endpoint de deploy.

## 15. Impacte fiscal/econòmic

La pròpia operació UC-010 registra:

- `FISCAL_IMPACT=NONE`;
- `ECONOMIC_IMPACT=NONE`.

Això no significa que una nova versió no pugui canviar comportament fiscal futur; significa que **l'acte de registrar/activar versió no crea un fet fiscal ni econòmic**.

## 16. Components

### PHP

- `SifVersionService`;
- `RuntimeVersionInspector`;
- `ReleaseManifestBuilder`;
- `ReleaseManifestVerifier`;
- `RuntimeConfigFingerprint`;
- `SifVersionEvidenceVerifier`;
- `PayloadIdempotencyValidator`;
- `SifVersionRepository`;
- `SifDeclarationRepository`;
- `SifVersionActivationRepository`;
- `BackupRestoreEvidenceRepository`;
- `SifAuditEventRepository`;
- `VersionPanelSession`;
- `PanelLaunchAuthenticator` reutilitzat;
- intranet `SifPanelLaunchToken`.

### UI/HTTP

- `sif/public/sif/versions/index.php`;
- `sif/public/sif/versions/actions.php`;
- `sif/public/sif/versions/app.js`;
- intranet `sif-verifactu.php`;
- intranet `ajax/sif/sifPanelLaunch.php`;
- intranet `js/sif-verifactu.js`.

### CLI

- `build-release-manifest.php`;
- `preflight-version-governance.php`;
- `verify-version-governance-evidence.php`;
- `verify-version-governance-preproduction.php`.

## 17. Proves automàtiques requerides

- builder de manifest: manifest verificable, symlink bloquejat, destinació fora del release, cobertura de `resources/` + `database/seeds` i rebuig de qualsevol root governat absent;
- verifier: manifest correcte/drift/traversal/fitxer inesperat/symlink, inclòs root governat substituït per symlink, + `git_revision` obligatòria;
- runtime: mismatch `SIF_RUNTIME_GIT_REVISION` ↔ manifest bloquejant;
- seed ledger: hash alterat/desconegut bloqueja `schema_verified` i execució;
- config fingerprint canònic i secrets `SET/EMPTY`;
- register/replay;
- declaració/replay;
- preflight;
- activation/replay;
- state singleton + coherència física del pointer;
- dues activacions concurrents reals amb dos processos/connexions;
- immutabilitat SQL de la identitat `sif_version`, de `sif_declaration` i del journal d'activació;
- state machine SQL `DRAFT → ACTIVE → SUPERSEDED` i `INSERT` només DRAFT;
- verificació de definició física: índexs sobre columnes esperades, generated column `STATUS/ACTIVE`, clàusules CHECK i cos funcional mínim dels triggers;
- unicitat física d'una sola activació per `UUID_VERSION`;
- INSERT autoritatiu de declaració només sobre DRAFT;
- INSERT de journal només quan ACTIVE/runtime/singleton/declaració/entorn són coherents;
- audit/operational events únics, vinculats al journal i no anteriors a l'activació;
- cadena temporal `version.CREATED_AT ≤ declaration.APPROVED_AT ≤ version.ACTIVATED_AT ≤ activation.CREATED_AT ≤ events.OCCURRED_AT`;
- role read/manage;
- declaració traversal;
- drift bloquejant;
- UI sense inputs de hash;
- launch target allowlist;
- E2E HTTP amb host esperat explícit i bloqueig de `SIF_PRODUCTION_HOST`;
- E2E mutador lligat a identitat exacta de BD.

## 18. Proves d'entorn requerides

1. aplicar migració sobre `sif_test*`;
2. generar manifest de release real;
3. executar preflight CLI;
4. obrir panell des de la intranet;
5. registrar candidata;
6. vincular document privat de prova;
7. associar backup evidence si requerida;
8. executar GO;
9. activar candidata de prova;
10. confirmar singleton/journal/audits;
11. repetir mateixa idempotency key;
12. simular drift de fitxer i confirmar NO-GO;
13. executar `e2e-version-panel.php` i conservar el JSON del launch/sessió/read API;
14. executar primer en dry-run `e2e-version-governance-preproduction.php VERSION_CODE DECL_VERSION STORAGE_KEY RUN_ID [BACKUP_UUID]`;
15. només a `test`/preproducció, amb `--execute` + `SIF_UC010_E2E_MUTATION_ENABLED=1` + `SIF_UC010_E2E_EXPECTED_DB` coincident amb `SELECT DATABASE()`, executar candidata → declaració → preflight → activació → replay → evidència;
16. executar `verify-version-governance-preproduction.php UUID_VERSION` i conservar el JSON agregat de preflight + panell E2E + evidència.

## 19. Traçabilitat documental

- [Auditoria detallada reconciliada 2026-10-08](uc-010-auditoria-detallada-2026-10-08.md)
- [Auditoria històrica 2026-10-04](../../../documentacio-pendent-validacio/07-uml-integrat/uc-010-auditoria-detallada-2026-10-04.md)
- [UML integrada](uc-010-gestionar-configuracio-versio.md)
- [Classes ACTUAL/FINAL](uc-010-classes-actual-final.md)
- [Seqüències ACTUAL/FINAL](uc-010-sequencies-actual-final.md)
- [Activitats per pàgina/apartat ACTUAL/FINAL](uc-010-activitats-pagines-actual-final.md)
- [Configuració SIF](../../../sif/config/README.md)
- [Migració base UC-010](../../../sif/database/migrations/2026_10_03_000001_add_uc010_version_governance.sql)
- [Hardening UC-010](../../../sif/database/migrations/2026_10_04_000001_harden_uc010_version_governance.sql)
- [Hardening singleton UC-010](../../../sif/database/migrations/2026_10_04_000002_harden_uc010_singleton_state.sql)
- [Immutabilitat declaració UC-010](../../../sif/database/migrations/2026_10_08_000001_harden_uc010_declaration_immutability.sql)
- [Una activació per versió](../../../sif/database/migrations/2026_10_08_000002_harden_uc010_single_activation.sql)
- [Normalització declaració UC-010](../../../sif/database/migrations/2026_10_08_000003_normalize_uc010_declaration_status.sql)
- [Coherència pointer UC-010](../../../sif/database/migrations/2026_10_08_000004_harden_uc010_state_pointer.sql)
- [State machine versió UC-010](../../../sif/database/migrations/2026_10_08_000005_harden_uc010_version_state_machine.sql)
- [Inserts autoritatius UC-010](../../../sif/database/migrations/2026_10_08_000006_harden_uc010_authoritative_inserts.sql)
- [Rellotge autoritatiu UC-010](../../../sif/database/migrations/2026_10_08_000007_harden_uc010_authoritative_clock.sql)
- [Ledger de seeds UC-010](../../../sif/database/migrations/2026_10_08_000008_add_seed_migration_ledger.sql)
- [Semàntica LOCK_VERSION UC-010](../../../sif/database/migrations/2026_10_08_000009_harden_uc010_state_lock_version.sql)
- [Cadena d'activació UC-010](../../../sif/database/migrations/2026_10_08_000010_harden_uc010_activation_chain.sql)
- [Normalització ACTIVE legacy UC-010](../../../sif/database/migrations/2026_10_08_000011_normalize_uc010_legacy_active_lock.sql)

## 20. Traçabilitat amb altres UC

- UC-38 — prerequisits de configuració/certificat/secrets;
- UC-46 — decisió/cutover i acta d'activació;
- UC-60 — consulta de salut/versió;
- UC-83 — registre de candidata/declaració sobre el mateix writer;
- UC-85 — backup/restauració/reconciliació.

## 21. Estat de tancament

### DOCUMENTAT

Sí en la reconciliació 2026-10-08: fitxa, UML integrada, classes, seqüències, activitats i auditoria reflecteixen el contracte executable actual.

### IMPLEMENTAT

Sí a `main`. Els PR #139 i #165 estan fusionats. El PR #212 afegeix hardening del builder i actualització documental.

### VERIFICAT

El head final del PR #165 va passar el gate UC-010 amb **29 proves / 0 fallades** sobre MySQL 8.0, més lint PHP/JS. El hardening del PR #212 necessita la seva pròpia CI i encara falta evidència E2E de `sif_test*`/preproducció.

### PENDENT

- CI verd del PR #212 sobre el head final;
- **executar** els E2E ja preparats sobre `sif_test*` o preproducció;
- configuració real de variables/rols/storage;
- manifest real després del deploy;
- evidència que el procés PHP que serveix el SIF executa el release nou (reload/restart PHP-FPM/OPcache o política de revalidació equivalent); `ARTIFACT_HASH` prova bytes de disc, no per si sol bytecode antic en memòria;
- evidència de declaració i backup real;
- contracte UC-85;
- decidir només el **valor operatiu** de `SIF_VERSION_REQUIRE_MAKER_CHECKER` per entorn (el suport tècnic ja està implementat);
- conservar JSON de `verify-version-governance-preproduction.php UUID_VERSION` (inclou preflight + evidence verifier);
- decisió productiva separada.

**No marcar UC-010 com a verificat en producció per una CI verda o un GO tècnic de preproducció.**


## 22. Reconciliació de lliurament 2026-10-08

- `build-release-manifest.php` delega en `ReleaseManifestBuilder`;
- builder i verifier comparteixen els roots governats;
- els symlinks fan fallar el build en lloc de quedar ignorats;
- `SIF_RELEASE_MANIFEST_PATH` ha d'estar fora de tot l'arbre del release SIF;
- `verify-version-governance-evidence.php` forma part explícita del contracte de tancament;
- la SHA Git continua sent declarada pel procés de deploy, però queda congelada dins del manifest i el runtime exigeix coincidència exacta; l'acreditació física dels bytes continua sent `ARTIFACT_HASH`;
- UC-85 continua sent dependència oberta per afirmar recuperabilitat.


## 23. Maker-checker configurable

El PR #212 incorpora `SIF_VERSION_REQUIRE_MAKER_CHECKER`.

- `0` (default): conserva el comportament actual.
- `1`: `preflight` incorpora `maker_checker_separation`; si l'actor coincideix amb `APPROVED_BY`, retorna NO-GO i `activate()` falla amb conflicte.
- un segon actor amb rol de gestió pot activar la mateixa candidata si la resta de checks són verds.

Això resol el buit de **capacitat tècnica** sense imposar una política organitzativa única a tots els entorns.
