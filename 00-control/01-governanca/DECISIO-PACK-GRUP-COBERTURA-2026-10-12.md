# DEC-INT-PACK-GRUP-2026-10-12-01 — Cobertura fiscal de packs i grups

**Data:** 2026-10-12. **Responsable:** Meriem. **Estat:** ACORDADA com a extensió de DEC-FRAC-2026-10-11-01..06. **Execució:** parcial en branca; NO-GO E2E, PRE i producció. **PENDENT VALIDACIÓ FISCAL** de les excepcions.

## Decisió

La cobertura fiscal efectiva, i no la mera existència d'un IDPAG o d'una factura en commercial_operation, determina la ruta d'un cobrament signat:

- 100% cobert per factures emeses vàlides: un CHARGE, N payment_allocation, cap factura nova.
- Sense cobertura: un CHARGE i nova factura exclusivament per l'import cobrat.
- Cobrament mixt: un CHARGE, imputacions a factures preexistents i una nova factura només pel romanent descobert; atomicitat de tota l'operació.
- Si calia facturar abans de cobrar, el destinatari no és compatible, o el ledger té dades històriques no reconciliades: REVIEW, sense nova emissió automàtica.
- La mateixa inscripció o IDPAG pot quedar vinculada a diverses factures i cobraments; cada import es distribueix per factura, línia, inscripció i titular dels fons, en cèntims exactes.
- Les fraccions mantenen línies de preu original i descompte separades, sense duplicar imports ni repartir malament cèntims. La menció d'exempció art. 20.Uno.9 ha de figurar quan sigui aplicable.

**La regla de factura única de la PR #240 queda SUPERADA com a model general del grup.** Una factura comuna continua sent possible només amb cobertura legítima i destinatari fiscal únic real. Són recuperables els deltes tècnics de validació server-authoritative, snapshot, intents, DS_ORDER i sincronització després de commit.

Pagador, destinatari fiscal, responsable de grup, alumne i titular dels diners es modelen separadament. Si el mateix rebut inclou destinataris fiscals diferents, cal particionar factures; fins que existeixi connector segur per a múltiples emissions, l'operació ha de fallar tancada a REVIEW.

## Implementació i límits

- PR #655 ja integrada en main: ConfirmedReceiptInvoiceRoutingPolicy classifica cobertura anterior, part no coberta i ordre d'emissió.
- PR #627: EconomicPaymentDistributionPlanner recuperat selectivament en aquesta branca; valida atribucions de línia/inscripció/titular i exigència d'evidència de tercer.
- Connector preparat: SharedReceiptFundPersistenceService persisteix EXTERNAL_ALLOCATION i titularitat amb verificació de CHARGE confirmat/DS_ORDER/IDPAG i payment_allocation sota locks, només dins la transacció del caller. Migració additiva 2026_10_12_000005_shared_receipt_fund_ownership.sql. **Encara no està connectat als workers de pack/grup ni resol l'emissió mixta**.
- SharedReceiptDistributionCoordinator nou verifica el destinatari comú, coordina fiscal route i distribució de fons, i compara la suma exacta abans/després de l'emissió. És una **política pura**: NO persisteix cobrament o factura.
- Tests nous: run-shared-receipt-distribution-pure.php (cobrament nou, cobertura prèvia, mixt 30+20, destinatari diferent, titularitat no acreditada). **No executats encara**; cap resultat inventat.

## Connectors necessaris per activar el runtime

