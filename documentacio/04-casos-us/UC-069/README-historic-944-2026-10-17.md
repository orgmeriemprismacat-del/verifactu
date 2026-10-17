> **Addenda UC-087 (17/10/2026):** [UC-087 XML en confirmació fiscal d'operador](19-uc087-xml-confirmacio-preview-2026-10-17.md). Implementat i documentat **només en la PR propietària**; les proves focalitzades no acrediten el circuit complet ni el desplegament. Sense merge, activació d'IDOtro ni proves d'entorn.

> **SUCCESSOR D'INTEGRACIÓ UC069 (17/10/2026):** [#1067](https://github.com/orgmeriemprismacat-del/verifactu/pull/1067) ha incorporat signador UC004-V2 de #1064 (aquesta queda **TANCADA SENSE MERGE / SUPERADA PER #1067**) i receptor/auditoria del front #944. Les correccions de província Unicode i client V1/V2 són presents a la candidata conjunta, **no a main**. [Dossier #944/18](18-contracte-v2-signat-i-registre-main-2026-10-17.md). HTTP INTRA continua OFF per 503, CI no acreditada i decisions internacionals pendents. **NO-GO**.

> **CONCILIACIÓ V2 I MAIN (17/10/2026):** [18 · signador V2, receptor HMAC i registre canònic](18-contracte-v2-signat-i-registre-main-2026-10-17.md). La decisió UC069 ja consta a main per #1065; el document de la branca és ara byte-idèntic al canònic. `SifUc004IssueCommand` rebutja qualsevol identificació V2 amb client de capacitat V1 i tota confirmació V2 si no hi ha client V2 real (503 abans de transportar). Test nou de **6 casos PREPARATS, NO EXECUTATS**; [evidència SHA](../../05-proves-i-evidencies/UC-069/2026-10-17-capability-v2-cross-pr.json). Client signador separat #1064 i receptor #944 continuen pendents d'integració coherent i proves, HTTP INTRA OFF. **UC069 NO-GO.**

> **REVISIÓ DE FORMULARI V2 · 17/10/2026:** [13 · Versió d'actiu JS fiscal](13-versionat-actiu-formulari-fiscal-v2-2026-10-17.md). La pàgina UC004 ja usa `?ver=20261017-uc069-v2` en lloc de la referència pre-V2 `20261009-p06`, i el JS conté captura explícita de país, tipus i document. **5/5 comprovacions estàtiques GitHub PASS**, runner exacte i navegador encara NO EXECUTATS; [evidència acotada](../../05-proves-i-evidencies/UC-069/2026-10-17-formulari-v2-cache-static.json). Release HTTP continua OFF i UC-069 global NO-GO.

> **SESSIÓ FISCAL SEGURA · 17/10/2026:** [12 · Identitat i deserialització tipada](12-identitat-sessio-i-deserialitzacio-2026-10-17.md). Els cinc AJAX UC004 ja no fan `unserialize` general; una classe compartida exigeix principal coincident amb l'actor autenticat i evita reserialitzar un graf INTRANET incomplet. **19 PASS PHP purs amb dobles, 5 PASS de revisió estàtica GitHub**, sense sessió real ni E2E; [evidència](../../05-proves-i-evidencies/UC-069/2026-10-17-sessio-tipus-19-pass.json). El gate HTTP segueix OFF; UC069 global no està integrat ni és GO.

> **PROVES REALS ACOTADES · 17/10/2026:** [evidència del cutover HTTP OFF](../../05-proves-i-evidencies/UC-069/2026-10-17-intranet-gate-off-local.json): 48 PASS PHP sobre **prefixes exactes reconstruïts**, 6 lint d'aquests prefixes i 6 comprovacions estàtiques de les rutes íntegres a GitHub. Runner complet 54 casos **NO EXECUTAT**; no hi ha cap flag ON ni autorització de desplegament. Fallback central TEST HTTP #852 [corregit en branca](https://github.com/orgmeriemprismacat-del/verifactu/commit/b8fbd50aa85f0963bfd52f6bce3eabd3f36c2234). **SUPERADA PARCIALMENT** la dependència anterior de #852, no la integració global.

> **PUBLICACIÓ CONTROLADA · 17/10/2026:** [11 · Gate HTTP INTRANET UC004 OFF per defecte](11-gate-publicacio-http-intranet-2026-10-17.md). Els sis punts d'entrada passen de 503 incondicional a 503 per `SIF_UC004_INTRANET_HTTP_ENABLED !== '1'`. El flag no s'ha activat; una futura prova ON requereix autorització i entorn aïllat. `Date.php` s'ha promocionat selectivament, sense recuperar escriptures fiscals legacy. Prova de 54 assercions incorporada al workflow però no declarada PASS sense execució. **UC-069 NO-GO**.

> **REVALIDACIÓ 17/10/2026 · TEST HTTP FAIL-CLOSED:** [10 · Bypass de confirmació fiscal en TEST (SAPI)](10-bypass-test-sapi-failclosed-2026-10-17.md). S'ha corregit a #944 el guard `InvoiceBeforePaymentFiscalConsentGate`: l'única excepció sense callback és `test/testing + PHP_SAPI=cli`, no `pay-test` HTTP. **24/24 proves pures PASS**, `php -S` sintètic abans HTTP 200 → després HTTP 403; [evidència SHA](../../05-proves-i-evidencies/UC-069/2026-10-17-test-sapi-consent.json). **#852 encara té el fallback de dependència absent pendent** ([comentari propietari](https://github.com/orgmeriemprismacat-del/verifactu/pull/852#issuecomment-6225859520)). Main revisat `89859625f94629c56d83649cf7c62358a962f22d`; canvis només en branca, no merge ni activació. Les afirmacions antigues sobre TEST sense callback queden **SUPERADES PARCIALMENT** per aquesta restricció; UC-069 global continua PARCIAL / NO-GO.

> **UC-087 · document fiscal declarat per l'operador (16/10/2026):** [09 · Número de document fiscal V2, CIF llegat buit i fingerprint](09-numero-document-fiscal-uc087-2026-10-16.md). Implementat **a les candidates #944/#852**, el número no s'infereix ni s'actualitza a `entitats`; SIF conserva `OPERATOR_DECLARED`, obliga a nou preview i denega clients antics (503). **22 PASS PHP del mètode de normalització exacte, 8 PASS del lector de BD amb PDO simulat i 15 PASS del contracte JS estàtic**, no E2E ni suite completa. **SUPERADA PARCIALMENT** la menció antiga d'operador sense número de document; consulta fiscal/IDOtro i integració encara NO-GO. No merge ni desplegament.

> **Addenda actual UC-087 / operador UC-004:** [07 · Identitat declarada i Unicode en confirmació fiscal](07-uc087-operador-unicode-2026-10-16.md). Barreres de província i presència publicades en #944, 15 PASS locals del normalitzador amb excepció simulada; suites completes i entorn NO EXECUTATS. Capture V2 i HMAC ja en candidates, sense activació.

> **CORRECCIÓ ADDITIVA · 16/10/2026:** [paritat de forma JSON als endpoints UC-004](08-paritat-json-entrada-uc004-2026-10-16.md): el JSON `{"inscription_ids":{"0":11}}` no es pot convertir silenciosament en `[11]` després de descodificar-lo com a array PHP. L'INTRANET i el SIF comproven ara la forma JSON original, **després d'autenticació/CSRF i abans de normalització**. Proves locals **17 SIF + 37 INTRANET = 54 PASS** amb PHP 8.4.24 `-n`, més 6 controls de font estàtics; [manifest d'evidència](../../05-proves-i-evidencies/UC-069/2026-10-16-json-shape-54-pass.json). **Implementat només a PR #944, no a main; entrades 503 i NO-GO preservats.** Els 48 PASS de la revalidació anterior continuen sent evidència històrica, no el comptatge de l'últim lot.

> **CONTINUACIÓ DE CODI I PROVES · 16/10/2026:** [fronteres V2, origen dels camps, proves PHP `-n` i dependències](07-continuacio-validacions-v2-i-proves-2026-10-16.md). En aquesta candidata #944 s'han corregit la manca de país explícit al proxy V2, la conversió indeguda d'objectes JSON en llistes d'inscripcions i el tractament UTF-8 d'observacions a INTRANET/SIF. **14 SIF + 34 INTRANET PASS locals** amb els blobs exactes i sense `mbstring`; 1 diagnòstic WEB/PAY–UC087 passa amb normalitzadors exactes i catàleg ES/FR de prova (no XSD complet). **Main actual `23d37db9ceb5b919fd9349ee1aee0c7cf9de0c0c`**, PR encara DRAFT, cap merge ni activació. [Evidència i SHA](../../05-proves-i-evidencies/UC-069/2026-10-16-v2-fronteres-php-n.json).

> **REVALIDACIÓ POSTERIOR · 16/10/2026:** [main actual i contracte WEB/PAY–UC087](06-reauditoria-main-actual-contracte-uc087-2026-10-16.md). **SUPERADA PARCIALMENT** la troballa anterior «#945 descarta `id_type/id_country`»: el HEAD #945 `4f2512374f008fbd06466ba1a71f10f270618cc2` ara conserva aquests camps (`CourseBillingConfirmationPolicy.php` blob `64b7ed63`). **Només revalidació estàtica, no PASS del diagnòstic combinat ni integració.** Main `d86dbe48e24dc3156296b071f99cc0354ad4f418`; #944 encara DRAFT i entrades 503. Els apartats i resultats antics es mantenen com a fotografies anteriors, SUPERADES PARCIALMENT en aquest punt.

> **Continuació UC-128 al mateix front propietari:** [presència mínima Unicode](05-uc128-validacio-unicode-2026-10-16.md). El transport provincial ja existeix a #852/#944; es corregeix l'acceptació d'espais Unicode sense crear un segon validador. Proves de la cadena signada i regressions reexecutades; no és integració ni desplegament.

# UC-069 · Confirmar i congelar dades fiscals abans d'emetre

**Estat:** PARCIAL — codi i documentació a la PR [#944](https://github.com/orgmeriemprismacat-del/verifactu/pull/944), **no integrat a main ni desplegat**. El circuit INTRANET UC-004 conserva els bloquejos `503`. La confirmació unificada WEB/PAY no queda certificada per aquest lot.

## Estat actual: receptor explícit V2

[Consolidació del receptor i prova conjunta amb #942/#871](05-receptor-explicit-v2-i-consolidacio-2026-10-16.md). El tram INTRANET UC004 disposa de captura explícita de país/document, HMAC V2, preview emetable o pendent de revisió, snapshot i evidència/replay. **Implementat en candidates, no main ni activat.** IDOtro continua OFF.

**UC-069 global PARCIAL:** la troballa WEB/PAY #945 de pèrdua d'`id_type/id_country` correspon als blobs anteriors i està **SUPERADA PARCIALMENT** al HEAD nou de #945; la prova focal amb #942 és PASS, no equival a integració. Multireceptor #856, variants i proves d'entorn continuen pendents. No es duplica el front #945. Les notes anteriors sobre país fix com a límit de la fotografia fiscal queden SUPERADES PARCIALMENT per aquesta captura declarada.

## Continuació actual: contracte connectat en candidates

[Proxy, signador i emissor central coordinats](04-continuacio-contracte-signat-i-emissor-2026-10-16.md). El transport fiscal i el guard central UC004 ja estan implementats entre #944 i la PR propietària #852. **SUPERADA PARCIALMENT** la seva manca de codi indicada al tall següent; cap merge ni activació. Prova conjunta: 21 casos signador/proxy, 8 receptor SIF, 6 entrada central PASS amb dobles, més 69 SIF, 67 validador i els controls JS. No equival a HTTP/MySQL reals ni completa totes les variants UC-069.

## Reauditoria actual (16/10/2026)

[Main fixat, recorreguts, consolidació de captura i dependències](03-reauditoria-main-i-captura-provincia-2026-10-16.md): `main@ac7ca979e6e9019bf425f60054038c9f60a8b6d4`, candidata pare `a428a0ba8a3e5f80c48869791b2dfed68bb4225b`. Captura de província i consentiment normalitzat completats en aquesta branca; proxy/client HMAC encara pendents de #852. Entrades 503 preservades.

**Execució d'aquesta sessió:** 133 casos PHP PASS (66 SIF + 67 INTRANET), 12 casos JavaScript amb dobles PASS, 12 comprovacions estàtiques JS PASS, 31 lint PHP PASS. PHP 8.3.6 amb mbstring i Node 24.19.0; no MySQL, HTTP ni navegador real. [Evidència i hashes](../../05-proves-i-evidencies/UC-069/2026-10-16-reauditoria-execucio.json). Els resultats anteriors es conserven com a fotografies històriques.

## Font funcional vigent

- [DEC-UC069-CONFIRM-2026-10-16-01](../../../00-control/01-governanca/DEC-UC069-CONFIRM-2026-10-16-01.md): confirmació web integrada a la comanda quan sigui equivalent i editable, o confirmació d'operador autenticat a intranet. **SUPERADA PARCIALMENT** l'obligació de pantalla fiscal independent, no els controls.
- [Auditoria fixada per SHA i matriu de fronteres](00-auditoria-confirmacio-fiscal-2026-10-16.md).
- [Implementació UC-004, diagrama de seqüència i dependències](01-implementacio-confirmacio-uc004-2026-10-16.md).
- [Província fiscal ES confirmada, procedència i límits de l'operador](02-provincia-confirmada-i-procedencia-2026-10-16.md).
- [Evidència exacta de proves locals](../../05-proves-i-evidencies/UC-069/2026-10-16-confirmacio-fiscal-no-db.json).
- [Evidència additiva de 66 PASS amb els blobs de província](../../05-proves-i-evidencies/UC-069/2026-10-16-provincia-confirmada-66-pass.json); la foto anterior de 42 PASS es conserva.
- [Control de resposta tardana de preview — 11 invariants estructurals, sense navegador](../../05-proves-i-evidencies/UC-069/2026-10-16-preview-concurrency-static.json).

## Codi nou d'aquesta candidata

- `sif/src/Service/InvoiceBeforePaymentFiscalConfirmation.php`: valida la previsualització fiscal i l'actor/rol habilitat.
- `sif/src/Repository/InvoiceBeforePaymentFiscalConfirmationRepository.php`: escriptura i comprovació de perfil fiscal/auditoria vinculats a la factura, dins la transacció.
- `sif/src/Service/InvoiceBeforePaymentFiscalConsentGate.php`: prohibeix l'emissió sense callback en entorns diferents de TEST sintètic.
- `sif/src/Service/InvoiceBeforePaymentHttpInputValidator.php`: exigeix consentiment booleà exacte a la frontera de l'API interna SIF.
- `sif/src/Service/InvoiceBeforePaymentService.php`: passa el callback a `InvoiceService` i en comprova els efectes **abans del commit**.
- `intranet/SifUc004IssueRequestValidator.php` i `intranet/js/alumnes-genera-factura-abans-pagar.js`: acceptació explícita i dades fiscals visibles, sense activar els endpoints.

## Proves separades

**Executat local (PHP 8.4.24, fonts exactes GitHub):** 66 comprovacions PASS / 0 FAIL en sis runners selectius sense BD. Els 15 casos de persistència utilitzen un doble PDO: **no equivalen a MySQL ni acrediten locks/transaccions reals**. El fitxer JSON d'evidència fixa els SHA i els límits.

**Pendent / ajornat:** suite funcional completa, MySQL8, dues sessions, sessió/CSRF/HMAC real, comprovació del perfil físic, enviaments, PDF/QR/AEAT/SMTP, PRE/PROD, desplegament. GitHub Actions ha informat `failure` amb jobs sense passos: no és execució de les proves PHP.

## Dependències NO duplicades

- **#852:** el client signat `intranet/SifInternalApiClient.php` **ja transporta país, consentiment i província a la seva branca**, però no és a `main`; el desajust específic d'espais Unicode del client directe s'ha notificat al seu [fil](https://github.com/orgmeriemprismacat-del/verifactu/pull/852#issuecomment-6218593037). Integració i comprovació E2E pendents; **NO-GO**.
- **#871:** precisió monetària del builder UC-004, mantenint els deltes d'aquella PR.
- **#945/#942:** dades fiscals mínimes, província espanyola i identificació per país. La BD llegat d'entitats no proporciona província acreditada al snapshot UC-004; no inferir-la a partir de CP ni de l'alumne.
- **#885:** checkout de CURS. La confirmació WEB integrada a comanda no s'ha refet aquí.
- **#856:** multi-receptor PACK/GRUP, sense productor general de consentiment per inscripció.
- **`InvoiceService::issueInvoice` directe:** servei central compartit; cal verificar que no es pugui eludir el guard UC-069 fora del recorregut `InvoiceBeforePaymentService`.

Els documents i UML històrics de `documentacio-pendent-validacio/` es mantenen amb el seu estat original; aquesta carpeta és el punt d'entrada canònic de la revisió específica, no una promoció indiscriminada.

**Restriccions:** cap merge, desplegament, FTP, migració de base de dades, secrets ni activació de flags. La UC no es declara acabada fins que el recorregut i les dependències es validin i s'integrin.
