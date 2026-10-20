# UC-023 — Evidència local independent de planificació fiscal (18/10/2026)

**Objectiu limitat:** executar regressions pures del càlcul de cobertura per rebut confirmat, sense registrar cobraments, factures ni escriptures fiscals.

## Identitat verificable del codi executat

- Main consultat: 6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6.
- Classe usada: sif/src/Service/ConfirmedReceiptInvoiceRoutingPolicy.php, Git blob **71525c2c8c6508de45353a4d9f9cbf7589af0017**; el càlcul local amb git hash-object va coincidir exactament amb el blob de main.
- Runner usat: sif/tests/run-uc023-confirmed-receipt-routing-audit-pure.php, Git blob **94320576f7ffc1eb98174948c316c408da3d2ce5**; el càlcul local amb git hash-object va coincidir exactament amb el blob de la PR.
- Runtime: PHP CLI **8.4.24**.
- Harness: autoloader mínim temporal i **doble només de Prisma\Sif\Exception\SifException** amb constructors de validation/conflict. No s'ha muntat ni invocat el sistema complet; no hi ha fixtures MySQL.

## Comprovacions executades

- php -l del runner publicat: **PASS**.
- 14 grups del runner PHP: **14 PASS, 0 FAIL**, exit 0.
- Casos: primera fracció de 40 sobre 90; dos rebuts sobre factura de 90; mixt 10 a F1 anterior i 40 a F1 nova; ordre fiscal estable; clau idempotent per rebut; PREINVOICE_REQUIRED; històric incomplet; UUID duplicat amb majúscules; ordre duplicat; rebut zero/excés; import amb tercera decimal; identificació de rebut/IDPAG; cobertura facturada superior al contracte.

Extracte de sortida real:

    PASS first confirmed 40/90 issues exactly 40, not remaining debt
    PASS full issued invoice is paid in two receipts with no new F1
    PASS mixed receipt allocates 10 to old F1 and issues 40 only
    PASS allocations follow immutable issue_order, not row input order
    PASS reject invoice coverage greater than commercial contract
    UC-023 confirmed-receipt routing audit: 14 PASS, 0 FAIL

La igualtat de bytes dels **dos fitxers sota prova** ha estat verificada, però l'harness d'excepció és un doble, no la classe de domini del repositori. Cap HTTP, transacció, base de dades, HMAC ni worker ha estat executat.

## Sense extrapolació

- **PASS:** regressió de planificació pura amb fonts exactes.
- **CI GitHub, NO ACREDITADA:** el HEAD `dd0b5bc8fed61152c678475ba10f03ef51fda460` va mostrar workflows `conclusion=failure` (p. ex. `Reviewed course installment integration` run `39079384971` i `SIF checks` run `39079384980`); els jobs consultats `mysql-receipts`, `pure-contracts` i `php-and-sif-tests` retornaven `steps=[]`. Sense logs/pasos no es pot inferir cap fallada funcional concreta ni declarar tests CI executats.
- **NO EXECUTAT en aquest lot:** runner sobre checkout complet amb autoload i excepció reals, MySQL 8 real, doble connexió, rollback, HMAC/nonce després del 503, navegador, SMTP, PDF/QR/AEAT i hosting.
- **NO IMPLEMENTAT encara:** font verificable del rebut MANUAL i emissor fiscal manual atòmic de primera fracció descoberta. Aquesta evidència no converteix el pla fiscal en F1/CHARGE.
- **Cap autorització implícita:** no s'han fet merge, DDL, flags, FTP, dades ni desplegament.

Relacionat: PR #929 (nucli), #903 (canal), #1022 (diagnòstic), #1145 (aquesta prova/documentació), DEC-FRAC-2026-10-11-01..06.

## Continuació PHP 8.4.24 — classes reals de main després de la revalidació

**PASS executat local:** 10 grups de comprovació funcional sobre el planificador real amb autoload i SifException reals. Els tres fitxers materialitzats selectivament a l'entorn PHP 8.4.24 coincideixen bit a bit amb els Git blobs de main:

- `sif/src/autoload.php`: `90a706911186688d3f4e81cdcd3ef137dddadbd8` (`git hash-object` comprovat).
- `sif/src/Exception/SifException.php`: `666b776e462322f5112b52908a178e9a026cc979` (`git hash-object` comprovat).
- `sif/src/Service/ConfirmedReceiptInvoiceRoutingPolicy.php`: `71525c2c8c6508de45353a4d9f9cbf7589af0017` (`git hash-object` comprovat).

