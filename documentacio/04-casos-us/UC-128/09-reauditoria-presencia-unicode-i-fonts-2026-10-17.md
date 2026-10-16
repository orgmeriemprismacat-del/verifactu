# UC-128 · Reauditoria del 17/10/2026: presència fiscal visible, fonts i límits

> **VIGENT PER AQUEST DELTA DE #945; SUPERADA PARCIALMENT** l'afirmació dels dossiers 06–08 que la presència mínima no tenia altres defectes executables identificats. Aquests dossiers i les seves proves continuen sent evidència històrica del SHA corresponent; no equivalen a proves d'aquest nou HEAD.

## Tall i propietat

- Repositori: `orgmeriemprismacat-del/verifactu`. `main@89859625f94629c56d83649cf7c62358a962f22d`, sense canvi en aquest treball.
- `AGENTS.md` de main: blob `8ece6077a291e927a528219a3fc70a4564fadaef`; protocol de decisions `cbaed7b42c4f4134b3d9ecce75b8af2ecc1c63da`; registre de decisions main `1515b87bb4a6f8605ffb00e57e5cab240751fd62`.
- PR propietària [#945](https://github.com/orgmeriemprismacat-del/verifactu/pull/945), preincrement `e4f7fe5f5d4c0246b52ddde8e9503598b426e75b`, DRAFT i no integrada. Decisions: `DEC-GOV-2026-10-11-01` i `DEC-PAY-BILLING-CONFIRM-2026-10-12-01` a main; `DEC-UC128-MINIM-2026-10-16-01` només en aquesta candidata.
- Dependències al tall: [#944](https://github.com/orgmeriemprismacat-del/verifactu/pull/944) (INTRANET/emissió V2), [#852](https://github.com/orgmeriemprismacat-del/verifactu/pull/852) (transport/issuer), [#942](https://github.com/orgmeriemprismacat-del/verifactu/pull/942) (identificació NIF/IDOtro), [#856](https://github.com/orgmeriemprismacat-del/verifactu/pull/856) (PACK/GRUP multireceptor), [#1003](https://github.com/orgmeriemprismacat-del/verifactu/pull/1003) (sessió PACK) i [#885](https://github.com/orgmeriemprismacat-del/verifactu/pull/885) (CURS). Totes les candidates consultades són obertes; no computar-les com a integrades a main.
- **No es canvia la decisió postal:** la validació automàtica de correspondència país–CP–població, font geogràfica versionada, cas de discrepància i propagació continuen **AJORNADES EXPRESSAMENT**. Es preserva `poblacions_validar` com a candidats, no com a dades validades.

## Defecte focal i correcció real al codi

`preg_match('/\S/u', ...)`, tot i rebutjar NBSP/EM SPACE, **acceptava** els caràcters de format Unicode U+200B (ZWSP), U+202E (control bidi) i U+FEFF (BOM) com a presència fiscal: el valor podia ser tècnicament no buit, però invisible. Afectava la província ES i els mínims de nom, adreça, CP i ciutat a PAY/SIF. La classe de document del receptor d'UC-087 ja tenia un control `Cf` propi; aquest increment no el duplica.

A **la mateixa PR #945**, dos validadors exigeixen UTF-8 vàlid i un caràcter visible diferent d'espai o `\p{Cf}` quan un camp és present. La província continua obligatòria únicament amb domicili `ES`. Les dades amb lletres visibles i accents es preserven; no es reescriuen ni normalitzen CP i ciutat. No hi ha canvi de política legal per tipus de factura, ni consulta remota, ni edició del snapshot.

| Fitxer | Acció i blob nou | Commit publicat |
| --- | --- | --- |
| `web/inc/CourseBillingConfirmation.php` | ADAPTAT; `efb6b805688ca2ce2c81aea3694395f96e1d3f66` | `799ca2c79efd29b26ac83653c74f51085a8bed5e` |
| `sif/src/Service/CourseBillingConfirmationPolicy.php` | ADAPTAT; `287e7e2007c007a863dba58c4c62ac8909ac9aec` | `e25a8b2924c6d34997bfb42803e4d2050394c904` |
| `web/tests/uc128_billing_minimum_test.php` | AMPLIAT; `0588dfbc641430d739f4bf6bc22abe1224a63693` | `ed731cfa48b349331fe40244bceaabd00236f9cc` |
| `sif/tests/run-uc128-fiscal-address-pure.php` | AMPLIAT; `da8a727d57354299543bdee302464154937535e0` | `7def2478dce28244c62dcd5e61128dc1a3a465b6` |
| `sif/tests/run-uc128-delegated-fiscal-address-pure.php` | AMPLIAT; `941cde2f82238c0222baba9c829b525cdf6852de` | `a3e8d61ee4fa5c9090519a47f6889feb42ccffe9` |

Els tres runners mantenen els seus casos previs i afegeixen **75 comprovacions esperades** (15 PAY + 15 SIF + 45 per GRUP/PACK/REGAL delegats). Les noves etiquetes `33/33`, `35/35` i `93/93` són **expectatives al codi, NO resultats executats**. Aquests cinc blobs s'han rellegit després dels commits; coincideixen amb els canvis presentats.

## Recorregut inspeccionat i frontera de confiança

1. La WEB origina/consulta matrícula a `web/ajax/enviarInscripcio.php` i eventualment dades candidates per a revisió postal. El receptor fiscal **no** es pot derivar necessàriament de l'alumne o l'adreça acadèmica d'una empresa.
2. A PAY, `web/pagina_confirmar_facturacio_{automatic,grup,pack,regal}.php` demana confirmació i els quatre confirmadors de sessió gestionen token i abast, CSRF, caducitat, dades escapades i nonce només després de validació. La candidata #945 comprova sessió/CSRF **abans** de retornar un error de camp recuperable a CURS, GRUP i REGAL. **PACK:** el fitxer és de #1003 i el seu ordre encara és incorrecte (normalitza abans del CSRF).
3. L'API PAY→SIF ha de verificar signatura i identificació comercial. `CourseBillingConfirmationPolicy` revalida receptor fiscal, pagador declarat diferent i `confirmed_at`; les polítiques delegades fan el mateix guard abans d'intent; una confirmació del navegador no és cobrament.
4. `RedsysCoursePaymentIntentService` passa el consentiment a `confirmed_billing` / `declared_payer` / `billing_confirmed_at` del context i manté comparació estricta amb l'intent congelat; els serveis PACK/GRUP/REGAL i l'emissor intern són dependències amb fronts propis.
5. `LegacyCourseInvoicePayloadBuilder` prefereix `confirmed_billing` quan existeix, però conserva el fallback a dades d'inscripció quan **no** existeix. És un **límit identificat**: cal demostrar quines entrades poden invocar-lo sense consentiment confirmat abans d'afirmar cobertura universal; no es modifica un builder fiscal de context compartit sense traçar el seu consumidor i el requisit legal. `InvoicePayloadValidator` general no valida correspondència geogràfica.
6. `InvoiceRepository` persisteix el receptor i `BILLING_*`, línies, control fiscal i cua al SIF. Documents/PDF/QR, AEAT, sincronització, avisos SMTP i recuperació operativa són dependències de sortida, **no validades en aquest lot**.

**Errors i recuperació:** error corregible de dades amb token/sessió/CSRF legítims → 422 editable, preservant entrada escapada i sense nonce; token, identitat, abast o CSRF fals → denegació conservadora (409 per confirmació caducada); PAY/SIF amb Unicode format-only → validació fallida; canvi posterior a intent fiscal/`DS_ORDER` congelat → conflicte/conciliació, mai mutar-lo; factura emesa → classificar amb UC-120/074/005, mai editar `BILLING_*`/PDF.

## Comparació canònic / codi-drive / original

| Font, ruta i SHA de blob al tall | Classificació | Tractament |
| --- | --- | --- |
| `web/ajax/enviarInscripcio.php`, main `981782d947158257a7cc5eabaa5846b4dd2311a0`; `codi-drive/web-actual/ajax/enviarInscripcio.php` `8bbb14c764ca4e576ef5da61812e7a3775a5c970`; `original/web/ajax/enviarInscripcio.php` `2c730d9193ff36b698d341e329a8f77273e3f089` | **JA CONSOLIDAT** per matrícula actual; diferències verificades, no es dedueix defecte pel SHA | No restaurar scripts originals ni vies fiscalment antigues |
| `intranet/ajax/alumnes/guardarDadesFactura_Factures.php`, main `20548601e3e226e056567daea0d6f6125ac2d7e2`; codi-drive `9c460c5f50cc575f85dbb93b0a492a7ce01bf812`; original `bf502220098c3f5151bc28c80b36c27ec0dc77b2` | **SUBSTITUÏT/RETIRAT** al canònic (HTTP 410 sense escriptura); el llegat sí exposava modificació | No promocionar ni ressuscitar `GET` o edicions directes |
| `web/inc/CourseBillingConfirmation.php`, main `2ad824d326163c186003d239e42b505adcf55007`; PR #945 nou blob supra | **ADAPTAT EN BRANCA**, pendent de promoció | Conservar signatura/CSRF, validador fiscal i recuperació |
| `sif/src/Service/CourseBillingConfirmationPolicy.php`, main `7ef1d6981e13538cda6d0d3dc17e71651f53e373`; PR #945 nou blob supra | **ADAPTAT EN BRANCA**, pendent de promoció | Revalidar exactament la confirmació abans d'intent |
| `web/pagina_confirmar_facturacio_{automatic,grup,pack,regal}.php` | **ADAPTAT A #945**, no main; confirma + escapament/422, no cobrament | Conservar les quatre variants i CSP; prova de render nova pendent |
| `web/inc/PackBillingConfirmation.php` #1003 blob `7f79058c7e54f57be73d541fd76dacb661fffc04` | **PENDENT FRONT PROPIETARI**, no duplicat | Corregir ordre CSRF al front #1003; prova negativa 409 vs 422 i sessions A/B |
| `sif/src/Service/FiscalRecipientIdentificationBoundary.php` #945/#942 i còpia WEB (tots blob `18baaabd999c65a31ad5f10d9cb248bd982a3b3b`) | **DEPENDÈNCIA PURA PROMOCIONADA A BRANCA**; comparació de paritat PASS estàtica | No fer `require` entre hosts ni habilitar IDOtro OFF |
| `sif/src/Repository/LegacyCourseSnapshotRepository.php`, main `faaace012a7b89fd6a694b4f941f38a01ba13a09`; `LegacyCourseInvoicePayloadBuilder.php` `84e74296781706bf9a029667448b5d601957c046` | **JA CONSOLIDATS** com a lector/constructor, cobertura universal de consentiment **PENDENT DE DETERMINAR** | Traçar fallback per variant abans de fer-lo obligatori; no alterar la fiscalitat |
| `sif/src/Service/InvoicePayloadValidator.php` main `5d479ef1f3f91b3196929bfc97da7c1eb5bd94be`; `sif/src/Repository/InvoiceRepository.php` `5b988e6b8e0ff79b30ffc26389d732c21689f100` | **JA CONSOLIDATS** al seu paper general; no normalitzador postal | Preservar immutabilitat i separació del guard UC128 |
| Altres escriptors postals i configuració efectiva d'entorn | **PENDENT DE DETERMINAR**, fora de la promoció d'aquest delta | No afirmar completitud general amb inspecció parcial |

El fitxer confirmador nou no existeix a les dues rutes històriques consultades (`original/web/inc/` i `codi-drive/pay-prisma-cat-canvis-verifactu/inc/`); la seva absència a l'origen no és un defecte del canònic. No s'ha editat `original/` ni `codi-drive/`.

## Proves i situació de publicació

- **PASS prova aïllada executada**: PHP 8.4.24 i `php -l`, **13/13** comprovacions regex: sis valors només blancs/format rebutjats, tres `Cf` acceptats per l'algorisme anterior (reproducció), dos textos visibles acceptats, UTF-8 invàlid i cadena buida rebutjats. És un **contracte de patró PHP**, no execució dels fitxers exactes del repositori.
- **PASS revisió estàtica**: cinc nous blobs de #945 rellegits; mateix guard als dos validadors, 75 casos nous preparats; guard Unicode UC087 igual a #942 i a WEB per SHA.
- **NO EXECUTAT AL NOU HEAD**: els tres runners complets (33+35+93 previstos), regressions UC014/altres, render 110 previst del dossier 08, PHP lint exacte de les classes de la PR, CI del HEAD, navegador/CSP, MySQL/locks, HTTP/TLS/HMAC reals, Redsys/worker/callback, PDF/QR/XML/AEAT, SMTP i entorns DEV/PRE/PROD. Els PASS dels HEAD antics són històrics i **no** proves d'aquests cinc commits.
- **Estat de codi**: cinc fitxers publicats dins #945, sense merge. La PR presenta conflictes amb main; no s'ha fet rebase/merge. Cap secret, migració, deploy, FTP, dada real ni flag.
- **Criteri NO-GO:** reconciliar #945 amb main i els propietaris #944/#852/#942/#856/#1003 sota autorització; superar defecte PACK; demostrar cobertura del fallback fiscal i variants; executar proves pertinents i validació d'entorn, i obtenir l'aprovació fiscal/documental que correspongui. **UC-128 NO ACABADA**; la fase postal avançada és una fase diferida deliberadament, no un requisit afegit unilateralment.

[Resultats del nou contracte](../../05-proves-i-evidencies/UC-128/2026-10-17-presencia-format-unicode-php.md).
