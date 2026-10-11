# Coordinació general — CI dels canals desenvolupats · 2026-10-09

> **Arxiu d'evidència històrica (11/10/2026):** dossier original de la PR #308. El port selectiu executable ha estat fusionat amb `main` mitjançant la PR #560; els resultats, SHAs i bloquejos següents corresponen al tall històric descrit, **no** certifiquen un PASS del `main` actual ni autoritzen desplegament.


**Propietari:** Codex GENERAL. **Branca:** `codex/ci-canals-desenvolupats-2026-10-09`.
**Base inicial:** `eda2f15fb6dc3bef8a3d78313e5f86b4d905e660`.
**Base final incorporada i provada:** `2662d0fa9b50bff660ac352534e3f8bf735a3e3a`.
**PR del lot:** [#308](https://github.com/orgmeriemprismacat-del/verifactu/pull/308), DRAFT per CI bloquejada abans d'arrencar.
**Represes:** el tall `c34e0aa4afe36370a044c60d92cbc1fdad0aa322` acredita 96 comprovacions i 15 PHP a l'addenda inferior. La verificació posterior sobre `b43e49cb2ff82d7f1c78c08dc6d998c3777555e2` es registra a [canals ampliats i regressió MySQL](coordinacio-general-2026-10-09-canals-i-mysql.md). Els recomptes anteriors són històrics, no el resultat del HEAD actual.
**Abast:** cobertura CI de les unitats ja promogudes a `intranet/` i `web/`; registre de dependències. No és una auditoria completa ni el tancament de cap UC.

## Fonts, concurrència i propietat

Llegits el [protocol UC](../04-auditories/protocol-auditoria-i-reorganitzacio-per-uc-2026-10-09.md), la [instrucció UC](../04-auditories/instruccio-xat-uc-2026-10-09.md), el [registre de decisions](../01-governanca/registre-decisions.md), els README de control/documentació i els documents vigents d'UC-001/002/108/111. Consultades les metadades i **llistes completes de fitxers de 35 PR obertes** a GitHub, així com les branques remotes després de `git fetch origin`.

La fotografia de PR al final d'aquest document identifica branca i HEAD consultats. No acredita revisió semàntica dels 35 diffs ni una propietat exclusiva: una branca sense PR també pot contenir treball en curs. Comprovades addicionalment les branques recents CSRF d'UC-001, modal d'UC-002 i POST d'UC-108. Cap de les llistes consultades conté el nou workflow ni aquest registre. Els workflows generals existents tenen múltiples propietaris en PR; aquest lot afegeix un workflow separat i reutilitza els runners de les UC.

Durant el treball `main` ha avançat fins a `f237ad44d`: incorporats a la branca pròpia mitjançant fast-forward el lot CSRF d'UC-001 (PR #292), la traçabilitat del modal UC-002 (#289) i el contracte POST UC-108 (#291). Repetides les comprovacions perquè han canviat els PHP/tests. No s'han modificat les branques de les UC.

Segon refresc abans d'acabar: main avança a `2662d0fa9`. Incorporades les reconciliacions documentals d'UC-003/004/008/010/012 i el helper pur UC-111 de #300. Revisats el nou helper/test i el registre de proves UC-111; afegit el seu test canònic al workflow i repetida l'execució perquè són dos PHP nous. El diff propi de #308 continua limitat a tres fitxers de CI/documentació.

## Correcció transversal implementada

**CI-CANALS-01:** abans del lot, els workflows existents no invoquen `intranet/tests/run-uc001-boundary.sh`, `intranet/tests/run-uc002-tombstones.sh` ni `web/tests/uc108_validation_test.php`; tampoc el nou `intranet/tests/uc111-decision-request-memo-unit-test.php`. Les suites SIF no acrediten automàticament aquestes noves còpies desenvolupades.

Nou fitxer: [developed-channels-checks.yml](../../.github/workflows/developed-channels-checks.yml).

- Activa les comprovacions per PR, push a `main` i execució manual. Filtres per als quatre canals desenvolupats, documentació vigent d'UC-001/002/108/111 i el mateix workflow.
- Linta tots els PHP dels quatre canals; actualment 14. Els portals alumne/tutor encara no tenen PHP en aquest tall: no s'atribueixen proves funcionals inexistents.
- Executa les proves ja canòniques d'UC-001, UC-002, UC-108 i UC-111. Les ampliacions del runner UC-001 entren automàticament sense copiar assercions.
- PHP 8.4, permís de repositori només lectura, credencials de checkout no persistides, timeout de 10 minuts i cancel·lació d'execucions superades de la mateixa PR/ref.
- No necessita credencials, MySQL, AEAT, Redsys, SMTP o campus. Els tests d'UC-001 simulen el client de xarxa; es carrega i linta la classe real del repositori.

## Mapa compartit i dependències

| Component canònic de desenvolupament | Propietari / consumidors coneguts | Dependència i gate |
|---|---|---|
| `intranet/SifInternalApiClient.php` | Preparat per UC-001; contractes compartits UC-002/004/005/007 segons inventari UC-001 | A `intranet/` només consta consum per guard/test; no acreditar AJAX desplegats. HTTP/HMAC real pendent |
| `intranet/SifAuthenticatedActor.php` | UC-001, guard i test de frontera | Identitat/rols provats aïlladament; sessió real i E2E pendents |
| `intranet/SifLegacyInvoiceMutationGuard.php` | UC-001; protecció compartida de mutacions amb cobertura SIF UC-007 | Test de respostes 401/409/422/503; concurrència entre consulta i escriptura pendent |
| `intranet/IntranetMutationCsrf.php` | UC-001, PR #292 integrada | 17 casos locals; inert fins que els endpoints/JS l'integrin |
| Dos endpoints `intranet/ajax/alumnes/guardar*DadesPagament_ConsultaInformacio.php` | UC-002; #215/#242 i branca modal activa | 410/JSON provats via CLI; consumidors GET i semàntica save/save-send impedeixen cutover |
| `web/Uc108Validation.php` | UC-108, PR #291 integrada | 20 assercions; handler, idempotència, MySQL/SMTP/campus pendents |
| `intranet/NoviceValidationRequestMemo.php` | UC-111, #300 integrada; branca `integration/uc111-session-memo-unit-2026-10-09` | 9 comprovacions de memòria pura; handler, SMTP i idempotència durable continuen pendents |

Les còpies de `codi-drive/` es conserven per contrast; no s'estableix una segona implementació canònica per UC ni es trasllada cap servei SIF.

**Solapaments de PR detectats a les llistes de fitxers, no conflictes semàntics certificats:**

| Fitxer compartit | PR que el modifiquen al tall consultat | Criteri d'integració |
|---|---|---|
| `sif/src/Service/InvoiceService.php` | #229, #218, #211, #209, #156, #180, #166, #152, #144 | Comparar contra main; no recuperar íntegrament candidates antigues ni duplicar mapper/coverage |
| `sif/src/Repository/EnrollmentFundMovementRepository.php` | #227, #234, #223, #217, #215, #166, #152, #147 | Revisar tots els fluxos que comparteixen el ledger abans d'integrar |
| `sif/src/Service/RedsysCallbackWorker.php` | #267, #216, #227, #236, #211, #209, #156 | Una sola línia compatible de worker; fencing exigeix MySQL concurrent i idempotència econòmica |
| `sif/src/Repository/RedsysCallbackQueueRepository.php` | #267, #216, #227, #211, #209, #156 | Coordinar el mateix lot que worker; no fusió simultània incompatible |
| `.github/workflows/sif-tests.yml` / `sif-checks.yml` | Entre altres #160, #216, #166, #152, #140 | Nou gate separat per evitar reescriure aquests workflows compartits |

## Proves executades

Entorn: Windows, Git Bash 5.3.9, PHP CLI **8.4.22**. Còpia completa al worktree de la branca pròpia. Codi provat de main `2662d0fa9b50bff660ac352534e3f8bf735a3e3a` incorporat a la branca de #308; el lot només afegeix CI/documentació.

```bash
find intranet intranet-alumne intranet-tutor web -type f -name '*.php' -print0 | xargs -0 -r -n1 php -l
bash intranet/tests/run-uc001-boundary.sh
bash intranet/tests/run-uc002-tombstones.sh
php web/tests/uc108_validation_test.php
php intranet/tests/uc111-decision-request-memo-unit-test.php
actionlint -shellcheck= -pyflakes= .github/workflows/developed-channels-checks.yml
git diff --check
```

| Comprovació | Resultat observat | Límit |
|---|---|---|
| PHP lint canals | 14 fitxers sense errors | Sintaxi, no integració |
| UC-001 autorització | 13 pass / 0 fail | Usuari/origen simulats |
| UC-001 frontera SIF | 23 pass / 0 fail | Client de xarxa simulat; classe real carregada |
| UC-001 CSRF de sessió | 17 pass / 0 fail | Sessions CLI, sense navegador |
| UC-002 endpoints retirats | 4 pass / 0 fail | GET/POST simulats a CLI, no servidor HTTP |
| UC-108 validació | 20/20 assercions | Unitat pura; no handler |
| UC-111 memòria de peticions | 9 pass / 0 fail | Unitat pura; sense connexió al handler o SMTP |
| Workflow actionlint 1.7.12 | Exit 0, sense diagnòstics | YAML/esquema/expressions Actions; ShellCheck i pyflakes no executats |
| Diff | Sense errors d'espais | No substitueix proves |

**Total local: 86 comprovacions/asserccions correctes; zero fallades**, a més del lint. Primera execució sobre `eda2f15fb`: 50 comprovacions i 10 PHP; seguida de 77 comprovacions/12 PHP a `f237ad44d` i finalment 86/14 després d'incorporar UC-111. L'intent inicial de Git Bash no trobava `dirname/php`; resolt amb PATH local explícit, sense canvis als runners.

Actionlint oficial de [rhysd/actionlint v1.7.12](https://github.com/rhysd/actionlint/releases/tag/v1.7.12), ZIP Windows verificat amb SHA-256 `6e7241b51e6817ea6a047693d8e6fed13b31819c9a0dd6c5a726e1592d22f6e9`, executat en directori temporal. No afegit al repositori.

## CI, bloquejos i següent treball

- **Antecedent CI remota:** consultat el HEAD `c389be5e06c79288e8e2fa5b261c9a78450cb08d` de #267. Els set runs retornats acaben en failure. El [run SIF checks 37871058073](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37871058073) retorna job `113629011642` amb `steps=null`. Això no és PASS ni demostra una regressió funcional; la causa del nou lot s'ha acreditat amb les anotacions següents.
- **CI de #308 diagnosticada:** al HEAD `b04a7af6f27dbc558b20f450468fc99470e09221`, [Developed channels checks, run 37877774609](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37877774609) i UC-111 run 37877774548 acaben en failure amb `steps=null`. Consulta REST autenticada del job `113650196148`: **runner_id=0**. L'anotació de GitHub especifica que el job no s'ha iniciat per pagaments recents fallits o perquè cal augmentar el límit de despesa. **BLOQUEIG DE COMPTE/BILLING CONFIRMAT; PROVES REMOTES NO EXECUTADES.** Revisar Billing & plans amb el propietari del compte. No s'ha canviat cap límit, pla ni dada de pagament. L'evidència correspon a aquest HEAD; verificar els runs del HEAD posterior quan es resolgui el compte.
- **UC-019/020:** #288 extreu la serialització REQUESTED de #143; #200 segueix essent propietària del handler P05. Validar migració, duplicats previs, dues connexions i reintents parcials abans de merge. No importar aquest canvi dins de la CI de canals.
- **UC-001/002:** ajudants i endpoints 410 no autoritzen cutover. Mantenir dependències dels consumidors, rol, CSRF, concurrència i notificació separades.
- **Coherència funcional UC-108:** la fitxa `00-auditoria-i-fitxa-2026-10-09.md` i `03-validacio-contracte-post-2026-10-09.md` continuen descrivint DEC-108-06 com oberta. El registre vigent del 25/09 l'acorda fora del SIF. La fitxa també descriu nova petició en renovar mentre DEC-108-03j/k/l estableix canvi de venciment al campus sense nou formulari. **PENDENT de reconciliació al xat UC-108**, sense alterar silenciosament cap decisió en aquest lot.
- **Proves no executades:** suite global SIF/MySQL, HTTP/E2E, navegador, concurrència, integracions externes i preproducció. No necessàries per validar la sintaxi i les unitats d'aquest lot; continuen sent gates de les PR funcionals.
- **Següent feina general executable:** reexecutar aquest gate quan el propietari resolgui Billing & plans; ampliar la cobertura quan s'incorporin altres runners canònics; tornar a consultar propietaris i main abans de tocar cap component compartit.

| Estat | Aquest lot |
|---|---|
| DOCUMENTAT | Sí: abast, propietaris, dependències, proves i límits |
| IMPLEMENTAT | Workflow en branca pròpia i PR #308 |
| PROVAT | 86 comprovacions locals, 14 lints, actionlint |
| VERIFICAT | Només unitats/CLI/configuració; CI remota bloquejada per Billing & plans |
| DESPLEGAT | No |
| PENDENT | Revisió de PR #308 i Actions del HEAD final quan es resolgui Billing & plans; integracions funcionals fora d'abast |

## Fotografia de PR consultades

Metadades i llistes de fitxers llegides durant aquesta sessió. No substitueix el [triatge anterior](../04-auditories/pr-obertes-main-2026-10-09.md) ni el registre individual de cada UC. Refrescar abans de treballar: les branques es mouen mentre avança la coordinació.

| PR | Estat observat | Branca propietària | HEAD consultat |
|---|---|---|---|
| [#288](https://github.com/orgmeriemprismacat-del/verifactu/pull/288) | DRAFT | `integration/uc019-usoc-decision-serialization-2026-10-09` | `98a5c8123c2f` |
| [#200](https://github.com/orgmeriemprismacat-del/verifactu/pull/200) | OBERTA | `docs/uc020-auditoria-integrada-2026-10-06` | `b2ef43d2c3f5` |
| [#143](https://github.com/orgmeriemprismacat-del/verifactu/pull/143) | OBERTA | `audit/uc-019-2026-10-03` | `38f82185bf5e` |
| [#160](https://github.com/orgmeriemprismacat-del/verifactu/pull/160) | DRAFT | `audit/uc-018-revalidacio-2026-10-04-v2` | `ca6bfd109939` |
| [#170](https://github.com/orgmeriemprismacat-del/verifactu/pull/170) | DRAFT | `audit/uc-022-2026-10-04-current-main` | `03114c98a626` |
| [#271](https://github.com/orgmeriemprismacat-del/verifactu/pull/271) | DRAFT | `integration/uc015-gp2-browser-pack-group-on-main-2026-10-09` | `9844c88b4090` |
| [#267](https://github.com/orgmeriemprismacat-del/verifactu/pull/267) | DRAFT | `fix/redsys-callback-worker-fencing-targeted-2026-10-08` | `c389be5e06c7` |
| [#174](https://github.com/orgmeriemprismacat-del/verifactu/pull/174) | OBERTA | `audit/uc-024-2026-10-03` | `7fb7b7e94928` |
| [#242](https://github.com/orgmeriemprismacat-del/verifactu/pull/242) | DRAFT | `fix/uc-002-payment-workspace-cutover-2026-10-08` | `6442f447d50a` |
| [#229](https://github.com/orgmeriemprismacat-del/verifactu/pull/229) | DRAFT | `integration/uc-001-delivery-candidate-2026-10-08` | `39cdc906581f` |
| [#216](https://github.com/orgmeriemprismacat-del/verifactu/pull/216) | DRAFT | `audit/uc015-sec-015-02-2026-10-08` | `320e8b3cc401` |
| [#227](https://github.com/orgmeriemprismacat-del/verifactu/pull/227) | DRAFT | `fix/uc-014-p1-boundary-hardening-2026-10-08` | `b7742a424aed` |
| [#240](https://github.com/orgmeriemprismacat-del/verifactu/pull/240) | DRAFT | `fix/uc-016-group-commercial-payments-2026-10-08` | `6b9084656798` |
| [#236](https://github.com/orgmeriemprismacat-del/verifactu/pull/236) | DRAFT | `fix/uc-008-preproduction-boundary-final-2026-10-08` | `9ea52829f4b9` |
| [#234](https://github.com/orgmeriemprismacat-del/verifactu/pull/234) | DRAFT | `feat/uc-016ab-postissue-2026-10-07` | `e35b744c61de` |
| [#224](https://github.com/orgmeriemprismacat-del/verifactu/pull/224) | DRAFT | `fix/uc-012-entrega-2026-10-08` | `1de72fc81b3e` |
| [#223](https://github.com/orgmeriemprismacat-del/verifactu/pull/223) | OBERTA | `audit/uc-013-tancament-2026-10-08` | `493f911e424b` |
| [#222](https://github.com/orgmeriemprismacat-del/verifactu/pull/222) | DRAFT | `audit/uc-011-close-gaps-2026-10-08` | `25dc437a2fd9` |
| [#221](https://github.com/orgmeriemprismacat-del/verifactu/pull/221) | DRAFT | `audit/uc-004-tancament-2026-10-08` | `798314a85562` |
| [#219](https://github.com/orgmeriemprismacat-del/verifactu/pull/219) | DRAFT | `audit/uc-007-tancament-2026-10-08` | `76b56becc96b` |
| [#218](https://github.com/orgmeriemprismacat-del/verifactu/pull/218) | OBERTA | `audit/uc-005-gaps-2026-10-08` | `e6d16eb4383e` |
| [#217](https://github.com/orgmeriemprismacat-del/verifactu/pull/217) | DRAFT | `audit/uc-006-reconciliada-2026-10-08` | `92c232a06dbc` |
| [#215](https://github.com/orgmeriemprismacat-del/verifactu/pull/215) | DRAFT | `audit/uc-002-closeout-2026-10-07` | `bbe8538b42bb` |
| [#213](https://github.com/orgmeriemprismacat-del/verifactu/pull/213) | DRAFT | `audit/uc-009-completar-pendents-2026-10-08` | `9a583db69eea` |
| [#212](https://github.com/orgmeriemprismacat-del/verifactu/pull/212) | DRAFT | `audit/uc-010-tancament-2026-10-08` | `f0557e789adb` |
| [#211](https://github.com/orgmeriemprismacat-del/verifactu/pull/211) | DRAFT | `audit/uc-003-2026-10-07-delivery` | `0dad7c5fafd7` |
| [#210](https://github.com/orgmeriemprismacat-del/verifactu/pull/210) | DRAFT | `fix/uc-016-sif-checkout-2026-10-07` | `355c5f6879d6` |
| [#209](https://github.com/orgmeriemprismacat-del/verifactu/pull/209) | DRAFT | `audit/uc-003-2026-10-07-current-main` | `4bcb7e51bae1` |
| [#156](https://github.com/orgmeriemprismacat-del/verifactu/pull/156) | OBERTA | `audit/uc-003-2026-10-04-rebased` | `d254a2e569a8` |
| [#180](https://github.com/orgmeriemprismacat-del/verifactu/pull/180) | DRAFT | `fix/aeat-compliance-mapper-documents-2026-10-04` | `7701368e9783` |
| [#166](https://github.com/orgmeriemprismacat-del/verifactu/pull/166) | OBERTA | `audit/uc-004-revalidacio-v2-2026-10-04` | `c85b6ea14abe` |
| [#152](https://github.com/orgmeriemprismacat-del/verifactu/pull/152) | OBERTA | `audit/uc-013-tancament-2026-10-04-v2` | `d8ba9f9074f1` |
| [#144](https://github.com/orgmeriemprismacat-del/verifactu/pull/144) | OBERTA | `audit/uc-021-2026-10-03` | `7388f77d00d0` |
| [#147](https://github.com/orgmeriemprismacat-del/verifactu/pull/147) | OBERTA | `audit/uc-016-2026-10-03` | `2d13fb1226f0` |
| [#140](https://github.com/orgmeriemprismacat-del/verifactu/pull/140) | DRAFT | `audit/uc-012-2026-10-03` | `76a57daf4680` |

## Represa: transport web i diagnòstic UC-111 sobre c34e0aa4a

Consultades les 45 PR obertes i les seves llistes de fitxers; només #308 toca el workflow nou. Reutilitzat el worktree net de la branca pròpia. Incorporats els dos commits nous de main: `291b79cef` (auditoria SMTP UC-111) i `c34e0aa4a` (transport frontend UC-108). Les dues PR funcionals #290 i #293 continuen separades; no s'integren canvis de handler o de DS_ORDER en aquest lot.

El workflow prepara Node.js 22 i invoca ara `bash web/tests/run_uc108_transport_checks.sh`, que inclou la validació PHP anterior i les 10 comprovacions estàtiques del frontend. No es dupliquen assercions en un segon runner.

**Execució local completa:** Windows + Git Bash, PHP 8.4.22, Node 22.17.1; lint dels 15 PHP, `run-uc001-boundary.sh` (53), `run-uc002-tombstones.sh` (4), `run_uc108_transport_checks.sh` (10 comprovacions de font + 20 assercions PHP; també sintaxi de 3 JS), `uc111-decision-request-memo-unit-test.php` (9). **96 comprovacions correctes, 0 fallades; actionlint 1.7.12 correcte.** Les 10 noves són proves estàtiques de transport, no proves de navegador.

Executat també, separadament de la suite verda, `php intranet/tests/uc111-secretaria-side-effects-audit.php` sobre el checkout complet: `NO_GO_CONFIRMED`, `safe_for_cutover=false`, `runtime_proof=false`; `--require-safe` retorna **1**, tal com exigeix el gate de bloqueig. Confirmada per anàlisi estàtica la seqüència mutació legacy → SMTP → projecció SIF; no s'ha executat cap SQL, correu ni HTTP. Aquest resultat **manté el bloqueig funcional de #290** i no es compta com una prova d'integració superada.

Els `source_sha` del verificador corresponen als bytes del checkout Windows (CRLF), no als blobs Git. Referències canòniques contrastades amb `git rev-parse HEAD:<ruta>`: `Intranet.php` = `daf685915414f923cec6becf07a20b127d52ee2f`, `MailSMTPComvive.php` = `d21b85ae7b96a945ef534573ba8cf1b87ebf1c76`, handler = `98c90c8ff7ec142a0ede3ceb8ec839ced99dc36d`.

**Següent lot general identificat i separat:** el guard d'original pot retornar 0 si falla `git diff` dins la substitució de procés. Reproducció local amb `git diff` injectat retornant 42: missatge `OK` i sortida 0. Cap PR oberta consultada toca el guard, les seves proves ni el workflow. Cal corregir el comportament davant l'error i connectar les regressions a CI; no tocar `original/`.
