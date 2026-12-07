# UC-069 / UC-087 · Número de document fiscal declarat per l'operador (V2)

**16/10/2026 · IMPLEMENTAT EN CANDIDATES / NO-GO.** Main de comparació: `23d37db9ceb5b919fd9349ee1aee0c7cf9de0c0c`. Codi executiu desenvolupat únicament en la PR propietària **#944**, amb el client signat adaptat pel seu propietari **#852**. No es modifica cap esquema ni dada real; `intranet/alumnes-genera-factura-abans-pagar.php` i l'endpoint AJAX segueixen retornant **503** abans del flux.

## Defecte real i regla aplicada

La candidata V2 ja transportava país fiscal del domicili, tipus `NIF/IDOtro` i país del document, però el número venia exclusivament de `intranet.entitats.CIF`. No existia una entrada per declarar una correcció de número abans de congelar. Així, per exemple, un document d'entitat no espanyol de 12 caràcters no podia substituir un CIF històric espanyol en la proposta, sense tocar el llegat. També una entitat amb CIF en blanc era rebutjada pel lector abans de presentar una correcció.

La nova **opció explícita, no universal**, `billing_document` corregeix això:
1. L'operador de facturació habilitat selecciona l'entitat real, inscripcions i país/tipus/codi emissor de document. Un camp opcional de número fiscal, buit inicialment, evita inventar-lo a partir de l'alumne o d'un país; en introduir-lo es revoca consentiment, preview i fingerprint previs.
2. La validació INTRANET impedeix blancs Unicode, UTF-8/XML invàlid, `Cf` invisible, injecció HTML i longitud superior a 20. El NIF només admet la forma **canònica** de 9 caràcters, sense verificar-ne la titularitat. IDOtro conserva el número i la caixa originals, amb tipus/país independents.
3. `SifUc004IssueCommand` només envia el camp a un client privat amb capacitat `UC004_RECIPIENT_CONTEXT_VERSION >= 2`; sense capacitat → **503** abans de signar, no downgrade silenciós. #852 signa el JSON `UC004-V2`; SIF `InvoiceBeforePaymentHttpInputValidator` rebutja un `billing_document` dins V1 → **422**.
4. `InvoiceBeforePaymentRecipientInput::normalize` revalida la dada **abans de les lectures legacy**. `InvoiceBeforePaymentLegacyPreparationService` substitueix el valor fiscal **només en aquesta proposta**, trasllada `billing_document_source=OPERATOR_DECLARED` a `uc004_context`, el conserva al `billing` i al hash/fingerprint SIF. La normalització no fa `UPDATE` de `entitats`.
5. `InvoiceBeforePaymentBillingPartyRepository::loadByEntityId` conserva la denegació per nom/CIF absent **per defecte**; només permet llegir un CIF llegat buit si s'ha validat abans un número explícit. La capa assembler continua exigint un número en la proposta; sense substitució la denegació es manté. Altres callers del repositori no canvien.
6. La confirmació UC069 exigeix procedència, consentiment, rol, fingerprint **igual al recalculat** i relectura autoritativa; un número canviat després del preview → conflicte i nova previsualització. No es modifica una factura ja emesa, ni l'original de les rectificatives. `IDOtro` amb gate OFF retorna 409.

Aquest és un **contracte tècnic de captura i immutabilitat**; no aprova fiscalment documents d'altres països, ni NIF censal, ni el tipus 07. No activa cap flag i no aixeca l'entrada HTTP 503.

## Codi del front propietari #944

| Fitxer | Git blob verificat |
| --- | --- |
| `intranet/js/alumnes-genera-factura-abans-pagar.js` | `cb7f1e10a728b1be849c77b87ef68db78327bd59` |
| `intranet/SifUc004IssueRequestValidator.php` | `ac5722970a8ca2bd8d505361f5306b8caa86e598` |
| `intranet/SifUc004IssueCommand.php` | `f1b14f3a37a75daa35d44e4d7b9ac850eeeb0eb4` |
| `sif/src/Service/InvoiceBeforePaymentRecipientInput.php` | `0acf614fd47537fa23260bbd74f0012c6e91ee53` |
| `sif/src/Service/InvoiceBeforePaymentHttpInputValidator.php` | `bf1823e4205f8900d11cb9afe017b7f24e8b2436` |
| `sif/src/Service/InvoiceBeforePaymentLegacyPreparationService.php` | `f850993e04193e5229804fdbf1c3d84d259127d0` |
| `sif/src/Repository/InvoiceBeforePaymentBillingPartyRepository.php` | `7e04c44781b915cee32fb33edf99d5e2dba02ce7` |