1. Repository SIF sota locks per obligació/DS_ORDER que llegeixi família completa de factures no rectificades, fact_rels, línies, saldos per payment_allocation i fund_movement, destinatari verificat, evidència de titularitat i temporalitat fiscal. El saldo WEB legacy no substitueix el ledger SIF.
2. Orquestració transaccional de worker PACK/GRUP (el connector de fons aïllat encara no és el worker): intent Redsys signat i congruent, classificació, eventual emissió només del romanent, **únic** CHARGE, N payment_allocation, fons per factura/línia/inscripció, titularitat immutable i operation_line_invoice_link; rollback total i replay de tots els vincles.
3. Reconciliar GroupInvoiceCommercialStager, RedsysGroupPaymentIntentService i RedsysGroupInvoiceService: el camp únic UUID_FACTURA de GROUP_OBLIGATION no pot impedir una segona factura legítima. No incorporar literalment la política fiscal de #240.
4. Reconciliar RedsysPackInvoiceService i PackEnrollmentFundAllocationService: eliminar l'assumpció que factura sencera, tots els imports de línia i rebut actual sempre coincideixen. Prohibir la doble cobertura.
5. Persistir evidència de titularitat diferent del pagador; verificar receptor, descomptes i prorrateig exacte, data signada, outbox, sync WEB/legacy després de commit, devolucions i rectificatives.
6. Proves MySQL (incloent dues connexions), 3 fraccions, preemesa, mixt, recipients diferents, replay, rollback, 0,01 EUR, descomptes, UC-005/013, PDF/QR i E2E WEB-DEV → PAY-DEV. Sense aquestes proves, NO-GO.

## Dependències i traça

DEC-FRAC-2026-10-11-01..06; PR #240 (modelo incompatible), PR #627 (planificador), PR #655 (rutatge base), casos UC-015/016/021/023 i UC-002. Aquesta aprovació funcional i encàrrec de desenvolupament **no** equivalen a validació fiscal ni a desplegament.

## Conciliació necessària de línies fiscals negatives (troballa addicional)

InvoiceDiscountLineSplitter emet una línia de producte pel brut i línies
de descompte negatives sense ID_INSC ni operation_line_uuid. Per això el
planificador #627 **no pot rebre directament les línies fiscals com a
cobertures positives**; ni podem imputar un segon pagament a la línia de
descompte.

La peça pura SharedInvoiceNetCoverageProjector, incorporada en aquesta
branca, exigeix les línies fiscals íntegres i immutables, l'atribució
explícita dels descomptes a cada línia de producte, els imports pagats
previs per línia i l'import net de la capçalera. Verifica:

- suma de productes bruts menys línies negatives = factura neta;
- suma de descomptes imputats a participants = descomptes fiscals;
- pagaments anteriors per línia = assignacions netes anteriors a la factura;
- una sola cobertura neta positiva per línia de producte/inscripció;
- cap cobrament atribuït a una línia de descompte sense inscripció.

El connector SIF ha de calcular aquestes evidències des de files
bloquejades abans de cridar el projector i després
EconomicPaymentDistributionPlanner. No és lícit introduir imports de
descompte inventats o llegits del navegador. Falten proves MySQL i
wire-up dels builders de packs/grups: **NO-GO**.


## Estat de la capa de persistència aportada per la PR #665

- SharedReceiptFundPersistenceService comprova explícitament que ja existeix
  un únic CHARGE confirmat de Redsys per UUID_PAYMENT, DS_ORDER i IDPAG,
  bloqueja payment_allocation i en reconcilia totes les assignacions amb
  la ruta prevista.
- Per cada participant revalida el vincle factura/línia/inscripció,
  escriu (o reutilitza amb idempotència) EXTERNAL_ALLOCATION en
  enrollment_fund_movement, i enllaça una prova d'atribució immutable a
  shared_receipt_fund_ownership, creada per migració additiva.
- Retorna error si se'l crida fora de la transacció exterior, si un replay
  discrepa sobre titularitat o si troba un moviment antic sense prova de
  titularitat que exigiria inventar l'històric.
- **NO fa el commit, NO crea el CHARGE ni emet factures.** Requereix
  l'orquestració del worker i PaymentService::registerPaymentInTransaction.
  Tampoc llegeix encara autònomament tota la família de factures sota
  locks: el caller haurà d'obtenir i verificar l'snapshot net acreditat,
  incloses rectificatives/descomptes i destinataris, abans d'invocar-lo.
- Tests de guards sense BD incorporats al runner pur; proves reals MySQL,
  replays/transaccions i integració als dos circuits **no executades**.

## Revalidació alternativa sense GitHub Actions — 12/10/2026

