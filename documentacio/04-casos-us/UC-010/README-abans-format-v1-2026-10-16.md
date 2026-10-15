# UC-010 — governança de configuració i versió del SIF

**Tall de contrast:** 2026-10-09 · **estat:** AUDITORIA EN CURS / NO ENTREGABLE / NO DESPLEGAT VERIFICAT.

Aquest directori recull l'estat verificable de la UC-010 sobre el repositori després de la reorganització documental. La branca `audit/uc-010-reconciliada-main-2026-10-09` incorpora **fitxa i UML candidats** recuperats de PR #212 amb enllaços adaptats; la seva acceptació queda condicionada a comprovació contra codi, CI i proves d'entorn. No equival a documentació d'un desplegament verificat.

## Procedència i branques

- `main` contrastat: `eda2f15fb6dc3bef8a3d78313e5f86b4d905e660`.
- PR [#139](https://github.com/orgmeriemprismacat-del/verifactu/pull/139) — **MERGED**, 2026-10-04, commit `744020befdad20134070acb156fbb102fd536a19`.
- PR [#165](https://github.com/orgmeriemprismacat-del/verifactu/pull/165) — **MERGED**, 2026-10-04, commit `db2bfbbf0276c21f7827ba6917fbd259b2b80213`.
- **CI antecedent verificat directament:** [workflow UC-010 run 37240733542](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37240733542), head PR #165 `786bfdf626986af299a3441d52f9c9ad55ce0491`: PHP 8.4, MySQL 8, lints PHP/JS i **29 passed / 0 failed**. Aquesta evidència **no** valida PR #212 ni el `main` posterior.
- PR [#212](https://github.com/orgmeriemprismacat-del/verifactu/pull/212) — **DRAFT, NO MERGED, mergeable_state=dirty**; head `f0557e789adb3468103e8e7a9a3e2ebfea4b1f31`; base divergida `8beb42d9582febcaacebf6aea1b50a69f8478c92`.
- Aquesta branca documental, nascuda del `main` indicat, no copia ni substitueix cap fitxer funcional compartit.

## Els quatre estats (NO inferir desplegament)

| Estat | Evidència i límit |
| --- | --- |
| ORIGINAL | `original/intranet/` existeix, però no conté directament `sif-verifactu.php` a l'arrel inspeccionada. La localització exhaustiva del llançador en el codi original i la línia base funcional d'aquesta UC **NO VERIFICADES**. `original/` és immutable. |
| ACTUAL PRODUCCIÓ | **NO VERIFICAT**: cap identificador de release desplegat, comprovació HTTP autentificada ni evidència de BD productiva. No equiparar `original/`, `codi-drive/` o `main` amb producció. |
| DESENVOLUPAT | Circuit base de governança integrat a `main` per PR #139/#165; el hardening de manifest/SQL/concurrència/E2E continua només a PR #212. |
| FINAL | Manifest físic, runtime vinculant Git, declaració append-only, singleton/activació en cadena, backups verificables, segregació maker-checker segons política, proves d'entorn i evidència formal independent; **objectiu parcialment codificat, no acceptat**. |

## Inventari contrastat de superfícies a `main`

| Pàgina/acció | Ruta / símbol | Evidència | Estat |
| --- | --- | --- | --- |
| Botó «Configuració i versions» | `codi-drive/intranet-actual/sif-verifactu.php`, línies 64-66 | blob `a9c685846f6400be26d351dd24b15c20ff431ca6` | CODI EXISTENT; desplegament NO VERIFICAT |
| Gestió de clic i POST launch | `codi-drive/intranet-actual/js/sif-verifactu.js`, `launchPanel('versions')`, línies 153-180 | blob `026de8c82f1aa47f87d9173263fa40a86d524877` | CODI EXISTENT |
| Launch AJAX, sessió/CSRF/allowlist | `codi-drive/intranet-actual/ajax/sif/sifPanelLaunch.php`, línies 11, 40-42, 66-86 | blob `482a98e77402cdb9a45fc75c22410ecbc471ca26` | CODI EXISTENT |
| Signatura HMAC i host/path estricte | `codi-drive/intranet-actual/SifPanelLaunchToken.php`, `create()` línia 47 | blob `7222d0b8da795d1fe6608b024327f084c74d0889` | CODI EXISTENT |
| Panell de versions i accions | `sif/public/sif/versions/index.php`, `actions.php` | `actions.php` blob `4478026ef0dc525c8a9b26261f46f2744054f6a5` | CODI EXISTENT |
| `runtime`, `list`, `register_current`, `view`, `attach_declaration`, `preflight`, `activate`, `logout` | `sif/public/sif/versions/actions.php`, línies 45-101 | POST-only, sessió i CSRF (línies 23, 32-38) | CODI EXISTENT |
| Governança de candidata, declaració, preflight i activació | `sif/src/Service/SifVersionService.php` | blob `cd7948deafc9e0509a3fa5626fd615a844324605` | CODI A `main`; no equival a E2E |
| Configuració `version_governance` | `sif/config/sif.php` | blob `cc739f35719b5a6e7326c0482b13d740e2d4abaa` | CODI A `main`; `require_maker_checker` només a PR #212 |

`codi-drive/` és font de procedència i contrast, **no** s'ha traslladat a `intranet/`: falten inventari de consumidors, configuració d'entorn, comparació completa i validació de trasllat. No duplicar `sif/`.

## Traçabilitat mínima (a completar amb dades i casos d'error)

| Acció UC | Pàgina | Codi/backend | Dades i comprovació | UML / prova |
| --- | --- | --- | --- | --- |
| Entrar al panell | intranet, botó versions | `sifPanelLaunch.php` → `SifPanelLaunchToken::create` → panell SIF | sessió, CSRF, HMAC anti-replay, host/path | diagramació existent a PR #212; E2E HTTP **PENDENT** |
| Consultar runtime i llista | panell versions | `actions.php`: `runtime` / `list` → `SifVersionService` | lectura autoritzada; versió de codi/configuració/BD | unit/integració prèvies; entorn **NO VERIFICAT** |
| Registrar candidata | panell versions | `register_current` → `SifVersionService` | `sif_version`, runtime server-authoritative, idempotència | suite UC-010; E2E **PENDENT** |
| Vincular declaració | panell versions | `attach_declaration` → `SifVersionService` | `sif_declaration`, document privat, SHA-256 | hardening SQL només PR #212 |
| Consultar preflight | panell versions | `preflight` → `SifVersionService` | manifest, config, migracions, declaració, backup UC-85 | prova d'entorn **PENDENT** |
| Activar candidata | panell versions | `activate` → `SifVersionService` | `sif_version_state`, `sif_version_activation`, `sif_audit_event`, `operational_event` | concurrència/migracions noves PR #212 **NO VERIFICADES EN CI** |
| Tancar sessió | panell versions | `logout` a `actions.php` | revocació sessió / CSRF | E2E HTTP **PENDENT** |

## Fitxa i UML reconciliats en branca candidata (NO fusionats encara)

Fonts dels documents: PR #212, head `f0557e789adb3468103e8e7a9a3e2ebfea4b1f31`. Aquests fitxers s'incorporen en aquesta mateixa PR, sense tornar a crear les rutes antigues:

- [Fitxa funcional](uc-010-fitxa-funcional.md)
- [Auditoria detallada 2026-10-08](uc-010-auditoria-detallada-2026-10-08.md)
- [Casos d'ús i UML integrat](uc-010-gestionar-configuracio-versio.md)
- [Classes ACTUAL/FINAL](uc-010-classes-actual-final.md)
- [Seqüències ACTUAL/FINAL](uc-010-sequencies-actual-final.md)
- [Activitats per pàgina/apartat ACTUAL/FINAL](uc-010-activitats-pagines-actual-final.md)
- [Gate de migracions SQL i pla de recuperació (ja fusionat a `main` en PR #333)](02-gate-migracions-i-recuperacio-2026-10-09.md)

En aquests documents, **ACTUAL** pot designar una baseline històrica prèvia a UC-010 i **NO** representa producció verificada. **FINAL** inclou hardening que només serà executable en fusionar el codi i aplicar migracions. El valor de `main` a 2026-10-09, la versió productiva i els resultats E2E s'han de verificar per separat.

**Canvi de ruta correcte:** els sis documents han passat a `documentacio/04-casos-us/UC-010/`. `documentacio-pendent-validacio/` resta immutable. El canvi de configuració `SIF_VERSION_REQUIRE_MAKER_CHECKER` s'ha traslladat sobre `sif/config/sif.php` de `main`, preservant configuracions posteriors d'altres UC.

## Riscos i requisits de fusió

1. **Conflicte estructural real**: PR #212 modifica paths que `main` ja ha reubicat a `documentacio-pendent-validacio/`. Cal transportar les revisions noves al directori UC-010, no revertir el moviment.
2. **Conflicte potencial de configuració**: `sif/config/sif.php` ha canviat des de la base de PR #212 per altres UC; conservar totes les modificacions actuals quan es reconciliï `require_maker_checker`.
3. **CI indisponible**: workflow `UC-010 SIF version governance checks`, run `37808691727`, job `113419608729`, finalitzat `failure` sense passos ni runner assignat. Les altres suites SIF del mateix head presenten el mateix patró; no és prova que el codi superi/falli tests.
4. **Abast SQL crític**: 12 migracions noves de PR #212, amb triggers/constraints, no s'han aplicat ni provat sobre una BD de preproducció documentada.
5. **Proves pendents**: CI executable del head reconciliat, E2E del panell, E2E transaccional `sif_test*` amb guards, JSON d'evidència, prova backup UC-85, política maker-checker, procedència de build.
6. **No producció**: ni fusió ni existència de PHP impliquen desplegament.

**Criteri de tancament:** DOCUMENTAT + IMPLEMENTAT + PROVAT + VERIFICAT + desplegament acreditat per separat. Estat present: **PARCIAL / BLOQUEJAT PER REBASE, CI I ENTORN; NO ENTREGABLE**.


## Annexos històrics d'UC-010, port selectiu de la PR #320

Els documents següents es conserven per a la **traçabilitat ACTUAL / DESENVOLUPAT / FINAL**, sense implicar que les migracions o la governança executable de #320 ja existeixin a `main`:

- [Fitxa funcional](uc-010-fitxa-funcional.md)
- [Gestió de configuració i versions](uc-010-gestionar-configuracio-versio.md)
- [Classes: actual i final](uc-010-classes-actual-final.md)
- [Seqüències: actual i final](uc-010-sequencies-actual-final.md)
- [Activitats i pàgines](uc-010-activitats-pagines-actual-final.md)
- [Auditoria detallada del 08/10](uc-010-auditoria-detallada-2026-10-08.md)
- [Evidència PDO aïllada](03-evidencia-guard-pdo-aillat-2026-10-10.md)
- [Preflight de migracions, anàlisi històrica](04-preflight-migracions-readonly-2026-10-10.md)

**NO-GO operatiu:** aquests annexos reflecteixen el tall de #320. No s'han integrat les seves 12 migracions, ni els canvis de serveis, APIs, triggers, runner o versions, ni s'ha acreditat MySQL/CI/preproducció sobre el `main` actual. No utilitzar-los com a proves d'activació.
## Mitigació afegida a PR #320 — gate SQL read-only (pendent de proves)

- `sif/src/Database/Uc010MigrationSafetyGuard.php`: comprovacions SELECT prèvies a **000001–000007 i 000009–000012** (excepte 000008, creació idempotent del ledger de seeds). Detecta activacions duplicades, estats de declaració no suportats, aprovacions històriques incompletes, triggers protectors absents, triggers/índexs/CHECK ja creats sense ledger i triggers amb cos `NOW(6)` o `LOCK_VERSION` ja substituït abans de registrar-ne la migració. També comprova la coherència de singleton i historial.
- `MigrationRunner::migrate()` invoca el gate **abans** del `PDO::exec` de cada migració pendent; si una comprovació falla, s'atura abans de començar el DDL d'aquell fitxer.
- `MigrationInfrastructureTest` incorpora proves dirigides del gate sobre BD de test ja migrada, inclosos **vuit casos de migració que troben triggers ja creats/substituïts sense ledger**; **pendent executar**.
- **Exclusivitat entre migradors:** `MigrationRunner::migrate()` utilitza `GET_LOCK` de MySQL, amb nom derivat de `DATABASE()`, i el deixa anar en un `finally`. Si un segon runner intenta migrar el mateix esquema simultàniament, retorna error abans d'aplicar DDL. Tests de dues connexions i d'alliberament després d'una excepció **escrits, però encara sense execució**.
- **Límit explícit:** el guard i el lock no fan atòmica la DDL de MySQL. Tampoc protegeixen davant de writers que executin SQL fora de `MigrationRunner` ni de canvis a la BD entre el SELECT i el DDL. El [protocol de migracions ja incorporat a main](02-gate-migracions-i-recuperacio-2026-10-09.md), el backup/restore UC-85 i la verificació de la BD continuen sent obligatoris.

## Evidència PHP aïllada de 2026-10-10 (executada)

- [Resultat de 20 proves PDO simulat, blobs verificats i limitacions](03-evidencia-guard-pdo-aillat-2026-10-10.md).
- Runner nou sense MySQL: `php sif/tests/run-uc010-guard-unit.php`, incorporat a CI i a la suite selectiva. **20 passed / 0 failed**, PHP 8.4.24 local.
- **No** equival a tests MySQL 8 ni E2E de migració, i no desbloqueja el merge de PR #320.

## Preflight read-only de migracions i identitat de MySQL (2026-10-10)

- [Pla i instruccions executables](04-preflight-migracions-readonly-2026-10-10.md).
- Nou `preflight-uc010-migration-readiness.php`: exigeix el nom **exacte de la BD** i `@@server_uuid`; compara ledger i hashes, prova només la primera migració pendent i **no executa escriptures SQL**.
- Inspector i script amb sintaxi PHP 8.4 correcta. Proves aïllades de l'inspector: **9/9 PASS** amb PDO simulat i substitut local del guard de `000008`. La integració amb el guard real i MySQL 8 continua pendent. `READY_FOR_MANUAL_REVIEW` no significa autorització de desplegament.

## Reconciliació incremental 2026-10-09 (branca candidata)

- Base de reconciliació: `main` SHA `d0bb549aa1d7229ffcc230beca2d1e1fbc651431`; el repositori és actiu, revisar la head SHA abans de merge.
- Codi SIF i workflow proposats com a **candidat**, sense moure ni duplicar `sif/`; noves migracions SQL encara no validades en BD controlada.
- Suite CI PR #165 realment aprovada ([run 37240733542](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37240733542), 29/0). PR #212 fallava abans d'iniciar jobs; no acredita la branca nova.
- Tests requerits abans de fusió funcional: PHP lint, JS check, MySQL 8.0 + suite `run-uc010-tests.php`, integració amb la suite SIF, preflight de migracions SQL i E2E d'entorn no productiu.
- Referències existents de PR #212 al document serveixen d'històric; qualsevol afirmació de fusió, E2E o desplegament d'aquesta nova branca ha de basar-se en resultats nous.

## Continuació conjunta UC-010/UC-011 — 13/10/2026

Els avisos anteriors descriuen els talls històrics. La candidata conjunta recupera els deltes de #320/#474 sobre main; no aplica les 13 migracions ni activa versions. Veure [dossier de consolidació](2026-10-13-consolidacio-migrations-320-474.md) per a proves locals, integritat i pendents.