S'han executat `php -l` de les tres classes i del script de smoke local: **PASS**. Sortida real del script separat (no és el runner de 14 casos de la PR):

    PASS first uncovered 40 euro issue only 40
    PASS existing full invoice no duplicate F1
    PASS mixed receipt splits 10 old and 40 new
    PASS stable order for multiple invoices
    PASS same receipt same invoice key
    PASS preinvoice-required blocks uncovered
    PASS historic payment without invoice blocks
    PASS reject duplicate UUID and issue order
    PASS reject invalid amount precision and excess
    PASS reject coverage above contract
    UC-023 native SIF policy smoke: 10 PASS, 0 FAIL

**Límit de reproducció:** aquest segon smoke s'ha executat en un muntatge selectiu local; el seu codi de harness no s'ha publicat al repositori. Els 14 casos del runner versionat queden com a paquet reproduïble complet; no sumar els 10 al 14 com si fossin escenaris independents perquè se superposen. No hi ha MySQL, HTTP, HMAC, SMTP, AEAT ni processament bancari en aquesta prova.

**CI separada:** la PR #1145 ja té el nou runner connectat a `.github/workflows/confirmed-receipt-routing.yml`. Per al HEAD `777b0419a3b08f1e336be66f5ddbbfb6198c3eda`, el workflow `SIF confirmed receipt fiscal routing` (run `39085262422`, job `pure` `117550344408`) figura com `conclusion=failure`, però `fetch_workflow_job_steps` ha retornat `steps=[]`. No hi ha cap pas o log que acrediti un error del runner PHP: **CI NO ACREDITADA / motiu tècnic no determinat**.

No es canvia l'estat de desenvolupament: primera F1 manual real i lector verificable continuen absents; #929/#903 propietàries segueixen DRAFT. Sense merge, DDL, dades, flags ni desplegament.

## Continuació 19:04 Europe/Madrid — inspector de lot read-only

Main consultat: `de7a8ff15cbea7c6d6f43dcd07510baee3ba7f2b`. Increment dins #1145, independent dels fitxers de #929/#903/#1022. S'ha afegit un inspector pur `sif/src/Service/Uc023InstallmentEvidenceInspector.php` (Git blob final `ac1116a70ed2204876f9b09a23e333c0aad34fb4`) i runner `sif/tests/run-uc023-evidence-inspector-pure.php` (blob `dd63bf3574a4f627ac5647542641430c12d3ab65`). Tots dos fitxers es van comparar amb `git hash-object` del codi PHP local executat i són byte-idèntics.

**PASS real local:** PHP 8.4.24; `php -l` dels dos fitxers PASS, execució del runner **22 PASS / 0 FAIL**, exit 0. Inclou cobrament nominal de 40 €, lot absent/duplicat/revertit, referència econòmica discrepant, moneda, total de línia inferior al lot, matrícula/UUID/lligam `fact_rels`, comprovants genèrics rebutjats, factura no emesa/rectificada, cèntims exactes i UUID buit. Aquestes són proves sintètiques pures, sense PDO real.

**Revisió estàtica:** `verify-manual-installment-evidence.php` conserva exclusivament consultes `SELECT`, consulta `factura_rectificacio`, `factura_linia`, `fact_rels` i `enrollment_fund_movement`, afegeix sortida `REVIEW_REQUIRED` i ara fa exit 1 quan `ok=false`. El cas d'un històric sense lot no crea dades noves. `main` encara no incorpora aquest codi.

**NO EXECUTAT:** lint/execució del CLI complet amb autoload i connexió reals, MySQL 8, snapshot/dues sessions i lifecycle; verificació externa del banc i emissor F1 manual; CI útil, HMAC, SMTP/PDF/QR/AEAT i PRE/PROD. El nou workflow inclou les ordres de lint/runner però executar el workflow a GitHub no equival a prova superada si els jobs no exposen passos.

[Dossier de contracte i recuperació](../../04-casos-us/UC-023/2026-10-18-inspector-evidencia-readonly.md). Cap merge, DDL, FTP, dades, flags o desplegament.

## Validació nova — 35 PASS purs amb bytes exactes (18/10/2026)

