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
