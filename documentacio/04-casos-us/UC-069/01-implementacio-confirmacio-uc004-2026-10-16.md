# UC-069 — Implementació efectiva acotada: confirmació d'operador abans d'emetre UC-004

**Data:** 2026-10-16  
**Estat:** codi executable **EN BRANCA #944**, no integrat a main, no desplegat. No s'activa UC-004 ni es retira el 503 existent. La UC-069 general segueix **PARCIAL / NO-GO**.
**Baseline llegit abans del lot:** main `ef5b841bb1c6ae5a734bf4e6fd6fdaed95e86be1`; l'auditoria inicial #944 era sobre `e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7`. Main pot avançar: verificar els SHA abans d'integrar.
**Decisió:** DEC-UC069-CONFIRM-2026-10-16-01. La pàgina independent no és obligatòria si el checkout ja fa confirmació equivalent; no s'ha retirat cap pas existent.

## Recorregut desenvolupat (només INTRANET → SIF, UC-004)

1. Pantalla `intranet/js/alumnes-genera-factura-abans-pagar.js`: mostra receptor, adreça, CP, població, província si és disponible, país, contacte, línies, imports i classificació de la preview **rebuda del SIF**. Checkbox explícita de revisió; canviar la selecció o reconstruir la preview elimina l'acceptació anterior. L'ús de `.text()` evita interpretar camps fiscals com a HTML.
2. El proxy `intranet/ajax/alumnes/sifFacturaAbansPagar.php` continua amb **503 deliberat**. En una futura activació, sessió, permís, CSRF i adaptador signat `SifInternalApiClient` ja separen actor d'entrada; no s'han eliminat guards ni obert un endpoint nou.
3. `sif/public/api/factures/before-payment.php`: autenticació HMAC i `InternalInvoiceBeforePaymentScopeResolver` preexistents; ara es transmet al command context el **rol concret** que ha superat el permís d'escriptura i el request ID autèntic, mai els proposats pel navegador.
4. `InvoiceBeforePaymentCommandService::confirm()` reconstrueix tota l'operació al servidor, compara hash actual amb fingerprint de preview, exigeix receptor fiscal mínim (name/nif/address/city/country) i actor/rol, i crea el rebut intern d'acceptació abans de trucar a emissió. No adopta imports ni receptor del client.
5. `InvoiceBeforePaymentService` delega el `beforeCommit` al `InvoiceService::issueInvoice()` ja integrat. La nova `InvoiceBeforePaymentFiscalConfirmationRepository` executa **dins la mateixa transacció** l'alta `billing_profile_history` SUBJECT_TYPE=FACTURA / SUBJECT_ID=UUID_FACTURA / VERSION_NO=1, snapshot JSON complet i hash canònic, més `sif_audit_event` amb actor, rol, correlació, UUID, versió i digest. No crea ni marca un pagament ni modifica el hash fiscal.
6. Si no es pot registrar l'evidència, la transacció fiscal falla; no hi ha camí alternatiu de facturació al legacy. Reintent idèntic: compara versió i digest existents, sense segona acceptació; reintent d'una factura vella sense evidència: conflicte/revisió, **no** acceptació retroactiva. El PDF/outbox posterior manté la seva recuperació pròpia, sense reemetre factura.
7. `InvoiceBeforePaymentLegacyPreparationService` exposa el domicili de l'entitat (no el de l'alumne) a la preview; la classificació `EXEMPT + E1` segueix el builder UC-004 existent i no es revisa fiscalment en aquest lot.

## Fitxers i procedència

