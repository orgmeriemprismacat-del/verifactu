# UC-002 — Acusament del rebut vinculat a la factura esperada

**Tall:** 21/10/2026 · **Branca propietària:** PR #903, `fix/uc002-confirmed-workspace-projection-20261015`.

## Contracte de codi

La resposta del SIF només pot confirmar el cobrament si la factura retornada, quan hi sigui, concorda amb el `uuid_factura` de l'ordre original. L'ACK del cobrament ordinari pot ometre aquest camp; la compensació UC-006 exigeix factura retornada i coincident, i `ISSUE_AND_PAY` exigeix una factura SIF vàlida sense inventar-ne el UUID abans d'emetre.

El normalitzador `intranet/SifPaymentCommandResult.php@5e46769b634a3f9c478525ae0d1ac042391ed518` accepta `$expectedInvoiceUuid` i rebutja resultats contradictoris com a **`PAYMENT_RESULT_UNCONFIRMED`** amb `mutation_performed=null` i `recovery_required=true`; no reenvia la comanda ni fa una lectura posterior al rebut ambigua. El controlador canònic `intranet/ajax/alumnes/efectuarPagament.php` vincula aquest UUID abans del dispatch en les vies de cobrament ordinari i UC-006; el mode d'emissió inicial conserva el requisit de factura tipada.

## Proves efectuades

S'ha creat i executat amb **PHP CLI 8.4.24** el fitxer de prova canònic `intranet/tests/uc002-expected-invoice-ack-contract-test.php@84c2f7dbd55c0127f75a4807d91b7ea29751a41b` en un arbre local amb la classe canònica exacta.

- `php -l` classe: **PASS**; `php -l` test: **PASS**.
- `git hash-object` classe i test: **iguals** als blobs GitHub `5e46769b...` i `84c2f7db...`.
- `php intranet/tests/uc002-expected-invoice-ack-contract-test.php`: **27 PASS / 0 FAIL**, exit 0.
- El runner `intranet/tests/run-uc002-tombstones.sh@c29481277ba2aed07074fd77d8df8f46d6d0553d` incorpora `php -l` i el test nou, al costat del test d'ACK de factura ja existent; són proves complementàries de recuperació, malformació i replay.

Casos: cobrament nou i reutilitzat, omissió legítima d'UUID en registre ordinari, factura coincident amb majúscules, factura estranya, factura obligatòria en compensació, paràmetre expected invàlid, valors retornats no textuals o UUID malformat, HTTP 202, contradicció de `recovery_required` i comprovació que no es fa cap `refresh` davant d'ACK incert.

**No executat:** runner complet sobre checkout íntegre, MySQL8, sessions, HMAC/CSRF i HTTP reals, navegador, proves de pagament o entorns. El test és pur i no crea cap factura, moviment econòmic ni connexió. La PR segueix DRAFT/NO-GO amb els endpoints 503 i tombstones 410. #929 i les altres PR fiscals continuen essent propietàries de les funcionalitats pendents.

**Estat d'aquest increment:** implementat en branca i provat localment; la implementació global UC-002 continua pendent d'integració i validació.
