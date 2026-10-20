# UC-128 · Revalidació de la PR #945, coordinació amb UC-087 i CSP PAY (16/10/2026)

## Reconciliació efectiva amb main (sense merge)

- **Commit de rebase/reconciliació:** `0a5f4806f7f91478fddc2fa1e9183b0f45d7e591`, amb **un únic parent** `main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`. `main` no s'ha modificat i la PR #945 continua **DRAFT**.
- **Compare verificat després de la publicació:** `behind=0`, `ahead=1`, 13 fitxers de la UC i cap delta en els dos validadors reservats a #942. Preservats els 39 commits històrics previs al rebase en `backup/uc128-pr945-pre-rebase-20261016`, HEAD anterior `46b8c4108547988735887a50e6db6f8123736acc`.
- **PASS local de sintaxi Node** sobre la còpia exacta `web/tests/uc128_billing_forms_csp_test.cjs`: `node --check` amb Node 22.16.0; `git hash-object` = blob del repositori `1619e270f13f05acc3c867bff44be1e94f50a849`. La prova completa `node web/tests/uc128_billing_forms_csp_test.cjs` contra un checkout físic continua **NO EXECUTADA**; les mateixes condicions es van contrastar directament sobre els 4 blobs Git amb resultat **4/4 PASS estàtic**.
- **Nova incidència coordinada amb #944 (UC-069):** `InvoiceBeforePaymentFiscalConfirmation::fromPreview` comprova `name/nif/address/city/country` però no `province`; el runner focal actual de #944 usa `province=null` i `country=ES`. S'ha publicat el defecte, fitxer, vector i dependència al fil de [PR #944](https://github.com/orgmeriemprismacat-del/verifactu/pull/944). La proposta és revisar/corregir l'adreça per operador autoritzat amb nou preview/fingerprint abans d'emetre; **no** inventar província ni fer un writer competidor des de #945.


**Estat vigent d'aquest lot:** IMPLEMENTACIÓ UI PARCIAL + CONTRACTES PREPARATS; **NO-GO**, no tancada. Aquesta revalidació **SUPERa PARCIALMENT** les conclusions executives i els PASS atribuïts al HEAD de la [primera auditoria](01-auditoria-limit-postal-2026-10-16.md) quan parlaven dels dos validadors PAY/SIF modificats a #945. No esborra l'històric ni la decisió funcional.

## SHA, responsables i solapament

- Tall anterior de la PR #945: `main@e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7`, HEAD històric `a6e940437c249d69224a034fbf2e003e19125b24`.
- Relectura de main durant la revisió: `16e9b300680c1b1f8705ab7a26aabe5f6165d6f8` (confirmar un altre cop abans de reconciliar).
- PR **#942 UC-087** HEAD revisat `6c78bb880f7ce51072f4809046a73c62431963d6`: ara és propietària de `web/inc/CourseBillingConfirmation.php` i `sif/src/Service/CourseBillingConfirmationPolicy.php` i hi afegeix un guard de representabilitat AEAT/NIF. #945 no ha de publicar versions competidores d'aquests fitxers.
- El delta UC-128 als dos validadors **s'ha retirat de #945** i s'han restaurat exactament els blobs de main: WEB `2ad824d326163c186003d239e42b505adcf55007` i SIF `7ef1d6981e13538cda6d0d3dc17e71651f53e373`.
- S'ha traslladat la incidència amb els paths, condició i casos de prova al fil de [PR #942](https://github.com/orgmeriemprismacat-del/verifactu/pull/942) (comentari de coordinació de 16/10/2026).
- PR #944 (UC-069, confirmació INTRANET) porta `registre-decisions.md` i la frontera UC-004 en branca; es conserva com a dependència separada, sense assumir executables a main. PR #935 UC-112, #856 PACK multi-receptor i #852 treballen altres fronteres.
- AQUESTA NOTA no fa merge, no assigna automàticament una implementació a #942 i no declara aprovada la classificació fiscal estrangera.

## Defecte mínim pendent en la frontera compartida #942

D'acord amb la decisió [DEC-UC128-MINIM-2026-10-16-01](../../../00-control/01-governanca/DEC-UC128-MINIM-2026-10-16-01.md) i la llista de dades acceptada a UC-087, quan `country` és `ES` (també entrada `es` canonitzada), un `province` nul/buit/només espais **no hauria de quedar confirmat**. Als blobs intactes de main, tant el normalitzador WEB com el SIF permeten aquesta província buida; `InvoicePayloadValidator` genèric tampoc és un comprovador postal.

