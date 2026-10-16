# UC-004 — Fitxa funcional i inventari contrastat

<!-- functional-review-139:2026-10-16 -->
> **Revisió funcional parcial 16/10/2026 · UC-004.** Emetre abans de cobrar no registra un cobrament. El servei preserva l'emissió ja confirmada si falla l'adaptador documental; un error de PDF no autoritza una segona factura.
> [Contrast, UML, fonts i criteri específic](revisio-funcional-2026-10-16.md). Tall `5693958af0e6f79311f35b75797d9f0b5db231cd`; no certifica totes les afirmacions de la fitxa ni proves/producció. Els estats antics es conserven com a antecedents del seu tall.
<!-- /functional-review-139 -->

**Base de lectura de codi:** `main@eda2f15fb6dc3bef8a3d78313e5f86b4d905e660`. Les línies corresponen als blobs d'aquest tall; es poden desplaçar en commits futurs. **No constitueix evidència de desplegament.**

## Identificació i resultat esperat

- **Nom:** emetre factura abans de cobrar.
- **Canal iniciador documentat:** intranet, ruta funcional `/alumnes/genera-factura-abans-pagar/`.
- **Actor:** personal autenticat de gestió amb permís funcional per editar i rol intern SIF autoritzat, no el navegador actuant com a emissor fiscal.
- **Objectiu:** seleccionar inscripcions i una entitat receptora, previsualitzar imports/identitat, confirmar sobre les dades reconsultades i emetre una única factura fiscal *sense* registrar cap cobrament inicial; qualsevol cobrament posterior s'ha d'assignar a aquest mateix `UUID_FACTURA`.
- **Postcondició satisfactòria al codi desenvolupat:** `factura`, `factura_linia`, `fact_rels`, `factura_registres`, cua fiscal i event operacional; cobertura UC-004 `INSCRIPCIO/ORIGIN`. Job documental després de la factura. La persistència exacta de cadascuna requereix DB test.
- **Excepcions exigides:** 401 sessió, 403 permís/CSRF o rol, 405 mètode, 400/422 dades, 409 fingerprint o cobertures incompatibles, 5xx indisponibilitat, fallada de document sense reemissió.
- **Restriccions:** imports i pagador determinats al servidor; `expected_fingerprint` d'un preview fresc; mateixa idempotència+mateix payload = reús; mateixa clau+payload incompatible = conflicte; prohibida mutació fiscal llegada directa.

## Inventari i diferències verificades

