# UC-090 — Continuació 24/10: prova de consentiment, prepayment i límits d'integració

**Base del candidat:** main@62755589d449ea8ba2ce49a43f37bf2987e4bd74. **Main posterior revisat:** 175bb506144a2b13223f310a83e5a79e8eb4536f; cap merge de #1295 i no s'ha fet rebase, FTP, DDL, SMTP, cobrament ni cap activació de flags. **Decisió:** DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01 acordada el 24/10.

## Implementació additiva d'aquest lot

- `LateDiscountPayerConsentProofPolicy` comprova que una **evidència privada verificada per un servei de confiança** queda vinculada exactament a case ID, requestId, actor, pagador, opció, fingerprint d'origen i import reconciliat. Referència privada limitada i hash SHA-256, mai bytes del justificant ni consentiment via simple boolean del client.
- `LateDiscountChoiceJournal` exigeix ara un callback que retorni aquesta evidència **verificada**, no un bool de rol. Persisteix CHOICE_EVIDENCE_REF/HASH al journal i al payload d'idempotència, i rebutja canviar el document en un replay. **No és un endpoint i no crea moviment.** La prova fake-PDO del lot anterior s'ha ADAPTAT a la nova signatura però NO s'ha tornat a executar en aquest tall; els 25 PASS antics **NO acrediten el nou SHA**.
- DDL **preparat però NO aplicat**: nous camps de prova i unicitat de SOURCE_REF independentment del pagador, perquè no es pugui reivindicar dues vegades la mateixa obligació econòmica amb pagadors diferents. Per GRUP amb diversos pagadors, cada obligació diferenciada exigeix un source_ref diferent i verificat.
- `LateDiscountPrepaymentLinkPolicy` conté la regla ordinària aprovada: bloquejar l'enllaç mentre el descompte sol·licitat és pendent; amb aprovació exigeix preu congelat coincident; amb denegació exigeix oferta alternativa acceptada i congelada. Per sol·licitud absent no imposa el bloqueig de descompte. És **pur, no connectat** al checkout; la veritable generació d'enllaç manté els seus guards independents.
- `LateDiscountUseCasePlanner` composa prepayment i postpayment, sempre en **READ-ONLY**; quan diferents inscripcions del mateix pagador tenen alhora deute i superàvit, retorna MIXED_DEBT_SURPLUS_REVIEW sense compensació automàtica; per pagadors diferents, no barreja imports. `may_show_link` i `financial_effect_authorized` són sempre false, encara que els prerequisits de descompte semblin llestos: els controllers han de fer la validació final.

## Files i blobs revisats

| Fitxer | Git blob |
|---|---|
| sif/src/Service/LateDiscountPayerConsentProofPolicy.php | af96d2a28fdbe40c91cc1387a16f7aea26efd229 |
| sif/tests/Unit/LateDiscountPayerConsentProofPolicyPureTest.php | 768f10bd3826923c08dbd7ee41068704bdc7c9df |
| sif/src/Service/LateDiscountPrepaymentLinkPolicy.php | d772d19c591591ac92bb19b0fc06574fe6788b59 |
| sif/tests/Unit/LateDiscountPrepaymentLinkPolicyPureTest.php | ad4471e30a4365bc4945d553f9dbb9b9275b21f7 |
| sif/src/Service/LateDiscountUseCasePlanner.php | abdcf7b3bd79037316cdef1463e8bde406b31729 |
| sif/tests/Unit/LateDiscountUseCasePlannerPureTest.php | c3c18c17561ceeac0120e4ab5939ade1712b040d |
| sif/src/Service/LateDiscountChoiceJournal.php | 757beb0b21fd84396c0bebd993858dc5010a9430 |
| sif/tests/Unit/LateDiscountChoiceJournalFakePdoTest.php | 2a3e497e1f0b0ad83b6c68d83c22067ae5d61fb2 |
| sif/database/migrations/2026_10_24_000090_uc090_late_discount_customer_choice.sql | e0bab1a886ab64d5c855a20fdb9d39a924081ef2 |

## Proves realment executades en aquest lot

- **12 PASS / 0 FAIL**: política de prova de consentiment al PHP 8.4.24 local; font i prova de GitHub coincideixen amb els hashes de Git calculats sobre les còpies locals; lints PASS.
- **12 PASS / 0 FAIL**: política prèvia a l'enllaç amb PHP local; font i prova de GitHub coincideixen exactament amb les còpies locals; lints PASS.
- **10 PASS amb dobles / stubs**: proves locals de la composició del planner; les tres dependències eren dobles locals de prova, per tant **NO equivalen a executar la suite `LateDiscountUseCasePlannerPureTest.php` de GitHub amb classes reals**. S'ha versionat el test real però resta **NO EXECUTAT** contra els blobs del candidat.
- **NO EXECUTAT** al SHA d'aquest lot: Fake PDO actualitzat de LateDiscountChoiceJournal, MySQL 8 / locks / check constraints, adapters reals WEB/SIF, HTTP/CSRF/HMAC, preflight del checkout, pagaments Redsys, fiscal/AEAT/PDF, SMTP/outbox, E2E i hosting. No s'atribueix un PASS històric al codi actual.

## Bloquejos funcionals encara reals

1. **Font econòmica autoritativa**: adaptar lectura i locks a invoice, factura_linia, operation_line_invoice_link, payment_transaction, payment_allocation, enrollment_fund_movement, pagador real i estat fiscal; avui el journal encara rep un callback abstracte i no se li ha proveït el lector SIF/WEB real. No hi ha garantia d'atomicitat inter-BD.
2. **Consentiment del pagador**: cal endpoint i canal autenticat per recollir una tria real (persona o representant d'empresa), persistir el comprovant privat immutable i passar-lo a la política. No acceptar només rol de Secretaria o `$_POST['consent']=1`.
3. **Origen del descompte retroactiu**: només un expedient verificat per UC-019/020/116 i la norma comercial vigent poden originar la rebaixa, mai un import nou passat pel navegador.
4. **Classificació fiscal**: la PR #1296 és propietària de UC-074 i no s'ha modificat. He anotat la dependència amb exemples exactes a la conversa de PR #1296. El classificador no cobreix automàticament totes les vies, i **PENDENT VALIDACIÓ FISCAL** per les variants no deterministes.
5. **Moviment/credit i recuperació**: després del fiscal i la tria, cridar UC-028/029/105 amb prova de sortida externa real per REFUND, o saldo idempotent; registre audit+outbox postcommit i reconciliació sense repetir diners. No pot executar-ho la política pura.
6. **Controls de prepagament reals**: connectar el guard als productors d'enllaç de UC-014/015/016/112 sense reescriure rutes de PRs propietàries; permisos/flags i E2E separats.

**Veredicte:** subcomponents en branca implementats; **UC-090 INCOMPLETA (codi), NO-GO**, per falta d'orquestració i dependències externes. No substituir això per declaració de completitud basada en fitxers o proves pures.
