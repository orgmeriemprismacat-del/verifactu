# Traça primera prioritat: CURS / JORNADA — recepció, factura, assignacions, WEB

Data: 14/10/2026. Referència: branca `fix/uc014-curs-jornada-exact-cents-20261014` sobre `main`.
Aquest dossier distingeix codi observat, proves preparades i evidència pendent. No acredita GO d'entorns.

## Contracte econòmic únic

1. La inscripció identificada per `web.inscripcions.ID` / `IDPAG` i el preu/descompte validat al servidor formen el deute comercial, amb la confirmació de destinatari fiscal abans de crear l'intent.
2. PAY envia la petició signada de CURS a `sif/public/api/redsys/course-intent.php`; `RedsysCoursePaymentIntentService` controla saldo real, bloqueig d'enllaç original, cobertura fiscal prèvia, quantia en cèntims, revisió d'intents anteriors, venciment i dades de facturació congelades.
3. El callback signat entra per `sif/public/api/redsys/callback.php`; la validació del proveïdor, la cua i el worker precedeixen qualsevol liquidació, que es verifica contra l'intent original immutable. No utilitzar la pàgina de retorn visual com a confirmació econòmica.
4. `RedsysCourseSettlementHandler` serialitza per inscripció i calcula el saldo des del SIF; `CourseReceiptCoveragePlanner` carrega factures emeses F1, relacions `SIF.fact_rels`, línies i `payment_allocation`; `ConfirmedReceiptInvoiceRoutingPolicy` aplica primer el rebut a cobertura emesa i no cobrada, i emet només la part sense cobertura prèvia.
5. `PaymentService`, `InvoiceService::issueCourseInstallmentInvoice` i `CourseEnrollmentFundAllocationService` registren `payment_transaction`, `payment_allocation`, `factura`, `factura_linia`, `course_payment_fiscal_link`, `course_payment_fiscal_allocation`, i `enrollment_fund_movement`. Un `DS_ORDER` representa un únic cobrament; les assignacions han de sumar exactament el rebut.
6. Després de COMMIT SIF, `RedsysLegacySyncingProcessor` crida `CourseLegacyPaymentSyncService` amb mutex SIF/lock WEB i consulta fresca de moviments SIF. Projecció de `web.inscripcions.PAGAMENT`, `DATA PAG`, `INSC CURS`, `OBSERVACIONS`; mai una nova font de veritat fiscal. La repetició del worker ha de reprendre la mateixa transacció.
7. `web.fact_rels` i `sif.fact_rels` són ponts documentals diferents. `WebInvoiceRelationProjectionPlan` i `WebSifInvoiceBridgePlanner` construeixen candidats read-only (`ready_to_write=false`): no confondre'ls amb la projecció operativa del saldo WEB. La persistència del pont WEB, especialment dades migrades, requereix validació d'identitat i estat.

## Variants i resultat obligatori

| Variant | Saldo i cobertura | Resultat SIF esperat |
|---|---|---|
| Cobrament íntegre | Contracte 50,00; rebut 50,00; sense factura | Una factura de 50,00; un CHARGE de 50,00; una assignació de 50,00; WEB PAGAMENT 50,00 |
| Fraccions successives | Contracte 50,00; rebuts 20,00 i 30,00 | Factures de 20,00 i 30,00; dos pagaments diferenciats; projecció final 50,00 |
| Factura abans de cobrar | F1 preemesa de 100,00; rebut 20,00 | **No** duplicar F1; una assignació de 20,00 a la factura existent i saldo pendent 80,00 |
| Rebut mixt | Contracte 100,00; F1 anterior de 50,00 amb 20,00 cobrats; nou rebut 50,00 | **30,00** a F1 anterior i factura nova de **20,00**; un únic CHARGE de 50,00; dues assignacions; cobrat total 70,00; pendent 30,00 |
| Descomptes separats | Descompte comercial aprovat, components diferents | Cada origen manté una línia fiscal de descompte pròpia. Distribució acumulativa en cèntims exactes; no atribuir al segon rebut de nou el descompte íntegre |
| Replay | Mateix DS_ORDER / mateix rebut immutables | Reutilitzar UUID_PAYMENT/UUID_FACTURA i assignacions; rebut diferent amb mateixa identitat: conflicte |
| Revocació | `payment_link_source_block` per inscripció original i IDPAG | Impedir **nous** intents; no anul·lar un cobrament ja confirmat. Habilitació `SIF_PAYMENT_LINK_REVOCATION_ENABLED=1` només després de migració i verificació de configuració |
| Cèntims | 0,01 / 0,02; precisió 3 decimals/exponent/float | Càlcul exacte; rebutjar 0,001, 1e2 i floats en fronteres monetàries retocades, sense arrodoniment silenciós |

