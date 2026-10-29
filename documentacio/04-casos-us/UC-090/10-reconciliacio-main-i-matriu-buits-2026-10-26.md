# UC-090 · Reconciliació de main i auditoria de completitud del recorregut (26/10/2026)

> **Actualització posterior:** [dossier 11](11-expedient-multipagament-i-origen-pagador-2026-10-26.md) implementa l'attachment SIF multipagament/multifactura, la seva revalidació i la correcció del lector de pagador de fraccions. [Suite nativa actual: 711 PASS i 41 lints](../../05-proves-i-evidencies/UC-090/2026-10-26-cobertura-persistent-i-fraccions.md). L'àncora única ja no limita la **persistència de l'evidència** a un cobrament. Continua pendent el productor comercial i el pla liquidable N:M, fiscalitat, consentiment i executor. La matriu d'aquest dossier és la fotografia anterior a aquests canvis, conservada com a antecedent.

**Estat global: DESENVOLUPAMENT INCOMPLET — PR #1295 DRAFT / NO-GO.** Aquest dossier és una verificació del codi i de les dependències, no una prova funcional E2E ni una ordre de desplegament.

## 1. Identitat i reconciliació feta

- Repositori: `orgmeriemprismacat-del/verifactu`.
- Baseline històrica de la branca: `62755589d449ea8ba2ce49a43f37bf2987e4bd74`.
- Capçal de #1295 abans de conciliar: `93a07777f70024176d9c8f64fbb323115489e14c`.
- `main` comparat i incorporat a **la branca**: `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45` (65 commits sobre la baseline històrica).
- Merge de `main` **dins la branca DRAFT**, sense tocar `main`: `5c23265997ff71ea96903b2e9f166bca6029f4cf`. Pares, en ordre: head antic de PR i main revisat. Tree conciliat: `e47b8a41e1d20057429ff0decf543a813419558c`.
- Únic solapament de camins: `00-control/01-governanca/registre-decisions.md`. `main` contenia 109 línies postbaseline (decisions UC130) i #1295 havia afegit 6 línies de DEC-UC090. El blob conciliat `b854ff42a3d6269d3ef6041b4f532c22df23c81b` conserva el text de main i hi afegeix la decisió de UC090 una vegada, sense reescriure decisions UC130.
- Comparació de 61 camins de PR: **60 ADD** que no existien a main; els 60 SHA no han variat amb el merge. **0 fitxers de main aliens a la PR modificats**. Posterior a la conciliació, GitHub compare informa `behind_by=0`, `ahead_by=107` i la PR torna a `mergeable=true`, però continua DRAFT. No s'ha fusionat a main, desplegat ni activat cap flag.
- Inventari del delta: **18 serveis PHP SIF**, **20 fitxers de proves**, **2 SQL preparatoris**, **20 fitxers documentals/de decisió nous**, més el registre compartit. **0 modificacions WEB, Intranet, sif/public o rutes HTTP**. La pura presència dels serveis no crea un flux operatiu.

## 2. Contracte funcional aprovat

`DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01`: primer resoldre descompte abans de facilitar pagament; si es concedeix excepcionalment després, congelar regles i imports per línia, conservar factura immutable, conciliar pagaments/deute i consultar **el pagador legítim** (o representant acreditat) per escollir **REFUND** o **CREDIT_BALANCE** només quan hi ha superàvit REAL. Sense consentiment no fer moviment. No crear un nou CHARGE, ni un REFUND abans de sortida real, ni editar DS_ORDER. Els casos sense superàvit només ajusten deute quan la via fiscal/comercial ho permet. PENDENT VALIDACIÓ FISCAL.

Fonts històriques de contrast, **no elevades a decisions vigents sense revalidació**: `documentacio-pendent-validacio/06-fitxes-funcionals/uc-090.md` i `.../07-uml-integrat/uc-090-descompte-validat-despres-compra.md` (pack reordenat, dues fraccions, empresa pagadora, intents antigues, errors i outbox).

## 3. Matriu exhaustiva: integrat, candidata i manca real

