# UC-087/23 — Promoció selectiva de la confirmació PACK #1006 a main (21/10/2026)

**Origen propietari:** PR [#1006](https://github.com/orgmeriemprismacat-del/verifactu/pull/1006), HEAD `cde54dca58a8d6228811422c0f30f4f57b3b3e12` (DRAFT, NO fusionada globalment).  
**Base de la integradora:** `main@a73bc2dbe10b08906696015b3f2164d0f27bd0ad`.  
**Governança vigent:** [DEC-UC087](../../../00-control/01-governanca/DEC-UC087-DADES-FACTURACIO-2026-10-16.md), [DEC-UC088 receptor únic per pagament](../../../00-control/01-governanca/DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01.md), [protocol](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md).

## Finalitat i límit

Integrar **només el flux de captura/reconfirmació fiscal de PACK**, ja implementat a #1006, sense copiar-ne el retorn bancari, les extensions del manifest/worker, el motor de fraccionament ni un executor fiscal multireceptor. La pàgina exigeix el flag preexistent `SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED` i una petició POST al host PAY i origen autoritzats; **no s'ha activat cap flag**. El pagador declarat és diferent del receptor fiscal; `billing.name` limita 120 Unicode, `payer.name` manté 150.

La pantalla rep `billing_id_type/id_country` com a cadenes, mostra selector i resum escapats, comprova token/scope/CSRF i manté errors 422 editables **únicament després de confirmar sessió i CSRF**. Un nou intent autenticat revoca el nonce anterior només del mateix `IDPAG`. Sessió multi-PACK suporta fins a vuit scopes; el `nonce` i el consentiment estan lligats al checkout corresponent. Dades incomplertes, retocades o no autoritzades es rebutgen; no es muten factures ni intents.

**DEC-UC088 aplicada:** si un `IDPAG` té compres que requereixen receptors fiscals diferents, **un sol CHARGE conjunt està prohibit**; fer pagaments separats/fraccionats per receptor. Fins que aquesta partició i persistència siguin implementades i verificades pel front propietari, el checkout conjunt es manté fail-closed i no cobra. La pantalla només n'explica el motiu; la promoció actual **no implementa** les fraccions. Dades legals o fiscals diferents, pagaments de tercers, IDOtro i tipus 07 conserven el NO-GO corresponent.

## Matriu de procedència (codi canònic WEB)

| Fitxer | Blob de #1006 | Resultat |
| --- | --- | --- |
| `web/inc/PackBillingConfirmation.php` | `7ae552373cf04f981f6d4a3782d21846d178e9d5` | Promocionat idèntic; nonce per IDPAG, CSRF primer, pagador separat |
| `web/pagina_confirmar_facturacio_pack.php` | `7509c012d0391acb295c96a947b8bbd811f8158d` | **Adaptat** només el text de pagament separat UC088 i comentari de procedència, mantenint la lògica #1006 |
| `web/tests/uc015_pack_billing_confirmation_test.php` | `905c4954eccba45fcc733ea8a0901c0535639b7e` | Prova propietària promoguda |
| `web/tests/uc015_pack_parallel_checkouts_test.php` | `d333ab9dde9b584a1cbde88ac129bfed3ea54ee9` | Prova multi-sessió promoguda |
| `web/tests/uc087_pack_fiscal_screen_wiring_no_db.cjs` | `9b5a63267b2cb0aa29a39f64c1bae58b0ba36451` | Test estàtic promogut |
| `web/tests/uc087_pack_payer_xml_pure.php` | `733f6c2b080ce36de100536d0a8b50aea349d72f` | Test XML pagador promogut |

Dependències existents a `main`, sense nova còpia: `PackCheckoutToken`, `PackPaymentGate`, `PackBillingScope`, `CourseBillingConfirmation`, `FiscalRecipientIdentification`, el policy signat SIF i les seves còpies pures UC087. `sif/config/pay-web-routes.php` ja inclou `confirmarFacturacioPack`; manifest PAY de `main` ja declara les quatre dependències WEB de `FiscalRecipientIdentification`. No es toca `original/` ni `codi-drive/`.

## Proves i condició de seguretat

- **8/8 comprovacions estàtiques PASS**, amb el runner JS original de #1006 executat en V8 aïllat amb lectura de **15 blobs exactes** de la candidata; comprova POST tipat, escaping, errors 409/422, ordre CSRF/nonce, límit fiscal, policy i manifest. Després de l'adaptació textual cal revalidar la mateixa inspecció sobre el nou blob.
- **NO EXECUTAT / AJORNAT:** Node natiu complet, PHP natiu dels tests promoguts, sessions HTTP/TLS/CSP, MySQL, concurrent locking, Redsys, callbacks, PDF/QR, AEAT/XML/XSD, SMTP i entorns DEV/PRE.
- Errors i recuperació d'entorn no acreditats; aquesta promoció de codi defensiu **no és GO** d'activació o desplegament i no modifica cap flag real.

## Dependències pendents de la mateixa família

- [#1006](https://github.com/orgmeriemprismacat-del/verifactu/pull/1006): resta de retorn PACK, status, sessió de pagament i manifests. El present lot **SUPERa PARCIALMENT** només la falta del codi de pantalla/sessió a main, no tota la PR.
- [#856](https://github.com/orgmeriemprismacat-del/verifactu/pull/856): preflight F-01 a adaptar a **un receptor per UUID_PAYMENT**; no integrar intacte sobre la norma anterior d'un CHARGE multireceptor.
- [#945](https://github.com/orgmeriemprismacat-del/verifactu/pull/945): resta de regressions UC128 i potencial validació F2 XML amb snapshot preconstruït, pendent prova/correcció propietària.
- [Issue #1150](https://github.com/orgmeriemprismacat-del/verifactu/issues/1150): verificacions postpujada; [UC-069 #1134](https://github.com/orgmeriemprismacat-del/verifactu/issues/1134): HTTP 503 persistents.

Sense canvis SQL, secrets, entorns, FTP, flag, enviament AEAT o càrrec bancari. **Codi promogut ≠ verificat ≠ activat**.
