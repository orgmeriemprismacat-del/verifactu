# UC-023 — Primer rebut MANUAL: esborrany F1 derivat del contracte congelat (19/10/2026)

**Estat:** IMPLEMENTAT EN BRANCA, NO EXECUTA FACTURACIÓ. La construcció comercial i l'evidència es poden verificar sense una emissió real; l'issuer manual atòmic continua pendent. PR propietària [#929](https://github.com/orgmeriemprismacat-del/verifactu/pull/929). Cap merge, DDL/migració, activació, FTP, AEAT, SMTP ni desplegament.

## Revalidació i decisions

- `main@2e896a69ed75921cf65d157b1264f8590341eec5` en aquest tall, `AGENTS.md@8ece6077a291e927a528219a3fc70a4564fadaef`. Cap d'aquests SHA implica que les PR #929/#903 s'hagin fusionat.
- DEC-FRAC-2026-10-11-01..06: primera fracció confirmada amb F1 limitada als cèntims realment descoberts, preu original i descomptes **separats i repartits**; no deduir cap cobrament del calendari acadèmic. La classificació del fet imposable i l'exempció requereixen font fiscal aprovada. DEC-INT-FRAC-2026-10-11-01 continua **PROPOSADA / PENDENT VALIDACIÓ FISCAL**.
- `sif/src/Service/CourseInstallmentDiscountAllocator.php` i `CourseInstallmentDiscountComponentsAllocator.php` de main són els únics repartidors utilitzats. No s'ha copiat `original/` o `codi-drive/`, ni reintroduït el constructor manual antic que calculava imports amb `float`.
- `InvoiceService::issueCourseInstallmentInvoice` i `CommercialCourseInvoiceCoverageRepository` de main continuen exigint un **Redsys signat**. No s'hi ha canviat cap camp ni eliminat aquest control.

## Codi nou a #929

`sif/src/Service/ManualFirstFractionFiscalDraftBuilder.php@fe794bb445425a28f4c1171209199f3c56d68bc6` construeix un **candidate_invoice no emissible** a partir del mateix `trustedScope` congelat que valida el preflight, i d'un rebut presentat per a verificació independent. El context ha de provenir del SIF, no de l'HTML: `ID_INSC`, `IDPAG`, `UUID_OPERATION`, receptor/NIF, classificació fiscal explícita, `contract_gross`, `contract_discount`, `contract_total`, `paid_before=0.00` i `discount_components` aprovats. El rebut ha de ser `CONFIRMED`, `INTRANET`, `MANUAL/TRANSFERENCIA`, referència externa real, data i banc quan pertoqui.

El nou builder:
- reutilitza `ConfirmedReceiptInvoiceRoutingPolicy` i falla si hi ha un import parcial no reconciliable, saldo negatiu/superior o el mode obliga a factura prèvia;
- reutilitza els repartidors **cumulatius** de descompte: el primer rebut de 40 EUR sobre contracte brut 100,00, descompte 10,00 i net 90,00 genera part bruta 44,44 EUR i dos descomptes negatius amb suma 4,44 EUR, sense introduir un segon pagador;
- genera una única relació `INSCRIPCIO`/IDPAG, una sola línia positiva, un conjunt acotat de descomptes amb `origin` i `text` congelats, i `PAYMENT|SIF|ISSUE|IDPAG:...|RECEIPT:<hash>` com a identitat de pagament; no copia `DS_ORDER` ni afegeix valors d'IVA ficticis;
- rebutja qualsevol descompte sense components congelats suficients, referència falsificada, import float o mètode no manual.

`ManualFirstFractionTrustedReceiptGate::prepareFromFrozenScope` és l'entrada interna afegida a la mateixa PR: primer crea el candidate des del contracte SIF, **després** invoca `prepare` per verificar el loader d'evidència independent i les dues consultes bloquejants de reusos econòmics i fiscals (`PaymentRepository` i `InvoiceRepository`). Només quan passa retorna `candidate_invoice` i `status=PREPARED_AWAITING_ATOMIC_MANUAL_ISSUER` amb `has_issued_invoice=false`, `has_registered_charge=false`, `has_written_funds=false`.

**El candidate no és un payload apte per `InvoiceService::issueInvoice`**: li falten encara la decisió fiscal/tributària completa, dades i validacions AEAT, el lector aprovat del rebut i l'executor que faci F1, CHARGE i lots en una única transacció. No hi ha endpoint nou, cap comanda HTTP per generar una F1, cap escriptura econòmica o fiscal, ni cap bandera habilitada.

## Codi, procedència i evidència

| Fitxer | Estat |
| --- | --- |
| `ManualFirstFractionFiscalDraftBuilder.php@fe794bb445425a28f4c1171209199f3c56d68bc6` | NOU EN BRANCA #929 |
| `ManualFirstFractionTrustedReceiptGate.php` | ADAPTAT a #929 amb `prepareFromFrozenScope` |
| `run-uc023-first-manual-evidence-gate-no-db.php` | ADAPTAT a #929; 33 casos definits |
| `CourseInstallmentDiscountAllocator.php`, `CourseInstallmentDiscountComponentsAllocator.php`, `ConfirmedReceiptInvoiceRoutingPolicy.php` | BASE de main, REUTILITZADA SENSE CANVIS |
| `InvoiceService.php`, `CommercialCourseInvoiceCoverageRepository.php` | BASE de main, Redsys-only, NO MODIFICATS |
| `intranet/ajax/alumnes/efectuarPagament.php`, `Uc023FirstFractionIssueGuard.php` | CONSUMIDOR #903, 503 intacte |
| `original/`, `codi-drive/` | FONTS DE REFERÈNCIA, NO MODIFICADES |

**PASS executat acotat amb PHP CLI 8.4.24:** `php -l` del builder i 11 casos de smoke local sobre el fitxer **byte-idèntic** al blob GitHub, amb dobles aïllats dels tres repartidors/routing i `SifException`. Inclou 40/90 i 100-10, dues reduccions, referència real, zero descompte, preu/parts discrepants, canvi d'origen, DS_ORDER i float. Resultat: **11 PASS / 0 FAIL**. Això comprova el constructor i la seva interacció esperada amb les dependències, NO la implementació real d'aquells tres serveis en una suite combinada.

**NO EXECUTAT aquí:** runner complet versionat de **33 casos**, suites amb les dependències canòniques i autoload del checkout, PDO/MySQL real, emissió F1, numeració/cadena/lot, recuperació postcommit, HMAC, entorn i SMTP. No sumar aquests 33 casos a les 11 proves executades.

## Superacions, dependències i GO

**SUPERADA PER aquest increment, només en la branca #929:** l'absència de constructor de l'esborrany comercial de primera fracció des d'un preu/descomptes SIF congelats. **NO SUPERADA:** manca de font dura i independent que certifiqui el rebut bancari/comptable, decisió fiscal aplicable, i emissor MANUAL d'una primera F1 atòmic i idempotent. La PR #903 continua propietària del consumidor i projector, #702 del lifecycle i #1022 del diagnòstic. No copiar ni desenvolupar un segon `InvoiceService`.

Abans d'un GO: combinar #929+#903 contra `main` revisat sense perdre millores, validar el contracte de font financera, estendre el writer canònic amb ruta MANUAL verificada sense contornar la via Redsys, provar rollback/concurrència MySQL8 i validacions d'entorn. Cap merge ni desplegament autoritzat per aquest document.

## 19/10 — Materialització fiscal E1 sense emetre ni escriure diners

Afegeix `ManualFirstFractionFiscalPayloadAssembler.php@0f133e83e222a879976c09e16894e8d656a791f8` a la PR #929, propietària del SIF. Consumeix **únicament** el resultat `PREPARED_AWAITING_ATOMIC_MANUAL_ISSUER` del `ManualFirstFractionTrustedReceiptGate`, que requereix evidència independent injectada, referència no reclamada i clau fiscal no emesa. Un nou mètode `prepareApprovedFiscalFromFrozenScope(PDO, trustedScope, receipt, fiscal)` connecta builder → gate → assemblador sense endpoint nou.

L'assemblador exigeix **un segon snapshot fiscal intern congelat** (context, receptor/NIF, matrícula, IDPAG, UUID_OPERATION, text/concepte i règim tributari). Per seguretat, només admet la classificació explícita `origin=SIF_FROZEN_APPROVED`, `EXEMPT/E1`, `iva_pct=0.00`, `iva_import=0.00`, base legal `LIVA_20_UNO_9` i text que menciona `20.Uno.9`. Aquest valor `SIF_FROZEN_APPROVED` és un **contracte d'entrada intern, NO una prova que existeixi al servidor una aprovació**: el futur lector fiscal ha d'acreditar-ne l'origen; no s'admet un POST de navegador amb l'etiqueta fingida. Les altres qualificacions legals continuen amb el seu gate fiscal.

La classe crea un payload F1 amb `import_base` brut de la fracció, `discount` separat, quota IVA zero i saldo net correcte. Reutilitza literalment `InvoiceDiscountLineSplitter` i **`InvoicePayloadValidator` de main**, sense crear un segon repartidor. El resultat `VALIDATED_FISCAL_PAYLOAD_NOT_ISSUED` conserva `evidence_id`, `evidence_sha256` i `requires_atomic_issuer=true`. Els components de descompte són línies negatives sense identitat d'inscripció pròpia.

**Barrera anti-fallback important:** el payload inclou `course_receipt_existing_allocations=[]` expressament. `InvoiceService::issueInvoice` de main rebutja qualsevol payload que tingui aquest camp, fins i tot buit, i `issueCourseInstallmentInvoice` continua exigint Redsys validat. Per tant, el nou contracte **no permet emetre res** fins que el mateix writer fiscal canònic incorpori de manera autoritzada la font MANUAL verificada, mantingui els bloquejos de matrícula i registri pagament, assignacions i lots en la mateixa transacció. No s'han alterat `InvoiceService.php`, `CommercialCourseInvoiceCoverageRepository.php`, `PaymentRepository.php` ni les migracions.

**Evidència real acotada:** PHP CLI 8.4.24, `php -l` de l'assemblador PASS, 11 casos locals amb el blob exacte d'assemblador publicat a GitHub (`0f133e83...`), el builder exacte (`fe794bb4...`), repartidors econòmics simulats, `InvoiceDiscountLineSplitter` reproduït en còpia local i `InvoicePayloadValidator` doble de prova (11 PASS/0 FAIL). La prova comprova E1, 40/90 brut44.44 i descompte4.44, 3 línies, receptor/inscripció, prohibició de fallback i rebutjos de NIF, impost, evidència, text legal i procedència. Un primer run va produir warnings del doble de test en accedir a `source_type` absent en línies negatives; corregit només el test i repetit sense warnings.

**Regressions versionades i NO EXECUTADES en aquest tall:** `sif/tests/run-uc023-first-manual-fiscal-payload-no-db.php` conté **15 casos** amb `InvoicePayloadValidator` canònic; `sif/tests/run-uc023-first-manual-evidence-gate-no-db.php` conté **37 casos definits** i invoca el nou handoff fiscal. Aquests 52 casos preparats **no són PASS**. No hi ha MySQL/AEAT, ni validació de `SIF_FROZEN_APPROVED` contra una taula d'evidència, ni emissor MANUAL fiscal.

**SUPERADA PARCIALMENT PER aquest increment en #929:** la manca d'un assembler de línies fiscals E1 amb splitter i validador SIF canònics per al primer rebut congelat. **NO SUPERADA:** lector d'evidència econòmica i fiscal realment acreditat, autorització de qualificació fiscal, emissió atòmica F1+CHARGE+lots, concurrència MySQL i integració #929/#903. Cap GO, desplegament, activació o migració.


## Reconciliació controlada amb main — 20/10/2026

**Main revàlid:** `2e896a69ed75921cf65d157b1264f8590341eec5`; **HEAD de partida:** `bfc5bf6ab98034e59586f0512864ee4590bc477e`, conservat a `archive/uc023-929-before-main-reconciliation-20261020`. Contrast per blobs del merge-base `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`, main actual i aquesta branca: 43/43 paths sense canvi concurrent de main, dels quals 34 són noves incorporacions, mentre que els modificats sobre fitxers compartits parteixen de blobs de main idèntics al merge-base. S'han reubicat sobre l'arbre de main **sense alterar els bytes del codi i tests** ni restaurar codi-drive/original. Només aquesta nota documental canvia.

**SUPERADA PARCIALMENT:** divergència d'ascendència, no dependències funcionals. #903 (consumidor workspace), #1167 (modal), #946 (journal WEB), #969 (notificacions) i #1083/#1067 (fiscal) continuen fronts propis. `PaymentRepository.php` preserva la correcció d'INSTALLMENT_PAYMENT de la branca. Emissor F1 MANUAL atòmic amb testimoni bancari autoritatiu encara pendent; no inventar `DS_ORDER`, factures ni nous CHARGE. No es reexecuten aquí les suites MySQL/HTTP/fiscal d'aquesta PR i les proves històriques no es promouen a PASS de la nova combinació. **NO-GO:** cap merge a main, DDL, deploy, FTP, secrets, flags ni migracions.