La responsable ha reiterat que Actions no executa els jobs i ha demanat
«de moment es fusiona aixi o fes els checks». L'autorització és només per
a la **integració parcial de desenvolupament documentada**; no implica
activar PACK/GRUP, donar GO fiscal, PRE, AEAT ni producció.

Evidència consultada: el head de #665 mostrava 12 workflows amb estat
failure, però els jobs examinats no aportaven identificador de runner ni
cap pas executat. No és una bateria CI fallida en PHP: no consta execució.

Comprovacions alternatives efectuades sobre els fitxers de la branca
llegits directament de GitHub:
- 10 fitxers PHP: delimitadors, cadenes i comentaris amb tancament consistent
  mitjançant escàner de font; **no equival a php -l**.
- 12 invariants estàtics seleccionats sense error: reutilització del routing
  de #655, planner de #627, bloqueig per receptor discordant,
  igualtat de distribució, transacció exigida, relectura de payment_allocation,
  no emissió ni segon CHARGE al connector, relacions factura/línia/inscripció,
  persistència de titularitat amb evidència, conciliació de descomptes,
  inclusió al runner i DDL additiu sense DROP/ALTER.
- S'ha comprovat que la PR només afegeix classes, tests, documentació
  i migració additiva; **no modifica encara els workers reals**.

**No executats:** php -l, runner PHP, proves MySQL, CI i E2E:
no hi ha checkout local accessible del repositori privat en l'entorn
d'aquesta sessió. Aquestes proves queden exigides abans de connectar
el runtime PACK/GRUP, de qualificar fiscalment o de desplegar.
No es presenta la comprovació estàtica com a PASS de proves funcionals.

## Continuació: control de cobertura al runtime legacy de GRUP (12/10/2026)

La branca `fix/group-legacy-fiscal-coverage-gate-20261012` afegeix
`GroupLegacyFullInvoiceGuard` a la creació d'intent i als punts de
commit del worker. **No és un nou criteri fiscal**, sinó una protecció
de DEC-INT-PACK-GRUP-2026-10-12-01 contra el comportament incompatible
de la factura completa al primer cobrament parcial.

- Sense factura SIF prèvia per al grup: si el primer rebut és inferior
  al contracte net, **no s'inicia la nova ordre Redsys** al camí legacy.
  Un callback antic que ja existeixi es bloqueja abans de l'emissió;
  correspon conciliació/manual REVIEW, sense tornar a cobrar ni
  fabricar una factura de l'import complet.
- Amb factura anterior: abans de permetre nous intents Redsys, es
  bloqueja i compara `commercial_operation` amb la factura SIF, exigint
  cobertura completa, estat `ISSUED`, import exacte i absència
  d'una segona factura vinculada per línia. La mateixa comprovació es
  repeteix dins la transacció de persistència del CHARGE i fons.
- Preemesa completa compatible: pot rebre cobrament parcial sense
  factura nova, respectant l'assignació existent.
- Les assignacions mixtes, les primeres fraccions sense factura i les
  factures de múltiples destinataris **segueixen NO IMPLEMENTADES** al
  worker GRUP. Cal el connector complet #665, el nou builder proporcional,
  ledger multi-factura i proves MySQL.
- Tests del model anterior que assumien primera factura del 100% amb
  només 80/200 EUR cobrats s'han substituït o reconduït cap a la ruta
  legítima de factura emesa prèviament. La ruta antiga no és un contracte
  a conservar quan contradiu DEC-FRAC.

**Estat de prova:** regressions afegides a runner i als tests
d'integració (intent, factura i worker). No s'han executat proves
PHP/MySQL o E2E en aquesta sessió (checkout privat inaccesible en el
runtime local; Actions no ha arribat a executar els passos).
El pas a PRE/PROD continua **NO-GO**.

### Evidència alternativa de revisió de la branca

Fitxers revisats directament amb GitHub en la branca: vuit PHP
(servei de guarda, dos serveis runtime, tres proves d'integració,
una prova unitària i un runner). Escàner estàtic de comentaris,
cadenes i delimitadors: 8/8 sense anomalies. Reconciliació de
nou invariants de font: guarda d'intent, guarda del callback,
guarda en afterPersist, transacció + locks, lectura dels
vincles multi-factura, imports exactes sense float, verificació
abans de crear l'intent Redsys, inclusió al runner i expectativa
E2E corregida: 9/9 sense anomalies.