## CURS i JORNADA: abast real

El constructor `LegacyCourseInvoicePayloadBuilder` comparteix facturació d'una inscripció i distingeix la descripció del producte segons el codi. La construcció fiscal i el càlcul econòmic no proven per si sols una via d'inscripció JORNADA operativa. En particular, el constructor públic `web/InscripcioCurs.php` exclou codis `JOR` i codis amb `0` en diverses consultes de selecció d'edicions, mentre que `web/ajax/enviarInscripcio.php` conté una via d'inscripció genèrica amb resolució autoritativa de `informacio.TIPUS_CURS`. Aquesta coexistència **no demostra** que la ruta JORNADA actual arribi al mateix `IDPAG` i a la liquidació SIF; cal una prova funcional amb un registre JORNADA real. `web/pagina_jornada.php` crida `PublicJornadesReadOnlyPage`: és una ruta informativa en DEV amb opt-in, no un formulari de compra validat. **No declarar JORNADA GO comercial** fins a connectar/validar la inscripció, confirmació fiscal, intent, retorn i projecció real. La ruta read-only no s'ha activat en aquesta branca.

## Coordinació amb les PR en curs i criteris de promoció

- [PR #838](https://github.com/orgmeriemprismacat-del/verifactu/pull/838) implementa un candidat a **writer durable de WEB.fact_rels** amb outbox i revalidació. És una PR diferent en esborrany, **no integrada a main** en aquest tall. Aquest dossier no presenta el seu codi com desplegat ni com a substitut de la prova de `web.fact_rels`. El contracte de tipus document ha de ser exactament `INVOICE` / `RECTIFICATIVA` (CHECK del candidat de `web_dev`); `RECTIFICATION` no és un valor admès. **La correcció de `WebInvoiceRelationProjectionPlan`, el seu test i el runner del pont s'han retirat d'aquesta PR per evitar duplicar #838; el defecte continuarà a `main` fins que s'integri una correcció.**
- [PR #839](https://github.com/orgmeriemprismacat-del/verifactu/pull/839) tracta la custòdia dels callbacks Redsys **legacy**, separada de la liquidació nova UC-014. Continua en esborrany; verificar retorns antics i signatura sense substituir el callback canònic del SIF.
- Verificació repetida de GitHub Actions de #835 (14/10): `SIF fiscal amount precision (no DB)` ha tornat a indicar `failure` amb **cap step** i sense runner assignat en la resposta API. No s'ha arribat a executar PHP. No inferir un error de test ni GO.

## Precisió i consolidacions respectades

- `InvoicePayloadValidator` ja emprava `DecimalAmount` al `main`; es reutilitza i no es duplica.
- `CourseInstallmentDiscountAllocator`, `CourseInstallmentDiscountComponentsAllocator` i `ConfirmedReceiptInvoiceRoutingPolicy` ja treballen en enters; es conserven.
- Correcció puntual de conversions primerenques a `float` en `CoursePaymentCommercialStager`, `RedsysCoursePaymentIntentService`, `LegacyCourseInvoicePayloadBuilder`, `LegacyCourseSnapshotRepository` i `FiscalMapper`. Distribució acumulada monotònica de descomptes separats a `CourseInstallmentDiscountComponentsAllocator` i reutilització de prorrateig enter de `CourseInstallmentDiscountAllocator`.
- Es conserva la lògica de protecció de revocacions i lock en SIF, sense permetre un nou cobrament sobre una factura completa ni anul·lar pagaments confirmats.

## Troballa de cèntims amb descomptes acumulats

**Defecte de codi reproduïble per anàlisi del repartidor (corregit en aquesta PR, prova PHP pendent):** amb contracte brut **0,05 EUR**, descompte aprovat **0,02 EUR** (dos components independents de 0,01 EUR) i net **0,03 EUR**, tres rebuts successius de **0,01 EUR** tenen descomptes fiscals de **0,01 / 0,00 / 0,01 EUR**. El repartidor anterior rebutjava la segona fracció perquè exigia descompte positiu a cada rebut; a més, el residu de l'últim component podia superar-ne el total al llarg de rebuts molt petits. Cap pagament legítim s'ha de repetir per aquest motiu.

La correcció usa els **totals acumulats** del descompte comercial aprovat a dos punts (`paid_before` i `paid_after`) i reparteix proporcionalment cada pressupost acumulat entre components en ordre fix, amb arrodoniment enter half-up i límit per component. La diferència és la quota fiscal d'aquell rebut. Invariants: components individualment no negatius, monotonia per component, conservació del descompte de cada rebut i totals aprovats en el cobrament final. Per a un rebut amb descompte fiscal zero no crea línies negatives. **No es decideix cap descompte nou al callback:** es distribueix el snapshot prèviament aprovat.

Afegits tests sense BD de les tres factures d'**un cèntim**, càlcul, separació de línies, replays deterministes i rebuig de quantia fiscal desconcordant. El test anterior d'UC-023 amb **150,00 brut / 60,00 descompte / 90,00 net** i rebuts **50,00+40,00** també entra al workflow de regressió. Pendent execució efectiva de PHP i MySQL.

## Proves automatitzades i posteriors

- No-DB: `php sif/tests/run-invoice-money-precision-no-db.php`; `php sif/tests/run-confirmed-receipt-fiscal-routing-pure.php`; `php sif/tests/run-uc023-discount-installments-pure.php`; `php sif/tests/run-course-jornada-money-precision-pure.php`. Workflow `sif-invoice-money-precision.yml`.
- MySQL: `ReviewedCourseReceiptSettlementTest` inclou test mixt, concurrència, replay, recuperació després de COMMIT i devolució per errors, ara amb asserts exactes de 30,00/20,00 i dues assignacions.
- DEV/TEST pendents: schema migrat (incloent revocacions), signatures Redsys vàlides/incorrectes, callbacks tardans, reintents i venciments, dues connexions MySQL simultànies, proves de precisió de descomptes amb factures/PDF/QR i evidència de `web.fact_rels`, no sols `web.inscripcions.PAGAMENT`.
- Cap test PHP/MySQL real ni desplegament FTP acreditat amb aquest document sense un resultat de CI o evidència d'entorn explícita.

## Evidència addicional de càlcul aïllat (14/10 matí)

S'ha executat amb PHP CLI **8.4.24** una reproducció aïllada, transcrita de la fórmula de prorrateig/repartiment de la PR, **no** un checkout ni els fitxers PHP extrets directament de GitHub. Resultat: **230.910 estats/assertions PASS** sobre mostres deterministes, contractes petits exhaustius i 10.000 configuracions pseudoaleatòries amb valors més grans; invariants de no-negativitat, monotonia, caps i suma exacta. Això és evidència de l'algoritme reproduït, **no** de l'execució del runner versionat, BD ni E2E. El workflow de GitHub Actions continua sense passos ni runner atribuït i el resultat de CI no acredita funcionalitat.

## Evidència local de PHP sobre blobs GitHub exactes (14/10, migdia)

S'han recuperat els fitxers de la branca #835, copiat a un directori efímer per a proves i contrastat `git hash-object` amb els SHA dels blobs que retorna GitHub. PHP CLI 8.4.24 ha confirmat sintaxi i execució real d'aquests **tres serveis exactes**, sense modificar-los:

| Fitxer | SHA blob verificat |
|---|---|
| `CourseInstallmentDiscountAllocator.php` | `791bdbe1203f91f936bdd4d32107c9bce83124ba` |
| `CourseInstallmentDiscountComponentsAllocator.php` | `b8edb7b2066f0a43315401e05b542e035fe571a7` |
| `ConfirmedReceiptInvoiceRoutingPolicy.php` | `71525c2c8c6508de45353a4d9f9cbf7589af0017` |

Resultats **executats sobre aquests fitxers exactes**, amb un harness independent:

- **309.916** transicions de fracció `CourseInstallmentDiscountAllocator` + `CourseInstallmentDiscountComponentsAllocator`: PASS; 10.000 escenaris aleatoris reproduïbles amb assignació d'import per component, saldo acumulat, límits i conciliació final.
- **40.019** assertions sobre `ConfirmedReceiptInvoiceRoutingPolicy`: PASS; 20.000 rebuts aleatoris amb comprovació d'identitat monetària `assignacions a factures emeses + nova cobertura = rebut`, saldo pendent i escenari 30 € a F1 prèvia / 20 € de factura nova.
- Aquestes proves **sí executen les classes versionades** i n'acrediten el comportament de càlcul pur. Els dos runners auxiliars locals no són un checkout complet, i **no proven** l'estat de la BD, la serialització ni que s'hagin emès factures a MySQL.
- Incorporat `sif/tests/run-course-routing-discounts-property-pure.php` al repositori i al workflow perquè la propietat es pugui reproduir a CI (5.000 rebuts i 2.000 contractes de descomptes). Aquest nou runner queda **PENDENT D'EXECUCIÓ CI** fins a recuperar GitHub Actions.



## Contraposició amb main vigent — 15/10/2026

**Main contrastat:** \`d3a7f647770f2b9995502af99eb3f537f4d0399d\`.
El punt d'origen anterior de #835 era \`f2011c08ab8af548de5116aacd4db5f96a3efb58\`: main havia avançat **305 commits**, mentre la branca de la PR havia acumulat **38**. L'únic fitxer modificat per ambdues línies era \`sif/src/Repository/LegacyCourseSnapshotRepository.php\`.

**Conflicte funcional real resolt:** main va afegir a aquest repositori la lectura opcional de \`course_enrollment_pricing_snapshot\` (governada per \`SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED\`) i la comprovació exacta de \`BASE_AMOUNT\`, \`NET_AMOUNT\`, \`DISCOUNT_AMOUNT\`, \`A_PAGAR\` i \`IDPAG\`; la branca antiga de #835 l'hauria fet desaparèixer. S'ha conservat íntegrament la implementació de main i s'ha substituït només l'arrodoniment prematur \`number_format((float)...)\` de l'import rebut per un parser estricte de cèntims amb \`DecimalAmount\`. Regressió de promo congelada (acceptació i rebuig de net manipulat) afegida al runner sense BD. **Aquesta regressió encara requereix execució directa del runner complet després del merge.**

**Sincronització de Git:** creada còpia de seguretat \`backup/uc014-before-main-sync-20261015\`; realitzat un merge de dos pares sobre la **branca #835**, no sobre main, resolent el fitxer coincident. GitHub confirma comparació \`main...#835\` amb **0 commits darrere** i només **12 fitxers de diferència**, i \`mergeable=true\`. No s'ha activat ni desplegat cap flag.

**Dependències actuals de main preservades:** control de preu i promocions WEB del lot UC-014, separació de credencials de BD per entorn, custòdia i secció crítica Redsys, runner dels callbacks/SMTP i contractes PAY–WEB. Els seus tests i les verificacions MySQL, SMTP, Redsys i JORNADA pública **no** queden acreditats per la resolució del merge.

**Pendents de GO:** execució de PHP amb fonts fusionades, treballadors i reintents MySQL, factures prèvies i mixtos E2E, #838 writer \`web.fact_rels\`, política real de JORNADA, promocions i saldo. GitHub Actions pot continuar bloquejada a la infraestructura; no donar GO per \`mergeable=true\`.