**Tall de fonts executades:** `sif/src/Service/Uc023InstallmentEvidenceInspector.php` blob `fdc639fc3304902ac19ddf0ad16eb495d0e4a2be`; `sif/tests/run-uc023-evidence-inspector-pure.php` blob `cef6d8e2da10459b5eb55387314765510b9db85d`. Els dos fitxers han estat materialitzats selectivament i `git hash-object` de cada còpia és **exactament** el blob publicat. `php -l` amb PHP CLI **8.4.24**: **PASS** de la classe i del runner.

**Execució real:** `php sif/tests/run-uc023-evidence-inspector-pure.php` sobre aquest muntatge: **35 PASS / 0 FAIL**, exit 0. Inclou 26 escenaris de coherència/denegació de fons, 7 de lligam de terminal d'auditoria al mateix UUID_PAYMENT i 2 de sèrie fiscal configurable. Extracte:

    PASS same payment succeeded terminal is certified
    PASS foreign payment terminal cannot certify same correlation
    PASS non-terminal success cannot certify payment
    PASS configured B series is accepted for ordinary F1
    PASS wrong invoice series is rejected for configured A
    UC023 evidence inspector: 35 PASS, 0 FAIL

**SUPERADA PER aquest tall** l'evidència anterior de 22 PASS del mateix runner i qualsevol resultat intermedi de 33 PASS: són versions anteriors que no s'han de sumar. Les 14 proves de planificació fiscal són un runner diferent i tampoc certifiquen el nou CLI amb BD.

**Revisió estàtica (no execució MySQL):** `verify-manual-installment-evidence.php` ara prepara `SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY`, inicia transacció abans del primer SELECT, llegeix auditoria i lots dins la mateixa transacció i tanca amb commit/rollback. La sintaxi es correspon amb [MySQL 8.4 SET TRANSACTION](https://dev.mysql.com/doc/refman/8.4/en/set-transaction.html), però no s'ha executat cap sentència sobre MySQL. També exigeix `series.invoice` i terminal SUCCEEDED/REUSED del mateix UUID_PAYMENT; es manté read-only.

**NO EXECUTAT:** lint PHP del CLI complet publicat, test d'integració d'inspecció de font, connexió MySQL real, dues sessions, estat de grants, endpoint després del 503, banc, SMTP, factura F1 i AEAT, CI amb logs i entorns. Cap merge, dada real, DDL, FTP o flags.


## Evidència additiva 20/10/2026 — 46 PASS / 0 FAIL (límits intactes)

Muntatge local PHP 8.4.24 dels dos fitxers de prova pura. Després de corregir un error inicial de sintaxi del nou harness (arguments després d'un unpack), php -l de classe i runner **PASS** i l'execució de sif/tests/run-uc023-evidence-inspector-pure.php **46 PASS / 0 FAIL**, exit 0. Inclou 11 casos addicionals: operació legítima o REUSED; UUID_PAYMENT, UUID_FACTURA, ID_INSC i tipus d'operació aliens; auditoria CREATE/SUCCEEDED o IDEMPOTENCY_REUSE/REUSED, UUID aliè, recurs INVOICE i resultat FAILED. Classe Git blob b1615fa2aa6521fdd4c3bef38407c504780fa298 i runner Git blob 859359da5e24141c081648886e7a06d3c14c90c0, contrastats byte a byte amb els dos fitxers executats.

**SUPERADA PER aquest tall** l'evidència anterior de 35 PASS del mateix runner: es tracta del mateix conjunt ampliat, no d'una execució addicional que se sumi. Les 14 regressions de política fiscal són un runner separat d'un tall previ, no E2E.

**Revisió estàtica (NO execució CLI+MySQL):** el verificador exigeix ara que esdeveniments operatius i auditoria corresponguin exactament al pagament/inscripció/factura examinats, no només a la correlació. Conserva SET TRANSACTION READ ONLY i exit no zero en REVIEW_REQUIRED. El test estructural d'integració exigeix les noves crides, però no s'ha executat amb l'autoloader real. Cap dada real, BD, HTTP, CI, AEAT, banc o altra prova d'entorn s'ha executat ni declarat PASS en aquesta continuació.

Traça SHA: main de base 2e896a69ed75921cf65d157b1264f8590341eec5; #1145 amb reconciliació additiva, #929/#903/#1022 OPEN/DRAFT. Els PASS locals purs no acrediten el SIF complet, fiscalitat, desplegament ni GO UC-023.
