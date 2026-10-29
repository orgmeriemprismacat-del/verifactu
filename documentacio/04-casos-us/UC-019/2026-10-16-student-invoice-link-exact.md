# UC-019b — Vinculació de factura alumne en cèntims exactes

**Auditoria i tall:** 16/10/2026, main 23d37db9ceb5b919fd9349ee1aee0c7cf9de0c0c. Abast exclusiu del lector que vincula la factura real de l'alumne a una inscripció USOC abans de la factura d'entitat. No toca el servei d'emissió del front #867.

## Recorregut real

- Intranet signa una ordre interna cap a sif/public/api/usoc/manage.php, amb l'acció issue_entity_invoice i rol USOC de gestió.
- UsocEntityInvoiceService comprova existència del cas amb UsocFinancingCaseRepository::requireForEntityInvoice, carrega el snapshot WEB de finançament i invoca UsocStudentInvoiceLinkRepository::assertMatches abans de construir la factura d'entitat.
- El repositori exigeix factura amb relació fact_rels d'INSCRIPCIO, ID_INSC i IDPAG coherents, VISIBLE_ALUMNE=1, canal REDSYS i prefix idempotent REDSYS|USOC_ALUMNE. El seu SELECT és read-only, amb ID de factura, matrícula i IDPAG vinculats.
- Una vegada superada la comprovació, el servei d'entitat i InvoiceService són els únics responsables de l'emissió fiscal. La factura de l'entitat no equival a un CHARGE fins a registrar cobrament independent. Dades fiscals, cotització caducada i import/receptor concordants amb el cas econòmic continuen condicionats pels altres fronts.

## Defecte confirmat (RED) i reparació

Main UsocStudentInvoiceLinkRepository.php (blob cd346c7e3ab6c0e0b9f646d218b53a75a92c159e) comparava TOTAL i import alumne amb number_format((float) ..., 2). Amb PHP 8.4.24 i les fonts exactes s'ha reproduït que TOTAL=10.004 amb import contractual 10.00 era acceptat; també TOTAL=10e0 era acceptat. Això arrodoneix o interpreta dades no canòniques a la frontera d'un document fiscal ja creat.

Adaptació selectiva en aquesta branca: blob 183beab32457c17bf3025ba7f27e212ba80a9779. Comprova que TOTAL de PDO sigui string/int, utilitza Prisma SIF DecimalAmount::cents per a les dues quantitats, exigeix valor contractual positiu i compara enters exactes. Qualsevol valor malformat, de precisió superior a cèntims, decimal exponencial, float o import diferent dona conflicte 409 sense continuar cap a la factura entitat. Es conserva el SELECT, la titularitat, el prefix d'origen i el guard de matricula; cap import ni factura és reescrit.

La dependència DecimalAmount (blob 1cc97a4125df109da1f73664fc5b4e9bc3f22dd9) ja està a main. No hi ha cap migració, canvi d'esquema o flag.

## Proves executades

PHP CLI 8.4.24, autoloader real blob 90a706911186688d3f4e81cdcd3ef137dddadbd8, SifException 666b776e462322f5112b52908a178e026cc979, DecimalAmount real, repositori i runner amb blobs Git exactes.

- Main abans de canvi: ACCEPTACIÓ ERRÒNIA reproduïda de TOTAL=10.004 i TOTAL=10e0 davant 10.00.
- php -l del repositori i del runner: PASS / PASS.
- php sif/tests/run-uc019-student-invoice-link-exact-pure.php: **23 PASS / 0 FAIL**, amb fake PDO que verifica SQL read-only i binding exacta.
- Casos: import canònic i equivalent, overprecision, exponent, float, diferència de cèntims (també imports grans), import zero, enllaç inexistent, canal erroni, prefix USOC_ENTITAT erroni i errors de paràmetres.

No és una prova amb MySQL físic: LIMIT/índexs, dues connexions, API HMAC/rol, concurrència, checkout Redsys, fiscalitat PDF/QR/AEAT, SMTP i hosting/E2E continuen **NO EXECUTATS** fins a proves d'entorn.

## Propietat, fonts i estat

La PR #867 modifica UsocEntityInvoiceService i UsocFinancingCaseRepository, però no aquest repositori. La PR #991 modifica UsocIntentSnapshotValidator; la PR #1004 secretaria/avisos, sense solapament de fitxers. No recuperar els serveis de termes històrics de #143 ni les operacions de codi-drive/original: les fonts antigues no són l'actual autoritat fiscal. La PR #1033 conté també l'enduriment independent d'identitat de UsocFinancingTermsStateHasher; els dos guards impedeixen replays amb dades que només coincideixen després de conversions amb pèrdua.

**SUPERADA PER aquesta reparació:** la comparació float/number_format de la lectura de factura alumne de main al SHA auditat. No modifica l'import real d'una factura emesa, ni autoritza regenerar-la o cobrar sense evidència bancària.

Estat: DOCUMENTAT, IMPLEMENTAT EN BRANCA, PROVAT LOCALMENT. No integrat ni desplegat; UC-019/019b globals continuen PARCIALS fins consolidar #867/#1004/#991, les proves d'entorn i la validació fiscal quan calgui.

## Revisió posterior de dependències que NO cobreix aquest lot

La vinculació de la factura alumne queda endurida en aquesta branca, però hi ha dues etapes del flux que **encara** fan conversions amb pèrdua al main auditat:

- **sif/src/Service/LegacyUsocInvoicePayloadBuilder.php**, blob **29409be27f3d93e92cecc4e1c7b477fc6707c5f8**: money() usa number_format((float),2); studentLineAmounts també suma/resta floats en vies de compatibilitat. La validació de la quota principal ja és exacta en alguns camins, però no permet declarar l'entrada completa sense decimals binaris.
- **sif/src/Service/RedsysUsocInvoiceService.php**, blob **94351474c1be722a4e543c622d738d935e6870a1**: issueFromIntentSnapshot i stageStudentPayload comparen imports amb number_format((float),2), i amount/usocAmount normalitzen valors numèrics amb float. L'upstream UsocIntentSnapshotValidator es corregeix al front #991, però això no prova el contracte exacte de totes les entrades de servei.

**Requisit de codi P0 encara pendent:** eliminar arrodoniments implícits d'aquestes fronteres, preservar els totals congelats amb DecimalAmount::cents/format i donar 409/422 abans de qualsevol intent o emissió si es rep 10.004, 10e0, floats, quotes discordants o replays amb imports diferents. Provar sobre classes reals sense tocar #991, #867, #1004 o #996, i revalidar les suites de facturació/worker. No s'ha atribuït aquesta reparació a la PR #1033.

**CI del HEAD  ae1248e26099c73d1603a29d5e5db5d164d0703c:** nou workflows completed/failure, inclosos SIF PHP MySQL run 38923284279 / job 117048342321 i SIF checks run 38923284324 / job 117048342753; tots dos amb steps=[] en consulta. **CI FAIL / execució funcional no acreditada**, sense prova que hagi fallat cap asserció. No es reintenten automàticament. Els PASS locals 50+23 queden separats.
