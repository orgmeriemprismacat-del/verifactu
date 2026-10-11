# UC-010 — governança de configuració i versió del SIF

**Tall de contrast:** 2026-10-09 · **estat:** AUDITORIA EN CURS / NO ENTREGABLE / NO DESPLEGAT VERIFICAT.

Aquest directori recull l'estat verificable de la UC-010 sobre el repositori després de la reorganització documental. **No substitueix la fitxa ni els UML detallats que encara estan a la PR #212**; la seva incorporació canònica queda condicionada a rebase, comprovació contra codi i proves. No reproduir cegament fitxes històriques.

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

## Documentació ja escrita i pendent de reconciliar

Documents de la branca PR #212 — consultar la **revisió exacta**, sense considerar-los integrats a `main`:

- [Fitxa funcional actualitzada](https://github.com/orgmeriemprismacat-del/verifactu/blob/f0557e789adb3468103e8e7a9a3e2ebfea4b1f31/documentacio/06-fitxes-funcionals/uc-010.md).
- [Auditoria detallada 2026-10-08](https://github.com/orgmeriemprismacat-del/verifactu/blob/f0557e789adb3468103e8e7a9a3e2ebfea4b1f31/documentacio/07-uml-integrat/uc-010-auditoria-detallada-2026-10-08.md).
- [Cas d'ús i UML integrat](https://github.com/orgmeriemprismacat-del/verifactu/blob/f0557e789adb3468103e8e7a9a3e2ebfea4b1f31/documentacio/07-uml-integrat/uc-010-gestionar-configuracio-versio.md).
- [Classes ACTUAL/FINAL](https://github.com/orgmeriemprismacat-del/verifactu/blob/f0557e789adb3468103e8e7a9a3e2ebfea4b1f31/documentacio/07-uml-integrat/uc-010-classes-actual-final.md).
- [Seqüències ACTUAL/FINAL](https://github.com/orgmeriemprismacat-del/verifactu/blob/f0557e789adb3468103e8e7a9a3e2ebfea4b1f31/documentacio/07-uml-integrat/uc-010-sequencies-actual-final.md).
- [Activitats per pàgina/apartat ACTUAL/FINAL](https://github.com/orgmeriemprismacat-del/verifactu/blob/f0557e789adb3468103e8e7a9a3e2ebfea4b1f31/documentacio/07-uml-integrat/uc-010-activitats-pagines-actual-final.md).

**Decisió documental:** no reintroduir `documentacio/06-fitxes-funcionals/` ni `documentacio/07-uml-integrat/`. L'històric roman a `documentacio-pendent-validacio/`. Quan PR #212 es reconcilïi amb `main` i es validin les afirmacions, els documents vigents s'incorporaran sota aquest directori `documentacio/04-casos-us/UC-010/`, amb enllaços actualitzats i sense duplicacions.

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