**Correcció proposada al front propietari, no integrada:** mantenir el guard de país/tipus d'ID de #942 i afegir `trim(province)!==''` per a `country=ES` abans de la intenció signada, amb error 422 al SIF. No completar província a partir de CP/població. La comprovació no és prova de coherència geogràfica i no amplia els camps fiscals sense decisió. Les dades `confirmed_billing` i els intents ja creats continuen immutables.

### Separació important per país estranger

El CP, població i província d'un domicili estranger segueixen les regles locals i **no es pot exigir la província espanyola com a format universal**. Això **no implica** que UC-087 pugui acceptar avui un receptor estranger al checkout: #942 el bloqueja provisionalment perquè el mapper AEAT vigent no classifica `IDOtro/IDType`. No fer passar els tests d'UC-128 relaxant aquest guard. Els vectors de país estranger dels dos tests de mínims de #945 s'han retirat del lot focal i la seva cobertura final resta pendent de la política internacional aprovada.

## Codi NO solapat que es manté a #945

- `web/pagina_confirmar_facturacio_automatic.php`
- `web/pagina_confirmar_facturacio_grup.php`
- `web/pagina_confirmar_facturacio_pack.php`
- `web/pagina_confirmar_facturacio_regal.php`

Els quatre indiquen **«Província (obligatòria si país ES)»** i conserven `billing_country`, `billing_province`, POST, CSRF i nonce. Els quatre ja enviaven la confirmació a la política compartida, que és la font d'autorització. No s'atribueix a aquesta etiqueta cap validació de servidor encara no integrada.

### Defecte CSP detectat i corregit en aquesta revalidació

Les quatre pàgines envien `Content-Security-Policy: default-src 'none'; ... style-src 'unsafe-inline'`, **sense cap** `script-src`. El primer lot #945 havia afegit un script `<script>...</script>` en línia que **queda bloquejat per aquesta CSP**. Aquest script s'ha retirat íntegrament de les quatre pàgines; no s'ha relaxat la CSP ni afegit un endpoint/asset no inventariat. La condició d'obligatorietat real és del backend propietari #942. Si posteriorment es vol `required` dinàmic al navegador, cal un asset propi inventariat i CSP de script restringida i justificada, amb prova de navegador.

### Verificació actual exacta, sense inferir E2E

- **PASS — revisió estàtica executada sobre els blobs Git de la branca (16/10/2026):** 4/4 pàgines conserven CSP restrictiva, no contenen `<script>` ni handlers inline, mostren la província ES, permeten editar país/província, conserven `billing_csrf`/nonce, política compartida i POST. Blobs: CURS `519e89aa697b2b5b20781bb06ce51350a0e03359`; GRUP `a8f72c4232c7b4a18969df488905e2a59fff4818`; PACK `ab437accbbf12d9770b2e15ef038fb782283b777`; REGAL `f8889be5fda28b582e81657d027617334af5450c`.
- **Test versionat** `web/tests/uc128_billing_forms_csp_test.cjs`; s'ha corregit un fals FAIL del verificador: GRUP/PACK/REGAL construeixen els camps amb un `foreach` de PHP, no amb literals `billing_country`/`billing_province`. La comprovació de blobs actuals 4/4 és estàtica; el procés `node` del runner exacte en un checkout complet queda per reexecutar.
- **Proves de contracte preparades però PENDENTS:** `web/tests/uc128_billing_minimum_test.php` (9 vectors) i `sif/tests/run-uc128-fiscal-address-pure.php` (11 vectors) inclouen casos que **han de fallar sobre main** fins que #942 hi integrï el guard provincial; no s'atribueix un PASS nou. No es poden confondre amb els 11+12 PASS històrics obtinguts abans de retirar el delta compartit.
- **Proves històriques UC-014 (9+9)**: el dossier inicial recull PASS locals sobre HEAD anterior; no són evidència del nou HEAD. La CI actual conserva aquestes regressions com a control de compatibilitat quan hi hagi runner disponible.
- **CI GitHub**: runs anteriors marcats `failure` amb zero passos de jobs i sense logs; no presenten evidència de fallada PHP. Cal verificar la nova CI del HEAD després de la reconciliació i no transformar `failure` infraestructural en PASS/FAIL funcional.
- **NO EXECUTAT:** tests PHP purs actuals (amb guard pendent), PHP lint/Node runner exacte sobre un checkout complet, HTML/navegador, CSP efectiva del host, BD, Redsys, SMTP, AEAT, XML, PDF/QR, concurrència ni E2E.