No s'ha invocat `php -l` ni els tests reals. L'entorn local
disposa de PHP, però el checkout privat via git no és accessible
(DNS de GitHub); aquestes inspeccions no substitueixen les
proves MySQL/CI/WEB-PAY. **Autoritzat només com a fusió preventiva
de desenvolupament si la PR no té conflictes.** El bloqueig de
producció continua vigent.

## Lector fiscal transaccional multi-factura (continuació tècnica 12/10/2026)

Branca `feat/shared-commercial-invoice-coverage-reader-20261012`:
`SharedCommercialInvoiceCoverageRepository::lockCoverage(PDO,UUID_OPERATION)`
materialitza un snapshot verificable de `commercial_operation`,
`commercial_operation_line`, `operation_line_invoice_link`,
`factura_linia`, `factura`, `factura_registres`,
`factura_rectificacio`, `payment_allocation` i
`payment_transaction`.

**Propietats exigides abans de donar-lo per font de ruta:**
- Transacció activa + locks; totals comercials quadrats amb totes
  les línies i cobertures positives fins al màxim de cada línia.
- Cap línia fiscal enllaçada dues vegades, cap canvi de la inscripció
  d'origen d'una línia comercial; import materialitzat no superior
  a la línia fiscal positiva d'origen.
- Factura `ISSUED/F1` no rectificada, ordre fiscal inequívoc, receptor
  NIF coherent amb totes les altres factures de l'operació; cobertura
  per factura igual al seu net real, no el seu total brut.
- El ledger només computa `CHARGE/CONFIRMED`, amb tota compensació,
  devolució o moviment no confirmat cap a REVIEW fins que hi hagi
  regla i evidència explícita; mai s'infereix saldo lliure.
- Resultat: `contract_total`, `paid_before`, `recipient_key` i
  llista ordenada d'`issued_coverage` per cada factura, consumible
  per `SharedReceiptDistributionCoordinator`.

El `GroupLegacyFullInvoiceGuard` passa a reutilitzar aquest lector,
amb exigència addicional de **factura única del 100%** abans de seguir
el camí antic; el lector no habilita per si mateix fraccions noves
ni reconfigura el worker Redsys.

**Límits no resolts:** snapshot de participants i titularitat dels
fons verificat des de BD, projector complet de descomptes i assignació
per producte/línia/inscripció, emissão fiscal del romanent, CHARGE
multi-factura en una única transacció, races d'intents i devolucions,
E2E MySQL. Cap connexió al worker compartit fins a fer aquestes proves.
**No s'ha executat la migració, ni un entorn real, ni el runner PHP.**

## Continuació: connector de cobrament Redsys GRUP sobre factura completa preemesa

Branca `feat/shared-sif-receipt-route-preparation-20261012`:

- `SharedSifReceiptRoutePreparationService::prepare` comprova, en
  la **mateixa transacció** que registrarà el cobrament: notificació
  signada i validada, `DS_ORDER`, `IDPAG`, import/currency/terminal,
  intent Redsys congelat i operació comercial coincident. No accepta
  import, identitat del receptor o saldos des del navegador.
- Reuneix els participants i el receptor fiscal de
  `commercial_operation_line.SNAPSHOT_JSON` i
  `commercial_operation_party`, exigint un únic receptor; compara
  aquest receptor amb les factures emeses que retorna
  `SharedCommercialInvoiceCoverageRepository`. El connector crida
  `SharedReceiptDistributionCoordinator::route` amb el snapshot
  fiscal bloquejat.
- `GroupCoveredReceiptRouteGate` obliga que el resultat sigui
  `REGISTER_COLLECTION_ON_ISSUED_INVOICES`, amb **una única
  factura existent i cobertura exacta de l'import**. Rebut mixt,
  segona factura, romanent nou o receptor discordant: NO-GO
  per al worker antic.
