# UC-069 · Reauditoria del main actual i reconciliació UC-087/UC-128 — 16/10/2026

**Estat:** PARCIAL / NO-GO. Aquest document és una **addenda revalidada**, no un certificat d'activació ni una substitució dels dossiers 00–05; les seves fotografies anteriors queden conservades. **Sense merge, rebase, desplegament, FTP, migració, activació de flags ni dades reals.**

## Abast i referències verificades

- Main canònic revisat: `d86dbe48e24dc3156296b071f99cc0354ad4f418`; `AGENTS.md`, `documentacio/README.md`, `intranet/README.md`, `sif/README.md`, registre i protocol de decisions consultats. La fitxa `documentacio-pendent-validacio/06-fitxes-funcionals/uc-069.md` conserva estat `STRUCTURED_DRAFT_NEEDS_CASE_REVIEW / NOT_COMPLETE`.
- PR propietària UC-069 #944 `2424635ad74313d91df0a9dffc56b5ccd3d8fb88`; client HMAC i guard compartit #852 `f2f4227942982356e3f63481d3d7e1eee382c88d`; receptor UC-128/UC-087 #945 `4f2512374f008fbd06466ba1a71f10f270618cc2`; classificació fiscal #942 `3efe6c6c818bf03a00428f8ae2dc18f7f4365bf3`; precisió UC004 #871 `a0704acd9bbe533e1d621c8165d2dc0d55d7b4db`; multireceptor #856 `3cf4b916765b26cd6072a602ddced64a4237dcec`; checkout CURS #885 `a86de5f8436742b72bc2bca6dce276a74a80317f`.
- En el tall revisat, **totes aquestes PR continuen obertes i DRAFT**. No s'ha tractat cap blob de branca com a integrat a main.

## Troballa actualitzada: defecte de WEB/PAY superat *en codi de branca*

**SUPERADA PARCIALMENT la troballa `UC069-WEB-IDTYPE-945` del dossier 05**, limitada al normalitzador de la candidata #945; no equival a haver resolt la integració global.

- El dossier 05 descrivia el blob antic de `sif/src/Service/CourseBillingConfirmationPolicy.php` (`2dc9ead86bc858822a8f07011152fadd80205ccf`) que perdia `billing.id_type` i `billing.id_country`.
- El **blob actual** de la mateixa classe en #945 és `64b7ed63cd137979023b52f1ebe5cf2e9e72691d`. Crida `FiscalRecipientIdentificationBoundary::normalizeForCheckout()` i copia explícitament `id_type` i `id_country` al snapshot `billing`. És una correcció de la PR propietària, **no implementada per aquest front ni integrada a main**.
- El consum fiscal #942, `sif/src/Service/FiscalRecipientIdentificationBoundary.php` blob `b83f70603bc935ead72e357b34b1b40fb2ab7f5b`, distingeix domicili de classe documental: FR amb NIF espanyol explícit es pot classificar; IDOtro continua **OFF** si `SIF_UC087_IDOTRO_ISSUANCE_ENABLED` no és `1`. No s'ha activat.
- `sif/tests/diagnostics/uc069-web-recipient-contract.php` de #944 continua essent el diagnòstic transversal executable. El seu anterior **FAIL correspon als blobs antics**; s'ha verificat ara el nou codi font per revisió estàtica, però **no s'ha executat el diagnòstic amb els dos arbres complets combinats**. Per tant, no convertir-lo en PASS PHP ni dir que el recorregut real funciona.
- `main` encara té `CourseBillingConfirmationPolicy.php` blob `7ef1d6981e13538cda6d0d3dc17e71651f53e373` **sense** el transport explícit dels dos camps. La integració coherent de #945 i #942 encara és necessària.

## Recorregut observat i errors

1. **Pantalla UC004 / INTRANET:** `intranet/alumnes-genera-factura-abans-pagar.php` i `intranet/ajax/alumnes/sifFacturaAbansPagar.php` de main bloquegen amb HTTP **503 i return** abans del codi de sessió/negoci. El descarregador `intranet/ajax/alumnes/sifFacturaAbansPagarDocument.php` també conserva 503. **No retirar aquests gates** sense autorització de tall i verificació de les dependències.
2. **Candidata #944:** selecció d'inscripcions i entitat, rol/CSRF, captura explícita de país, tipus documental i província, invalidació de la previsualització quan canvien dades. El validador exigeix acceptació literal `true`; errors de forma → **422**, permís insuficient → **403**.
3. **#852:** `intranet/SifInternalApiClient.php` produeix contracte signat `UC004-V2`; SIF autentica HMAC i rol abans de reconstruir les dades WEB/INTRANET. `UC004-V1` només admet preview; confirmació V1/consentiment absent → **422** sense degradar la versió.
4. **Preparació/confirmació #944:** càrrega autoritativa de selecció/receptor, imports via assembler de #871, procedència `OPERATOR_DECLARED`, hash i relectura de la proposta. Divergència material respecte del fingerprint → **409**, manca de dada/identificació → 422 o bloqueig fiscal, sense mutació d'una intenció anterior.
5. **Emissió i recuperació #944 + #852:** el guard d'UC004 exigeix callback d'evidència fora de TEST sintètic i en verifica el resultat **dins la transacció fiscal**. `billing_profile_history` versió 1 i **un sol** `sif_audit_event` amb UUID/hash constitueixen la postcondició: replay equivalent reutilitza; replay divergent o factura anterior sense evidència → conflicte, sense fabricar acceptació retroactiva.
6. **Postcommit:** cua/generació del document PDF i recuperació idempotent separades; error de l'adaptador documental no reescriu ni duplica la factura (`UC004_DOCUMENT_ADAPTER_FAILED`). UC069 **no crea CHARGE ni correu autònom**. No s'ha acreditat delivery SMTP, PDF/QR, XML/AEAT ni worker real.