| Tram | Evidència de codi existent | Mancança de DESENVOLUPAMENT, no de proves |
|---|---|---|
| Oferta amb descompte pendent abans d'enllaç | `LateDiscountPrepaymentLinkPolicy`, `LateDiscountUseCasePlanner` a #1295, UC116 a main parcial | No consumits pels productors reals CURS/GRUP/PACK ni revocació/reemissió d'intents amb tarifa immutable; rebutjat exigeix reconfirmació |
| Concessió **després de CHARGE** | `LateDiscountPostpaymentApprovalJournal` + lector bloquejat + DDL i tests a #1295 | No hi ha productor/autenticació de l'aprovació, lector real de norma/comptabilitat, prova privada verificada, decisió comercial durable d'origen ni endpoint de Secretaria; callback només accepta resultat de confiança **encara inexistent** |
| Històric i regla de promoció | `LateDiscountLineDeltaPreview`, comprovacions de cèntims i hashes; UC019/020/116 propietaris | No hi ha resolució efectiva de regla/versió, acumulació `acum`, elegibilitat, retroactivitat o excepcions USOC/docent novell/grup. No reutilitzar projector prepagament UC116 per a casos ja facturats |
| Identitat línia, PACK/GRUP, imports acceptats | `LateDiscountWebEnrollmentEvidenceReader` i `PaymentScopeReader`, `PostpaymentGroupEvidenceService` read-only | Requereix connexió amb oferta versionada acceptada, ordinal de línia immutable, tarifes i canvis de tram UC091/118/130; evitar inferir el component PACK per ordenació de preus actual |
| **N factures, N pagaments, fraccions** | Lectors de `factura_linia`, `fact_rels`, `payment_allocation`, `enrollment_fund_movement` i comprovació global de CHARGE a #1295 | El nou expedient `uc090_postpayment_commercial_approval` està ancorat a **un** `UUID_PAYMENT`; no és encara el cas complet amb múltiples pagaments, rectificatives i ajustaments per línia. Cal contracte de cobertura per tots els cobrament/factures i factures prèvies |
| Pagador i titular de fons | `LateDiscountCommercialPayerEvidenceReader` (pagador **declarat**, no bancari); `SharedReceiptVerifiedOwnerResolver` existeix a main per `shared_receipt_verified_owner` | La UC090 NO consumeix el resolver de titularitat ja existent ni valida proveïdor, comptabilitat, representació d'empresa o autorització de resposta. Reutilitzar-lo sota contracte quan el cobrament sigui compartit; no deduir del receptor fiscal o alumne |
| Càlcul de deute/superàvit | `LateDiscountSettlementPreview` i lectors de linatge registrat, amb `reconciliation_complete=false` | Cap productor autoritatiu revalida **tots** els retorns bancaris, credits/compensacions ja efectuats, reversions/chargebacks, línies i versions WEB–SIF. No es retorna `available_surplus_cents` verificat |
| Classificació/document corrector | UC074 #1296 i UC005 #880, obertes en altres PR; main té vies parcials R1/R3/R4 | No existeix handoff UC090 amb criteri fiscal aprovat per descompte tardà, `decision_event_uuid`, preview/confirm de rectificativa i relectura AEAT. Quan no es pugui classificar: `PENDING_FISCAL_REVIEW`, cap moviment |
| Oferir opció al pagador | `LateDiscountCustomerChoicePolicy` i `LateDiscountPayerConsentProofPolicy` a #1295 | No hi ha enllaç/canal privat autenticat ni representació d'empresa, caducitat, revocació, prova custodiada i revalidació exacta d'import/versió en resposta |
| Journal d'elecció | `LateDiscountChoiceJournal` i DDL preparat a #1295 | Callback `readLockedReconciledCase` no té font real amb conciliació completa; manca relació comprovada entre concessió `APPROVAL_ID` i `CASE_ID`. No crear casos sobre imports candidats |
| Devolució/saldo | `ManualRefundActionService`, `CreditBalanceActionService`, `PaymentActionGateway` disponibles a main | Cap orquestrador de UC090 cap a aquests serveis; manca reserva/claim del mateix superàvit, saldo al titular legítim, comprovant bancari, import i idempotència, retorn per original CHARGE |
| Event, terminal i recuperació | `OperationalEventRepository`, `PaymentActionGateway` disponibles a main | No hi ha `REQUESTED`/terminal `payment_action_event` de UC090 ni correlació/compensació, workers/checkpoints o outbox postcommit. El journal de tria només admet `AWAITING_CHOICE` i `CHOICE_RECORDED_PENDING_SETTLEMENT`; **no modela resultat final, fallada recuperable ni ACK perdut** |
| BDs, canals i paquet DEV | 2 DDL amb `DO NOT APPLY`, serveis només a `sif/src/Service` | Falten migracions aplicades i preflight, productor/consumidor de WEB, Intranet, PAY, versions inter-BD, HMAC/CSRF/ACL, manifest PAY/FTP i gate de feature OFF. El reader postpay WEB encara exigeix taula UC116, que potser no és instal·lada |
| Proves | 20 runners versionats, evidències locals històriques (inclou 134 assertions dels tres sublots 26/10) | En **aquesta conciliació** només comparació Git d'arbres/blobs, no s'ha executat PHP CLI, MySQL8, HTTP, concurrency, Redsys, fiscal, banca, PDF/QR, SMTP o E2E. Cal reexecutar després del wiring; les afirmacions de tests anteriors no esdevenen CI PASS |