- `RedsysGroupInvoiceService::registerFollowUpPayment` comprova
  el `DS_ORDER` ja liquidat sota lock per distingir replay de
  cobrament nou. Si és nou, prepara i valida la ruta abans
  d'usar `PaymentService::registerPaymentInTransaction`; el
  CHARGE, les `payment_allocation` i els moviments de fons es
  tanquen amb **un únic COMMIT**; error implica rollback.
  Si ja estava liquidat, es fan les comprovacions d'idempotència
  del pagament existent, sense tornar a planificar un rebut nou.
- S'han preparat tests unitaris de guardes, import i identitat,
  i una regressió MySQL de la factura de grup preemesa de
  200 EUR que cobra una fracció de 80 EUR.

**Abast exacte de la connexió:** no genera noves factures per
fraccions; no reassigna cobraments entre múltiples factures;
no invoca encara `SharedReceiptFundPersistenceService` amb
titularitat immutable, ni l'emissor nou per packs/grups.
El rebut mixt i les factures parcials continuen bloquejats
per a aquest camí. Aquesta implementació és una integració
preventiva de desenvolupament, no una certificació fiscal.

**Evidència:** inspecció estàtica dels fitxers; tests nous
**preparats, NO executats** (ni MySQL ni PHP ni E2E).
Cal especialment provar concurrència entre dos `DS_ORDER`,
replay després d'error al journal i notificacions sense
metadades canòniques, a PAY-DEV abans de PRE.
**GO de desplegament: NO.**

## Continuació: generació pura de les línies fiscals d'una fracció descoberta

`SharedInstallmentFiscalLineBuilder` és una peça **pura i no activada**
de l'emissor PACK/GRUP. Rep només línies comercials autoritatives
bloquejades, cobertura neta anterior per `UUID_LINE`, atribucions
noves **explícites i comprovades** per línia/inscripció i import fiscal
nou que ha determinat `SharedReceiptDistributionCoordinator`.

- Verifica import brut - descompte = net contractual de cada inscripció,
  que cap atribució superi el romanent i que el total de les línies
  coincideixi cèntim a cèntim amb la nova factura.
- Retorna línies de preu original positives i línies separades de
  descompte negatives, més el manifest de vincles comercials
  `net_line_links` amb import **net**, `UUID_LINE`, `ID_INSC`
  i posició de la línia fiscal positiva.
- Reparteix l'import de cada descompte acumulativament en cèntims
  enters amb arrodoniment inferior i regularització del residu
  a l'última fracció, sense aplicar el descompte complet cada cop.
  És un mecanisme tècnic **pendent de validació amb els casos de
  negoci i els documents fiscals reals**, no una nova regla comercial.
- Exigeix `discount_materialized_before` acreditat separadament
  per cada línia quan ja existeixen fraccions facturades. Si
  l'històric no coincideix amb el repartiment acumulat, bloqueja
  la nova factura per REVIEW; no reconstrueix un descompte inventat.
- Exigeix receptor únic congelat, origen/text del descompte acreditat
  i classificació EXEMPT/E1 per a l'abast educatiu verificat.
  Altres qualificacions passen a revisió fiscal.

**No s'ha de cridar `InvoiceService::issueInvoice` amb el manifest:
ara rebutja explícitament `net_line_links`** perquè el writer
legacy només reconeix l'ajust de descomptes d'un producte i
materialitzaria el brut en lloc del net quan hi ha diverses
línies. Cal fer l'adaptació dels vincles `operation_line_invoice_link`
en un emissor compartit transaccional que torni a comprovar
el manifest sobre les files SIF bloquejades.

Proves preparades: 80+120 EUR en grup 120+80, preu brut 220,
descompte 20, distribució inicial de 8 i final de 12 EUR;
una fracció d'1 cèntim amb regularització, sobrecobertura,
destinataris diferents, origen del descompte absent, import
desquadrat i descompte històric no conciliat. Hi ha també
una prova d'integració que garanteix que l'emissor anterior
rebutgi el manifest abans de reservar numeració.

**PHP/MySQL/CI/E2E NO EXECUTATS en aquesta sessió.
Nova emissió automàtica PACK/GRUP i PRE/PROD continuen NO-GO.**

