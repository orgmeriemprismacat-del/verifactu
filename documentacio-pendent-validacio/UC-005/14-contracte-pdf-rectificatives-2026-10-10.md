# UC-005 / UC-080 — Primer lot executable: PDF fiscal ordinari i rectificatiu

**Data:** 10/10/2026. **Estat:** implementat a la branca, NO verificat en runtime ni fusionat a main; sense accés a BD PAY ni servidor.

## Canvis de codi

- `sif/src/Service/VerifactuFiscalPdfRenderer.php` valida que el tipus de factura `F1/F2/R1...R5` coincideixi amb el snapshot fiscal immutable (el repositori ja verifica el hash del payload en `InvoiceDocumentSnapshotRepository`).
- Si és rectificativa, exigeix `payload.rectification` amb mode `DIFERENCIES` o `SUBSTITUCIO`, motiu i factura/es originals amb número i data. Si el snapshot porta `aeat.record.TipoRectificativa`, també contrasta `I/S`.
- El PDF inclou títol "Factura rectificativa", motiu, modalitat, originals, imports amb signe, i per substitució presenta la base/quota anterior, els imports corregits i la variació exacta sense aritmètica flotant.
- Tant els PDF ordinaris com rectificatius incorporen desglossament agregat de base imposable, quota d'IVA, règim i motiu d'exempció quan correspon.
- Els elements apareixen a `div.meta`, que és el bloc que `TfpdfPdfEngine` realment renderitza abans de la taula; afegir un `div` genèric separat no tindria cap efecte en el PDF actual.

## Proves afegides (estat: escrites, no executades)

- `sif/tests/Unit/VerifactuFiscalPdfRendererTest.php`: F1 exempt amb motiu; R1 substitució (import original i diferències exactes); R1 diferències; contradicció mode AEAT; rectificativa sense snapshot i discrepància de tipus.
- **Pendent:** `php -l` dels fitxers, execució del runner unitari i regressió tFPDF sobre un PHP amb DOM, mbstring i vendors. Les unitàries amb motor mock no demostren que el PDF imprès conté visualment tots els camps.
- **Pendent:** proves MySQL controlades a `sif_test` per verificar relació amb `factura_rectificacio`, coherència hash/BD, generació/registre, custòdia, descàrrega/denegació i absència de duplicats.

## Bloquejos abans de considerar el document fiscal conforme

1. Garantir dades completes de l'emissor (inclosa adreça fiscal si exigible) i receptor; desglossaments multicategoria i mencions especials obligatòries. El renderer actual segueix amb un conjunt de camps limitat.
2. Verificar la vinculació de `factura_rectificacio` contra el snapshot fiscal i els imports I/S a tots els casos, no només el renderitzat de les dades congelades.
3. Contrastar les causes i continguts amb el RD 1619/2012, art. 6 i 15, i les instruccions AEAT aplicables. Cap plantilla es declara fiscalment homologada per aquesta PR.
4. Implementar rendicions QR com a artefacte PNG separat i XML **de factura electrònica amb format versionat**, no confondre'l amb XML SOAP AEAT, que va al registre/custòdia d'evidències fiscals.
5. Conservar PR #517 en draft fins que el processador sigui compatible amb els tipus; la cua de rectificatives ja encola PDF/XML/QR però el worker actual de main només és PDF.
6. Separar les claus noves en `private/documents/invoices/` i `private/documents/rectifications/` després d'inventariar referències històriques `factures/`, `historical-invoices/`. No renombrar fitxers o referències fiscals existents de manera automàtica.