## 4. Riscos que NO s'han de confondre amb una prova ajornada

1. **MODEL N:M**: un descompte tardà pot afectar múltiples línies, pagaments i factures de la mateixa inscripció. El nou `APPROVAL_ID` apunta a un sol `UUID_PAYMENT`, mentre que `SOURCE_REF` únic no prova que la mateixa concessions/evidència no s'hagi reclamada amb una altra referència. Definir font duradora canònica, relacions, idempotència i repartiment per titular abans de declarar-se complet ni aplicar el DDL a DEV.
2. **Evidència postcobrament**: `LateDiscountPostpaymentApprovalJournal` rep booleans `commercial_permission_verified`, `retroactivity_verified` i similars **d'un callback futur**. No autentica, consulta ni verifica aquestes condicions per si mateix. No exposar-lo via HTTP amb camps del client.
3. **No dobles cobraments o abonaments**: `LateDiscountPaymentScopeReader` agrega `payment_allocation` però encara cal verificar els tipus admissibles de `TIPUS_ASSIGNACIO` i totes les sortides; els lectors registren indicis, no saldo liquidable. El pont `PostpaymentGroupEvidenceService` no agrega per si sol la verificació del pagador comercial ni tots els moviments de fons.
4. **Reintents finals**: si una devolució/saldo modifica la font, `LateDiscountChoiceJournal::choose()` reconsulta un fingerprint/superàvit immutable abans de retornar la mateixa elecció. Sense journal de resultat terminal i recuperació, un ACK perdut després de settlement pot acabar en conflicte o repetir passos en el futur. Requereix idempotència financera desacoblada de la petjada de pre-settlement.
5. **Mutacions de preu/intent**: cap guard UC090 connectat actualment als enllaços ordinàris; una validació comercial posterior no ha de regenerar/facturar sota un DS_ORDER antic.
6. **Excepcions fiscals**: UC074 #1296 és candidata, no integrada; UC005 #880 té un altre propietari. Només la classificació fiscal acordada i confirmada pot obrir via de document corrector; no inferir tipus R, no esborrar F1.
7. **Estats**: el DDL `uc090_postpayment_commercial_approval` només permet `PENDING_FISCAL_REVIEW`, i el DDL d'elecció només dos estats. Cal planificar el journal d'estats/compensacions final abans d'executar-los; no improvisar UPDATE mutable sobre prova immutable.
8. **Cobertura de proves**: per al pont `LateDiscountPostpaymentGroupEvidenceService` hi ha test pur de `bind`, no un E2E amb els readers reals WEB/SIF i el pagador acreditat. El recompte 134 PASS documentat és local històric del codi font, no comprovació del recorregut sencer sobre el SHA reconciliat.

## 5. Escenaris que cal mantenir al contracte final

