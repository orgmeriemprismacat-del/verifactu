# UC-128 · Fase mínima acordada implementada en les branques coordinades

**Data:** 16/10/2026. **Main revisat:** `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. **Pare de #945:** `473fe00ffe28d553f3f4c17bdec158aded6d0e27`.

**Estat de codi de la fase actual: IMPLEMENTAT EN BRANQUES.** Falten integració autoritzada i verificacions d'entorn. No es declara desplegat ni verificat E2E. La normalització postal avançada segueix **AJORNADA EXPRESSAMENT**, sense convertir-la en un requisit nou per completar el lot actual.

## Regla i abast tancats en codi

DEC-UC128-MINIM-2026-10-16-01 prioritza dades fiscals mínimes confirmades abans de congelar i manté les factures/intencions immutables. No s'infereix província/CP/població d'un altre subjecte ni s'exigeix un proveïdor geogràfic.

El lot mínim cobreix nom/document/domicili/població/CP/país/correu segons el contracte de confirmació existent i província no buida per a ES; captura editable, acceptació, recuperació d'errors, transport signat i revalidació del snapshot. No és una declaració de compliment fiscal universal, ni un nou normalitzador postal, ni habilitació de receptors estrangers o multireceptor.

| Frontera necessària de la fase mínima | Codi vigent i propietari |
| --- | --- |
| Quatre formularis CURS/GRUP/PACK/REGAL, resum escapat i recuperació 422 | #945, fitxers PAY propis |
| Confirmació en sessió, separació pagador/receptor, CSRF/nonce i scope | Confirmadors existents, guard compartit de #945; regressions reexecutades |
| Revalidació mínima SIF i reús immutable de confirmació | CourseBillingConfirmationPolicy i polítiques delegades, #945 |
| Captura/acceptació fiscal d'operador i correcció de previews | #944, implementació preservada |
| Província i consentiment al cos autenticat + emissor central | #852@`44cb3587f1f4a549317f51611f82d0e535c4e0fe` amb #944; ja no és codi absent |
| Presència mínima també davant d'espais Unicode a l'operador | **#944@`e98e248b72fad40668926d84f45f5465604be24d`**, correcció aplicada directament al propietari |

**SUPERADA PARCIALMENT PER aquest tall** l'afirmació del dossier 05 i del registre anterior que el transport provincial/consentiment de #852 continuava pendent de programació. El codi s'ha revalidat i la cadena conjunta s'ha tornat a executar. Les branques segueixen obertes: això no és integració a main.

## Últim defecte reproduït i resolt

`trim` no elimina els blancs Unicode. #945 i la frontera d'operador de #944 podien acceptar una província de només NBSP, EM SPACE o NARROW NBSP; alguns camps obligatoris humans tenien el mateix buit.

- A #945, les dades obligatòries necessiten almenys un caràcter no blanc UTF-8, i la província ES rep el mateix guard encara que sigui opcional al formulari per altres països.
- A #944, `InvoiceBeforePaymentProvinceInput` i `InvoiceBeforePaymentFiscalConfirmation` exigeixen presència real abans de preparar o acceptar. No se n'ha afegit una còpia a #945.
- Es rebutgen també bytes UTF-8 invàlids a aquestes fronteres. Els noms accentuats i províncies reals es conserven; no es reescriu l'entrada per fer-la passar.
- Les plantilles mantenen les dades introduïdes escapades i sense consentiment/nonce fins que la correcció vàlida passa pels guards existents.
- Els controls negatius amb el codi pare fallen com s'espera: PAY/SIF admetien blancs; a la UI es podia arribar al resum confirmat amb província visualment buida.

**No s'ha aprovat cap regla fiscal nova:** és la correcció de la presència mínima ja existent. Font postal, coherència CP–població i propagació avançada continuen fora d'aquest lot.

## Proves executades ara

[Sortides i hashes del lot PAY/SIF](../../05-proves-i-evidencies/UC-128/2026-10-16-fase-minima-unicode.json). [Evidència del propietari INTRA](https://github.com/orgmeriemprismacat-del/verifactu/blob/e98e248b72fad40668926d84f45f5465604be24d/documentacio/05-proves-i-evidencies/UC-069/2026-10-16-uc128-unicode.json).

| Execució | Resultat |
| --- | --- |
| UC-128 PAY 18 + SIF 20 + regressió UC-014 PAY 9/SIF 9 + delegació SIF 48 | **104 PASS** |
| Confirmadors de sessió GRUP 11, PACK 10, REGAL 23 | **44 PASS** |
| Total dels vuit runners PHP del lot #945 | **148/148 PASS**, PHP 8.3.6 |
| Render de les quatre plantilles PHP exactes, amb lectors/autoritzadors/BD doblats | **88/88 PASS**, inclòs rebuig Unicode, escaping, CSRF i correcció |
| Contracte estàtic Node de formularis + node --check | **4/4 PASS**, sintaxi PASS |
| Lint PHP del checkout focal #945 | **28/28 PASS** |
| Sis runners SIF #944, fixtures ampliats sense retirar proves | **69 PASS**; part de persistència/preparació amb dobles |
| Validador INTRA existent #944 | **67 PASS**, inclou comprovacions de wiring estàtic |
| Client real #852 → dispatcher #944 → autenticador/ACL/validador SIF real | **11 PASS**; subprocess de signador/dispatcher **21 PASS** |
| Lint dels cinc PHP modificats a #944 | **5/5 PASS** |
| Controls negatius del pare PAY/SIF/UI i operador | **FAIL esperats**, defectes reproduïts abans del delta |

La prova conjunta usa claus sintètiques, HTTPS interceptat en memòria, claim/PDO doblats. No sumar reexecucions o comprovacions agrupades com a nous E2E. Faltes inicials de fonts al checkout selectiu s'han resolt recuperant les dependències exactes abans de la prova final; no s'han presentat com a errors del repositori.

**NO EXECUTAT:** PHP 8.2/8.4 del lot, execució remota de tests acreditada, MySQL/locks/nonce SQL reals, HTTP/TLS/sessió-CSRF-HMAC, navegador/CSP efectiva, Redsys/callback/worker, PDF/QR/XML/AEAT, SMTP, E2E i hosting. Es respecta l'ajornament fins al final del desenvolupament.

## Consolidació, errors i límits

Les modificacions runtime d'aquest lot són dos guards compartits a #945 i dos guards de l'operador a **la mateixa PR #944 propietària**. No hi ha nova implementació competidora, substitució de client, merge entre branques ni pèrdua dels canvis previs de #852/#944. Les proves font anteriors i els controls negatius es conserven als seus talls; original/codi-drive no es modifiquen.

El recorregut/error/recuperació del dossier 05 continua vigent amb una excepció d'estat: el transport ja està implementat en les candidates. Dada incorrecta → 422 editable a PAY; token/CSRF/abast invàlid → denegació; discrepància amb intent congelat → 409/reconciliació, mai UPDATE del snapshot. Factura emesa → classificador UC-120/074/005, mai l'editor fiscal legacy retirat.

Altres UC conserven els seus pendents: #942 identificació NIF/IDOtro/preflight internacional, #856 executor/consentiment multireceptor, #885 compra CURS i la UC-069 global amb les variants no acreditades. No se'n declara completitud per haver validat l'adreça. Cap circuit estranger nou queda habilitat.

## Què queda després d'aquest lliurament

1. **Integració**, sota autorització expressa: consolidar #945 + les dependències #944/#852 amb main vigent, preservant els seus altres deltes i decisions. Les PR no són aplicacions desplegades.
2. **Configuració/dades**, abans d'entorn: origen de dades fiscals, WEB/PAY del mateix entorn, esquemes/permisos/índexs, sessions i flags segons el procediment vigent. No s'ha alterat res d'això.
3. **Proves d'entorn ajornades:** confirmació → intenció immutable → callback/replay → efecte únic fiscal i documental, amb errors, rollback i recuperació. Les proves amb dobles no certifiquen aquest recorregut complet.

**No queda un pendent de programació identificat dins la fase mínima acordada del UC-128 revisada aquí.** Integració, verificació d'entorn i activació continuen pendents; normalitzador avançat, govern de discrepàncies i cobertura de variants fiscals no aprovades no s'han inventat ni declarat acabats. Sense merge, rebase, desplegament, FTP, migracions, dades reals ni flags reals.
