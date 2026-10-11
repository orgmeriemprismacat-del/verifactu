# Coordinació general — canals ampliats i regressió MySQL · 2026-10-09

> **Arxiu d'evidència històrica (11/10/2026):** dossier original de la PR #308. El port selectiu executable ha estat fusionat amb `main` mitjançant la PR #560; els resultats, SHAs i bloquejos següents corresponen al tall històric descrit, **no** certifiquen un PASS del `main` actual ni autoritzen desplegament.


**Propietari:** Codex GENERAL. **Branca:** `codex/ci-canals-desenvolupats-2026-10-09`. **PR:** [#308](https://github.com/orgmeriemprismacat-del/verifactu/pull/308), DRAFT.

**Base main incorporada:** `b43e49cb2ff82d7f1c78c08dc6d998c3777555e2`. **Commit de treball amb aquest codi:** `30730c96a21b06db7a578d2a54989f4c4049eede`. El diff propi posterior només modifica CI i documentació. No s'ha modificat cap implementació d'UC, original, snapshot ni migració.

## Abast, concurrència i dependències

Consultades 55 PR obertes i les seves llistes de fitxers al començament de la represa. El workflow de canals és propietat de #308; els workflows SIF compartits i les PR funcionals continuen separats. Incorporats dos avançaments de main, sense conflictes: primer `2235b2d2f`, després `b43e49cb2`. La base queda fixada per a aquesta evidència; no s'atribueixen els resultats a commits futurs.

Fonts: [protocol UC](../04-auditories/protocol-auditoria-i-reorganitzacio-per-uc-2026-10-09.md), [instrucció UC](../04-auditories/instruccio-xat-uc-2026-10-09.md), [decisions](../01-governanca/registre-decisions.md), README de control/documentació, dossiers dels runners i [registre anterior de coordinació](coordinacio-general-2026-10-09-ci-canals.md). El refresc no mostra canvis al registre de decisions entre `2235b2d2f` i la base fixada.

| Peça incorporada a main | Propietari / dependència | Acció d'aquest lot |
|---|---|---|
| Guard compartit UC-001 amb flags absents/off | UC-001, #341; consumidors de mutacions d'intranet | Executar el runner actualitzat; no retornar a la semàntica anterior |
| Auditors UC-002 modal i handoff UC-024 | UC-002; #215 continua amb gates funcionals | Reutilitzar les fixtures del runner; no executar el gate real com si fos PASS |
| `LegacyInvoiceReadAuthorization` | UC-007, #339; endpoints/context encara no promoguts | Afegir `run-uc007-read-boundary.sh` a CI amb DB simulada |
| `ClaimLegacyMutationGuard` | UC-012; autorització i CSRF compartits | Afegir `run-uc012-guard.sh` a CI; flags/cutover pendents |
| Frontera POST i transacció UC-108 | UC-108; adapter SQL i altres writers pendents | Afegir el runner backend; inclou proves amb connexió simulada |
| Lector novell amb font BD WEB | UC-111; #290/#327 i issue #311 | Afegir contracte de fonts i IDs invàlids sense MySQL; SMTP/outbox pendents |

El workflow afegeix filtres documentals UC-007/012 i els tres snapshots llegits pel nou contracte UC-111 (`ConnexioWeb.php`, `Intranet.php`, `LegacyNoviceValidationLookup.php`). UC-005/074 conserva el seu workflow propi; les seves proves pures poden aportar evidència local separada, sense duplicar la seva CI.

## Reproducció i bytes de font

Entorn disponible: Windows, Git Bash, PHP 8.4.22 i Node.js 22.17.1. El checkout té `core.autocrlf=true`. El test UC-002 compara el blob exacte dels tombstones, de manera que la conversió CRLF causa dues assercions fallides abans d'arribar als runners posteriors. La primera exportació Git també va aplicar la conversió. No s'ha suavitzat l'auditor ni s'ha canviat el hash esperat.

La còpia QA ignorada `sif/var/qa-general-20261009-2235/source-tests/` conté SIF, els quatre canals, documentació i fonts textuals de `codi-drive/`, actualitzats amb el delta de la base fixada. S'han restaurat 3.777 fitxers directament amb `git ls-tree` i `git cat-file --batch`, comprovant mida i hash de cada blob. El tombstone torna a donar `2baa1dd17eef3a195bd03bd4cc4998771526647d`. Cap script temporal, base de dades, credencial o log complet es publica.

Comandes de canals que ha d'executar el workflow:

```bash
find intranet intranet-alumne intranet-tutor web -type f -name '*.php' -print0 | xargs -0 -r -n1 php -l
bash intranet/tests/run-uc001-boundary.sh
bash intranet/tests/run-uc002-tombstones.sh
bash intranet/tests/run-uc012-guard.sh
bash intranet/tests/run-uc007-read-boundary.sh
bash web/tests/run_uc108_transport_checks.sh
bash web/tests/run_uc108_backend_boundary_checks.sh
php intranet/tests/uc111-decision-request-memo-unit-test.php
php intranet/tests/uc111-novice-lookup-source-test.php
```

Els dos runners UC-108 comparteixen les 20 assercions de validació: cal distingir comprovacions diferents i execucions totals, sense sumar-les dues vegades com a cobertura nova.

### Resultat local de canals

| Runner / control | Resultat | Abast real |
|---|---|---|
| Lint PHP | 32 fitxers correctes | Quatre canals; alumne/tutor encara sense PHP |
| UC-001 | 13 autorització + 28 frontera + 17 CSRF + 15 auditor estàtic = 73 | Clients, sessions CLI i fixtures |
| UC-002 | 4 tombstones + 11 modal + 11 handoff = 26 | CLI i fonts sintètiques, no acceptació de cutover |
| UC-007 | 10 | Permisos amb DB simulada |
| UC-012 | 40 | Guard pur d'autorització/CSRF/etapa |
| UC-108 | 10 frontend + 20 validació + 21 frontera + 22 transacció = 73 | Fonts, unitats i fake de connexió; no MySQL concurrent |
| UC-111 | 9 memo + 11 lector = 20 | Unitat de memòria i contracte estàtic, sense lectura real de BD |
| JavaScript | Sintaxi de 3 fitxers correcta | Sense navegador |
| actionlint 1.7.12 | Exit 0 | Sense ShellCheck ni pyflakes |

**242 comprovacions diferents correctes, 0 fallades; 262 execucions incloent les 20 assercions UC-108 repetides pels runners.** El runner pur UC-005, executat separadament després dels canals, aporta 19/19 correctes; no es compta dins de les 242 ni es presenta com a cobertura addicional a la suite global SIF.

Log local `channel-checks.log`, SHA-256 `4fadd5df570f064a35ce61aad4db8398925dc5877a64749cee6cb7558f5f43ab`; sortida del conjunt de comandes **0**. La fallada anterior de CRLF queda resolta a la còpia de proves, no ocultada amb canvis de política.

## Entorn MySQL aïllat

Instància nova MySQL Community 8.0.40, només `127.0.0.1:13319`, MySQL X desactivat, sense servei Windows global. Bases sintètiques `sif_test_general`, `sif_legacy_test`, `sif_legacy_intranet_test`, `utf8mb4_unicode_ci`; usuari limitat a aquestes tres bases. `SIF_ENV=test`, INI privat buit explícit i cap configuració operativa heretada. AEAT desactivat. La suite usa el runner canònic `php sif/tests/run-tests.php` i les seves proteccions de nom de BD i lock.

Dos intents de preparació no acrediten proves funcionals: primer, la resolució de `root@localhost` amb `skip-name-resolve` va impedir la connexió; després, el log binari va impedir crear triggers amb l'usuari limitat (error 1419). La configuració local corregida elimina `skip-name-resolve` i desactiva el log binari només en aquesta instància descartable, sense concedir SUPER ni alterar cap altre servidor.

MySQL 8.0.40 local no equival a MySQL 8.4 del workflow `sif-tests.yml`. La suite tampoc certifica SMTP, AEAT, Redsys, campus, navegador, preproducció ni cap branca funcional encara no integrada.

### Resultat SIF: bloqueig de l'esquema base, no suite verda

L'intent amb la infraestructura corregida retorna **exit 1 abans de carregar els tests**. **Zero tests SIF executats**; no es pot declarar unitat, integració ni concurrència SIF verificades per aquesta execució.

```text
[INFRASTRUCTURE FAIL] SQLSTATE[HY000]: General error: 3734
Failed to add the foreign key constraint.
Missing column 'UUID_EVENT' for constraint 'fk_course_change_economic_event'
in the referenced table 'course_change_event'
```

**G-GENERAL-SCHEMA-01 — bloqueig de reproducció des de BD buida:** la migració [2026_09_15_000003](../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql) crea `course_change_event` amb `UUID_CHANGE`. La migració [2026_10_04_000035](../../sif/database/migrations/2026_10_04_000035_add_course_change_orchestration.sql) torna a declarar la mateixa taula amb `CREATE TABLE IF NOT EXISTS`, ara amb `UUID_EVENT`; aquest segon CREATE conserva la taula ja existent. Després crea `course_change_economic_movement` amb una FK a `UUID_EVENT`, que no existeix. Blobs contrastats: `7853919c63bbe39d712ffb715c89f1283badbdd9` i `29f2f9eb70f623cef65d245a32735b3f915a788f`.

Hi ha una preparació candidata ja propietat d'UC-006 a [PR #217](https://github.com/orgmeriemprismacat-del/verifactu/pull/217), HEAD `92c232a06dbc3f8ca504b4afbc281e79dd043251`, DRAFT: `2026_10_04_000034_prepare_course_change_event_legacy.sql`. S'ha llegit la font: renombra condicionalment la taula antiga abans de l'orquestració. **No s'ha aplicat ni validat aquesta candidata.** La PR també conté canvis funcionals amplis; no s'ha integrat sencera per desbloquejar artificialment els tests.

**Propietaris/dependències:** UC-006 per la preparació i preservació de dades; UC-010 per `MigrationRunner`/ledger (#320/#212); GENERAL per reproducció transversal. **Següent acció concreta:** aïllar la reparació compatible amb aquests propietaris, provar BD buida, upgrade amb files històriques, reintent després de DDL parcial i coherència del ledger; repetir la suite sobre el SHA resultant. No editar SQL ja enregistrat al ledger ni donar per resolt el problema només canviant de MySQL.

Log d'error local `sif-suite.stderr.log`, SHA-256 `bd48073d940df4bff2c23cc854da214940f9c692dfb328691602937f412b2b23`; l'intent complet de preparació/execució/aturada dura 71,8 s. **Instància aturada:** shutdown complet verificat, zero processos MySQL del directori QA i zero listeners al port 13319. Les bases sintètiques i els logs queden al directori ignorat; cap servidor preexistent s'ha modificat.

## Estat i gates pendents

| Estat | Evidència d'aquest lot |
|---|---|
| DOCUMENTAT | Propietat, base fixada, reproducció, resultats i bloqueig d'esquema |
| IMPLEMENTAT | Ampliació del workflow de canals; cap canvi funcional a les UC |
| PROVAT | 242 comprovacions diferents de canals, 32 PHP, 3 JS; 19 unitats UC-005 separades |
| VERIFICAT | Només els controls locals descrits; SIF/MySQL aturat abans dels tests |
| DESPLEGAT | No; cap merge de #308 en aquest lot |
| PENDENT | Reparació coordinada de l'esquema base, suite SIF/MySQL i CI del HEAD publicat |

La CI remota continua pendent del bloqueig de compte acreditat al [run 37877774609](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37877774609), job `113650196148`, `runner_id=0`: pagaments fallits o límit de despesa insuficient. No es canvia Billing & plans i no es transforma un job sense steps en PASS. La PR #308 continua DRAFT. Els gates UC-111/SMTP, cutover de canals i conciliació funcional UC-108 del registre anterior continuen oberts.
