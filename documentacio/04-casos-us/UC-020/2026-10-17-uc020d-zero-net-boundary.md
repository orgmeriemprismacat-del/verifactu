# UC-020d — frontera de codis promocionals amb preu net zero (17/10/2026)

**Estat:** auditoria tècnica específica; **IMPLEMENTAT EL PREFLIGHT SELECT-ONLY EN BRANCA**, cap canvi de política, pagament ni factura. **NO-GO d'acceptació del subrecorregut gratuït** fins a decisió explícita i proves integrades. Aquest document amplia el [dossier UC-020d del forward-port](2026-10-17-uc020d-forwardport-main.md) i **no el supera**, ni substitueix decisions de `main`.

## Tall de revisió i origen

- `main@317227afd4fd13697b0b879838a5ec6f98861fbf` (avançat durant l'auditoria; tall inicial `e3d5c96187f775ad2e154fab5a8975ff9ccbfcda`).
- #1052, abans d'aquesta addenda: HEAD `67edf5c6076c66e6393c27e6f89fb396d2e035fc`, DRAFT i sense merge; guard WEB `web/inc/CourseRegistrationPromotionGuard.php@c45a6b38cfe68e2a8d7c4b5ff0742d8766e37256`.
- Consumidor SIF **a main**, `sif/src/Service/RedsysCoursePaymentIntentService.php@120b9152edd9351a20370314e3f23589eb877171`, i `sif/src/Repository/LegacyCourseSnapshotRepository.php@faaace012a7b89fd6a694b4f941f38a01ba13a09`.
- `AGENTS.md`, `registre-decisions.md`, `PROTOCOL-DECISIONS-2026-10-11.md`, DEC-UC106 i DEC-UC014 consultats. Cap decisió nova s'entén aprovada pel fet d'afegir aquesta evidència.

## Recorregut i buit observat

1. El guard de WEB accepta percentatges **fins al 100%**, i `percentageNet(base,100)` retorna `0`; el mode `FIXED` accepta `PREU_FIX = 0.00` sempre que sigui inferior al preu base. El mode MEETING també admet el 100%. La nota i el correu mostren explícitament el preu final zero.
2. Si les flags permeten el checkout, el writer de #1052 registra `A_PAGAR=0`, `IDPAG`, claim UNIQUE si escau, rebut UC107 i `course_enrollment_pricing_snapshot` dins l'alta transaccional. El codi és reclamat durant la matrícula, no després del cobrament.
3. El circuit de cobrament Redsys ordinari de `main` calcula `pending = max(0, A_PAGAR - PAGAMENT)` i rebutja `pending <= 0` amb «Course inscription is already fully paid». **No s'ha acreditat en aquesta auditoria un circuit alternatiu que determini el dret acadèmic, la confirmació operativa i, si escau, el document fiscal per a una promoció amb total zero.**
4. Per tant, **no es pot confondre una matrícula WEB amb claim/receipt durable amb un cobrament o factura SIF confirmats**. Tampoc cal deduir que tot import zero exigeix factura: és una decisió funcional/fiscal que necessita aprovació/validació. No establir automàticament factura zero, dret acadèmic, devolució, alliberament `USED` ni reutilització.

## Canvi executable independent i no competidor

Afegit a **la mateixa PR #1052**, sense substituir fitxers en ús per altres fronts:

- `web/database/preflight/2026_10_17_uc020d_zero_net_readonly.sql`: un únic `SELECT` agregat sobre snapshots zero, separa UNIQUE/MEETING, PERCENT=100/FIXED, matrícula absent i discrepàncies `IDPAG/A_PAGAR`. No retorna codis, DNI, IDs, imports personals ni dades de pagament. És una eina de verificació, **no** una migració ni una solució operativa.
- No es canvien `enviarInscripcio.php`, `CourseRegistrationPromotionGuard.php`, `RedsysCoursePaymentIntentService.php`, `LegacyCourseSnapshotRepository.php`, permisos, flags, DDL o SMTP. El seu desenvolupament segueix sota els fronts propietaris.

## Matriu de prova i recuperació necessària

| Escenari | Prova | Estat |
|---|---|---|
| UNIQUE 100% / MEETING 100% / FIXED 0.00 | Preu i matrícula E2E amb dades sintètiques, claim atòmic i snapshot net zero | NO EXECUTAT: MySQL 8 i WEB-DEV |
| Reintent després del mateix `IDPAG` | Reutilitza matrícula/rebut sense segon claim ni correu de recuperació duplicat | NO EXECUTAT: MySQL/HTTP/SMTP |
| Checkout PAY | L'intent Redsys no pot intentar cobrar 0 €, i es comprova el resultat i l'estat d'alta sense suposar pagament | NO EXECUTAT: PAY-DEV/Redsys |
| Dret acadèmic i comunicacions | Secretaria/portal mostren una confirmació coherent quan no hi ha cobrament; fallada post-SMTP deriva a revisió | NO EXECUTAT: pendent regla i integració |
| Tractament fiscal | Confirmació explícita de si correspon document fiscal, tipus i informació visible; no crear-lo per deducció | PENDENT VALIDACIÓ FISCAL |
| Auditoria de dades | Executar el nou `SELECT` només en BD autoritzada, després de validar esquema i motors | NO EXECUTAT: entorn |

## Evidència offline de l'auditoria independent

**PASS natiu local PHP 8.4.24 `php -n`: 72/72 comprovacions**, mitjançant quatre parelles de helper + test copiades **byte a byte** dels blobs de #1052, amb `git hash-object` local igual a GitHub, i `php -n -l` PASS per als vuit fitxers:

- `CoursePromotionClaimFingerprint` + test: **24/24 PASS**, blobs `133cccc06099b726816b802cb5e5f01d4801b94d` / `f0fc8e3d2bd260f8ecb354ebcf02123058ff561f`.
- `MeetingPromotionPreview` + test: **10/10 PASS**, blobs `341fb01574170b2dfed72e61010948508168ccde` / `b5a375bbc18cfa182fb4fd785f5899e9275ce9ce`.
- `CourseRegistrationDevActivation` + test: **10/10 PASS**, blobs `2162de8109bf4096112dc798bf18289e35ca23fc` / `7c16f302a1dcf2b8e02df0eaa4587a8ca0b8bfa3`.
- `CoursePromotionMailDescription` + test: **28/28 PASS**, blobs `cb129abf22014b3857dadae6de76ac12a4f86edf` / `6d90db4bf3db9da6d8516056a81f19fc3fb4a11b`.

**Revisió estàtica, NO prova E2E:** codi PERCENT 100 i FIXED 0 acceptat, guard de pagament pendent > 0, lectura fiscal condicionada al flag, conservació del manifest amb `main` (900 SIF/124 WEB/650 runtime WEB a `main` i +3 helpers a #1052). Suite global, SQL real, PHP `mysqli` integrat, HTTP, SMTP, Redsys/AEAT i CI: **NO EXECUTATS en aquest increment**. No es traslladen resultats històrics com a PASS d'aquest tall.

## Dependències i decisions pendents

- **PENDENT DE DECISIÓ FUNCIONAL:** criteri de matrícula gratuïta per codi 100%/preu fix zero, dret d'assistència/acadèmic, notificació i relació amb el journal/replay UC-106/107.
- **PENDENT VALIDACIÓ FISCAL:** si i com ha de documentar-se una operació de preu final zero, amb base/descompte, sense inventar una factura ni una anotació de cobrament. Consultar front UC-014/PAY/SIF.
- **PENDENT DECISIÓ COMERCIAL JA OBERTA A #1052:** codis `#` històrics, duplicats, i alliberament després de baixa. Respectar matrícula impagada persistent de DEC-UC106.
- **PENDENT D'ENTORN:** motors InnoDB, índexs, bloquejos, connexions WEB/PAY, flags coordinats, SMTP aïllat, Redsys, dret acadèmic i preflight agregat.

**Sense merge, desplegament, DDL/migracions, execució SQL ni activació de flags.**