## PR #687 — enllaç fiscal net multiproducte i cobertura per línia (12/10/2026)

**Canvi de codi en DRAFT. NO es modifica la decisió fiscal aprovada ni s'activa cap worker.**

- `SharedInstallmentFiscalLinkPolicy`: valida `shared_net_line_links` (línia fiscal positiva, `UUID_LINE`, `ID_INSC`, import net exacte) i exigeix que les línies negatives de descompte no tinguin un origen de cobrament; `InvoiceRepository::insertLines` grava aquests links únicament pel net verificat, mai pel brut o el total global, i només per un camí explícit d'instal·lament.
- `SharedInstallmentNetSharePlanner`: calcula el romanent repartint-lo per la capacitat comercial neta encara sense factura amb cèntims exactes i repartiment determinista dels residus; 80 de 200 amb components nets 120+80 és 48+32. `SharedInstallmentFiscalLineBuilder::buildFromLockedCoverage` integra el planificador i produeix el manifest de línies.
- `SharedInstallmentCommercialCoverageRepository::lockForNewInvoice`: comença per `SharedCommercialInvoiceCoverageRepository::lockCoverage` i valida novament parts, línies, vincles i descomptes fiscals històrics amb `FOR UPDATE`. Per a descomptes separats, verifica que la diferència per producte entre brut positiu i `LINKED_AMOUNT` net coincideix exactament amb el conjunt de línies fiscals negatives de la factura. No inventa repartiments històrics.
- Els nous snapshots de línies comercials GROUP/PACK conserven origen i text de descompte per a eventuals fraccions; els antics que no disposin d'evidència suficient han de passar a revisió, sense backfill inferit.

**Limitació determinant:** aquestes peces encara no són l'emissor transaccional ni estan invocades pels workers `RedsysGroupInvoiceService`/`RedsysPackInvoiceService`. Tampoc gestionen el `CHARGE` mixt, `payment_allocation`, `SharedReceiptFundPersistenceService`, factura + fons + outbox en un sol commit. PACK encara exigeix rebut igual a factura i GRUP té el guard legacy. Cal tancar la issue #679. Els tests purs s'han afegit al runner però **no s'han executat PHP/MySQL/E2E en aquesta sessió**; es comproven només els invariants estàtics. **PRE/PROD/AEAT NO-GO.**

## Implementació de liquidació atòmica PACK/GRUP (12/10/2026) — DRAFT

**Branca:** feat/shared-pack-group-atomic-settlement-20261012, **dependència** #687. Manté DEC-INT-PACK-GRUP-2026-10-12-01.

- La nova entrada InvoiceService::settleSharedConfirmedReceipt() és un únic TransactionRunner SIF: valida notificació SIGNATURE_VALID i resposta aprovada, intent congelat, IDPAG, DS_ORDER, operació, moneda, import i terminal; resol la ruta fiscal sota locks.
- Si cal F1 pel romanent, utilitza SharedInstallmentCommercialCoverageRepository, constructor de línies en cèntims i InvoiceRepository::createInvoiceGraph amb vincle net per matrícula. Factures ja emeses no es tornen a crear.
- SharedReceiptFundCoverageRepository comprova sota locks el saldo per línia i el quadre dels lots històrics CHARGE confirmats amb payment_allocation; assigna un import exacte a cada línia per saldo pendent.
- PaymentService::registerPaymentInTransaction crea UN únic CHARGE amb totes les payment_allocation, i abans del COMMIT invoca SharedReceiptFundPersistenceService::persist per escriure tots els lots i la titularitat immutable. Fallada després d'emetre => rollback de factura, numeració, registre/cua fiscal, CHARGE, assignacions i fons.
- Replay del DS_ORDER: comprova signatura, operació congelada, pagament únic i fons/titularitat originals; retorna la identitat anterior sense reemetre ni recobrar.
- La resolució de propietari/pagador real s'exigeix com a adapter backend independent (verifiedOwnershipResolver) amb evidència del proveïdor i titular per ID_INSC. Mai no s'infereix del receptor fiscal ni del navegador.

