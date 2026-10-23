# UC-002 — Excepcions post-dispatch: no acreditar falsament que no hi ha cobrament

**Data:** 21/10/2026. **Propietat i branca:** PR #903 (`fix/uc002-confirmed-workspace-projection-20261015`). **Main de partida:** `ab6bed85cbab626661c80c9c4a422af69f9535a3`. Instruccions `AGENTS.md`, registre/protocol de decisions, DEC-FRAC i DEC-UC088 respectades; no hi ha nova regla fiscal ni de negoci aprovada en aquest canvi.

## Defecte funcional corregit

El controlador preparat `intranet/ajax/alumnes/efectuarPagament.php` retornava sempre `'mutation_performed' => false` al `catch (Throwable)`, sense discriminar si s'havia invocat ja la comanda remota. En una excepció **posterior a l'inici del dispatch**, aquest valor no és prova de rollback SIF. Si més tard s'activés l'endpoint, un `200/422` amb aquest bit podia ser interpretat pel guard JS com a no-mutació definitiva, netejant la barrera d'idempotència de la factura i facilitant un segon intent amb una comanda nova. El `SifPaymentCommandResult::execute()` ja protegeix els seus callbacks, però el `catch` exterior no pot usar aquesta protecció per afirmar universalment un no-cobrament.

**Abast exacte de la correcció:** no s'ha acreditat cap incident real. La ruta està sota un 503 incondicional al començament i continua NO-GO. La correcció prepara una sortida segura per a un futur cutover revisat.

## Implementació publicada

Nou helper pur `intranet/Uc002PaymentFailureOutcome.php@f5fce29d695a0b77fadb2908a0817b499fd281a9`:
- **Abans** de l'inici del dispatch: conserva estatus d'error 4xx/5xx validat i `mutation_performed=false`, `recovery_required=false`, `command_confirmed=false`. No exposa missatges tècnics si l'error és 5xx.
- **Després** de començar el dispatch: força HTTP 502, `mutation_performed=null`, `recovery_required=true`, `command_confirmed=false`, `resolution=PAYMENT_RESULT_UNCONFIRMED`, missatge genèric de conciliació sense secrets, i sense afirmar cap rollback o fer un nou CHARGE. No canvia ni el rebut ni la clau idempotent.
- No emet cap factura, no accedeix a la BD, ni signa o reenvia peticions.

El controlador `intranet/ajax/alumnes/efectuarPagament.php@151564a284518ae7e486af7d61ac15618e7f1b58` inicialitza `$dispatchStarted=false` **abans de validar actor, sessió i paràmetres**; canvia a `true` exactament abans dels dos `SifPaymentCommandResult::execute()` que contenen els `issueInvoiceWithPayment` i `REGISTER_PAYMENT/APPLY_CREDIT`; el `catch` exterior delega al helper. El 503 predipatch original i els 410 legacy continuen inalterats. El wrapper SIF existent segueix donant el veredicte definitiu quan n'hi ha prova.

## Proves executades i límits

El helper i el test canònic `intranet/tests/uc002-dispatch-failure-outcome-test.php@f7898f47ddc39ea86d39eb24405c1f2805638902` s'han reproduït byte-idèntics als blobs de GitHub amb `git hash-object`. PHP CLI 8.4.24: **2 lints PASS**. Dels 22 escenaris del test canònic, **20 comprovacions de comportament pur executades: 20 PASS / 0 FAIL**, amb un test local derivat que exclou les dues assercions de lectura/inspecció de fitxers del checkout. El test canònic complet **NO EXECUTAT** sobre el checkout íntegre.

Inspecció addicional **de l'autèntic blob del controlador via GitHub**, 10/10 comprovacions ESTÀTIQUES PASS: 503 abans del bootstrap, dos punts de dispatch amb dos flags abans d'executar la comanda, helper importat i cridat, `catch` sense falsa no-mutació, guard de factura/credit preservat.

El runner `intranet/tests/run-uc002-tombstones.sh@0e1a85c5babc01674e284a6e8f50c6b2825f8cf2` ja invoca el nou test complet i els lints; executar-lo en el futur sobre checkout canònic quan hi hagi Node i PHP disponibles.