| Àmbit / acció | Font, SHA del blob i línies | Estat de codi | Decisió |
|---|---|---|---|
| Mutador ORIGINAL | `original/intranet/ajax/alumnes/generaFacturaElectronica_Factures.php` · `350ab3d75e2e81d22ee228fb47c5b44b65783d77` · 10–28 | El POST rep empresa, conceptes, preu, cursos i edicions i invoca `Intranet::generarFacturaElectronica_Alumnes`; en aquest fitxer no apareix guard CSRF ni SIF | Preservar intacte, **producció NO VERIFICADA** |
| Mutador a còpia de contrast | `codi-drive/intranet-actual/ajax/alumnes/generaFacturaElectronica_Factures.php` · `2367046254fcd9049928264056094cf62b3b6c8a` · 1–26 | Retorna HTTP 410 i missatge de retir del flux llegat | Conservar la còpia; comprovar deployment abans d'afirmar cutover |
| Pantalla JS | `codi-drive/intranet-actual/js/alumnes-genera-factura-abans-pagar.js` · `b801e84a6629e676c3d324e3f38c147182fba266` · 90–235, 249–293 | Cerca, selecció, preview, confirmació, token CSRF, invalidació de preview | Consumidor documentat; trasllat a `intranet/` pendent del mapping complet d'includes/assets |
| Bridge intranet | `codi-drive/intranet-actual/ajax/alumnes/sifFacturaAbansPagar.php` · `11bd88665214e41d3aa16d03608e12311fe7c60c` · 9–57, 61–140 | POST, sessió, CSRF, validació d'IDs/fingerprint i client SIF | Còpia identificada; no afirmar que estigui desplegada |
| Permís i CSRF | `codi-drive/intranet-actual/SifInvoiceBeforePaymentAccess.php` · `6f98c46908f708d0ba5c50ba26f5e74bf876b023` · 10–53, 63–94 | Resol actor/permís i valida token CSRF (TTL 7200 s) | Reutilitzar amb comprovat de dependències, no duplicar |
| API SIF | `sif/public/api/factures/before-payment.php` · `6601ecaccec85cd115fc6050c42df4582a203d40` · 31–68, 73–108, 125–169 | POST autenticat, scope de rol, contracte, accions preview/confirm, no exposa payload fiscal complet en preview | **IMPLEMENTAT a main**, no executat |
| Preparació | `sif/src/Service/InvoiceBeforePaymentLegacyPreparationService.php` · `98446f661b394bd540aea54cb3a70f63ffd6ce2a` · 19–40 | Recarrega selecció i receptor amb repositoris, munta input/payload i fingerprint | **IMPLEMENTAT a main** |
| Assemblatge | `sif/src/Service/InvoiceBeforePaymentServerPayloadAssembler.php` · `35b808f24dcd74948a10af263a43fa040633e739` · 9–19, 90–102, 131–163 | Línies, receptor, relacions INSCRIPCIO/ORIGIN, clau d'idempotència | **IMPLEMENTAT a main** |
| Preview/confirmació | `sif/src/Service/InvoiceBeforePaymentCommandService.php` · `169200baf8696d51069f5a38fe94477bea92450a` · 20–53, 56–70, 72–115 | Consulta autoritativa, guard preview específic, `hash_equals` del fingerprint, emissió posterior | **IMPLEMENTAT a main** |
| Factura abans de cobrar | `sif/src/Service/InvoiceBeforePaymentPayloadBuilder.php` · `fcf7e1bc0e7d574f3b9c5cd7dc9945eb3b36a2b3` · 9–29 | Rebutja `payment` inicial; marca `source_channel=INTRANET` i `emesa_abans_cobrament=1` | **IMPLEMENTAT a main** |
| Emissió i auditoria | `sif/src/Service/InvoiceService.php` · `4aeade7dd04290d1cb8fd815e40679f7f05cb52d` · 46–127, 404–504 | Idempotència, transacció, seqüència/cadena, claim UC-004, event auditat | **IMPLEMENTAT a main**; comprovar concurrència entre canals |
| Coverage UC-004 | `sif/src/Repository/InvoiceBeforePaymentCoverageRepository.php` · `1af44ed289cf7752a9e6c473a967b66c33cbe5fb` · 9–49, 51–91 | Claim per INSCRIPCIO/ORIGIN; **no** és model global EXCLUSIVE/ALLOCATED | **IMPLEMENTAT a main** |
| Esquema i backfill | `sif/database/migrations/2026_09_29_000009_guard_uc004_inscription_coverage.sql` · `12f5330d863d35d6ecdc3458aee01d2e7a6909c8` · 21–53 | UNIQUE (SOURCE_TYPE,SOURCE_ID), FK factura, INSERT de backfill | Migració **versionada**, aplicació i netedat de dades NO VERIFICADES |
| Cua document | `sif/src/Service/InvoiceBeforePaymentService.php` · `cd0fb0c788d0ee8dc1f9b702edbdb40a952550bf` · 16–46; `InvoiceBeforePaymentDocumentQueueService.php` · `50ea0e4d9872adfe58e6f1cf92e128a28003fc26` · 18–35 | Reús UUID; encola PDF per UUID+versió, error document independent | **IMPLEMENTAT a main** |
| Descàrrega compartida | `sif/public/api/documents/download.php` · `584c22ab6313b677feb7061a9becbbfc7903d2c7` · 53–107 | Descàrrega autenticada de document per `document_id` | **IMPLEMENTAT a main**, no equival a UI específica UC-004 |
| Polling/descàrrega específica UC-004 | PR #221: `sif/public/api/factures/before-payment-document.php` · `a34fc432814c2dbe9456793275465051197ba37f`; `codi-drive/intranet-actual/ajax/alumnes/sifFacturaAbansPagarDocument.php` · `032f785398f1ecbec7786fbc81d6a68dbbcf1e63` | Candidats a endpoint de scope UC-004; **no existeixen a main** en el tall revisat | Comparar/reforçar amb API documental comuna i validar abans de traslladar |
| Cobrament posterior | `sif/src/Service/InvoiceService.php` i components econòmics compartits amb UC-002/003 | Sense E2E intercanal executat en aquesta represa | **NO VERIFICAT** el recorregut complet pantalla→cobrament |

## Flux principal (DESENVOLUPAT segons fitxers versionats)

1. Accés a pantalla; sessió i permís funcional resolts, token CSRF.
2. Cerca i selecció d'inscripcions; elecció d'entitat receptora i observacions.
3. `preview` (POST navegador → bridge → API SIF). L'API reconsulta BD de web/intranet, assembla el payload i comprova coverage UC-004; torna línies, imports i fingerprint, **no** payload emissor editable.
4. `confirm` amb `expected_fingerprint`. Es repeteix la consulta; si difereix, conflicte sense emissió.
5. `InvoiceService::issueInvoice`: primer reús idempotent o, per factura nova, transacció amb graf fiscal, cobertura específica i event d'auditoria.
6. No crear cobrament inicial; crear/reutilitzar job documental sobre mateix `UUID_FACTURA`. La generació PDF/QR i la disponibilitat UI definitiva continuen necessitant prova de tot el recorregut.
7. Cobrament posterior en procés separat, assignat al **mateix UUID**; preproducció i proves intercanal pendents.

## Alternatives, riscos i advertiments fiscals

- Doble clic/reintent: mateix UUID quan la mateixa clau identifica el mateix payload, però cal **prova concurrent real**.
- Canvis de preu/identitat/selecció entre preview i confirm: conflicte per fingerprint.
- Font amb claim UC-004 preexistent: preview bloqueja; confirm té protecció transaccional. **No inferir que protegeix altres canals**.
- `InvoiceBeforePaymentPayloadBuilder::applyUc004ExemptionToBlock` (línies 55–76) assigna **E1 si `iva_regim=EXEMPT` i manca `exemption_reason`**; comprovar jurídica i fiscalment que el perfil aplicable a totes les operacions UC-004 és correcte abans d'acceptació, sense modificar-lo per suposició.
- Redsys fraccionat pot tenir diverses factures per una inscripció; una UNIQUE global sense model d'assignació/capacitat seria una regressió.
- El fitxer original no prova ni el comportament real desplegat ni la configuració de permisos fora del fitxer.
- No reemetre factura perquè una cua, renderització o custòdia PDF falli.

**Estat d'aquest document:** auditoria de codi estàtica contrastada parcial; **PROVES EXECUTADES: cap** en aquesta represa; **DESPLEGAMENT: no verificat**.