| Escenari | Resultat necessari |
|---|---|
| Descompte pendent abans de pagar | No lliurar enllaç ni cobrar; aprovat amb oferta nova congelada; denegat exigeix acceptació de preu complet |
| Intent Redsys existent sense cobrament | Retirar intent/enllaç segons owner, preservar DS_ORDER històric i crear nou intent idempotent si escau |
| Factura emesa i no cobrada, nou descompte | Classificació fiscal i reducció de deute; **sense** REFUND ni saldo automàtic |
| 100€ cobrats i nou net 80€ | Superàvit candidat 20€; només després de conciliació completa i tria autenticada s'executa via corresponent |
| 50€ cobrats i nou net 80€ | Deute pendent 30€, no oferir 20€ de retorn |
| Dos cobrament/fraccions + dues F o rectificatives | Comptar totes les fonts i sortides, no duplicar reducció ni factura |
| PACK reordenat i un únic beneficiari elegible | Fer servir línia/ID_INSC de l'oferta congelada, no l'ordinal actual de preus |
| GRUP pagat per empresa, alumne beneficiari | Pagador/representant acreditat decideix, receptor fiscal no és certificat de pagador |
| Grup comercial reprificat, trams canviats | Revalidar oferta acceptada, política UC091/UC118/UC130, no recalcular retroactivament sense decisió |
| Descomptes acumulatius/no acumulatius, socials, USOC, docent novell | Consumir les regles propietàries versionades; bloquejar norma o validesa desconeguda |
| Reversió, chargeback, crèdit preexistent, altra assignació | HOLD/REVIEW si queda dubte; mai pagar un superàvit fictici |
| Consentiment inautèntic/expirat o empresa sense representació | 401/403/409 segons capa; cap elecció ni import executable |
| Doble petició, ACK perdut, crash abans/després de commit | Reutilitzar REQUEST_ID resultat real, cap segon refund/saldo/rectificativa |
| Error fiscal/AEAT/banc/correu | Correcció i pagament seguits per estats independents; outbox després de commit, reconciliació sense efectes duplicats |

## 6. Pendents de desenvolupament que han de tenir propietari

- **P0-A, UC090 + Secretaria/UC019/020/116:** productor real de concessió postcobrament, elegibilitat/retroactivitat, font immutable, rol/evidència i import/línia congelats; corregir model 1 a N del document postpay abans de DDL.
- **P0-B, UC090 + WEB/PAY owners 014/015/016/112:** guards efectius en tots els emissors d'enllaç i en les recuperacions de pagament per descomptes pendents/denegats.
- **P0-C, UC090 + UC002/023/028/029/105:** reconciliador autoritatiu i pagador original amb prova de titularitat/representació; contracte per múltiples cobraments, factures, credits, retorns i rectificacions.
- **P0-D, UC090 + UC074/#1296 i UC005/#880:** handoff fiscal tipificat i idempotent, sense tocar els propietaris ni suposar efectes fiscals nous.
- **P0-E, UC090 + portal/Secretaria + owners monetaris:** canal autenticat de tria, prova privada, venciment, outbox, journal terminal i executor econòmic idempotent amb recuperació.
- **P1, QA/operacions:** proves nadiues i d'integració sobre el **SHA final** i BDs aïllades; E2E WEB-DEV→PAY-DEV→SIF, HMAC/roles/flags, concurrència, Redsys TEST, AEAT TEST, custòdia, notificacions, runbook i manifest de release.

### No-Go de merge funcional

**Reconciliada amb main no és desenvolupada completament.** No marcar UC090 IMPLEMENTAT global ni activar enllaços, fiscalitat o refund fins que P0-A..E es completin amb propietaris, dades i probes versionades. No aplicar els dos SQL de UC090 en cap BD per aquesta conciliació. No s'ha fet merge a main ni deploy.


## 7. Auditoria addicional dels 20 runners PHP — rutes de càrrega (26/10)

Després de la reconciliació s'han inspeccionat les declaracions `require/require_once` dels **20 tests de UC090**. Tres scripts del sublot 25/10 carregaven erròniament classes des de `sif/tests/Unit` (no existents) i les evidències anteriors atribuïen `33+23+11 = 67 PASS` a ordres que **no es poden reproduir amb els fitxers originals del repo**. No es reconeixen com a PASS sobre aquells SHA sense una nova execució. Els altres 17 tests no mostren aquest error de ruta en la inspecció de includes.

S'han **reparat tres rutes**, sempre cap a `dirname(__DIR__,2).'/src/Service/'`, als runners:
- `LateDiscountPaymentScopeReaderFakePdoTest.php`: blob `4f118e023a4cdc9e7e4a1105fe72f04934ed9ca8` → `880ac2f22dc514664875184338fdddefc35c678c`.
- `LateDiscountPaymentGroupBindingPureTest.php`: blob `5989a8790e60966b7382196fc5c4fb34f111296d` → `74b25362928bb21c56a7eda114de46b17314ef57`.
- `LateDiscountPaymentGroupEvidenceServiceFakePdoTest.php`: blob `d8cbeb62ad05484fdc2e2eab2d82aae64e994daf` → `f1169de043a9bd28636a790bc4092ed4a77e53b5`.