## Contrast origen i classificació

- `original/web/ajax/enviarInscripcio.php`: GET i inserció de parelles a `poblacions_validar`; `codi-drive/web-actual/ajax/enviarInscripcio.php`: POST; `web/ajax/enviarInscripcio.php` canònic: POST amb millores posteriors. **Adaptat**, no reemplaçable en bloc. La taula de candidats **no prova** correspondència postal.
- `original/intranet/ajax/alumnes/guardarDadesFactura_Factures.php` vs `codi-drive/` vs canònic: edició directa retirada (canònic respon denegació), **substituït**, no restaurar el writer fiscal llegat.
- Formuaris PAY nous: canònics sense equivalent històric literal, **adaptats**; policies fiscals compartides: **ja consolidades a main, pendents d'adaptació pel front #942**.
- Resta de writers i casos UC-120/074: **pendent de determinar**. No inferir implementació per la presència de SQL d'historial.

## Per tancar la part prioritària

1. #942 incorpora el check ES de província a PAY/SIF sense contradir el guard de documents AEAT, amb tests de 9+11 vectors i regressions UC-014.
2. Reconciliar #945 amb main **sense fer merge a main ni desenvolupar sobre codi-drive/original**; preservar totes les decisions d'altres branques. #944 i #942 també toquen el registre, coordinar cada entrada, no sobreescriure'l.
3. Verificar UI POST/CSRF i confirmació de receptor real, casos INTRANET UC-069, compatibilitat d'intents antics amb `province=''` i la protecció `BILLING_*` emesa.
4. Proves d'entorn expressament ajornades: PHP/PAY real, MySQL, REDSYS signat, factura, AEAT, PDF/QR, concurrència i E2E; sense autoritzar un desplegament implícit.

**L'estat correcte és PARCIAL / NO-GO, fins i tot amb la UI estàticament conforme.**
## Addenda posterior — canvi de propietari acordat entre PR #942 i #945

Aquesta nota preserva el tall històric de rebase anterior. La **PR #942** (HEAD revisat `c0e0b14f02589221670609d32716a27766ab0222`) confirma ara en la seva descripció que **ha retirat les modificacions dels dos validadors compartits** `web/inc/CourseBillingConfirmation.php` i `sif/src/Service/CourseBillingConfirmationPolicy.php` perquè siguin propietat de **#945**. Els seus fitxers canviats, reconsultats, no inclouen aquests dos camins. Això **SUPERa PARCIALMENT** l'atribució anterior a #942, no la resta d'auditoria.

En conseqüència, #945 ha recuperat exclusivament el guard `country=ES ⇒ trim(province)!==''` als dos validadors, amb confirmació explícita de receptor i sense normalitzar CP–població, canviar snapshots emesos ni implementar `IDOtro`. Commits del nou lot: `6cdb56da5733249a02439f0ce8346fd03a862e44` (PAY), `9b757854559e4afdb5bfab9ed43b8a8313038536` (SIF). Manté els tests focals PAY/SIF a #945.

**No confondre:** el guard d'adreça mínima de UC-128 i la classificació d'identificadors AEAT UC-087 són dues regles diferents. Els tests de província estrangera no donen suport implícit al cobrament internacional: els gates de #942 continuen separats i no es poden desactivar per fer passar una prova. #944 manté el seu propi defecte `InvoiceBeforePaymentFiscalConfirmation::fromPreview` de província ES en la via INTRANET, encara fora de #945.

**Verificació d'aquesta addenda:** diff/llista de fitxers i inspecció de codi Git; execució PHP del nou HEAD, CI amb passos reals i MySQL/E2E **encara NO ACREDITATS**. La mateixa evidència històrica de 41 PASS continua vinculada a l'HEAD anterior, no es trasllada a aquest canvi sense tornar-la a executar.