**Transport propietari #852:** `intranet/SifInternalApiClient.php` blob `8e77a0c90dbe308dbbb56850b8e119f7aa2ef5d7`; proves signador HMAC ampliades i [dossier específic](https://github.com/orgmeriemprismacat-del/verifactu/blob/93c2833f9ad972484faab4fc3f430038d4cb986a/documentacio/04-casos-us/UC-069/08-transport-nif-operador-v2-2026-10-16.md). No s'ha copiat client propietari a #944.

## Proves i què és real

**EXECUTAT en aquest increment, entorn local PHP 8.4.24 i motor V8:**
- `InvoiceBeforePaymentRecipientInput::normalize` amb **mètode exacte** del blob de GitHub, 2321 caràcters, FNV32 `2610c460`, injectat en classe minimal i excepcions 422 simulades. **22/22 PASS**, `php -l` PASS. Inclou document ES, IDOtro amb caixa preservada, país independent, blancs/Cf/HTML/UTF-8 invàlid i absència d'inferència.
- `InvoiceBeforePaymentBillingPartyRepository::loadByEntityId` amb **mètode exacte**, 2461 caràcters, FNV32 `5dde5bbf`, `PDO/PDOStatement` simulats. **8/8 PASS**, lint PASS. Verifica que absent CIF només s'admet amb declaració, mentre nom, identificació de la fila i responsable continuen protegits.
- Script real `intranet/tests/test-uc069-preview-boundary.cjs` contra el JS real de GitHub (amb dependències Node de fs/vm/assert simulades al motor V8), **15 PASS / 0 FAIL**; els dos fitxers de GitHub estan verificats per blob: JS `cb7f1e10...`, test `30110faf...`. Sintaxi JavaScript també PASS.
- **NO EXECUTAT** PHP de tot el repositori, contracte signat HMAC complet de #852, MySQL real, HTTP/TLS, factures, Redsys, PDF/QR, SMTP, AEAT, navegadors reals o DEV/PRE/PROD. Els `run-uc069...` ampliats i el nou runner `run-uc087-missing-legacy-cif-no-db.php` existeixen a GitHub i al workflow, però no es poden convertir en PASS sense execució real.