**Evidència actual**: paths reparats i existència dels quatre serveis origen comprovats **estàticament** al Git tree; **PHP i FakePDO no executats** durant aquesta revisió. Rectificació formal a [evidència del 25/10](../../05-proves-i-evidencies/UC-090/2026-10-25-payment-global-scope-offline.md) i addenda del dossier 07. Això és un **defecte de codi de proves ja corregit**, amb **validació nativa pendent**, independent de les mancances P0-A..E del flux productiu.


## 7. Continuació postreconciliació — controls de cobrament multiorigen i prova privada

**Aquest apartat actualitza (no invalida) el tall de 61 fitxers del punt 1.** Després del merge preparatori de main dins la branca, s'han afegit proves, documentació i correccions només a `sif/src/Service/LateDiscount*` i `sif/tests/Unit/LateDiscount*`. L'inventari de 61 camins i el SHA `5c232...` són la fotografia inicial de conciliació, no el capçal final de la PR.

**Correccions reals en branca:**

- `LateDiscountPayerConsentProofPolicy`, `LateDiscountPostpaymentApprovalJournal` i `LateDiscountPostpaymentApprovalEvidenceReader`: no acceptar rutes absolutes o esquemes d'URL com a identificadors d'evidència privada. Els bytes sensibles no entren a SIF ni HTTP.
- `LateDiscountPaymentScopeReader`: classificar el `TIPUS_ASSIGNACIO` de cada fila; tipus no conegut provoca `has_unreviewed_allocation_type=true` i `has_attribution_gaps=true`, mentre que una classificació malformada falla tancat. Només `INVOICE_PAYMENT` i `INSTALLMENT_PAYMENT` són les dues formes ordinàries contrastades aquí, no una enumeració canònica completa dels propietaris de cobrament.
- `LateDiscountSifLedgerEvidenceReader`: separar CHARGE, REFUND i COMPENSATION de la mateixa inscripció al llarg de totes les factures localitzades; identificar dobles cobraments/fraccions, fonts de fons sense `payment_allocation`, estat no confirmat i tipus no classificat. `payment_count` no equival per si sol a `charge_count`.
- `LateDiscountPostpaymentGroupEvidenceService::inspectWithLedger` i `bindLedgerCoverage`: unir read-only la concessió postcobrament amb el lector de totes les factures/pagaments SIF de la inscripció, amb la mateixa transacció SIF del caller. Les variants `POSTPAY_MULTI_CHARGE_SCOPE_REVIEW`, `POSTPAY_REFUND_CREDIT_HISTORY_REVIEW`, `POSTPAY_FUND_SOURCE_REVIEW` o `POSTPAY_INVOICE_COVERAGE_REVIEW` no poden ser tractades com a dret econòmic.

**Evidència reproduïda, SHA i límits:** [265 PASS PHP, 13 lints PASS i 12 blobs exactes](../../05-proves-i-evidencies/UC-090/2026-10-26-regressions-all-payment-coverage.md). La suite és local pura o fake-PDO, no MySQL real. No s'han executat els runners originals de tota la PR ni les suites dels owners.

**P0 que segueix realment sense implementar (no simples tests ajornats):** l'expedient comercial definitiu 1:N amb un origen únic i relacions a múltiples factures/pagaments, el productor de concessió real amb permisos i elegibilitat, la lectura de pagador bancari/representació, la conciliació liquidable completa incloses reversions i devolucions bancàries fora d'una factura, la classificació fiscal UC074→UC005, el canal d'elecció autenticada i el terminal/outbox/settlement idempotent. Els dos SQL UC090 continuen **NO APLICABLES** com a migracions operatives sense aquest contracte. Les proves DEV continuen separades.

**Criteri:** encara que GitHub ofereixi mergeable=true després de conciliar main, mantenir **DRAFT / NO-GO funcional** fins a resoldre P0-A..E i les seves PR propietàries, sense desplegament ni flags.
