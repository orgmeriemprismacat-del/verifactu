# UC-020 · Propietats de conservació del saldo SIF en quotes i replays

**Data:** 2026-10-19. **Repositori:** orgmeriemprismacat-del/verifactu. **Main verificat:** `2e896a69ed75921cf65d157b1264f8590341eec5`. **PR:** #1162 DRAFT, no integrada.

## Abast executable

La nova prova `sif/tests/run-uc020-balance-conservation-property-offline.php`, blob `032dbe74d49e14353404886dc475ed1c89767cd3`, executa **la classe real** `sif/src/Service/RedsysCourseSifBalanceGuard.php` (codi de la PR blob `9e3084b629a39028b0c1eb5104bd69f19a894cc9`) amb PDO/PDOStatement sintètics. No obre MySQL, no usa cap credencial ni modifica cap import del circuit real.

Són **800 conjunts de dades deterministes** (`mt_srand(20261019)`) amb total contractual entre 1 i 200000 cèntims i pagament SIF confirmat entre 0 i el total. Cadascun prova quatre invariants, i una cinquena quan encara queda saldo sense cobrar:

1. **SIF-only:** un pagament confirmat, atribuït i registrat de `x` cèntims deixa exactament `total-x` sense cometre una segona assignació.
2. **Obertura històrica explícitament permesa:** `opening + sif_paid = paid`, amb `pending=total-paid`; la conciliació no ignora imports SIF.
3. **Primer intent existent i congelat:** `opening_legacy_paid` continua immutable al snapshot; en reintentar, no es duplica la seva suma amb rebuts SIF posteriors.
4. **Obertura històrica sense autorització:** si `opening>0`, es denega amb conflicte 409; amb `opening=0`, es preserva la ruta normal.
5. **Desquadraments:** sempre que queda saldo, afegir un cèntim a la projecció `PAGAMENT` sense una font SIF ni obertura congelada es denega 409.

La prova conserva les etiquetes originals `EXTERNAL_ALLOCATION`, `CHARGE`, `REDSYS`, `CONFIRMED`, origen `CURS`, `IDPAG=700`, `ID_INSC=41`. L'event de pagament i l'atribució són fixtures sintètics compatibles amb el codi existent, **no dades ni assentaments reals**.

**Execució real local:** PHP CLI 8.4.24, Linux, amb `php sif/tests/run-uc020-balance-conservation-property-offline.php` → **4.000 PASS / 0 FAIL**, exit 0. `php -l` test i servei: **2/2 PASS**. Els 4.000 comptatges provenen de 800 iteracions (4 fixes més una condicional) i no equivalen a 4.000 operacions reals. La font i el runner coincideixen byte a byte amb els SHA de Git. [Matriu i ordres](../../05-proves-i-evidencies/UC-020/2026-10-19-sif-balance-property-4000-pass.md).

## Respecte a decisions i propietaris

Aquesta és una **prova**, no una nova implementació de conciliació ni una nova política de destinació dels diners. El guard SIF ja tenia dins #1162 un enduriment contra fallades PDO i la verificació del congelat `IDPAG`/total; la nova prova amplia la cobertura de conservació aritmètica de rebuts i replays.

**No es canvia:** `PrismaStudentCourseCheckoutService` (propietari #1060), `RedsysPaymentIntentRepository`/#976, `InvoiceBeforePaymentCoverageRepository`/#1143 ni `DiscountEvidenceCheckoutProvenanceGuard`/#1060/#1098. No s'ha incorporat cap regla que prohibeixi o permeti automàticament transferències entre IDPAG: això depèn de la política de procedència d'assignacions del ledger i requereix comprovació independent, no es pot deduir només del camp `payment_transaction.IDPAG`.

**NO EXECUTAT:** MySQL/InnoDB, dues sessions concurrents, Redsys sandbox/callback, vinculació WEB→PAY i snapshot de factures, PDF/QR/AEAT, PRE/PROD, permisos i operacions d'entorn. **UC-020 global PARCIAL/NO-GO**; la prova no autoritza merge, DDL, flags ni desplegament.
