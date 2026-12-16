# UC-019 / UC-020 / UC-023 — Separar descomptes de finançament USOC i representar descomptes en línies

**Data:** 2026-10-11. **Origen:** decisió funcional confirmada. **Estat:** contracte documentat; integració SIF/worker, validació fiscal i E2E pendents.

## 1. Dues línies econòmiques per a cursos amb descompte

En una factura amb descompte, la presentació i el model de línies han de preservar com a mínim:
- Línia de servei/curs amb l'import **brut corresponent a la fracció facturada**.
- Línia explícita del descompte amb import negatiu, concepte i origen. Si hi ha diversos descomptes, conservar cadascun com a component identificable (preferiblement una línia per component) i el càlcul/combinació autoritzats.
- Import net de factura = suma de les línies; `import_base` brut, `discount` magnitud positiva informativa/traçable, base/total nets coherents segons l'esquema. **No restar dues vegades** una línia negativa i un `discount_amount` agregat.
- En cursos exempts quan correspongui: art. 20.Uno.9 LIVA i camps fiscals adequats, QR/registre segons règim d'emissió.
- Snapshot congelat del preu original, descompte(s) amb regla/versió, preu final, descomptes no compatibles, codis promocionals exclusius o acumulables i justificants d'elegibilitat. Els codis no s'acumulen automàticament: ho decideix la política comercial autoritzada.

**Exemple:** curs 150,00 €, descompte Alumne PrisMa 60,00 €, obligació comercial 90,00 €.
- Factura cobrament 1 (50,00 €): curs +83,33 €; descompte Alumne PrisMa −33,33 €; total 50,00 €.
- Factura cobrament 2 (40,00 €): curs +66,67 €; descompte Alumne PrisMa −26,67 €; total 40,00 €.
- Total agregat: preu 150,00 €, descompte −60,00 €, 90,00 €. La distribució en cèntims s'ha de fixar al SIF per identitat de rebut i ordre fiscal, sense arrodoniments float.

**Inclou la mateixa família de política de descomptes**: Alumne PrisMa, Carnet Jove, descompte provinent d'un curs anterior, afiliació USOC, família nombrosa, família monoparental, discapacitat i violència de gènere; codis promocionals de descompte únic o combinable segons regla. **Afiliació USOC no equival a curs personalitzat finançat per l'entitat.**

## 2. USOC: afiliació comercial versus curs personalitzat compartit

### Afiliació USOC

És un descompte ordinari amb línia negativa. El titular de l'obligació és qui compra el curs al preu net; els seus cobraments poden ser fraccionats. No crear automàticament una factura a USOC. L'atribut o etiqueta `TIPUS_DESC=4` per si sol no acredita finançament d'una entitat.

### Curs personalitzat: alumne 10,00 €, USOC la resta

Exemple de contracte/curs de 150,00 €: aportació alumne 10,00 €, aportació USOC 140,00 €. **No hi ha descompte de 140,00 €:** hi ha dos fluxos de diners reals. El SIF conserva una única activitat/prestació vinculada a la inscripció, dues identitats de pagador i el desglossament de responsabilitat contractual.

Cal distingir segons contracte i destinatari fiscal real:
- **Dues obligacions amb destinataris reals diferenciats:** factura a l'alumne pels seus 10,00 € i factura a l'entitat USOC pels seus 140,00 €, cadascuna pel concepte/part contractual corresponent, UUID i fiscalitat pròpia. Dues factures no poden cobrir dues vegades els 150,00 €. Les dues referencien el mateix cas de finançament i inscripció.
- **Una única obligació del destinatari amb USOC només pagador per compte aliè:** factura al destinatari real pels 150,00 € (o factures de fraccions segons obligació/cobertura), i registrar dos cobraments dels diferents pagadors contra la mateixa família fiscal. No crear una factura a nom d'USOC només perquè aporta diners. La procedència i l'autorització del tercer han de quedar documentades.
- Si el conveni descriu un altre tractament jurídic (p. ex. ajut/subvenció de preu), derivar a qualificació fiscal abans d'emetre; no inferir dues factures del sol fet que hi hagi dos pagaments.

En el cas habitual de **factura pròpia de l'entitat destinatària**, aplicar la regla de facturació legal independentment del cobrament: RD 1619/2012 art. 2.2.a/f. Si la factura de l'entitat ja és emesa, el seu cobrament posterior s'hi imputa; no crear-ne una de nova. Els 10 € de l'alumne poden arribar per Redsys i els 140 € d'USOC per transferència; cada cobrament i cada venciment tenen identificador i estat independents.

## 3. Temps acadèmic i fraccionament

**Es pot fraccionar abans, durant i després de començar el curs, fins i tot després d'acabar.** L'estat acadèmic NO desautoritza un cobrament ni exigeix automàticament factura pel saldo impagat. Per cada cobrament real, determinar cobertures fiscals efectives i decidir si cal emetre factura per la part no facturada, o imputar el cobrament a una factura existent. Respectar els casos legals en què s'ha d'haver emès la factura abans de cobrar.

