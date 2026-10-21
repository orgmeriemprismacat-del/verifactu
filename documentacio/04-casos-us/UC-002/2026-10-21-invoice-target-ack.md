# UC-002 — Lligam de l'acusament SIF a la factura de destinació

**Data:** 21/10/2026. **Propietari:** PR #903, mateixa branca `fix/uc002-confirmed-workspace-projection-20261015`. **Main revisat:** `a86f243558f586bfae411899a00cade77d7a977a`; **baseline PR:** `6b2f2159ad6ad84d88d464f5298fcc74fb5f39f7`. Seguim AGENTS.md, registre/protocol i decisions vigents DEC-FRAC/DEC-UC088. No s'aprova fiscalitat nova.

## Defecte concret i risc

`SifPaymentCommandResult::execute()` reconeixia una resposta SIF com a cobrament confirmat amb `HTTP 200/201`, `ok=true`, UUID de pagament vàlid i bit d'idempotència coherent, però **no comprovava que un `uuid_factura` retornat fos la mateixa factura demanada**. L'API de registre ordinari no està obligada a retornar `uuid_factura` al seu ACK; en canvi, `/api/credits/apply.php` d'UC-006 sí que el retorna, i l'API d'emissió inicial exigeix UUID fiscal. Un error de correlació remot no hauria de permetre que la intranet alliberi la comanda original ni presenti com a confirmada una compensació de factura aliena.

## Implementació pròpia de la branca

- `intranet/SifPaymentCommandResult.php@5e46769b634a3f9c478525ae0d1ac042391ed518` afegeix **paràmetre opcional quart** `?string $expectedInvoiceUuid` (retrocompatible amb callers de fins a tres paràmetres). Quan hi ha factura esperada, valida el seu UUID i obliga que qualsevol `uuid_factura` de la resposta coincideixi amb ella, ignorant majúscules/minúscules. Si no coincideix o és invàlid, **`PAYMENT_RESULT_UNCONFIRMED`**, `mutation_performed=null`, `recovery_required=true`, **sense relectura ni nou dispatch**. Per registre ordinari, `uuid_factura` absent encara és acceptable, no s'inventa un UUID.
- `intranet/ajax/alumnes/efectuarPagament.php@39439e04db86a64c38bc51810c258aa8f03816ac` transmet sempre la factura `$uuidFactura` validada com a esperada; per `APPLY_CREDIT` exigeix explícitament UUID fiscal a l'ACK (`requireInvoice=true`), coherent amb `CreditBalanceService` de main que el retorna. `registerPayment()` ordinari pot ometre'l, però no contradir-lo. `ISSUE_AND_PAY` conserva el seu `requireInvoice=true` preexistent, ja que el UUID fiscal encara no existeix abans de l'emissió.
- Nou test `intranet/tests/uc002-ack-invoice-target-test.php@ea6fd78686e976548ac787e54c677650dc4f20a2` i runner `intranet/tests/run-uc002-tombstones.sh@0b477d22997c50ac2a616992b26909f8da5f6307`, amb `php -l` i execució del test.
- **No** es modifica ni duplica el lector del propietari fiscal, `CreditBalanceService` d'UC-006, `PaymentService`, el receptor fiscal d'UC-088 o els endpoints 503/410.

## Proves realment executades

Amb **PHP CLI 8.4.24** i el fitxer PHP del normalitzador **byte-idèntic** al blob remot verificat amb `git hash-object`, test local focalitzat en 16 assertions funcionals (no el test canònic íntegre, que inclou a més inspecció del controlador):

| Fase | Blob de classe | Resultat |
| --- | --- | --- |
| RED — normalitzador anterior | `b1ac99b3ed14dac8c75455c7347d2388f75c9fa9` | **8 PASS / 8 FAIL**, exit 1 |
| GREEN — normalitzador corregit | `5e46769b634a3f9c478525ae0d1ac042391ed518` | **16 PASS / 0 FAIL**, exit 0 |

Lints PHP de les dues variants de classe i test focalitzat **PASS**. Proves: ACK ordinari sense UUID fiscal, resposta UUID present igual/case-insensitive, replay idempotent, UUID diferent, credit obligatori, UUID invàlids, factura esperada malformada i compatibilitat de tres arguments. En els errors, no es crida `refresh` i la comanda SIF només es crida una vegada.

