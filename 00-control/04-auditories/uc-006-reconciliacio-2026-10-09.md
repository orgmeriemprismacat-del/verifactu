# UC-006 — Punt de control per al Codex general (09-10-2026)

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