## 4. Implementació aplicada a la branca i NO-GO operatiu

- `LegacyCourseInvoicePayloadBuilder` i `InvoiceDiscountLineSplitter`: **CORREGIT EN PR #622**. El constructor ara emet línia positiva de preu i negativa de descompte, amb les sumes fiscals consistents. Cal provar persistència MySQL/PDF/AEAT real abans de GO.
- `LegacyUsocInvoicePayloadBuilder::studentLineAmounts` i `LegacyUsocPriceSnapshotResolver`: **CORREGIT EN PR #622** pel cas de dues obligacions reals: alumne 10 €, entitat 140 € i cap descompte fictici. `UsocCheckoutModelPolicy` bifurca afiliació validada i finançament contractual explícit, amb bloqueig 409 si les dades de l'enrolament no ho distingeixen.
- `UsocCommercialStager::stage` exigeix exactament una línia de factura: cal adaptar-lo si es posa una línia fiscal de descompte separada. Comprovar també repositoris, DTO, `InvoicePayloadValidator::assertLineTotalsMatchHeader`, persistència i PDF/AEAT. No inserir línies negatives en producció abans de validar esquema/constraints i sumes.
- `usoc_financing_case`, `UsocEntityInvoiceService` i `UsocCaseReconciler` actualment parteixen del supòsit factura alumne + factura entitat i d'import global singular per cada pota. Cal limitar-ho als casos amb dos destinataris contractuals confirmats i ampliar-ho a fraccions, factures prèvies i diversos cobraments.
- `CourseInstallmentDiscountAllocator` distribueix els imports entre fraccions; `InvoiceDiscountLineSplitter` materialitza línies negatives; `CourseInstallmentDiscountComponentsAllocator` separa els descomptes acumulats aprovats (no n'autoritza l'elegibilitat). Tots estan implementats en branca, pendents de proves E2E.
- `RedsysCoursePaymentIntentService` a main bloqueja AP/USOC fraccionats: la regla empresarial permet fraccionar, però no retirar els guards sense E2E i sense saldo autoritatiu de la PR #628.

## 5. Proves d'acceptació necessàries

1. Alumne PrisMa 150 − 60 en dues factures: dues línies per factura, 50 + 40; agregats bruts/descomptes/nets exactes.
2. Afiliació USOC amb pagament fraccionat: descompte negatiu, **cap entitat pagadora** inventada.
3. Curs personalitzat, dos destinataris contractuals: alumne 10 + entitat 140, dues factures i dos moviments sense descompte fictici ni doble facturació.
4. Curs personalitzat, únic destinatari amb tercer pagador: cobertura fiscal única de 150, cobraments atribuïts de 10 i 140; cap factura falsa a USOC.
5. Empresa amb factura prèvia abans de cobrar; fraccions de transferència i Redsys posteriors només imputen.
6. Pagament abans, durant i després de l'inici; finalització amb deute sense emissió fictícia; cobrament tardà amb factura segons cobertura.
7. Descomptes exclusius/acumulables i codi promocional, auditant components; devolució/rectificativa independent.
8. Duplicat Redsys, reintents i concurrència; suma de `payment_transaction`, `payment_allocation`, `enrollment_fund_movement` i cobertura de `factura_linia` exacta.
9. Test E2E amb MySQL 8, fitxer de factura PDF i registre VERI*FACTU abans de GO.