**Validació posterior del test canònic real:** en materialitzar el fitxer de test original s'ha detectat una **errada de sintaxi** a l'assert de wiring (interpolació de `$decision['action']` dins de cometes dobles). Corregit amb una cadena PHP literal de cometes simples, sense canviar les assertions econòmiques. El test corregit és byte-idèntic al blob `ea6fd786...`; `php -l` **PASS**. Amb el normalitzador corregit, execució del **test canònic complet** en el directori aïllat: **16 PASS / 1 FAIL**, perquè el test 17 llegeix `ajax/alumnes/efectuarPagament.php`, fitxer que no estava materialitzat a l'entorn local (error de `file_get_contents`, no una fallada de regla fiscal). S'han comprovat **6/6 assertions estructurals equivalents** sobre el blob real del controlador retornat per GitHub, totes PASS. Aquestes dues evidències **no** es sumen ni es presenten com un `17/17` canònic executat.

L'escenari **17** del test canònic nou comprova estàticament el wiring del controlador; s'ha comprovat separadament per inspecció del blob de GitHub. El runner canònic íntegre segueix **NO EXECUTAT** en un checkout complet. [Evidència RED/GREEN](../../05-proves-i-evidencies/UC-002/2026-10-21-invoice-target-ack-redgreen.log).

## Encara pendent

La coincidència d'UUID fiscal **no substitueix la validació de titular, pagador, receptor fiscal ni lots**. DEC-UC088 exigeix un receptor per CHARGE, i els diferents receptors es paguen separadament. #929 continua pendent de font bancària/comptable real i de l'emissor MANUAL F1 atòmic; #1167/#1130 modal i notes, #969 avisos i #946 journal/projecció continuen fronts separats. Encara NO EXECUTATS a aquest HEAD: suite canònica sencera PHP/Node, MySQL8/dues sessions, HTTP/HMAC/CSRF/rols, navegador, SMTP/AEAT i DEV/PRE/PROD.

**Estat:** defecte de correlació corregit i provat localment en #903; **UC-002 global PARCIAL / NO-GO**. Sense merge a main, DDL, flags, FTP, càrrec, factura, SMTP ni desplegament.


## Addenda 21/10 — correcció de l'assercció canònica sobre el controlador

La primera versió del test canònic `ea6fd786...` continuava contenint una coincidència de text incorrecta a la condició `APPLY_CREDIT` i després una cadena amb interpolació PHP de `$decision` i `$uuidFactura`. Aquest **era un defecte del test**, no un canvi del contracte fiscal. El test de branca ara utilitza **fragments PHP literals de cometes simples** i concatena salts de línia explícits, evitant que el propi test interpreti variables mentre inspecciona el codi.

- **Test canònic vigent:** `intranet/tests/uc002-ack-invoice-target-test.php@dcc5b01d32048eb53a3d5436b37827544960c54a`.
- **Classe vigent:** `SifPaymentCommandResult.php@5e46769b634a3f9c478525ae0d1ac042391ed518`.
- **Controlador comprovat:** `efectuarPagament.php@39439e04db86a64c38bc51810c258aa8f03816ac`, incloent pas de `$uuidFactura` per `APPLY_CREDIT`, mode `requireInvoice` en compensació i mode ISSUE_AND_PAY que encara requereix UUID fiscal.
- **Natiu PHP 8.4.24:** tres lints PASS, hash Git exacte dels dos tests i la classe. El test independent `uc002-expected-invoice-ack-contract-test.php@84c2f7db...` passa **27/27 casos reals**. La prova canònica de wiring passa **16 casos PHP purs**, però la dissetena asserció de `file_get_contents` **no es pot executar sobre el controlador real en la còpia local aïllada**, que només conté classe i tests; aquí informa FAIL per fitxer inexistent. **7/7 comprovacions estàtiques separades** del blob real del controlador via GitHub PASS. No són 17/17 casos PHP canònics complets.
- El runner `run-uc002-tombstones.sh` ja invoca ambdós tests però **NO s'ha executat íntegre** en un checkout real amb Node, PHP i dependències. No es posa en GO cap endpoint.

L'evidència original RED/GREEN continua sent històrica; [log ampliat](../../05-proves-i-evidencies/UC-002/2026-10-21-invoice-target-ack-redgreen.log). Sense merge, desplegament, actuació fiscal, bancària ni modificació dels HTTP 503/410.
