# UC-006 — Punt de control per al Codex general (09-10-2026)

> **Nota 12/10/2026:** l'avís següent recupera una revalidació històrica de #656. #655 ja consta fusionada; consultar els estats actuals abans de reutilitzar els pendents del tall antic. No acredita E2E ni desplegament.

> **AVÍS DE VIGÈNCIA (11/10/2026):** les classificacions i estats de PR d'aquest punt de control són històrics. La [revalidació UC-006 a main](../../documentacio/04-casos-us/UC-006/07-revalidacio-baseline-main-2026-10-11.md) constata executor econòmic, `ECONOMIC_PENDING`, endpoint i migracions a `main`. Una PR tancada sense merge directe no és prova d'absència de codi. Proves MySQL/E2E/PRE i desplegament continuen no acreditats en aquesta revisió.

> **Actualització 10/10/2026, reentrada completa:** [#475](https://github.com/orgmeriemprismacat-del/verifactu/pull/475) (**DRAFT** sobre #470 → #465) porta a candidat el gate **T006-45**: consulta `MOTIU_BAIXA` de la inscripció origen per recuperar un únic `SIF_COURSE_CHANGE_COMPLETE:UUID`; comprova per HMAC `status(COMPLETED)`, `source_enrollment_id`, `target_enrollment_id`, `target_course` i `preview_fingerprint` persistits, i valida la projecció destí amb marcadors acadèmics i any/mes/curs abans de retornar `OK`. **No** recalcula el pagament ni obre efectes econòmics. Conserva els controls de sessió, CSRF, origen, rols i guard USOC. **Implementació candidata; tests PHP/MySQL/PRE i límit del guard USOC encara NO VERIFICATS**, no és un GO. Manté 45 escenaris definits.


> **Actualització 10/10/2026 — reintents després del commit econòmic:** [PR #465](https://github.com/orgmeriemprismacat-del/verifactu/pull/465) (**DRAFT** sobre #427) valida la signatura immutable de petició de 19 camps guardada a `DECISION_JSON.request_signature` i permet repetir `confirm` amb el mateix `IDEMPOTENCY_KEY` quan el saldo origen ja ha canviat, sense recomputar el preview; un payload diferent es rebutja amb 409. [PR #470](https://github.com/orgmeriemprismacat-del/verifactu/pull/470) (**DRAFT** sobre #465) exigeix evidència acadèmica llegada — origen, target, `SIF_EVENT` i `SIF_ACADEMIC_COMPLETE` — abans de retornar `OK` amb SIF `COMPLETED`. **Limitació P1 oberta:** el POST complet reconstrueix dades origen després que el legacy pugui haver-hi alterat `PAGAMENT`/`INSC CURS`; cal reentrada per event SIF autoritatiu que no repeteixi la previsualització. T006-43..45, **45 escenaris definits**, no executats. **NO-GO funcional** i no fusionar codi apilat fins a MySQL/CI/E2E i reconciliació amb `main`.


> **Actualització 10/10/2026 — SQL legacy P1, preval sobre els talls anteriors:** [#426](https://github.com/orgmeriemprismacat-del/verifactu/pull/426) (**DRAFT**) corregeix les consultes d'`OBS`/`INSCRIT` a `OBSERVACIONS`/`INSC CURS` en l'adaptador AJAX i substitueix `LIKE` per `LOCATE` literal als marcadors de reserva/finalització. [#427](https://github.com/orgmeriemprismacat-del/verifactu/pull/427) (**DRAFT**, sobre #426) corregeix els mateixos noms de columnes en `Intranet::projectarEconomiaCanviCursSif_modalCanviCurs` i `finalitzarCanviCursSif_modalCanviCurs`, amb estat inactiu `'0'` estricte. Contracte contrastat amb `codi-drive/intranet-actual/IntranetProva.php`. **T006-40..42**, catàleg acumulat **42 escenaris definits**, no executats a MySQL/PRE. **Integrades a main només les PR petites #377 (client), #400 (test de contracte) i #410 (runner)**. Les PR #217/#312/#361/#370/#426/#427 formen una cadena candidata pendent, sense sign-off ni desplegament. 

> **Actualització de control 09/10/2026 (PR #370 i #377):** la [PR #377](https://github.com/orgmeriemprismacat-del/verifactu/pull/377) està **MERGED a main** (`a139144c600c75b1153d17fe2a6de0cb599e785f`) i aporta al client **ja desenvolupat** `intranet/SifInternalApiClient.php` dos mètodes HMAC additius, sense activar l'endpoint del canvi de curs. La [PR #370](https://github.com/orgmeriemprismacat-del/verifactu/pull/370) continua **DRAFT** sobre #361 → #312 → #217 i només en staging SIF posa `inscripcions.FACTURA_RELACIONADA=NULL` per no heretar la factura d'origen; la consulta real `insertRegInscCanvi` és a `codi-drive/intranet-actual/IntranetProva.php`. Afegit **T006-39**, amb MySQL/CI/PRE i disponibilitat de NULL encara NO VERIFICATS. En traspassar l'adaptador a `intranet/`, reutilitzar el client #377, no duplicar-lo. **NO-GO de merge dels 4 PR funcionals #217/#312/#361/#370**.


> **Nou avanç, 09/10/2026 — reserva destí SIF:** [PR #361](https://github.com/orgmeriemprismacat-del/verifactu/pull/361) **DRAFT, no integrada**, apilada sobre #312 → #217, afegeix `target_reserve` HMAC i fixa `TARGET_ENROLLMENT_ID` **abans** del commit econòmic o finalització acadèmica. La intranet verifica l'única fila destí inactiva a BD web; SIF guarda el binding i bloqueja dos events actius amb el mateix target; retries amb mateix ID són idempotents, alternatives → 409. **Frontera de confiança:** SIF accepta l'atestació del backend intranet, no llegeix independentment la BD web. [Fitxa P04, seqüència i proves T006-33…T006-38](../../documentacio/04-casos-us/UC-006/06-reserva-desti-pre-commit-economic.md). **38 escenaris en total; cap test nou PHP/MySQL/E2E executat**. `main` encara no incorpora #217/#312/#361; NO-GO de funcionalitat, desplegament i trasllat de codi de `codi-drive`.


> **ESTAT VIGENT 09/10/2026 — preval sobre el tall històric:** [PR #303](https://github.com/orgmeriemprismacat-del/verifactu/pull/303) **MERGED a main** (commit `9691409823372435639b9878806d495a508a0d1f`, 7 fitxers només documentals). [PR #217](https://github.com/orgmeriemprismacat-del/verifactu/pull/217) **DRAFT, no integrada**: executor econòmic i migracions divergents. [PR #312](https://github.com/orgmeriemprismacat-del/verifactu/pull/312) **DRAFT, no integrada**: correcció d'atribució factura destí amb comprovació de `course_change_fiscal_effect.STATUS=VERIFIED` i UUID reemès exacte des del servei, sense paràmetre booleà del caller; diferència neta de **2 fitxers** respecte de #217 (`CourseChangeTargetInvoiceBindingService.php` i el seu test), head `5874606823df6f36a3477f9a88f925ee008541f3`. **32 escenaris de prova definits** (T006-01…T006-32), cap dels nous tests PHP/MySQL verificat. Producció NO VERIFICADA. **NO-GO d'integració funcional**.

## Tancament de la revisió del binder — paquet Codex

- [Document de la correcció actualitzat](../../documentacio/04-casos-us/UC-006/04-p1-vinculacio-factura-desti.md): rebutjar factures del mateix titular/import sense `fact_rels` o línia directa al target, tret que existeixi reemplaçament fiscal verificat i coincident al mateix event.
- Els dos tests nous estan a `sif/tests/Integration/CourseChangeTargetInvoiceBindingServiceTest.php` en la branca #312; no han estat executats. T006-31 comprova `PENDING`, UUID diferent i manca de prova; T006-32 reclama concurrència real i idempotència.
- El bloc «Segon avanç» inferior descriu la primera implementació amb 3 fitxers i bool; **està superat** per l'actual diff net de #312 de 2 fitxers. No traslladar aquella primera versió.
- Per integrar: provar #312 a la branca #217, extraure el canvi en un lot petit sobre `main` reconciliat amb UC-005/UC-013/UC-016, registrar evidència MySQL/CI i conservar `original/` immutable i `sif/` intacte de ruta.
- El writer legacy `Intranet::anularFactura()` (codi `codi-drive/`) encara genera factura negativa i actualitza pagaments amb dues connexions, sense rollback explícit observable: U006-P1-07 i T006-30 pendents. NO promoure aquest writer a `intranet/` com a flux definitiu sense tall SIF i pla de migració.


**Branca exclusiva de documentació:** `audit/uc-006-baseline-verificada-2026-10-09`. **Base:** `main@6912af0207c4125d2244aacb022a9bba4e628d25`. **Candidata funcional anterior:** [PR #217](https://github.com/orgmeriemprismacat-del/verifactu/pull/217), branca `audit/uc-006-reconciliada-2026-10-08@92c232a06dbc3f8ca504b4afbc281e79dd043251`, DRAFT i divergent. **Decisió:** NO MERGE de #217 fins a rebase/reconciliació selectiva i proves.

## Paquet actual

- `documentacio/04-casos-us/UC-006/00-auditoria-reconciliada-2026-10-09.md`: quatre estats, troballes P1/P2, evidències i criteris d'arxiu.
- `documentacio/04-casos-us/UC-006/01-fitxa-funcional-i-tracabilitat.md`: fluxos d'operació, actors, permisos i accions per pantalla, codis i proves.
- `documentacio/04-casos-us/UC-006/02-uml-actual-main-i-final-candidat.md`: diagrames classes, seqüència, activitats i estats separant main de #217.
- `documentacio/04-casos-us/UC-006/03-proves-evidencies-i-gates.md`: 18 proves pendents, CI failure sense detalls de passos, gates i no-go.

## Prioritat immediata

1. Reconstruir selectivament sobre el `main` del moment d'integrar el canvi `ECONOMIC_PENDING` i l'executor econòmic de #217 sense perdre diffs de #223 (UC-013) i #234 (UC-016A/B).
2. Verificar DDL, FK, saldo, procedència i idempotència; mantenir `original/` immutable i `codi-drive/` com a còpia de contrast.
3. Coordinar UC-074/UC-005 per evidència fiscal i font autoritativa de devolució Redsys. NO permetre baixa/canvi acadèmic abans del commit econòmic.
4. Fer funcionar runner/CI i obtenir logs reals; tests MySQL/concurrència/E2E/PRE amb SHA i evidències; producció NO VERIFICADA.
5. Només després: migrar selectivament adaptadors modificats a `intranet/`, revisar consumidors/assets, documentar ruta definitiva i preparar PR funcional petita. No traslladar `sif/`.

## Exclusió de feina d'aquest PR documental

No modifica PHP, JS, CSS, SQL, workflows o infraestructura; no arregla cap P1 executable; no afirma que els UML hagin estat verificats en runtime. Un merge documental no allibera cap bloqueig funcional ni autoritza un deploy.

## Segon avanç: P1 vinculació de factura de destí — 09/10/2026

- Troballa demostrada per lectura de `CourseChangeEconomicExecutionService::executeCreditCompensation` i `CourseChangeTargetInvoiceBindingService::bind` de #217: si no hi ha substitució fiscal, l'UUID de factura aportat podia crear un nou `fact_rels` només per coincidència de total i titular, sense atribució prèvia al target.
- **Codi corregit sense tocar #217:** [PR #312](https://github.com/orgmeriemprismacat-del/verifactu/pull/312), branca pròpia `fix/uc-006-invoice-provenance-2026-10-09`, apilada exclusivament sobre #217. Tres fitxers: executor, binding de factura destí i proves d'integració (2 tests nous). Commit final `7ac4de7bbf4590c765da7bd68a659ba3738471d2`.
- Sense substitució fiscal: només reusar `fact_rels` o línia directa de la inscripció destí; no crear nova atribució. Amb `UUID_FACTURA_REEMESA` verificat i concordant, es manté alta controlada de `fact_rels` sense alterar `factura_linia`.
- Evidència i gates T006-19…T006-24 a [documentació de troballa](../../documentacio/04-casos-us/UC-006/04-p1-vinculacio-factura-desti.md).
- **No merge**: tests PHP/MySQL no executats; CI de la PR #312 reporta failure sense passos de job disponibles. L'entorn local de treball no té còpia privada completa del repositori per passar el runner. No confondre test escrit amb test superat.
- Les PR #303 (documentació) i #312 (codi apilat sobre #217) estan obertes i DRAFT. No tocar main ni producció fins a validar i reconciliar.

## Tercer avanç: superfície «A TORNAR» i guard legacy — 09/10/2026

- Nova auditoria [P03 factures i anul·lació](../../documentacio/04-casos-us/UC-006/05-pantalla-factures-a-tornar-legacy.md). Les còpies `codi-drive/intranet-actual/js/alumnes-factura.js` i `ajax/alumnes/anularFactura_Factures.php` encara contenen modal «A TORNAR» i mutador `Intranet::anularFactura`. La UI suprimeix botons normals però l'endpoint existeix.
- `SifLegacyInvoiceMutationGuard::enabled()` té `SIF_BLOCK_LEGACY_INVOICE_MUTATIONS` com a opt-in (default `0`); **el valor de l'entorn desplegat és NO VERIFICAT**. En mode OFF el guard no consulta SIF. El codi del writer valida POST/sessió/same-origin/permís, però no mostra token CSRF de sessió explícit.
- **No canviar el writer ara:** compartit amb UC-005/007, i falten prova del flag, consumidor real i writes interns. Gates addicionals **T006-25…T006-29** a la fitxa P03.
- Escenaris de prova documentats ara: 30 (els 18 inicials + 6 de factura destí + 5 de flux legacy + T006-30 de fallada parcial de writer), **no pas 30 resultats superats**. PR #303 continua parcial/documental i DRAFT.

## Quart avanç: codi SQL real del writer — 09/10/2026

- Contrastat `codi-drive/intranet-actual/Intranet.php` a main, blob `daf685915414f923cec6becf07a20b127d52ee2f`, línies 15050–15405, amb les entrades `anularFactura_Factures.php`.
- **Efectes reals al codi:** `insertFacturaAut` insereix factura negativa; `updPayInscrByIdPag2`, `updPayInscr2`, `updDateInscr`, `updObsFact` i altres `UPDATE` modifiquen cobraments/inscripcions i observacions. La numeració `R + anyFiscal + (maxOrdre+1)` es calcula fora de la seqüència fiscal central.
- **Nou P1 condicional U006-P1-07:** no s'han identificat `begin_transaction/commit/rollback` al cos d'`Intranet::anularFactura`; hi ha dues connexions `ConnexioWeb` per packs/grups. En absència d'un mecanisme extern provat, una fallada intermèdia pot deixar escrits parcials i fer divergents SIF / legacy. **No és prova d'una fallada executada.**
- El nou pla de prova T006-30 exigeix injecció de fallada en BD aïllada entre INSERT de factura negativa i UPDATE de pagament, per confirmar la manca o existència de rollback; sense tocar dades productives.
- La fitxa P03 [05-pantalla-factures-a-tornar-legacy.md](../../documentacio/04-casos-us/UC-006/05-pantalla-factures-a-tornar-legacy.md) ara conté SQL/funcions/línies exactes. **Cap canvi de codi funcional** en el flux llegat per evitar col·lisió amb UC-005 i UC-007.