**Fonts de validació jurídica:** RD 1619/2012 arts. 2, 3 i 6 (https://www.boe.es/eli/es/rd/2012/11/30/1619); LIVA 20.Uno.9 (https://www.boe.es/buscar/act.php?id=BOE-A-1992-28740). La identitat del destinatari de la factura ha de correspondre a la relació jurídica real, no inferir-se automàticament del pagador bancari.

## 6. Contracte de classificació USOC i proves operatives

**La classificació NO prové del navegador.** `UsocCheckoutModelPolicy` comprova les dades carregades al servidor de la inscripció/edició, amb `VALID_DESC=1`:
- `USOC_PAYMENT_MODEL=AFFILIATE_DISCOUNT` (o origen inequívoc d'afiliació USOC) permet tractar-la com un descompte comercial ordinari. No crea obligació de l'entitat.
- `USOC_PAYMENT_MODEL=ENTITY_FINANCING` acredita que s'ha de seguir el circuit de finançament contractual de l'entitat. Encara cal acreditar contracte i destinatari de la factura abans d'emetre.
- Valor absent, genèric `USOC`, contradictori o desconegut: **409, revisar abans de cobrar**. El fet que `TIPUS_DESC=4` o que un preu reduït existeixi no acredita un pagador USOC.

El valor `USOC_PAYMENT_MODEL` o `DESC_ORIGEN` reconegut ha de sortir d'una dada persistent autoritzada. Les BD actuals poden requerir incorporar aquest atribut i migrar-lo amb revisió dels convenis; si encara no consta a l'origen llegat, el circuit queda bloquejat expressament. No fer cap migració a producció sense aprovar-ne l'origen i els permisos.

**Codi adaptat en PR #622:** `InvoiceRepository` relaciona el NET de l'operació amb les dues línies; `CourseEnrollmentFundAllocationService` exigeix que les línies positives/negatives sumin l'import del cobrament i que els ajustos siguin veritablement descomptes; `VerifactuFiscalPdfRenderer` evita mostrar dues vegades la rebaixa; `LegacyCourseInvoicePayloadBuilder` genera les línies des de l'snapshot de preu congelat.

**Proves preparades, NO demostrades com a PASS:** `sif/tests/run-uc023-discount-installments-pure.php`, `run-uc023-discount-usoc-model-pure.php`, integracions de `LegacyCourseInvoicePayloadBuilderTest`, `LegacyUsocInvoicePayloadBuilderTest`, `LegacyUsocPriceSnapshotResolverTest`, `RedsysCoursePaymentIntentServiceTest`. GitHub Actions consta en estat de fallada i encara falta verificar amb MySQL, callbacks Redsys, document PDF i registre AEAT.

**NO-GO addicional:** es mantenen els guards de fraccionament de l'operació AP i del finançament contractual USOC en el checkout fins que comercial_operation/factura/worker admetin diverses ordres, pagaments i factures per fracció sense duplicats. No confondre una decisió funcional de permetre fraccionar amb una ruta operativa ja provada.

## 7. Reconciliació amb la decisió del 15/10/2026

La responsable confirma que, per al circuit funcional actual, la ruta diferenciada
`web/ajax/enviarInscripcioAfiliat.php` correspon al curs personalitzat on l'alumne
paga la seva aportació i USOC assumeix la resta. La ruta ordinària amb `TIPUS_DESC=4`
continua sent afiliació/descompte.

La implementació candidata persisteix:
- ordinari: `USOC_PAYMENT_MODEL=AFFILIATE_DISCOUNT`;
- diferenciat: `ENTITAT=USOC` + `USOC_PAYMENT_MODEL=ENTITY_FINANCING`.

Això elimina l'ambigüitat del sol `TIPUS_DESC=4`. Les files històriques no es
reclassifiquen automàticament. La distribució econòmica alumne/USOC queda acordada;
si el conveni exigeix una forma fiscal documental diferent, cal nova decisió fiscal,
sense convertir la part d'USOC en descompte fictici.


## 7. Incidència Carnet Jove (17/11/2026) — aplicació del contracte existent

**Origen:** factura amb `TIPUS_DESC=2` que mostra una única línia per l'import NET (58,00 €) i no acredita per separat el preu original del curs i el descompte Carnet Jove.

**Causa al codi:** `LegacyCourseSnapshotRepository::loadCourseContextByIdpag()` ja llegia snapshots de promocions i d'afiliació USOC, però no reconstruïa la tarifa històrica del Carnet Jove. `LegacyCourseInvoicePayloadBuilder` i `InvoiceDiscountLineSplitter` ja creen les dues línies si el context inclou un descompte contrastat. Això és una **correcció de la regla ja aprovada DEC-FRAC-2026-10-11-03**, no una decisió fiscal nova.

**Solució candidata:** quan la inscripció WEB té `TIPUS_DESC=2` i `VALID_DESC=1`, recuperar exclusivament des de WEB la tarifa `preu.IMPORT` i el preu reduït `descomptes.PREU` amb `TIPUS=2`, `ID_PREU`, curs/hores, mes i vigència a `inscripcions.DATA_INSC`. Exigir resultats únics i coherència exacta amb `A_PAGAR`, congelar `base`, `amount`, `origin=CARNET_JOVE` i `text=Descompte Carnet Jove` al snapshot de l'intent. Davant dades absents, ambigües o canviades, rebutjar l'emissió sense substituir-les pel preu NET ni per la tarifa actual. No superposar un cupó separat sense composició expressament aprovada.

**Reutilització fiscal:** el `LegacyCourseInvoicePayloadBuilder` existent crida `InvoiceDiscountLineSplitter`, i el repartiment entre fraccions segueix `CourseInstallmentDiscountAllocator`; el segon concepte és negatiu, sense crear una segona matrícula ni una segona obligació. El total NET i l'exempció E1 es conserven.

**Límits:** cap canvi de Redsys, import cobrat, idempotència, hash, cua AEAT o generació de PDF; cap modificació de `factura_linia` de factures ja emeses. La factura de 58,00 € existent requereix identificar-ne UUID, estat AEAT i línies reals abans de decidir la via fiscal de regularització; no reemetre ni sobreescriure el PDF automàticament.

**Proves:** unitàries sintètiques de lectura/partició, tarifa absent o duplicada, import discordant i estat no aprovat. Lint PHP del lector i cinc comprovacions sintètiques de la política de preu executades localment amb PASS. **No executats** encara: suite completa del repositori, MySQL 8 real, Redsys HTTP, PDF, AEAT i FTP de DEV/PRE. Cal comprovar les dues línies persistides a `factura_linia` i el PDF d'una nova emissió sintètica abans de desplegar.
