# UC-023 — Evidència PHP de referència externa per a altes manuals noves

**Data:** 18/10/2026. **Propietària:** [PR #929](https://github.com/orgmeriemprismacat-del/verifactu/pull/929), sense merge ni desplegament.

## Defecte corregit

La construcció antiga de `MANUAL|FRACCIO` podia produir un `provider_ref=FRACCIO|ID_INSC:...|EVENT:...` encara que no existís cap referència externa de cobrament. Aquest valor **és un àlies idempotent, no una prova bancària**. Una alta nova directa sense `reference` no pot passar a `CHARGE CONFIRMED` pel fet de tenir `operation_id`.

`ManualInstallmentPaymentService::persistForInvoice` ara invoca `ManualInstallmentReceiptIdentityPolicy::assertNewDirectChargeHasReceiptReference` **només si** `workspace=false` i `idempotency_reused=false`. S'executa després de determinar si el rebut ja existeix, però **dins del callback transaccional i abans del writer d'`EXTERNAL_ALLOCATION`**: una excepció activa el rollback del savepoint del `PaymentService`. L'alta nova requereix `MANUAL|FRACCIO|EVENT:<id>`, `movement_type=CHARGE`, `method=MANUAL`, `source_channel=INTRANET`, `reference` externa no buida (màxim 120 bytes), sense controls ni prefix sintètic `FRACCIO|`. Un nou rebut directe amb `ds_order` s'atura amb 409. **Les conciliacions idempotents amb un CHARGE Redsys ja confirmat continuen per `idempotency_reused=true`; no es crea ni es falsifica cap DS_ORDER.** Els replays antics sense referència no s'actualitzen ni es reetiqueten.

## SHA dels quatre fitxers PHP executats

| Font | Git blob SHA publicat i verificat localment |
| --- | --- |
| `sif/src/Service/ManualInstallmentReceiptIdentityPolicy.php` | `552a6f69e7de6fb8be48485f357709f38d8ea005` |
| `sif/tests/Unit/ManualInstallmentReceiptIdentityPolicyTest.php` | `e950ebdb75301eaafe186ddc77753b131bd2fce4` |
| `sif/src/Exception/SifException.php` (main) | `666b776e462322f5112b52908a178e9a026cc979` |
| `sif/tests/Support/Assert.php` (main) | `d0d2e652fd7129cc9009d9fd1091e0ef1230721f` |

Els bytes de les quatre fonts s'han contrastat amb `sha1('blob '.strlen($data)."\\0".$data)` i corresponen als blobs publicats. PHP CLI 8.4.24, sense DB, HTTP ni xarxa.

```text
No syntax errors detected in ManualInstallmentReceiptIdentityPolicy.php
No syntax errors detected in ManualInstallmentReceiptIdentityPolicyTest.php
PASS testNewLegacyAmbiguousReceiptIsRejected
PASS testExistingLegacyReceiptIsReplayOnly
PASS testImmutableEventWorksForNewAndReusedReceipts
PASS testNewDirectManualChargeRequiresSeparateExternalReceiptReference
PASS testNewDirectManualChargeCannotMintRedsysOrder
5 PASS / 0 FAIL
```

La prova inclou **11 entrades negatives** dins d'un dels mètodes: referència buida/sintètica/control/llarga, clau sense event o adulterada, mètode/estat/canal no admesos. El test específic del DS_ORDER comprova el 409. No sumar aquests subcasos a 5 tests independents.

## Canvis d'integració preparats, no executats amb MySQL

- `ManualInstallmentPaymentService.php@6771eb47bde34765dce1e0274a251f355894676a`: callback de creació condicionada al resultat idempotent i fail-closed abans del lot.
- `ManualInstallmentPaymentServiceTest.php@01cb86505fd86e836cc367300d477f9c0867ac50`: rebuts nous sintètics amb referències externes estables i dues regressions de rollback (nou sense referència, nou amb DS_ORDER no acreditat). La prova de conciliació històrica Redsys conserva el seu DS_ORDER sense inventar cap referència.

**NO EXECUTAT:** `php -l` del servei complet / classe d'integració, runner complet, MySQL real, rollback/locks de dues sessions, prova real de font bancària/actor, emissió F1 manual, HMAC/HTTP, navegadors, AEAT i entorns. Les proves unitàries acrediten la política pura, no el commit MySQL. Un valor `reference` escrit per secretaria **no és per si mateix certificació bancària**, per això la primera F1 manual sense factura manté el seu emissor/atestador separat com a pendent real.

Cap migració, backfill, merge, desplegament ni flag activat.