**Tests MySQL preparats:** php sif/tests/run-shared-atomic-receipt-mysql.php prova 80+60+60, reutilització del DS_ORDER i rollback sense evidència de titular. Els tests encara NO s'han executat. Cal afegir i executar proves mixtes 30+20, dues connexions, preemeses, descomptes, refund/rectificació, PDF/QR, AEAT, outbox i E2E WEB/PAY/SIF.

**Bloqueig runtime real:** el backend encara NO disposa del resolver d'evidència acreditada i RedsysGroupPaymentIntentService continua bloquejant la primera fracció, mentre RedsysPackInvoiceService conserva el guard de rebut complet. Cap worker invoca la nova entrada fins a tancar aquests bloquejos. No activar flags, PRE, PROD ni AEAT. La liquidació atòmica és codi nou, NO un E2E funcional validat.


## Continuació #690: workers PACK/GRUP i projecció postcommit (12/10/2026)

**Canvi de desenvolupament, sense activació de producció.** Els dos handlers Redsys passen per `SharedReceiptWorkerBridge` només quan `SharedReceiptRuntimePolicy::enabled()` confirma **SIF_ENV=DEV/DEVELOPMENT/TEST/TESTING** i `SIF_SHARED_RECEIPT_ATOMIC_ENABLED=1`. En PRE/PROD el selector retorna fals fins i tot si el flag està posat: es conserven íntegres els guards antics. No canviar el flag mentre hi ha intents en vol.

- **GRUP:** `RedsysGroupPaymentIntentService` fa un preflight sobre el ledger SIF bloquejat abans de l'intent. Permet una primera fracció descobert i reintents del mateix `DS_ORDER` només quan SIF i saldo legacy quadren exactament; la ruta signada es torna a comprovar al callback. `RedsysGroupInvoiceService` entra a la liquidació compartida amb el receptor del snapshot contrastat amb la part fiscal SIF.
- **PACK:** el contracte comercial del pack complet es conserva separat del cobrament actual. `RedsysPackPaymentIntentService::createSharedFractionIntent` determina el total exacte per línia, valida la cobertura SIF i crea una nova intenció per cada fracció posterior només quan la prèvia consta liquidada. Un intent pendent es reutilitza. `RedsysPaymentIntentService` permet `expected_amount` inferior al total **només** sota el flag DEV/TEST; la resta segueix exigint cobrament complet.
- **Pagador/titular dels fons:** migració additiva `2026_10_12_000006_shared_verified_receipt_owner.sql` crea `shared_receipt_verified_owner`; `SharedReceiptVerifiedOwnerResolver` llegeix per `DS_ORDER` i sota `FOR UPDATE` totes les inscripcions afectades, amb prova obligatòria, aprovador i procedència. `PROVIDER_VERIFIED`/`ACCOUNTING_APPROVED` són **declaracions d'una verificació externa prèvia, no verificació automàtica de la xarxa Redsys**. No existeix encara el workflow autenticat que les insereixi; no copiar `PAYER` fiscal ni navegador, no fer backfill inventat. Sense les files d'evidència verificades, el callback acaba en incidència, cap F1/CHARGE nou.
- **Després del COMMIT SIF:** `RedsysLegacySyncingProcessor` crida `SharedReceiptLegacyProjectionService`. La projecció WEB/legacy es torna a calcular per **ID_INSC i cèntims de lots confirmats** de `enrollment_fund_movement`, no per ordre de matrícula i no pren imports WEB com a font. Falta de coherència ⇒ excepció i retry de la cua; al retry `DS_ORDER` retorna el mateix `UUID_PAYMENT`. Encara falta implementar l'escriptor complet del pont `web.fact_rels` per diverses factures abans del GO.
- **Traça antiga:** `SharedReceiptFundCoverageRepository` rebutja en la ruta nova lots fiscals anteriors sense `shared_receipt_fund_ownership` original; aquest cas s'ha de reconciliar manualment, no reconstruir titularitat a posteriori.

