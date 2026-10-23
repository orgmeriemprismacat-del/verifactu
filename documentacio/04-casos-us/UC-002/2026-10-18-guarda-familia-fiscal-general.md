# UC-002 — Denegació de cobraments genèrics sobre fonts fiscals especials

**18/10/2026 · PR propietària:** [#903](https://github.com/orgmeriemprismacat-del/verifactu/pull/903) (DRAFT / no fusionada). **Estat:** codi defensiu implementat en branca; proves locals parcials; entorn NO VERIFICAT.

## Defecte reproduït per lectura de codi

`SifPaymentWorkspace::decide` podia acabar en `REGISTER_PAYMENT` per a `flow_variant=PACK/GRUP/REGAL/USOC/EMPRESA_RESPONSABLE` quan no trobava `INSCRIPCIO` ordinària per atribuir. `routeForVariant()` retornava el nom de la UC específica, però `mutation_allowed=true` enviava igualment una comanda econòmica al writer genèric. L'API HMAC de `sif/public/api/payments/register.php` no imposava una verificació autoritativa universal de `fact_rels.SOURCE_TYPE` i `factura_linia.SOURCE_TYPE` per a la ruta INTRANET/MANUAL/TRANSFERENCIA.

Això contradiu el contracte existent del dossier `2026-10-16-canal-ordinari-i-repartiment.md`: el cobrament ordinari accepta només **INVOICE_PAYMENT** sobre factura/matrícula acreditades; les famílies PACK/GRUP/USOC/empresa/reclamació requereixen serveis propis. No s'aprova cap nova regla comercial o fiscal.

## Correccions publicades

1. **Decisió al workspace:** `intranet/SifPaymentWorkspace.php` (blob `74b6e478333b7e984db5c2ad5f66a3a1dcb7cac4`) deriva explícitament reclamacions a UC-024, PACK a UC-015, GRUP a UC-020, REGAL a UC-017, USOC a UC-013/111 i empresa responsable a UC-022/050. Variant desconeguda → `REVIEW_FISCAL_SOURCE`. Aquests resultats mantenen `mutation_allowed=false`; reclamacions es deriven abans d'aplicar l'excés de la factura ordinària. REDSYS i reassignacions preserven les seves rutes prioritàries.
2. **Adapter de detall:** `intranet/ajax/alumnes/mostrarModalInfoPag.php` manté **503** i, quan s'autoritzi el tall, assignarà `can_register_payment` només si rol editor, `read_integrity=true` i `flow_variant=CURS`; les famílies especials queden llegibles però no cobrables aquí.
3. **Interfície:** `intranet/js/alumnes-pagaments.js` (blob `db04bbac1e9349280082fc52d0f858895adff093`) desactiva el formulari genèric per famílies especials o desconegudes i mostra la UC de destinació amb sortida escapada. No introdueix un nou botó que faci un pagament al circuit específic.
4. **Frontera SIF autoritativa:** nou `sif/src/Service/Uc002ManualInvoiceScopeGuard.php` (blob `5509d4f5440f145fd071524d4ec157971995873a`), cridat **dins la transacció** `PaymentActionGateway` per `sif/public/api/payments/register.php`, abans de `PaymentService::registerPaymentInTransaction`. El control exigeix una única factura, assignació ordinària/fraccionada, font real INSCRIPCIO/CURS/COURSE a `fact_rels` i `factura_linia`, sota SELECT/FOR UPDATE. Cap font absent, desconeguda, mixta o especial autoritza el CHARGE. La font s'obté de MySQL SIF, no del navegador.
5. **No es modifica** `PaymentRepository`, `PaymentService`, els writers fiscals, el servei de reclamacions, el connector UC-023, ni el ledger de PACK/GRUP. Aquest gate no emet ni rectifica factures, no escriu fons i no crea SMTP.

## Proves distingides

**EXECUTAT PHP 8.4.24, fonts amb Git blob coincident:**
- `php sif/tests/run-uc002-manual-fiscal-scope-no-db.php` → **22 PASS / 0 FAIL** sobre PDO sintètic, 2 `php -l` PASS. Inclou famílies especials, combinacions mixtes, fonts inexistents i locks transaccionals declarats.
- Comprovació estàtica de l'API a GitHub: import i crida del guard **abans** de `registerPaymentInTransaction` sota callback transaccional, PASS.
- Funció de render del JS canònic executada directament en V8 amb dependències simulades: **11 PASS / 0 FAIL**, no navegador/DOM complet.

**ESCRIT, NO EXECUTAT en el checkout complet:** `php intranet/tests/uc002-special-family-routing-test.php` (16 casos) i `node intranet/tests/uc002-special-family-ui.test.cjs` (11 casos). La prova PHP requereix la classe completa del workspace; no convertir les 22 proves del servei SIF en resultats d'aquest runner. [Evidència amb resultats i límits](../../05-proves-i-evidencies/UC-002/2026-10-18-manual-fiscal-scope-guard-local.log).

**NO EXECUTAT:** MySQL real, bloquejos i reversions a dues connexions, integració de #929/#946, HMAC/sessió/CSRF post-503, proves de navegació, PDF/QR/SMTP/AEAT, build/deploy.

## Release i dependències

La correcció introdueix un fitxer PAY runtime addicional: `src/Service/Uc002ManualInvoiceScopeGuard.php`. El gate de `sif/tests/run-uc002-release-contract-no-db.php` passa d'exigir **13 a 14** paths propis de #903. **SUPERADA PER aquest canvi** la xifra històrica de 13 del dossier del 17/10. L'única PR propietària del manifest `sif/config/pay-domain-deployment.json` continua sent #976: aquest lot **no modifica** el manifest compartit, no construeix cap release i manté els 503/410.

Altres dependències: #929 UC-023, #946 UC-047, #911 UC-024, #969 UC-058, modal legacy #738/#751 i prova canònica #1016. La separació de desenvolupament i validació d'entorn es manté: aquesta barrera de codi s'ha implementat, però **UC-002 global encara PARCIAL / NO-GO** fins a composició autoritzada i verificacions reals.

## Verificació posterior del gate de 14 fitxers — 18/10/2026

**SUPERADA PER aquesta evidència la frase anterior «self-test 14 no executat».** S'ha copiat exactament el blob Git `1269e44c3b5465e093460cd275389677ccab4039` a un directori aïllat i `git hash-object` l'ha confirmat. PHP 8.4.24: `php -l` PASS, `--self-test` **6/6 PASS**. S'han executat també dues fixtures sintètiques: 14 fonts fictícies sense entrades al manifest → `NO_GO_MANIFEST`, exit 3; el mateix manifest amb 14 entrades → `STATIC_CANDIDATE_REQUIRES_RUNTIME`, exit 0. Cap de les dues no posa `production_authorized=true`.

[Evidència nativa del gate 14](../../05-proves-i-evidencies/UC-002/2026-10-18-release-gate-14-local.log). Aquest resultat **no** substitueix l'execució del builder #976 ni cap prova d'entorn, MySQL, HMAC, SMTP o deploy. El manifest compartit continua inalterat.
