# UC-087 · Paritat de l'operador V2, guard absent i proves de contracte

**Data:** 16/10/2026. **Estat:** implementació tècnica distribuïda en PR propietàries, **NO INTEGRADA A MAIN / NO-GO**. Continuació dels dossiers 00–10, sense esborrar decisions ni fotografies històriques. Cap merge, rebase, FTP, BD, deploy, canvi de secrets ni activació de flags.

## SHAs i tall revisat

- `main` **094250c2f6c4a2628de351429d81ea3b97642814**. Comparat amb el tall anterior **23d37db9ceb5b919fd9349ee1aee0c0c**: 36 commits addicionals, 23 fitxers limitats al flux UC-106/campus/portal; **cap fitxer UC-087, UC-069, SIF fiscal o client signat s'ha integrat en aquest delta**. L'estat UC-087 de main continua absent.
- #942: **385376074e54b7a0d8af815df482e76cf1cd35a5** (frontera fiscal/AEAT i diagnòstic NIF), OPEN/DRAFT.
- #944: branca `audit/uc069-snapshot-fiscal-20261016`, HEAD abans d'aquest dossier **e2a0acbf6ca2f35521379eabc2abea2fe1e1f51d**, OPEN/DRAFT, encara no mergeable.
- #852: **1255825fe3630c8cc0f0e394590c38564950e51c**, client HMAC propietari, OPEN/DRAFT.
- #945 **e4f7fe5f5d4c0246b52ddde8e9503598b426e75b** captura WEB/PAY; #880 **ce3f64160f71cb7ff30f89475e36744d76fcb600** rectificatives; #928 **455222adc92672c8d02dd01d6aa0ecfd78f33b08** renderer PDF; #856 **20d6c19006d14aaa048c3996a0fc064a2e4fab66** preflight PACK. **Totes en branca, sense merge**.
- Respectats `AGENTS.md`, protocol i registre de decisions vigents, DEC-UC087 parcial en #942, i les decisions PDF/immutabilitat. No es dona per autoritzat el NIF censal, IDOtro internacional o tipus 07.

## Problemes reals corregits en els propietaris sense duplicar branques

**1. Downgrade del número fiscal en UC-004 V2:** quan `InvoiceBeforePaymentRecipientInput::assertConfirmed` no trobava `FiscalRecipientIdentificationBoundary`, el fallback ES/NIF històric podia acceptar **també** un nou `billing_document` declarat per l'operador. Ara, si existeix `billing_document_source`, s'exigeix el guard canònic; sense ell → **409** abans d'emetre, encara que el document tingui 9 caràcters. La declaració amb font falsificada → **422**. La via antiga ES/NIF sense correcció explícita no es retira. Fitxer `sif/src/Service/InvoiceBeforePaymentRecipientInput.php` propietat #944, commit **c69edc09c9a9a1c6b68a1959d914f583049f9e33**, blob **2bed651071642983cbf3b33d5d26fd29eb814a6e**. Els dos runners de confirmació i preparació propietaris s'han ajustat per no requerir un PASS d'emissió sense #942.

**2. Divergència Unicode de província en proxy i HMAC:** SIF ja rebutjava camps només invisibles i comptava UTF-8 en caràcters; `intranet/SifUc004IssueRequestValidator` i `SifInternalApiClient` encara feien fallback de longitud amb `strlen` i permetien alguns `Cf`. Correccions propietàries:
- #944 proxy `intranet/SifUc004IssueRequestValidator.php`: commit **7b1d1d6d684706fa716f47201dd81a5a1290f550**, blob **db7fb0088ecf301a2ce81a1a79a4b08e2809e76a**.
- #852 client HMAC `intranet/SifInternalApiClient.php`: commit **1219ed45e2f8ed1458fbcaf9181951401e625108**, blob **8e863a0e994e26f450b4b3fc2f802f4a83686143**.
- #944 SIF canònic per aquesta província `InvoiceBeforePaymentProvinceInput.php` blob **c06ea78ba3d9269ff4889b1d742cccbc1f3d0b39**.
- Els tres exigeixen longitud **2–100 punts de codi Unicode**, contingut significatiu i rebuig `Cf`, mantenint noms accentuats i l'origen `OPERATOR_DECLARED`. El canvi no introdueix cap regla fiscal nova.
- Test #852 del transport actualitzat però **NO EXECUTAT** en el nou HEAD HMAC; la paritat dels dos validadors no prova la signatura.

## Recorregut i recuperació confirmats en codi

