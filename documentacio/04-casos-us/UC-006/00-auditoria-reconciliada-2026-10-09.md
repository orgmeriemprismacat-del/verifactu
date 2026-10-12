# UC-006 — Auditoria reconciliada sobre main (09-10-2026)

> **Nota 12/10/2026:** l'avís següent recupera una revalidació històrica de #656. #655 ja consta fusionada; consultar els estats actuals abans de reutilitzar els pendents del tall antic. No acredita E2E ni desplegament.

> **AVÍS DE VIGÈNCIA (11/10/2026):** Aquest document descriu una baseline històrica i conserva les troballes de la data del seu títol. Les frases «l'executor econòmic no existeix a main», «`ECONOMIC_PENDING`/acció `economic_complete` només #217», «migracions només PR» i les corresponents etiquetes `ACTUAL/FINAL` **han quedat superades** per codi present a `main@2dcee01273b6525941218bbf787ad373ee3d2eb1`. Abans de concloure sobre UC-006, llegir la [revalidació del HEAD de l'11/10](07-revalidacio-baseline-main-2026-10-11.md). Implementat a main no vol dir provat, verificat ni desplegat. L'auditoria històrica es conserva íntegra.

> **Estat:** AUDITORIA ESTÀTICA PARCIAL / NO APTE PER MERGE FUNCIONAL NI DESPLEGAMENT. **Tall de main:** `6912af0207c4125d2244aacb022a9bba4e628d25`. Branca de codi candidat: `audit/uc-006-reconciliada-2026-10-08@92c232a06dbc3f8ca504b4afbc281e79dd043251` (PR [#217](https://github.com/orgmeriemprismacat-del/verifactu/pull/217), **draft**, divergent). L'auditoria ha estat feta mitjançant lectura estàtica del repositori; no constitueix execució de proves, desplegament ni inspecció de producció.

## 1. Abast i definició

UC-006 és el **cas mare de decisió econòmica**: determinar i registrar, segons la baixa d'inscripció, el canvi de curs o una altra operació comercial, un `RETURN`/refund, `CREDIT` (saldo), `COMPENSATE` (traspàs o aplicació de saldo), `PARTIAL`, `NO_RETURN` o `PENDING`, amb evidència de titularitat, procedència de fons i efecte fiscal independent. Les especialitzacions històriques són UC-028 (devolució), UC-029 (saldo) i UC-029a (compensació); dependències: UC-005/074 per classificació/execució fiscal i UC-026/071 canvi curs, UC-027/072 baixa. No es pot entendre UC-006 com un endpoint únic ni identificar 'econòmic completat' amb 'acadèmic completat'.

La fitxa v2.2 i els UML de la branca #217 estan sota `documentacio/06-fitxes-funcionals/uc-006.md` i `documentacio/07-uml-integrat/uc-006-*`. A `main` aquests artefactes **històrics, encara no validats contra main**, resideixen a `documentacio-pendent-validacio/`. No traslladar-los a `documentacio/` en bloc. Aquesta fitxa és una nova baseline limitada a les fonts realment contrastades.

## 2. Quatre estats diferenciats

| Superfície o contracte | ORIGINAL immutable | ACTUAL PRODUCCIÓ | DESENVOLUPAT comprovat | FINAL objectiu |
|---|---|---|---|---|
| Baixa, `confirmacioBaixa_DonarBaixa.php` | `original/intranet/ajax/alumnes/`; invocació amb `$_GET` del mètode `confirmaBaixa_modalDonarBaixa`; blob `d1d6e2c7dcb756f376599d837e2e9f2d79b33fb2` | **NO VERIFICAT** | `codi-drive/intranet-actual/ajax/alumnes/sifBaixa.php` blob `1bcca5256482c501106c5d4cd7c158955a11ce40` i `confirmacioBaixaSif_DonarBaixa.php` blob `ac48cd23ed0a8f4ed95a74a064d4650c6c3abf9a` a main; POST, CSRF, autorització i trucada SIF en els fluxos examinats; mateixa còpia a #217 | Adaptador intranet únic sota `intranet/`, només després de comparació de consumidors; economia canònica abans de Moodle/baixa acadèmica |
| Canvi de curs, `realitzarCanviCurs_CanviCurs.php` | `original/intranet/ajax/alumnes/`, blob `8c597b8472d55f4d365616691df91f634ce9447a`; `GET` i crida directa a `Intranet::realitzarCanviCurs_modalCanviCurs` | **NO VERIFICAT** | Còpia main `codi-drive/intranet-actual/ajax/alumnes/realitzarCanviCurs_CanviCurs.php` blob `88525cee65d18c2233b9c02f6d6424449fc6a8dc`; #217 blob `9230ed71caee0e2a307fa32394cc0c250dede2c6` introdueix reserva destí i pas econòmic abans de l'acadèmic | Adaptador `intranet/` amb POST, autorització i CSRF + relectura servidor, staging recuperable, finalització acadèmica només després de commit econòmic |
| Servei de canvi curs | No aplica a SIF creat de nou | **NO VERIFICAT** | `sif/src/Service/CourseChangeCommandService.php`: main blob `540ca6be663b9806574c5f0c41702fd726da5516`, #217 `26a04ef003c507898bd1063d83589762f5b6deb2` | Estat `FISCAL_PENDING → ECONOMIC_PENDING → ACADEMIC_PENDING` només quan les proves i la compatibilitat del SIF quedin acreditades |
| Execució econòmica de canvi curs | No aplica | **NO VERIFICAT** | **No existeix a main** `CourseChangeEconomicExecutionService.php`; #217 la introdueix, blob `20c920879653da7abd1eb36ebb72358988fb884e` | `PLANNED → COMMITTED` exclusivament després del moviment real, amb compensacions i recovery |
| Execució de baixa al SIF | No aplica | **NO VERIFICAT** | A main i #217 `sif/src/Service/EnrollmentCancellationExecutionService.php`, mateix blob `10e47b3ab0cd991c7344aeb3b7337e21dfa426ef`; relectura del snapshot, decisions i transacció econòmica | Revalidació de snapshot/actor/evidència de refund, un sol consum del dret i recuperació acadèmica |
| Registre de saldo/compensació/refund | No aplica | **NO VERIFICAT** | Serveis SIF `CreditBalanceService`, `ManualRefundService`, `EnrollmentFundMovementRepository`; la versió #217 hi afegeix controls/procedència; no s'ha validat tot l'arbre d'escriptures | Comptabilitat econòmica transaccional, sense doble atribució, amb relació immutable a l'origen |

**Important:** `original/` **no** equival a producció. `codi-drive/` és un contrast de procedència, **no** una ruta definitiva. Ni `main` ni cap PR acrediten desplegament.

## 3. Troballes reproduïbles contra el codi

| ID | Severitat | Font i línies (blobs anteriors) | Troballa | Acció |
|---|---|---|---|---|
| U006-P1-01 | **P1** | `sif/src/Service/CourseChangeCommandService.php` **main** `confirm()` L38–168: L71 selecciona directament `ACADEMIC_PENDING` si no cal fiscal; L134–147 grava moviments i L148–151 marca fase `ECONOMIC=COMMITTED`. | La fase econòmica es marca completada en el command sense executar els moviments econòmics planificats. En #217 L104–107 crea `ECONOMIC_PENDING`, L172–194 grava `PLANNED`, L500+ exposa `completeEconomic`. | Integració funcional **bloquejada** fins a conciliació amb main i altres PR, migracions/proves MySQL i verificació fiscal. No cherry-pick indiscriminat. |
| U006-P1-02 | **P1** | `sif/src/Service/CourseChangeEconomicExecutionService.php` #217 L23–196; absent a main. | Candidat materialitza transfer/saldo/refund/aplicació, revalida procedència i fa `markEconomicMovementCommitted` després de l'efecte canònic. | Repassar transaccions, locks, cobraments externs, refund i fal·lides parcials abans de promoure. |
| U006-P1-03 | **P1** | `sif/database/migrations/2026_10_08_000001_...sql`, `000002_...sql`, `000003_...sql`, només PR #217. | L'estat `ECONOMIC_PENDING`, la taula `enrollment_fund_movement_provenance` i les referències de prova fiscal exigeixen migracions coordinades; cap prova de migració aplicada a entorn real. | Provar ordre, reversibilitat procedimental, claus foranes i migració de dades amb MySQL compatible abans de merge. |
| U006-P1-04 | **P1** | PR #217: descripció i servei `executeRefund` (auditoria prèvia). | Refund de Redsys no es pot donar per confirmat sense evidència autoritativa del proveïdor; el criteri de `refund_confirmed` manual no és verificació Redsys. | Bloqueig fail-closed; integrar font verificadora/conciliació externa per canal. |
| U006-P1-05 | **P1** | PR #217 i dependència documentada UC-074. | Consum d'evidència fiscal de rectificació no substitueix productor/classificador fiscal; manca la cadena validada UC-074/005 per desbloquejar determinats canvis. | Mantenir `FISCAL_PENDING` i no executar canvis associats sense evidència fiscal vàlida. |
| U006-P2-01 | P2 | `.github/workflows/uc006-sif-checks.yml` a main, blob `b16c1c8aea6c9b93b1580d5eff3643293c776150`, paths L1–21. | Workflows encara observen antigues rutes `documentacio/06-fitxes-funcionals` i `07-uml-integrat`, no `documentacio/04-casos-us/UC-006`. | Actualitzar filtres quan es resolgui l'estratègia CI compartida; no fer-ho solapant altres UC sense coordinació. |
| U006-P2-02 | P2 | `codi-drive/intranet-actual/ajax/alumnes/realitzarCanviCurs_CanviCurs.php` main L238, L266–274, L368–406; #217 L324, L352–360, L470–509. | POST/CSRF/permís i fingerprint ja presents a main; #217 amplia la fase econòmica. No duplicar el port d'aquestes defenses. | Trasllat selectiu a `intranet/` només quan estigui clara la cadena d'includes/JS/consumidors. |

## 4. Conflictes i traçabilitat entre PR

- PR [#217](https://github.com/orgmeriemprismacat-del/verifactu/pull/217): **42 paths canviats**, `main` antic `8beb42d9582febcaacebf6aea1b50a69f8478c92`; `HEAD=92c232a...`, draft, `mergeable=false`. Comparació inicial al main `eda2f15...`: 215 ahead / 193 behind; main ja ha continuat avançant mentre s'audita. Cal tornar a comparar en el moment d'integrar.
- PR [#223](https://github.com/orgmeriemprismacat-del/verifactu/pull/223) UC-013: solapa directament `codi-drive/intranet-actual/Intranet.php`, endpoint canvi curs, `sif/config/sif.php`, `EnrollmentFundMovementRepository.php`, i proves de boundary. **No editar aquests paths sense comparar patches.**
- PR [#234](https://github.com/orgmeriemprismacat-del/verifactu/pull/234) UC-016A/B: solapa `sif/config/sif.php`, `EnrollmentFundMovementRepository.php` i entorn de baixa. Cal revisar invariants de dret econòmic compartit.
- PR [#218](https://github.com/orgmeriemprismacat-del/verifactu/pull/218) UC-005 i [#229](https://github.com/orgmeriemprismacat-del/verifactu/pull/229) UC-001: comparteixen `sif/config/sif.php`. Coordinar polítiques fiscals/autorització amb codis ja integrats.
- L'auditoria documental nova d'UC-006 s'aïlla en una branca de `main` contemporani i **no** rebaseja ni reescriu #217.

## 5. Política d'arxius

- **Conservar intactes:** `original/`, `documentacio-pendent-validacio/`, `codi-drive/` com a evidència de procedència. `sif/` no es duplica ni es trasllada.
- **Candidats a `intranet/`, no traslladats:** adaptadors PHP `sifBaixa.php`, `confirmacioBaixaSif_DonarBaixa.php`, `realitzarCanviCurs_CanviCurs.php`, `sifCanviCursPreview.php`; JS `alumnes-baixa-sif.js`, `alumnes-canvi-curs-sif.js`; dependències `SifInternalApiClient.php` i `Intranet.php`. Per cada candidat comparar original + main + PR, includes, pàgina shell, assets, endpoints, tests i desplegament. No copiar `Intranet.php` sencer.
- **Cap nou duplicat** a `web/`, `intranet-alumne/` o `intranet-tutor/` sense evidència de consumidor propi.
- **Nous fitxers d'aquesta branca:** només documentació auditada sota `documentacio/04-casos-us/UC-006/`. No s'ha efectuat cap canvi executable ni moviment de codi.

## 6. Proves i estat

**Execució CI observada:** commit PR #217 `92c232a...`, workflow `UC-006 SIF economic flow checks` run [37808891351](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37808891351) amb conclusió `failure`; job `uc006-tests` `failure`, sense passos detallats disponibles a la resposta de GitHub. Això **no** prova ni fallada funcional ni tests superats. El mateix commit mostra diverses suites CI amb `failure`. No s'ha executat MySQL, suite PHP, navegador ni preproducció en aquesta auditoria. No hi ha manifest de deployed SHA.

**Criteri d'acceptació mínim:** estabilitzar PR a main actual, resoldre interseccions amb #223/#234, completar productor fiscal UC-074 i prova real de refund, executar migracions en BD de prova, suite unitària + integració i E2E baixa/canvi, simular fallida després de commit SIF abans de Moodle, enregistrar timestamps, entorn, SHA i resultats. `PRODUCCIÓ=NO VERIFICAT` fins a evidència independent.

## 7. Fonts congelades per revisar

- Original canvi curs: `original/intranet/ajax/alumnes/realitzarCanviCurs_CanviCurs.php@8c597b8472d55f4d365616691df91f634ce9447a`, L1–50.
- Original baixa: `original/intranet/ajax/alumnes/confirmacioBaixa_DonarBaixa.php@d1d6e2c7dcb756f376599d837e2e9f2d79b33fb2`, L1–45.
- SIF main: `CourseChangeCommandService.php@540ca6be663b9806574c5f0c41702fd726da5516`, `EnrollmentCancellationExecutionService.php@10e47b3ab0cd991c7344aeb3b7337e21dfa426ef`.
- SIF #217: `CourseChangeCommandService.php@26a04ef003c507898bd1063d83589762f5b6deb2`, `CourseChangeEconomicExecutionService.php@20c920879653da7abd1eb36ebb72358988fb884e`.
- Inventari/UML històric: `documentacio-pendent-validacio/07-uml-integrat/uc-006-*` a main; versió de treball #217 `documentacio/07-uml-integrat/uc-006-*` (no homologada).