| Path | Classificació | Motiu |
| --- | --- | --- |
| `sif/src/Service/InvoiceBeforePaymentFiscalConfirmation.php` | NOU / ADAPTAT | Verifica actor, rol, dades i fingerprint autoritatiu |
| `sif/src/Repository/InvoiceBeforePaymentFiscalConfirmationRepository.php` | NOU / ADAPTAT | Writer atòmic i comparació de replay, no escriptura legacy |
| `sif/src/Service/InvoiceBeforePaymentCommandService.php` | ADAPTAT | Només punt de confirmació UC-004 |
| `sif/src/Service/InvoiceBeforePaymentService.php` | ADAPTAT | Passa callback transaccional, no canvia idempotència |
| `sif/public/api/factures/before-payment.php` i `sif/src/Service/InternalInvoiceBeforePaymentScopeResolver.php` | ADAPTATS | Procedència de rol autoritzat, no escollit al client |
| `sif/src/Service/InvoiceBeforePaymentLegacyPreparationService.php` | ADAPTAT | Preview fiscal de receptor ampliada |
| `intranet/js/alumnes-genera-factura-abans-pagar.js` | ADAPTAT | Consentiment explícit i dades visibles |
| `sif/tests/run-uc069-confirmation-no-db.php` i proves UC-004/resolver | NOU/ADAPTADES | Regressions sense BD i expectatives MySQL |
| `intranet/ajax/alumnes/sifFacturaAbansPagar.php` i `intranet/alumnes-genera-factura-abans-pagar.php` | SUBSTITUÏTS / 503 CONSERVAT | No restaurar l'entrada legacy sense GO |
| `codi-drive/intranet-actual/js/alumnes-genera-factura-abans-pagar.js` | FONT DE CONTRAST | SHA blob `b801e84a6629e676c3d324e3f38c147182fba266`, no s'ha sobreescrit el JS canònic amb la còpia |
| `codi-drive/intranet-actual/ajax/alumnes/sifFacturaAbansPagar.php` | FONT DE CONTRAST | SHA blob `11bd88665214e41d3aa16d03608e12311fe7c60c`; no és l'endpoint desplegable |
| `codi-drive/intranet-actual/alumnes-genera-factura-abans-pagar.php` | FONT DE CONTRAST | SHA blob `e3cc579fab0baaa30196362c03fa769c3b404320`; no recuperar els assets absoluts de PROD |
| `original/intranet/alumnes-factura.php` | HISTÒRIC / NO PROMOCIONAT | És consulta/factures antiga, no font de confirmació fiscal nova |

La diferència amb `codi-drive` és esperada: el SIF canònic integra token/CSRF/snapshot/reintents i gates nous. No s'han comparat exhaustivament **tots** els paths d'original, i no se'n dedueix cap absència funcional universal.

## Proves i garanties

- **PASS local real, PHP 8.4.24, no DB:** `php sif/tests/run-uc069-confirmation-no-db.php` — **7 PASS / 0 FAIL** en un arbre selectiu amb dos fitxers de producció amb Git blob verificat i dependències de suport de PHP. Rebut vàlid, camp fiscal/total canviat, hash alterat, manca de rol, manca de domicili, canal indegut i factura no identificada.
- **PASS lint local PHP:** fitxers purs nous i runner; no equivalent a lint de tots els fitxers del repositori.
- **PASS sintaxi JS:** parse del blob canònic actualitzat amb compilador JS (sense executar DOM/HTTP).
- **NO EXECUTAT:** suite de MySQL `sif/tests/Integration/InvoiceBeforePaymentCommandServiceTest.php` ampliada amb 1 perfil/1 auditoria en confirm + replay, locks concurrents, HTTP real, CSRF/sessió navegador, Redis/Redsys, PDF, QR, AEAT, SMTP, PRE/PROD i verificació de hosting. No s'ha fet migració de BD ni s'ha canviat el 503.
- **Prerequisit de BD posteriors:** `billing_profile_history` i `sif_audit_event` han d'existir a l'entorn fiscal, segons `sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql`. **No executar** DDL sense permís.

## Dependències i límits reconeguts

- **UC-014 CURS WEB/PAY:** ja incorpora confirmació server-side en pas propi per PR #743, emmagatzemada a `redsys_payment_intent.SNAPSHOT_JSON`. No substituir-la per un checkbox ni eliminar-ne proteccions. La UI de comanda unificada de DEC-UC069 continua **NO IMPLEMENTADA**; PR #885 modifica rutes/front de curs i #945 enduriments de dades fiscals, per tant no competir-hi.
- **PACK/GRUP multireceptor:** PR #856 DRAFT té els guards i decisions pròpies; no s'ha duplicat ni s'ha declarat GO.
- **UC-128:** província/codi postal i obligatorietat detallada segons país i factura encara subjectes a política; no inventar província absent d'una fila d'entitat. La regla mínima actual valida explícitament nom, NIF, domicili, població i país. La normalització postal avançada no és prerequisit per a aquest desenvolupament.
- **UC-004:** l'entrada UI/proxy de l'entorn segueix a 503 i no s'ha desplegat; compatibilitat de reintents d'antics documents sense perfil confirmat requereix revisió humana.
- **Altres variants intranet:** UC-001 genèrica, rectificativa, USOC entitat i documents retrospectius no s'han declarat coberts per aquesta confirmació UC-004.

**Resultat:** codi **implementat en branca** per al subrecorregut d'operador UC-004; proves reals de persistència no executades; cap merge/deploy/FTP/BD/flags. UC-069 global **PARCIAL**.