**Referències de contrast:** [AEAT procediments de facturació](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/procedimientos-facturacion.html), [BOE RD 1619/2012](https://www.boe.es/eli/es/rd/2012/11/30/1619), [auditoria de formats i custòdia, PR #518](https://github.com/orgmeriemprismacat-del/verifactu/pull/518).

**Decisió de seguretat:** aquestes millores queden en branca fins passar les comprovacions; no canviar el servidor FTP ni la BD de producció.

## Addenda d'auditoria de codi — coherència real de snapshots, BD i XML AEAT

**Troballa causal:** a `InvoiceRepository::recordPayload()` el bloc `rectification` no s'escriu directament a `PAYLOAD_JSON.rectification`. La font immutabilitzada és `PAYLOAD_JSON.fiscal_snapshot.invoice.rectification`, creada per `FiscalSnapshotFactory::freeze()`. Per tant el renderer inicial de la PR #523 hauria rebutjat rectificatives reals encara que el hash del registre fos correcte.

**Correcció feta a la PR #523:**

1. `InvoiceDocumentSnapshotRepository::loadFrozen()` valida primer el hash SHA-256 del registre, després projecta `fiscal_snapshot.invoice.rectification` al model de renderitzat. És una projecció en memòria: **no s'actualitza el registre fiscal, la hash chain ni el PDF original**.
2. Contrasta `TIPUS_FACTURA` amb el tipus de `PAYLOAD_JSON`, i `factura_rectificacio` amb motiu, mode, UUID, número i data de les factures originals. Si falten vincles, hi ha dates diferents o es detecten contradiccions: ERROR, no es produeix PDF.
3. `VerifactuFiscalPdfRenderer` comprova `TipoFactura`, `TipoRectificativa` (I/S), llistat `FacturasRectificadas` i, si és S, `ImporteRectificacion.BaseRectificada/CuotaRectificada` amb els imports originals congelats. Si és I, no admet el bloc propi de substitució.
4. El renderer agrupa bases i quotes per règim, percentatge i causa fiscal segons les línies del payload congelat; valida en cèntims que els grups sumin exactament els totals, inclosos imports negatius.
5. Proves afegides a `sif/tests/Unit/VerifactuFiscalPdfRendererTest.php` i `sif/tests/Integration/ManualRectificationAeatMappingTest.php`. **No executades** en aquesta sessió: manca el codi complet muntat i un MySQL de test connectable. La comprovació de delimitadors de fitxers PHP és orientativa i **no equival a php -l ni a un test PASS**.

### Bloqueig fiscal pendent: semàntica dels imports en substitució

L'actual prova `ManualRectificationAeatMappingTest::testSubstitutionIncludesAmountsFromImmutableOriginalAeatSnapshot` treballa amb una entrada `SUBSTITUCIO` d'import **-121.00**, base **-100.00** i quota **-21.00**. Això **no acredita** que el mode S enviï correctament els valors rectificats en tots els escenaris. Cal establir, per cada cas PrisMa, si les dades d'entrada signifiquen **nou import correcte**, **variació** o **import de devolució econòmica**, sense confondre conceptes. Fins completar els mapatges i proves fiscals de R1/R3/R4, el document PDF S i el seu desglossament segueixen sota **NO-GO funcional**, encara que les comprovacions tècniques siguin correctes. No fer un canvi automàtic de signe, no convertir S a I implícitament i no associar un moviment bancari a una rectificativa per deducció.

### Altres criteris de bloqueig abans de PROD

- Domicili fiscal de l'emissor i altres dades/mencions obligatòries segons destinatari, tipus de factura i règim; actualment la configuració del renderer és bàsica.
- Revisió visual de salts de pàgina, base/IVA, exempcions i llegendes QR al tFPDF del servidor.
- Proves de múltiples tipus de gravamen i rectificatives multi-factura, inclosa comparació amb XML AEAT.
- `SIF_ENV=test` i BD exclusiva `sif_test` en executar `sif/tests/run-tests.php`: aquest runner trunca dades de prova i **no** s'ha d'executar sobre DEV, PRE ni PROD.
- No integrar simultàniament amb PR #517 (worker PDF) ni PR #518 (arquitectura documental) sense fer el contrast de fitxers i regressions.

### Nota de regressió: múltiples tipus d'IVA

El PDF ja no presenta `iva_pct` de la capçalera com si fos el tipus únic aplicable a totes les línies. En lloc d'això, el desglossament fiscal immutable agrupa els imports per tipus (p. ex., 21% i 10%) i comprova base/quota totals en cèntims. S'ha incorporat el test `testShowsSeparate21And10PercentTaxGroups` i un altre que exigeix rebutjar una quota de línies inconsistent amb el total. Tests preparats, encara no executats en el runtime PHP real.

**Atenció:** el camp global `IVA_REGIM` encara s'ha de validar si en un futur hi ha factures mixtes amb exempcions i operacions subjectes simultànies. Aquesta PR no dona per coberts automàticament tots els desglossaments complexos; el criteri final d'agrupació s'ha de contrastar amb el model AEAT i el reglament de facturació.

## Matriu verificable de modes i efectes econòmics — situacions PrisMa

Aquesta taula concreta els exemples de `documentacio/06-compliment-aeat/matriu-prisma-casos-reals-variants-postemissio-2026-10-10.md`, integrada a `main` després de començar aquesta PR. S'ha contrastat amb [AEAT — procediments de facturació](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/procedimientos-facturacion.html) i [RD 1619/2012, art. 15](https://www.boe.es/eli/es/rd/2012/11/30/1619). **Els exemples numèrics són escenaris sintètics condicionats a la correcta classificació de la causa fiscal**, no decisions automàtiques per als casos reals.

| Cas | Original | Canvi real | Variant I (si fiscalment escau) | Variant S, opció 1 (si escau) | Efecte financer separat |
|---|---:|---|---|---|---|
| Mateix servei, preu reduït / descompte justificat (CC-07) | Base 120, quota 0, total 120 | Nou dret 80 | Base **-40**, total **-40**; sense `ImporteRectificacion` | Base correcta **80**, total **80**; `BaseRectificada=120`; delta -40 | Si 120 cobrats: 40 d'excés susceptible de retorn, saldo o compensació; si 0 cobrats: extingir 40 de pendent, cap devolució |
| F1 anticipada de 120; servei cancel·lat sense prestació (BA-02/03) | 120 | Contraprestació final 0 | Delta **-120** | Base correcta **0** i original 120, quan jurídicament correspon | Si 0 cobrats, **devolució=0** encara que la rectificació sigui -120 |
| Canvi de curs per altre curs del mateix preu (CC-05) | 120 | Concepte/servei canvia, total 120 | El delta fiscal de les línies pot incloure components que es cancel·len i nous serveis: no deduir `I=0` | Pot requerir corregir document original i nova F1 B, segons prestació real | Sense cobrar 120 dues vegades; reassignació independent |
| Baixa de 1 participant en factura de grup (BA-11) | Diverses línies | Només una afectada | Rectificar exclusivament la part atribuïble al servei afectat | Mateixa granularitat, mai substituir l'import total del grup sense causa | Retorn només a pagador legítim, separat del document fiscal |
| R sobre R prèvia (CC-12) | Cadena A→R | Nova correcció del document vigent | Delta calculada sobre l'objecte fiscal rectificat apropiat | Imports finals comparats amb la rectificativa objecte, no simplement amb A | Conciliació global de pagaments i saldos, sense crear cap nou cobrament per la R |

**Regla de disseny:** S no és “una devolució negativa” ni I és “una nova factura completa”. L'import correcte en S no pot obtenir-se inferint-lo de `refund_amount`, `net_paid` ni de l'import a retornar. La classificació jurídica, el desglossament fiscal i els pagaments són entrades independents amb reconciliació explícita. Tampoc una substitució fiscal S equival a F3 (substitució de factures simplificades).

### Garanties implementades en aquest lot

- El PDF llegeix l'emissor, número, data, tipus, import total i IVA del **mateix registre AEAT immutable** emprat per la factura, abans de construir el QR.
- Totals i desglossament `Desglose/DetalleDesglose` AEAT han de quadrar exactament en cèntims amb el snapshot de negoci; el motor rebutja recàrrec d'equivalència no representable per aquesta plantilla.
- El desglossament de les línies i la suma de **tots els totals visibles de línia** han de quadrar amb el total congelat: protegeix especialment import negatiu per diferències.
- La prova unitària PDF també entra explícitament al runner UC-005; s'ha creat `sif/tests/run-pdf-fiscal-unit.php`, només CLI i **sense connexió MySQL ni operacions destructives**.
- Les proves unitàries creen un objecte AEAT sintètic complet, amb identitat i desglossament, en lloc de forçar un renderer que ja no accepta registres incomplets.

### Requisits encara NO ACREDITATS

1. `php -l` i execució de `php sif/tests/run-pdf-fiscal-unit.php` sobre **el commit exacte** d'aquesta PR.
2. Execució UC-005 MySQL a `sif_test` **exclusivament** (el runner pot fer TRUNCATE). No executar-lo a `sif_dev` ni a `factures`.
3. Renderització visual del PDF tFPDF en PRE, amb camps fiscals completes, emissor/adreça, paginació i QR.
4. Decisió funcional comprovada per UC sobre S/I, especialment casos de substitució actualment construïts amb quantitats negatives.
5. Rutes de custòdia `invoices/rectifications` i format XML de factura electrònica (PR #518); cap migració de rutes es fa aquí.

Aquest treball és codi de branca i contracte documental. **No s'ha activat cap rectificativa real, ni modificat servidor FTP ni transmès dades a AEAT.**

## Addenda — Revisió fiscal i desglossament AEAT (10/10/2026)

### Substitució amb signe negatiu: regla correcta

No implementar cap validació genèrica `SUBSTITUCIO => total >= 0`: **l'AEAT preveu R4 per substitució amb imports finals negatius** quan es rectifica una rectificativa prèvia negativa. Exemple de referència oficial: original rectificativa **base -1.000, quota -210**; nova rectificativa correcta **base -800, quota -168**; `ImporteRectificacion` recull els imports originals **-1.000/-210** i la variació neta és **+200/+42**. S'ha afegit `testSubstitutionCanRectifyEarlierNegativeRectification`, sense atribuir cap devolució bancària a aquest càlcul.

**Exemple S sobre F1:** si la base original és 100 i la nova base correcta 80 amb IVA 21%, el registre S informa **base final 80, IVA 16,80, total 96,80**; `BaseRectificada=100`, `CuotaRectificada=21`. L'exemple negatiu anterior de la prova d'integració s'ha substituït per aquest cas coherent. **Exemple I:** amb aquesta variació, **base -20, IVA -4,20, total -24,20**, sense `ImporteRectificacion`. Un retorn bancari (si existeix) continua sent un altre moviment amb evidència pròpia.

### Desglossament del PDF: mateixa font immutable que AEAT

`FiscalMapper::desglose()` diferencia **Impuesto**, **ClaveRegimen**, **CalificacionOperacion**, **OperacionExenta**, **TipoImpositivo** i **CuotaRepercutida**, i no simplement l'IVA percentual. Per evitar agrupacions errònies, `VerifactuFiscalPdfRenderer::taxBreakdownMetadata()` ja no agrupa de nou segons només `iva_regim/iva_pct`: **mostra els grups del registre AEAT congelat**. Continua comprovant els imports de les línies i els totals de capçalera en cèntims.

- Les operacions **no subjectes N1/N2** no han d'inventar un tipus IVA; s'ha afegit prova d'una línia N1 sense `iva_pct`.
- Les **exemptes E1–E8** necessiten la classificació a les línies/AEAT; el motiu a `totals.exemption_reason` és opcional. Si s'indica, ha de correspondre a algun detall `OperacionExenta` congelat. El PDF imprimeix sempre el motiu AEAT de cada grup; hi ha proves amb i sense motiu a la capçalera.
- Es manté el bloqueig de recàrrec d'equivalència no representable per la plantilla actual.
- El PDF té encara pendent la representació completa d'adreça de l'emissor i altres mencions obligatòries segons RD 1619/2012: **no donar per conforme fins resoldre-ho**.

Fonts normatives: [AEAT — Procediments de facturació](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/procedimientos-facturacion.html); [BOE RD 1619/2012](https://www.boe.es/eli/es/rd/2012/11/30/1619).

### Proves i evidència

`run-pdf-fiscal-unit.php` és un runner **CLI** de proves sintètiques no destructiu, però aquest entorn d'execució local no té el repositori muntat ni les extensions PHP necessàries, i la via GitHub Actions continua sense servir com a evidència. No consta execució `php -l`, resultat PASS de la unitària o integració MySQL d'aquest SHA. La PR #523 continua en DRAFT i sense desplegar.

### Evidència verificable d'aquest tall

- Sis fitxers PHP verificats amb escaneig estàtic de delimitadors: cap desajust trobat. Aquesta comprovació no és php -l ni execució de tests.
- GitHub Actions del SHA revisat: UC-005 rectification checks i SIF PHP MySQL tests indiquen failure, però els jobs no publiquen cap step, inclosa la consulta dels passos individuals. Estat: CI no disponible, causa no demostrada.
- No s'han executat els tests PHP sobre el codi de la PR ni tests MySQL. El contenidor disponible té PHP CLI, però falten extensions pdo_mysql, mbstring, dom i no hi ha checkout de GitHub ni BD sif_test aïllada.
- El PDF contrasta NIF i nom de l'emissor amb el registre AEAT i el snapshot fiscal immutable; també compara número, data, import, quota i desglossament.
- El PDF imprimeix directament els grups fiscals del Desglose AEAT immutable, inclosos N1/N2 i E1-E8; la suma d'imports de les línies es valida de manera independent.
- Encara falten adreça de l'emissor congelada en el document, requisits de contingut, visual tFPDF, matriu real de casos S/I, i proves runtime. Estat NO-GO. No desplegar ni integrar sense resoldre els gates.

## Lot següent: domicili fiscal congelat i prova visual FTP (10/10/2026)

### Contingut i criteri jurídic

L'article 6.1.e del Reglament de facturació (RD 1619/2012) exigeix el domicili de l'emissor i del destinatari en les factures completes, segons les especificitats aplicables. El PDF actual mostrava el domicili de destinatari quan era informat, però **no mostrava l'adreça fiscal de l'emissor**. En aquest lot:

1. `FiscalSnapshotFactory::runtimeIdentity()` copia en cada nou snapshot immutable `SIF_ISSUER_ADDRESS`, `SIF_ISSUER_POSTAL_CODE`, `SIF_ISSUER_CITY`, `SIF_ISSUER_PROVINCE`, `SIF_ISSUER_COUNTRY` des de la configuració privada del runtime. La província és opcional; en PRE/PROD són exigibles carrer, CP, ciutat i país. La validació d'aquests camps es fa abans de crear el registre fiscal.
2. `VerifactuFiscalPdfRenderer` imprimeix el domicili de l'emissor a l'apartat de metadades que renderitza tFPDF. Si l'emissor no té dades fiscals postals congelades al snapshot, **es denega la nova generació del PDF**, no se suposa una adreça.
3. Per garantir la història, el nom i NIF del PDF **i del QR** s'obtenen també del mateix snapshot immutable i es contrasten amb `payload.aeat.record`. Un canvi posterior a `SIF_ISSUER_NAME` o `SIF_ISSUER_NIF` **no pot alterar** la identitat d'un document ja emès.
4. Aquest lot **no reescriu** les dades, el hash ni la numeració de `factura_registres` existents. Els registres antics sense domicili congelat necessiten revisió de la recuperació/custòdia del document original; no s'hi pot enganxar el domicili de la configuració actual arbitràriament.

### Prova visual temporal, apta per a FTP i navegador sense SSH

Fitxer de la branca: `sif/public/maintenance/verify-fiscal-pdf-synthetic.php`. La ruta física PAY-DEV amb FTP pla és `htdocs/public/maintenance/verify-fiscal-pdf-synthetic.php`. Després de pujar el fitxer, l'URL esperada és `https://pay-dev.prisma.cat/maintenance/verify-fiscal-pdf-synthetic.php` **si l'host DEV té el DocumentRoot habitual**.

Característiques:
- Exclusiu de `SIF_ENV=development|dev|test|preproduction|preprod` i HTTPS; en PROD retorna 404.
- GET mostra formulari senzill; POST exigeix token aleatori privat >=32 caràcters a `htdocs/private/config/runtime-verification.token`.
- Descarrega un PDF real amb **PROVA SINTÈTICA — SENSE VALIDESA FISCAL** al títol, ús de tFPDF+QR pur PHP configurats; no connecta MySQL, no crea `document_job`, no escriu cap `factura_documents`, no accedeix a Redsys ni envia XML a AEAT.
- Tres variants: **F1 E1 120**, **R1-I E1 -40**, **R1-S E1 80** sobre un document original sintètic E1 120. És una prova visual, no la demostració normativa de tots els casos UC.
- El token es consumeix només després de produir correctament el PDF; un nou token permet executar la modalitat següent. Quan acabi la prova, **esborrar aquest PHP temporal del servidor per FTP**.
- Comprovar capçalera de prova, nom i NIF de l'emissor, domicili fiscal, destinatari fictici, referència a l'original i mode R, desglossament fiscal, imports, PDF llegible i llegenda/QR. No escanejar el QR de prova com si fos una factura registrada a AEAT.

L'endpoint de manteniment és **temporal i no ha d'entrar mai en cap desplegament estable a PROD**. Cal confirmar que `SIF_ENV` es resol correctament i retirar-lo després. Aquest escenari és independent del test sintètic anterior PDF+QR+custòdia, que ja constava PASS; el nou gate comprova l'**aspecte fiscal del document**.

### Tests del lot

- `sif/tests/Unit/FiscalIssuerAddressSnapshotTest.php`: congela domicili fiscal a l'emissió, comprova que no varia si es modifica després el runtime i bloqueja emissió PRE sense carrer.
- `sif/tests/Unit/VerifactuFiscalPdfRendererTest.php`: adreça emissor present, manca d'adreça bloquejada, i el QR conserva NIF del snapshot encara que es modifiqui la identitat actual del runtime.
- La suite unitària no destructiva `sif/tests/run-pdf-fiscal-unit.php` inclou els dos tests; la suite UC-005 també els carrega. **Tests PHP no executats en aquesta sessió sobre aquest commit.**

### Gates abans de merge i desplegament

1. `php -l` del codi nou, execució del runner unitari amb PHP 8.4 i prova del PDF real sobre DEV/PRE, comprovant la renderització visual, sense quotes ni registres reals.
2. Completar validació del domicili del destinatari per tipus de factura, dates d'operació, descomptes i mencions especials de l'art. 6, i confirmar consistència de F2 amb els requisits de factures simplificades (art. 7).
3. Preflight de secrets: si es desplega a PRE/PROD sense `SIF_ISSUER_ADDRESS`/CP/ciutat/país, **l'emissió de factures noves fallarà tancada**. No desplegar sense informar i verificar aquestes variables.
4. Acordar/elevar `SIF_DOCUMENT_GENERATOR_VERSION` en passar a una plantilla nova; preservar versions immutables anteriors.
5. No emetre, reemetre ni modificar factures reals fins validar el circuit de negoci, MySQL, AEAT i documentació.

**Fonts:** [BOE, RD 1619/2012, arts. 6 i 15](https://www.boe.es/eli/es/rd/2012/11/30/1619).

## Lot de validació del contingut (11/10/2026) — PR #523 draft

### Dades duplicades del registre ALTA
`InvoiceRepository::recordPayload()` guarda `billing`, `lines` i `totals` tant com a document normalitzat com dins `fiscal_snapshot.invoice`, que es genera abans de persistir el registre. `InvoiceDocumentSnapshotRepository` compara explícitament `number`, `type`, `billing`, `totals` i `lines` entre les dues representacions després de comprovar el hash. No pot generar-se un PDF triant silenciosament una representació incompatible.

### Requisits F1/F2 i camps visibles
- F1 i R1-R4: el renderer reclama destinatari complet `billing.name/address/cp/city/country` congelat. En PRE/PROD `FiscalSnapshotFactory` exigeix aquestes dades **abans d'emetre**, evitant que es publiqui un registre fiscal que després no admeti PDF. El NIF segueix les validacions del `InvoicePayloadValidator`.
- F2 i R5: no s'aplica automàticament la mateixa exigència postal; es diferencien visualment com «Factura simplificada» i «Factura rectificativa de factura simplificada», subjectes a l'auditoria separada de l'article 7.
- Data d'operació: si `fiscal_snapshot.invoice.operation_date` difereix de la d'emissió, es mostra amb format DD-MM-YYYY; rebutjar formats/dates corruptes.
- Descomptes: quan una línia informa `discount_amount` diferent de zero, el PDF en mostra el descompte al detall del concepte. Queda pendent contrastar el tipus de descompte, el preu unitari i la base individual en casos de packs i grups.
- Tests afegits per falta de domicili, F2 sense domicili obligatori, data d'operació diferent, descompte i desajust de representacions immutables (aquest darrer pendent de validació integrada en MySQL).
- **No equiparar** els requisits F1 i F2: un PDF amb les dades correctes d'una factura simplificada no prova que totes les simplificades compleixen les mencions obligatòries ni els supòsits d'emissió.

### Gate PHP real des del navegador, sense SSH
El fitxer temporal `sif/public/maintenance/verify-fiscal-pdf-synthetic.php` inclou la modalitat **UNIT**: executa només `VerifactuFiscalPdfRendererTest` i `FiscalIssuerAddressSnapshotTest`, amb token privat d'un sol ús i HTTPS, i retorna JSON amb cada prova individual i el resultat global. No utilitza SQL ni fa enviaments. Si s'obté `ok=true`, conservar JSON, data, versió PHP i el commit concret de codi desplegat. No utilitzar aquest resultat com a evidència de runtime del PDF visual o d'E2E.

**Pendents abans de fusió:** comprovar el contingut de les mencions d'exempció legal i dades destinatari condicionals, F2/R5, noms/països, operacions mixtes, programes especials, art. 15 rectificatives, correspondència dels conceptes de negoci, proves PHP reals, PDFs visuals F1/I/S, suite UC005 amb `sif_test` i protecció/retirada de l'endpoint temporal del codi abans de fusionar a main.

**Comparació i evidència:** en aquest tall s'han revisat programàticament coincidències de fonts de l'ALTA i el snapshot, sense execució de `php -l`, MySQL ni PHP de producció. Aquesta limitació no és un PASS. Està documentada aquí perquè no s'hagin de repetir auditories sense prova.