## Contrast codi-drive/original i classificació per fitxer

| Fitxer o conjunt | Main / origen | Classificació al tall | Acció |
| --- | --- | --- | --- |
| `intranet/alumnes-genera-factura-abans-pagar.php` | Main `7dc0c10`; codi-drive `e3cc579` | **Adaptat/ja consolidat** amb bloqueig 503, respecte l'origen sense gate | Conservar; no promocionar versió antiga |
| `intranet/ajax/alumnes/sifFacturaAbansPagar.php` | Main `e68b876`; codi-drive `11bd886` | **Adaptat** al client modern/CSRF i 503; V2 preparat a #944/#852 | No duplicar |
| `intranet/js/alumnes-genera-factura-abans-pagar.js` | Main `6cafed39`; codi-drive `b801e84`; original `7ed2f0a`; #944 `af057cbc` | **Adaptat en #944**; main conserva millores de polling i rutes relatives | No restaurar generador fiscal original |
| `intranet/SifInternalApiClient.php` | Main `fbca765`; codi-drive `3744c65`; #852 `ecd606a` | **Pendent de promoció** des de #852, sense perdre la resta d'operacions | Propietat #852 |
| `sif/src/Service/InvoiceBeforePayment*...` + repositori d'evidència | Alguns serveis a main; writer `InvoiceBeforePaymentFiscalConfirmationRepository.php` encara **absent** a main | **Adaptat/implementat en #944**, no integrat | Propietat #944 |
| `sif/src/Service/CourseBillingConfirmationPolicy.php` | Main `7ef1d698`; #945 `64b7ed63` | **Adaptat en #945**, recupera classificació documental | Propietat #945 |
| `sif/src/Service/FiscalRecipientIdentificationBoundary.php` | #942 `b83f7060` | **Pendent de promoció** amb catàleg/flags, sense autorització fiscal d'IDOtro | Propietat #942 |
| `sif/src/Service/InvoiceBeforePaymentServerPayloadAssembler.php` | Precisió monetària en #871 | **Adaptat en #871** | No sobreescriure |
| PACK/GRUP/REGAL, checkout CURS i `InvoiceService` directe | Implementacions parcials a main; extres #856/#885/#852 | **Cobertura per variant pendent de verificació**; no generalitzar UC004 | Propietats separades |
| Fitxa funcional/UML històrics | `documentacio-pendent-validacio/` | **Pendent de promoció selectiva**, no validat íntegrament | Conservar històric |

El codi-drive prové de canals adaptats anteriors; les diferències de hash **no impliquen automàticament un error**. Les rutes fiscals originals que escrivien al llegat estan substituïdes; no s'han alterat `original/` ni `codi-drive/`.

## Proves i evidència, sense extrapolacions

- **PASS de revisió estàtica d'aquesta reauditoria: 12/12** comprovacions de contracte sobre blobs reals, incloent 503 primerenc, consentiment estricte, persistència+auditoria, V2/HMAC, guard central i camp documental de #945. Són **inspeccions de font**, no proves unitàries PHP.
- **Proves PHP de la reauditoria actual:** s'han reconstruït **quatre fitxers PHP exactes** i contrastat el seu Git blob SHA amb #944/main: `SifUc004IssueRequestValidator.php` (antic `a3b78276`, corregit `914f5c45`), `InvoiceBeforePaymentProvinceInput.php` (`8b2c341b`), `InvoiceBeforePaymentRecipientInput.php` (`439c5080`) i `SifException.php` (`666b776e`). **4/4 PHP lint PASS; 30/30 comprovacions PHP focals PASS després de corregir** el defecte Unicode; abans, **27 PASS / 1 FAIL**. Harness focal local en PHP 8.4.24 amb absència de mbstring, **no** checkout complet ni el runner íntegre del repositori. Les evidències anteriors de #944 (80 SIF, 9 preparació amb dobles, 67 validador, 15 receptor i 6 entrada central) i de #945 (180 PHP) **no s'han reexecutat** en aquesta sessió. No sumar-les ni atribuir-les a MySQL, HTTP o E2E.
- **CI remota:** al SHA #944 `2424635`, el workflow `UC-069 fiscal confirmation no-db` run **38900733390** és `failure`; el job `uc069-no-db` no mostra passos executats al resultat consultat. A #945 `4f25123`, `UC-128 PAY confirmation CSP and compatibility` run **38900902627** també és `failure`, sense passos visibles. **No es pot inferir el motiu, ni atribuir un FAIL funcional PHP.**
- **NO EXECUTAT / expressament ajornat:** PHPUnit integral, MySQL 8 transaccions/locks/nonce/dues sessions, HTTP/TLS/HMAC real amb sessió/CSRF, navegador/CSP, firma Redsys/callback/worker, PDF/QR/XML/AEAT/SMTP, migracions i hosting DEV/PRE/PROD. Les configuracions i dades reals encara no estan verificades.

