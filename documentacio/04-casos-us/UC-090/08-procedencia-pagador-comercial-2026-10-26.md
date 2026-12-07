# UC-090 — Evidència del pagador comercial en cobraments compartits (26/10/2026)

**PR propietària:** #1295, branca `audit/uc090-late-discount-line-preview-20261024`, **DRAFT / NO-GO**. **Main revisat:** `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`. Aquesta PR continua basada en `62755589d449ea8ba2ce49a43f37bf2987e4bd74`; cal revalidar els canvis de main abans de qualsevol integració autoritzada.

## Decisió de negoci ja aprovada

`DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01`: el descompte es resol normalment abans d'oferir l'enllaç; si excepcionalment s'aprova després d'un cobrament, la diferència **realment a favor del pagador** només es resol després que **el client pagador** esculli devolució o saldo. En GRUP/PACK l'alumne beneficiari i el pagador poden ser persones diferents. **La identitat fiscal de la factura tampoc és una prova de qui ha pagat amb targeta o transferència.**

## Implementació concreta

1. `sif/src/Service/LateDiscountCommercialPayerEvidenceReader.php` **blob `293876f67ad7ce80f69c5b9b5f391f8fd19cbbbf`**. Lector SIF amb transacció obligatòria, sentències preparades i locks: `payment_transaction` (CHARGE CONFIRMED), `commercial_operation` (UUID_OPERATION i referència directa UUID_PAYMENT quan existeix), `commercial_operation_party` **exclusivament amb `PARTY_ROLE='PAYER'`**, `payment_link.PAYER_PARTY_KEY`, i `redsys_payment_intent` per lligar DS_ORDER/IDPAG quan hi ha intenció vinculada. Comprova unicitat, que no hi hagi pagadors comercials contradictoris i que ni l'operació ni el cobrament pertanyin a una altra font.
2. `sif/src/Service/LateDiscountPaymentGroupEvidenceService.php` **blob `64ed7f280302818a4a9498a398c046de0f6302eb`**. Conserva `inspect()` anterior sense alterar-ne el contracte ni els seus callers; afegeix `inspectWithDeclaredPayer(webDb,sifDb,idInsc,uuidPayment,uuidOperation)`. Recupera la família WEB/IDPAG, les assignacions globals SIF i, amb el **mateix UUID_PAYMENT** sota la transacció SIF, el candidat de pagador. `bindDeclaredPayer()` comprova els fingerprints i que cap font s'atribueixi prematurament dret econòmic.
3. En tots els casos l'estat final és **de revisió**: `DECLARED_PAYER_BANK_AND_FISCAL_REVIEW` (si tot el rastre comercial concorda) o `PAYER_OR_FISCAL_REVIEW`. `declared_payer_party_key` és un **candidat comercial** no un beneficiari econòmic ja autoritzat. Tots mantenen `bank_payer_verified=false`, `payer_party_key=null`, `available_surplus_cents=null`, `reconciliation_complete=false` i `financial_effect_authorized=false`. Cap consulta SMTP, banc, AEAT, crèdit, factura, canvi de preu ni REFUND.
4. Enllaços revocats o antics només poden servir com a traça històrica; la sola coincidència del `PAYER_PARTY_KEY` amb el PAYER comercial **no valida l'autorització de resposta actual**. Una disparitat d'enllaços, una intenció Redsys incompatible, PAYER duplicats o UUID_PAYMENT diferent provoca revisió/error, sense fallback al receptor fiscal ni a la matrícula.

## Proves executades en aquesta continuació

| Fitxer | Blob Git verificat amb `git hash-object` local | Resultat |
| --- | --- | --- |
| `LateDiscountCommercialPayerEvidenceReader.php` | `293876f67ad7ce80f69c5b9b5f391f8fd19cbbbf` | `php -l` PASS |
| `LateDiscountCommercialPayerEvidenceReaderFakePdoTest.php` | `7aa06a37b66016dcd3e2d210c1803f2c31c603b4` | `php -l` PASS; **33 PASS/0 FAIL** |
| `LateDiscountPaymentGroupEvidenceService.php` | `64ed7f280302818a4a9498a398c046de0f6302eb` | `php -l` PASS |
| `LateDiscountPayerGroupBindingPureTest.php` | `10b8e0ab0a5f0dab9dab07aa33a70c970673c6fb` | `php -l` PASS; **18 PASS/0 FAIL** |

**PHP 8.4.24 CLI local: total 51/51 afirmacions PASS i 4/4 lints PASS**. El test del reader utilitza PDO simulat; el test del binder és pur. Cap dels dos acredita lectura MySQL8 real, bloquejos físics, titularitat bancària o consentiment real del pagador. `LateDiscountPaymentGroupEvidenceServiceFakePdoTest` històric **NO reexecutat** sobre el SHA modificat; cal regressió amb els readers reals a la futura suite.

**Evidència separada:** [2026-10-26-pagador-comercial-offline.md](../../05-proves-i-evidencies/UC-090/2026-10-26-pagador-comercial-offline.md).

## Mancances que encara impedeixen el tancament de UC-090

- **Prova de pagador bancari o titular jurídic legítim** i de representació si és empresa, protegida en un servei de confiança; no es dedueix de PAYER comercial ni de l'alumne receptor.
- **Expedient de descompte concedit explícitament després de cobrar**, amb aprovació, norma comercial, retroactivitat, evidència i import congelats. No reutilitzar el projector prepagament UC-116, que rebutja casos amb factura/intent.
- Conciliació de totes les sortides/balanços, diverses factures, fraccions i reversions, i control entre BD WEB–SIF sense presumir atomicitat; cap superàvit definitiu acreditat en aquest lot.
- **Contracte fiscal UC-074 / PR #1296**, amb aprovació de correcció de factura si correspon, abans de tramitar diners.
- Canal autenticat al pagador perquè esculli **REFUND o CREDIT_BALANCE** amb prova privada, journal durable, idempotència i notificacions postcommit; executar només amb les UC de devolució/saldo després de les comprovacions.
- MySQL 8 real, HTTP, permís del pagador, concurrència, banking/AEAT, E2E; no executats. No merge, deploy, FTP ni cap migració/flag activat.

**Veredicte:** implementació de procedència del pagador comercial EN BRANCA, tests locals acotats PASS; **UC-090 global encara PENDENT / NO-GO**.