**Proves noves escrites, no executades:** opt-in de worker amb testimoni de titularitat sintètic i replay; denegació del mode PRE/PROD, intent GRUP inicial parcial de 80 €, PACK primer intent parcial/reintent i segona fracció de 130 € després de cobrar els 80 €. Ja consten en #690 les proves 80+60+60, mixt 30+20 i rollback integral. No hi ha resultats PHP/MySQL 8 E2E ni prova de concurrència amb dues connexions. L'escaneig estàtic de PHP no substitueix `php -l`. **No s'ha executat la migració ni cap pagament real.**

**NO-GO:** flag apagat per defecte, PRE/PROD fora d'abast. Cal executar totes les proves MySQL/PHP/E2E, revisar les races i l'escriptor WEB multi-factura, aprovar el workflow de certificació del titular i validar fiscalment abans del canvi de configuració.

### Protecció física dels entorns (revisió de la PR #690)

A més del flag `SIF_SHARED_RECEIPT_ATOMIC_ENABLED=1` i la llista
DEV/TEST, `SharedReceiptRuntimePolicy::assertDevelopmentDatabase(PDO)`
comprova el resultat real de `SELECT DATABASE()` i només accepta
`sif_dev`, `sif_test` o variants de prova amb aquest prefix.
Es crida al creador d'intents PACK/GRUP, al pont del worker i a la
transacció d'emissió. La BD productiva `factures` no està autoritzada,
encara que una variable `SIF_ENV` estigui equivocada. Aquest bloqueig
és intencionat fins a proves/evidència i una aprovació separada de
promoció a PRE/PROD. No s'ha executat cap migració sobre bases reals.


### Reconciliació del gate GRUP #687/#690 i proves dels handlers (12/10/2026)

**Correcció en branca, NO-GO d'entorns operatius.** La crida a `GroupInvoiceCommercialStager::stageAndEnrich` des de `RedsysGroupPaymentIntentService` i `RedsysGroupInvoiceService` passa l'opció de cobertura parcial exclusivament sota `SharedReceiptRuntimePolicy`. La ruta manual/legacy continua aplicant `reuseBeforePaymentInvoiceIfCovered` sense canvis. Si hi ha reclamacions d'una factura anterior, l'opt-in no les ignora: `assertSharedClaimsBelongToFiscalFamily` exigeix que cada inscripció reclamada correspongui a un `operation_line_invoice_link` materialitzat de la mateixa operació comercial, abans de delegar la liquidació a la ruta fiscal bloquejada. Una reclamació aliena exigeix conciliació i no pot generar una nova F1.

**Nous tests d'integració escrits:** `RedsysPackPaymentIntentServiceTest::testSharedPackInvoiceWorkerSettlesTwoFractionsAndReplays` prova el handler PACK real amb 80+130 €, dos DS_ORDER, una F1 i un CHARGE per fracció, idempotència al retry i lots de fons. `SharedReceiptAtomicSettlementTest::testSharedGroupInvoiceWorkerRoutesMixedReceiptAndReplay` passa pel handler GRUP real amb 30 € preemesos + 20 € descoberts cobrats en un únic CHARGE de 50 €, dos `payment_allocation`, reclamacions preinvoice de la mateixa família i replay sense duplicats. Completen les proves directes 80+60+60, mixt i rollback ja disponibles; no substitueixen un E2E de la cua.

**Evidència d'execució:** les Actions del commit reporten `failure` però els logs dels jobs consultats retornen `BlobNotFound`/404, de manera que no hi ha prova recuperable de l'execució de PHP o MySQL. Aquest entorn local té PHP però no `pdo_mysql` ni MySQL 8, i no s'han pogut executar els tests. **No marcar PASS ni integrar PRE/PROD** fins a `php -l`, MySQL i prova E2E dels dos workers i la projecció post-commit. Els flags de DEV/TEST no autoritzen la producció.


### Rebase de la PR #701 sobre main nou — 2026-10-12

La migració d'evidència de titularitat passa de seqüència 000006 a 000007, ja que la 000006 és ara reservada a enrollment_payment_flow_lock a main. El nom original de branca encara no s'ha desplegat ni s'ha d'executar. Les modificacions UC-021 de InvoiceService queden preservades en la candidata d'integració. **La fusió de codi no equival a validació MySQL/E2E ni a activació PRE/PROD**.