## Límit de consolidació i dependències

- Cap implementació competidora: **#944** captura/recorder/dispatcher, **#852** signador/guard central, **#945/#942** normalització i política, **#871** imports, **#856** multireceptor i **#885** CURS. Abans de consolidar, reconciliar a main per fitxer i dependència (incloent l'índex compartit de decisions), verificar la nova versió del normalitzador amb el diagnòstic #944 i preservar millores simultànies.
- La decisió `DEC-UC069-CONFIRM-2026-10-16-01` és a **#944**, no encara norma documental integrada a main; `DEC-PAY-BILLING-CONFIRM-2026-10-12-01` queda **SUPERADA PARCIALMENT** només en l'exigència de pantalla independent universal, no en les garanties.
- **Pendents de codi/prova:** manca integració de les PR i demostració de les variants no-UC004; no es pot declarar cap defecte no reproduït com a error de runtime absent. El diagnòstic del normalitzador abans fallava i **ara cal repetir-lo sobre els HEAD actuals**. La política/validació fiscal internacional i dades d'entorn continuen NO-GO.
- **Condició de tancament:** contracte fiscal i comercial congelat abans d'intenció/emissió a **cada variant activada**, autorització i evidència verificables, reintents/concurrència, documents/avisos coherents, proves adequades i GO d'entorn separats. Cap merge ni activació implícita per aquest document.

**Procedència:** [PR #944](https://github.com/orgmeriemprismacat-del/verifactu/pull/944) · [#852](https://github.com/orgmeriemprismacat-del/verifactu/pull/852) · [#945](https://github.com/orgmeriemprismacat-del/verifactu/pull/945) · [#942](https://github.com/orgmeriemprismacat-del/verifactu/pull/942) · [#871](https://github.com/orgmeriemprismacat-del/verifactu/pull/871). La present reauditoria actualitza el tall temporal, **no suprimeix** resultats o decisions històrics.

## Correcció reproduïda i publicada al mateix front #944

**UC069-PROXY-PROVINCE-UNICODE — FAIL → PASS (acotat).** El validador `intranet/SifUc004IssueRequestValidator.php` acceptava com a `billing_province` dues NBSP (`U+00A0`) perquè la comprovació de longitud i caràcters de control no exigia cap caràcter no blanc Unicode. El SIF `InvoiceBeforePaymentProvinceInput::normalize()` ja rebutjava aquest valor amb `preg_match('/\\S/u', ...) !== 1`. Això causava un desajust entre acceptació tipada del proxy i la frontera SIF: **no s'ha comprovat cap emissió indebuda**; la frontera posterior falla tancada.

- **Canvi de codi a la PR propietària, no branca competidora:** afegida exactament la mateixa exigència `/\\S/u` al proxy. Blob nou `914f5c457fa723b8848ecf43a3d1b76148c27d98`, commit [`b2433873`](https://github.com/orgmeriemprismacat-del/verifactu/commit/b2433873bedc233a5f3718c6ee67302ad394d350).
- **Regressió al runner existent** `intranet/tests/test-uc004-issue-request-validator.php`: NBSP (`U+00A0`), EM SPACE (`U+2003`) i UTF-8 invàlid (`FF FF`) com a casos 422, sense relaxar els vectors existents. Commit [`9968e3cc`](https://github.com/orgmeriemprismacat-del/verifactu/commit/9968e3ccb59ea6ef15df280cafd39b038c6f1314), blob `4ff65b7afa5972b2d409228f2d7d0d0bc9d46981`.
- **Reproducció PHP d'aquesta sessió:** amb els blobs exactes copiats, `php -l` 4 PASS, vector abans de correcció **27 PASS / 1 FAIL** (província NBSP acceptada al proxy), després **30 PASS / 0 FAIL**, incloent NBSP, EM SPACE i UTF-8 invàlid. **No executats** runner PHP oficial íntegre ni l'HTTP ni l'emissió transaccional.

Aquesta correcció és de paritat de validació a la frontera, **no una regla fiscal nova**, no introdueix fonts postals, no canvia dades o factures i no desbloqueja el 503. La UC global es manté **PARCIAL / NO-GO**.