Operador autoritzat INTRANET (selecció d'entitat encara que el CIF llegat sigui buit, quan es declari document) → validador proxy → signador propietari #852 amb capacitat V2 → validador HTTP SIF → preparació de selecció llegat i `billing_document_source=OPERATOR_DECLARED` → fingerprint autoritatiu → acceptació `InvoiceBeforePaymentFiscalConfirmation` → `FiscalRecipientIdentificationBoundary` de #942 → emissió/registre immutable i cua AEAT → document PDF #928 i notificacions. No existeix substitució automàtica del nom, NIF ni domicili de l'alumne o del pagador.

Errors:
- Document amb UTF-8/control invàlid o província impossible → **422** abans del contracte signat / abans del freeze.
- Canvi de document després de la previsualització → fingerprint diferent → **409** i cal reconstruir la proposta.
- Guard fiscal #942 absent per número nou d'operador → **409**, però la proposta es pot mostrar com a pendent sense publicar cap factura.
- Flag IDOtro real OFF → **409**. El mode ON només s'ha simulat en procés local sense servidor; no autoritza canviar el flag.
- HTTP UC-004 continua amb **503** de cutover, per tant aquestes rutes **no estan operatives a main**. Errors postemissió continuen el circuit de conciliació/incidència existent, sense mutar ALTA, reemetre DS_ORDER ni fabricar refunds.

## Proves executades de codi real (PHP CLI 8.4.24)

| Prova | Fonts exactes (Git blob verificat) | Resultat |
| --- | --- | --- |
| Absència de guard per nova declaració; fallback ES antic; procedència i valors XML | `InvoiceBeforePaymentRecipientInput` **2bed651...**, `SifException` **666b776...**, runner publicat `sif/tests/run-uc087-owner-fallback-no-db.php` **261f4c00ceb339d5e0f1182fd49d8c2ab0120326** | **23/23 PASS amb php -n** |
| Composició dels dos guards reals #942 + #944 (catàleg AEAT de països doblat ES/FR/DE) | Classificador #942 **18baaabd999c65a31ad5f10d9cb248bd982a3b3b** + input #944 **2bed651...** | **9/9 PASS** (NO XSD complet, NO E2E) |
| Proxy INTRA i validació de document / 100–101 caràcters UTF-8 | Proxy **db7fb0088ecf301a2ce81a1a79a4b08e2809e76a** + runner publicat **91dacd689cb532239fbb7e03ffd84eb7edb7d88b** | **24/24 PASS amb php -n** |
| Paritat estricta de província INTRA→SIF amb excepcions 422 i valors retornats | Els dos validadors reals + runner **d7766a211ce3b5d69fd59448dffc24b9a9f28d31** | **22/22 PASS amb php -n** |
| Paritat de camps documentals/consentiment V2 entre validadors INTRA i SIF | INTRA, `InvoiceBeforePaymentHttpInputValidator` **bf1823e4205f8900d11cb9afe017b7f24e8b2436**, input SIF i runner **50d652e58b4f2bab7139dd1ecedceb077428b43e** | **12/12 PASS amb php -n** |
| Regla Unicode pura amb control negatiu del patró anterior | Expressió idèntica a les classes, no executa HMAC/BD | **15/15 PASS** |

Les suites són **independents i se solapen**, no sumar-les com a 105 E2E diferents. El catàleg de països de la prova composta és **doblat**, no l'XSD complet; els altres fitxers de classes indicats són bytes exactes dels blobs de les branques i els runners publicats coincideixen amb el local executat per `git hash-object`.

**CI de #944** actualitzada amb els quatre runners versionats, lints i `php -n`. **No acreditat cap PASS remot** d'aquest nou HEAD. **NO EXECUTAT:** suite completa PHP/composer o autoload de la composició de branques, signer HMAC de #852 sobre HTTP, real MySQL/locks/replay, Redsys, XML/XSD/AEAT, PDF/QR òptic, SMTP, DEV/PRE/PROD.

## Dependència exclusiva del front multi-receptor #856

Auditat a `20d6c190...`: `PackMultiRecipientFrozenRecipientGuard.php` només admet claus `NIF:[A-Z0-9]{5,20}`; `PackMultiRecipientLockedCoverageRepository.php` produeix `NIF:` i contrasta `BILLING_NIF_CIF`, no el choice immutable `NIF/IDOtro`. Encara **no hi ha executor N-F1**; no deduir receptor del participant/finançador ni construir un settlement rival. Incidència amb fitxers i regressió comunicada a la **PR #856 (comentari 6224197118)** per tractar en aquell front, amb el gate internacional OFF. En aquest lot **no s'ha editat** codi F-01.

## Queda realment pendent

**Implementat en candidates:** identificació fiscal SIF, captura WEB/PAY, recuperació immutable, correcció document d'operador, validació Unicode/procedència, PDF tipat i proves no-DB focalitzades.

**Sense decisions/autorització encara:** comprovació censal i titularitat NIF, admissibilitat de IDOtro 02..06 per jurisdicció, tipus 07, política fiscal internacional i multi-receptor F-01; no activar per defecte.

**Integració posterior:** reconciliar les PR i els seus HEAD amb main avançat de manera selectiva quan hi hagi autorització de merge, conservar els canvis dels altres fronts i executar CI/DEV/PRE que l'usuària ha ajornat. **No declarar UC-087 acabada ni GO només pel dossier.**