[Evidència nativa i estàtica amb SHA](../../05-proves-i-evidencies/UC-002/2026-10-21-postdispatch-controller-failure.log).

**NO EXECUTAT:** validació del PHP del controlador sencer a partir de fitxer materialitzat, test canònic complet, runner integral, HMAC/CSRF/sessió/rols HTTP, MySQL8 a dues sessions, browser, SMTP, AEAT, DEV/PRE/PROD. El `mutation_performed=null` és una classificació prudencial, no acreditació que el CHARGE s'hagi confirmat.

## Relleu i GO

No se substitueix el propietari fiscal: #929 segueix sense emissor MANUAL F1 en la mateixa PDO i sense atestació bancària/comptable real aprovada; #1167/#1130 modal/notes, #969/#946 notificacions/projecció no fusionades. La DEC-UC088 exigeix un sol receptor fiscal per CHARGE i es manté com a dependència transversal. No s'han modificat `original/` o `codi-drive/`.

**Estat:** defensa del `catch` exterior **IMPLEMENTADA EN BRANCA / PROVADA LOCALMENT EN PART**; UC-002 integral **PARCIAL / NO-GO**, PR #903 DRAFT. Sense merge, DDL/migració, flags, FTP, AEAT, SMTP, cobrament real ni desplegament.

## Addenda — 503 predipatch provat, sense bloqueig UNKNOWN artificial (21/10)

Un `503` del controlador **abans** d'invocar cap escriptor SIF (p. ex. connector UC-023 encara no disponible) és diferent d'un `503` després de l'inici del dispatch. Abans, el helper predispatch retornava `mutation_performed=false` però no emetia `status=UNAVAILABLE`/`boundary=UC002_PRE_DISPATCH_503`; per tant el guard JS de la pantalla no el reconeixia com a resposta de no-mutació verificable i podia deixar un `command_id` en UNKNOWN sense necessitat. No cal relaxar el guard del navegador.

- Codi actualitzat: `intranet/Uc002PaymentFailureOutcome.php@2ea1c4e7acc2cf3d0509d9edc12e3ed69162b066`. Afegeix aquests dos camps **només** quan `$dispatchStarted === false && $status === 503`. Manté `mutation_performed=false`, `recovery_required=false`, `command_confirmed=false` per predispatch. Per qualsevol error postdispatch, conserva `mutation_performed=null`, `recovery_required=true`, HTTP 502 **sense** el marcador.
- Regressió canònica actualitzada: `intranet/tests/uc002-dispatch-failure-outcome-test.php@26b95b3db9b81d7e6b008fa65837ec5447124297`; runner UC-002 ja n'executa el PHP/lint.
- **RED/GREEN PHP 8.4.24 real:** helper antic `f5fce29d...`, prova enfocada de 23 casos: **22 PASS / 1 FAIL** (manca marcador predispatch 503). Helper nou `2ea1c4e7...`: **23 PASS / 0 FAIL**. `git hash-object` local coincideix amb els blobs GitHub del helper i test; dos lints PHP PASS.
- **6/6 comprovacions estàtiques PASS** sobre els fitxers GitHub reals, incloent la compatibilitat del guard JS `sifUc002DefinitiveNoMutation`, la marca abans del dispatch i la barrera 503 incondicional. No són proves HTTP nadiues.

La prova enfocada exclou les dues comprovacions del test canònic que llegeixen el controlador complet, perquè aquest no s'ha materialitzat al directori PHP local. El test canònic de **25** casos i el runner complet encara **NO EXECUTATS**. Evidència detallada al [log actualitzat](../../05-proves-i-evidencies/UC-002/2026-10-21-postdispatch-controller-failure.log).

**Estat:** classificació d'errors predipatch/postdispatch més completa **EN BRANCA**, sense canvis al contracte fiscal ni desactivació dels 503/410. #929 i la resta d'integracions externes continuen NO-GO. Cap factura, moviment econòmic, DDL, flags ni desplegament.
