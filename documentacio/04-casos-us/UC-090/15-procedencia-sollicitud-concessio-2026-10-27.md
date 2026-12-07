# UC-090 · Procedència immutable de la sol·licitud fins a la concessió

**Data:** 27/10/2026 · **PR #1295 (DRAFT / NO-GO global)**.

Aquest tall consolida una frontera de procedència específica de la UC-090. No és l'aprovació del descompte ni la liquidació. La decisió vigent continua sent `DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01`: primer revisar, després corregir fiscalment si cal i només si hi ha superàvit real demanar al **pagador legitimat** que esculli devolució o saldo.

## 1. Problema corregit: diferents fraccions, un sol descompte

Abans, la sol·licitud tenia `SOURCE_REF = hash(ID_INSC | UUID_PAYMENT | TIPUS_DESC)`. Amb dos `UUID_PAYMENT` de la mateixa matrícula i categoria, el codi podia enregistrar dues peticions independents del mateix descompte.

Ara l'origen és `UC090.REQUEST.SHA256(ID_INSC | TIPUS_DESC)`, sense incloure el cobrament a la clau comercial. El CHARGE exacte, la data, l'import i les atribucions segueixen congelats al snapshot de la petició. La migració `2026_10_27_000093_uc090_postpayment_request.sql` també incorpora `UNIQUE (ID_INSC, REQUESTED_DISCOUNT_TYPE)`. Si la petició és existent i es presenta una segona fracció, l'operació queda en revisió; no sobreescriu ni actualitza automàticament l'evidència original.

**Prova nativa executada localment:** `LateDiscountPostpaymentRequestServiceFakePdoTest.php` **32 PASS / 0 FAIL**, amb dependències reals `DecimalAmount` i `EnrollmentPaymentFlowLockRepository` i PDO simulat, incloent-hi un segon CHARGE confirmat de la mateixa matrícula. Les fonts/test corregits coincideixen per SHA amb GitHub. No acredita una cursa MySQL real.

## 2. Nou lector de l'expedient immutabilitzat

`sif/src/Service/LateDiscountPostpaymentRequestEvidenceReader.php`:

- Llegeix `uc090_postpayment_request` sota `FOR UPDATE` i transacció del caller, després del lock canònic de matrícula.
- Reconstrueix `SOURCE_REF`, `SOURCE_HASH` i `REQUEST_HASH` (actor/petició/font), comprova identificadors, estat, intenció comercial i l'àmbit històric de la matrícula.
- Descodifica i valida estrictament `UC090_POSTPAY_REQUEST_V1`: import original del CHARGE, línies fiscals, origen, moneda implícita EUR, lots únics i ordenats, quanties en cèntims i suma dins del cobrament congelat.
- Manté explícits `commercial_approval_granted=false`, `eligibility_verified=false`, `retroactivity_verified=false`, `fiscal_effect_authorized=false` i `financial_effect_authorized=false`. La lectura sola **no** revalida que un banc hagi retornat diners ni prova una concessió.

## 3. Enllaç SIF 1:1 amb la concessió real

`LateDiscountPostpaymentApprovalJournal::recordFromIntakeWithCoverage()` reutilitza l'emissor comercial existent `recordWithCoverage()` després de comprovar l'expedient, sense crear un altre emissor fiscal ni duplicar els serveis econòmics.

**Condició obligatòria:** la closure `readLockedApproval` original encara ha d'acreditar en dades fiables el rol/autoritat de l'aprovador, la regla exacta, l'elegibilitat, la compatibilitat/acumulació, l'aplicació retroactiva, el preu anterior/posterior congelat i les proves privades. Un request de Secretaria no pot omplir aquests camps per si mateix.

`LateDiscountGrantIntakeLinkJournal` desa, **en la mateixa transacció** que la concessió i cobertura N:M, un lligam immutable entre `APPROVAL_ID` i `REQUEST_ID` amb hash d'intake i fingerprint de la concessió. Es nega a completar silenciosament una concessió antiga que no tenia vincle després d'un ACK incert. El mètode `inspect()` és de només lectura i bloqueja links perduts o alterats.

`LateDiscountPostpaymentApprovalEvidenceReader::inspectWithIntakeCoverage()` ofereix a futurs consumidors fiscals una lectura que exigeix els tres elements coherents: expedient de sol·licitud, concessió comercial i cobertura SIF/fons immutable. Cap dada d'aquests lectors pot autoritzar devolucions o saldos.

**DDL additiu preparat, NO aplicat:** `sif/database/migrations/2026_10_27_000094_uc090_grant_intake_link.sql`. Claus foranes a `uc090_postpayment_request` i `uc090_postpayment_commercial_approval`, una única concessió per sol·licitud i estat `BOUND_PENDING_FISCAL`. Pre-requisits: `2026_10_26_000090_uc090_postpay_commercial_approval.sql`, `2026_10_27_000093_uc090_postpayment_request.sql` i esquemes SIF canònics. No s'ha executat SQL.

## 4. Proves i validació

Test nou versionat: `sif/tests/Unit/LateDiscountGrantIntakeLinkFakePdoTest.php`, amb lectures i escriptures de PDO simulat, hash i source alterats, diferent matrícula o CHARGE, doble enllaç, enllaç absent, reintent, no-autorització fiscal/econòmica i necessitat de transacció.

**Evidència actual:** test nou **escrit i publicat, no executat en aquest tall**. El resultat local reproduït és el del runner d'intake anterior (**32 PASS**) amb el nou escenari de segona fracció. No s'atribueixen nous PASS als serveis `LateDiscountPostpaymentRequestEvidenceReader`, `LateDiscountGrantIntakeLinkJournal` ni als nous mètodes dels journals fins a l'execució real. Pendent de `php -l` i test natiu d'aquests SHA, així com MySQL8, FK, concurrència, HTTP/HMAC/ACL, DEV/E2E.

## 5. Mancances pendents reals

- **P0-A continua PARCIAL:** encara no hi ha productor autenticat de concessió postcobrament amb font real d'elegibilitat, norma de retroactivitat, acumulació i preu revisat. La UC-020b existent té un `SensitiveDiscountApprovedAmountQuoteSource` de **prepagament** que rebutja efectes econòmics; no es pot reutilitzar com si fos font de dret postpagament. El nou enllaç queda segurament preparat perquè aquest productor l'utilitzi.
- **P0-B/C/D/E:** productors d'enllaços PACK/GRUP/CURS pendents de les guardes transversals, conciliació **liquidable** per pagador i lots, fiscal UC074/005 i executor/elecció real més outbox/recuperació. No confondre prova de fons congelats amb titularitat bancària.
- **Integració:** `main` avançat molt respecte #1295; no importar fitxers compartits ni fusionar la PR en bloc abans de reconciliar-la.

**Cap merge, FTP, DDL aplicat, flag activat, correu, AEAT ni moviment monetari.** Estat de la UC-090: **desenvolupament parcial verificable en branca, NO-GO operatiu**.