**Proves versionades:** `intranet/tests/test-uc069-v2-fiscal-boundary-no-db.php` (40 casos declarats); `sif/tests/run-uc069-province-no-db.php` (13 escenaris), `sif/tests/run-uc069-real-preparation-no-db.php` (builder/assembler reals amb repositoris doblats i casos d'entitat sense CIF), `sif/tests/Unit/InvoiceBeforePaymentHttpInputValidatorTest.php` (V1/override), `intranet/tests/test-uc087-operator-document-old-client-gate.php`, `sif/tests/run-uc087-missing-legacy-cif-no-db.php`, `intranet/tests/test-uc069-preview-boundary.cjs`, i workflow `.github/workflows/uc069-confirmation-pure.yml`. La suite no s'ha executat íntegrament en aquest SHA.

## Dependències que no es poden considerar resoltes a main

- #942 (NIF/IDOtro i gate); #945 (WEB/PAY); #880 (rectificatives), #928 (PDF); #852 (client HMAC V2), #856 (multireceptor) continuen en branques, i la PR #944 segueix DRAFT.
- Política fiscal internacional `IDOtro` 02..06, tipus 07 i verificació censal NIF, tractament de la residència fiscal i propietat del receptor, **PENDENT DECISIÓ / VALIDACIÓ FISCAL**. Diagnòstic matemàtic #942 no és verificador censal.
- Les proves d'entorn amb dades i configuracions autoritatives estan **ajornades**. No fer merge, FTP, migracions, canvis de secrets, activacions ni desplegament.

**SUPERADA PARCIALMENT** la referència anterior «captura d'operador sense document fiscal explícit» només quant a la funcionalitat de codi en #944/#852. No implica aprovació fiscal, integració coherent, validació en entorn ni UC087 completa.


## Addenda posterior · Fallback segur, UTF-8 i paritat exacta (16/10/2026)

**SUPERADA PARCIALMENT** la hipòtesi anterior que la correcció d'un número de document ES era emetable sense haver instal·lat el guard canònic #942. La lectura ordinària del NIF ES anterior es manté; un `billing_document_source` nou, encara que sigui `OPERATOR_DECLARED` i formalment correcte, exigeix `FiscalRecipientIdentificationBoundary` real. Sense aquesta dependència, `InvoiceBeforePaymentRecipientInput::assertConfirmed` retorna **409**; una procedència falsa retorna **422**. Commit **c69edc09c9a9a1c6b68a1959d914f583049f9e33**, blob de l'input **2bed651071642983cbf3b33d5d26fd29eb814a6e**.

La regressió **real** `sif/tests/run-uc087-owner-fallback-no-db.php` (commit `9471870512c93b59719cbe9b4da29ffd81186511`; blob **261f4c00ceb339d5e0f1182fd49d8c2ab0120326**) es va reconstruir byte a byte en PHP 8.4.24, juntament amb les classes `InvoiceBeforePaymentRecipientInput` i `SifException` exactes, i va obtenir **23/23 PASS** amb `php -n` (cap DB/autoload de guard). El runner està connectat al workflow propietari. També s'han ajustat els runners `run-uc069-confirmation-no-db.php` i `run-uc069-real-preparation-no-db.php` perquè l'absència de #942 no generi falsos PASS de confirmació: el preview continua llegible amb `fiscal_confirmation_ready=false` i 409; quan la dependència hi és, la confirmació torna a poder passar. **Aquests runners complets encara NO EXECUTATS en aquest HEAD.**

**Control de la composició sense merge:** s'han executat **9/9 PASS** amb les dues classes exactes del repositori (#942 guard blob **18baaabd999c65a31ad5f10d9cb248bd982a3b3b** + #944 input blob **2bed651...**), `SifException` real i catàleg de països **doblat** a ES/FR/DE. El gate IDOtro era OFF per defecte; l'escenari sintètic ON es limita al procés de prova. No és execució de les suites combinades de GitHub ni autorització per activar la funcionalitat.

### Paritat de la província als extrems

`intranet/SifUc004IssueRequestValidator.php` corregit a **db7fb0088ecf301a2ce81a1a79a4b08e2809e76a** (commit **7b1d1d6d684706fa716f47201dd81a5a1290f550**) per usar longitud Unicode 2–100 també sense mbstring, contingut significatiu i bloqueig `Cf`, en paritat amb `InvoiceBeforePaymentProvinceInput` SIF (**c06ea78ba3d9269ff4889b1d742cccbc1f3d0b39**). El client signador propietari #852 té la mateixa correcció, sense copiar aquest client a #944.

**Proves executades PHP 8.4.24 amb `-n`, fonts reals amb hash Git verificat:**
- `intranet/tests/test-uc087-proxy-utf8-no-db.php`, blob **91dacd689cb532239fbb7e03ffd84eb7edb7d88b**: **24/24 PASS** sobre el validador INTRANET exacte.
- `intranet/tests/test-uc087-province-proxy-sif-parity-no-db.php`, blob **d7766a211ce3b5d69fd59448dffc24b9a9f28d31**: **22/22 PASS**, compara les dues classes exactes INTRANET i SIF, incloent nom amb accents, 100/101 caràcters, BOM, ZWSP, bidi i valors invàlids.
- `intranet/tests/test-uc087-proxy-sif-document-contract-no-db.php`, blob **50d652e58b4f2bab7139dd1ecedceb077428b43e**: **12/12 PASS** en ambdós validadors reals; `billing_document`, `id_type/id_country`, preview/confirm i V1 rebutjat. **No inclou signatura HMAC real.**
- Regla pura Unicode aïllada: **15/15 PASS** en PHP -n, control negatiu vell acceptava valors Cf i rebutjava 100 lletres accentuades.

Tots tres runners estan publicats i connectats a `.github/workflows/uc069-confirmation-pure.yml` a la #944; **cap workflow remot PASS s'ha acreditat**. Els canvis a tests antics `test-uc069-v2-fiscal-boundary-no-db.php` (45 casos preparats), `run-uc069-confirmation-no-db.php` i `run-uc069-real-preparation-no-db.php` són codi versionat, però no es consideren executats. La comparació de codi no substitueix la composició total amb #852, HMAC sobre xarxa, MySQL, lock/replay, AEAT, PDF/QR ni SMTP.

**Bloquejos conservats:** UC004 HTTP 503, international IDOtro OFF, polítiques fiscals NIF/IDOtro sense aprovació, F-01 multi-receptor, conciliació de #942/#944/#945/#880/#928/#852/#856 contra main. Sense merge, FTP, BD, desplegament ni flags.
