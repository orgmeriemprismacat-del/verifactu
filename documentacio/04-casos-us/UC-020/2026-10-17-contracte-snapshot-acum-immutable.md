# UC-020c — Contracte de doble snapshot comercial ACUM=1

**Data:** 17/10/2026 · **Decisió:** [DEC-UC020C-2026-10-17-02](../../../00-control/01-governanca/DEC-UC020C-2026-10-17-02.md) · **Propietat:** PR #978; dependència de claim #967 i preview/PriceGuard #963. **ESTAT:** implementat parcialment en branca, sense GO de cobrament ni desplegament.

## Recorrregut previst

1. El servidor valida el codi de `promocions` (titular, període, USED=0, abast, `ACUM=1`, fila canònica) i executa el CAS/claim de #967 sota lock, dins la transacció de matrícula UC-107. **Això encara no està integrat amb #978.**
2. La prova temporal original `CourseTemporalPromotionProof` conserva el preu inicial i la primera reducció. `CoursePromotionSequentialQuote` aplica el codi sobre el net anterior: **100 € de base → −20 € temporal → 80 € → −8 € codi (10 %) → 72 €**.
3. `CourseTemporalStackedEvidence::freeze()` congela les dues procedències i imports, els IDs i el fingerprint de la fila de codi de #967; `assertMatches()` torna a calcular i compara totes les quantitats abans de persistir. El fingerprint compost `UC020C:STACKED:ENROLLMENT:v1` **no és una signatura criptogràfica**.
4. La migració additiva `web/database/migrations/2026_10_17_course_enrollment_stacked_coupon_snapshot.sql` crea una taula WEB independent, PK `ID_INSC`, CHECKs aritmètics i dos triggers que rebutgen UPDATE/DELETE. **DDL no executat.**
5. `CourseTemporalStackedSnapshotEnrollment::insertPair()` escriu el snapshot temporal original amb net **80 €** i el snapshot compost amb net final **72 €**, revalida el registre original amb `FOR UPDATE` i **no fa ni COMMIT ni claim**. L'handler de la transacció externa UC-107 ha de revertir ambdues proves, el claim i el rebut si qualsevol pas falla. La prevalidació de les dues taules ha de passar abans d'IDPAG/SMTP. El writer és preparat, però **no és cridat encara des de `enviarInscripcio.php`**.
6. `TemporalCourseStackedSnapshotReader` (SELECT-only) i `TemporalCourseStackedSnapshotPolicy::fromRows()` (sense DB) comproven que ID_INSC/IDPAG, A_PAGAR real, codi, imports, prova temporal anterior i fingerprint compost concorden. Exposen separadament les dues reduccions candidates a dues línies fiscals.

## Fronteres de seguretat i integració

El guard fiscal `TemporalCourseInvoiceSnapshotGuard` **continua rebutjant** els components acumulats d'una matrícula temporal: encara no hi ha un productor transaccional integrat amb el CAS de #967 ni un intent PAY amb aquesta doble prova autenticada. No es relaxarà el guard a partir d'un array aportat per client. El codi de #967 manté la propietat del claim; #963 del preu/preview i del comportament pendent de TIPUS=15.

`ACUM=0` **no** crea un snapshot dual: el codi substitueix el descompte preexistent i s'aplica a la tarifa original. Si el preu visualitzat puja de 80 a 90 €, el frontend ha de reconfirmar-ho abans de crear IDPAG.

## Evidències verificades

- **11/11 PASS natiu PHP 8.4.24** del lector estricte PDO sobre font exacta GitHub, **3 lints PASS**. Git SHA local/remot: `SifException.php 666b776e462322f5112b52908a178e9a026cc979`; `TemporalCourseStackedSnapshotReader.php 05329480bb25496a970ad8c8b144df008e37f5c6`; `Uc020cStackedSnapshotReaderOfflineTest.php 4c394ee2ad772a32e90fda5666e6ca30fddad6d0`. Corregit el doble PDO perquè retorni `false` al final del resultat.
- **26/26 PASS de comprovacions estàtiques sobre blobs GitHub** de SQL, estats, fingerprints, ordre d'escriptura, manifest, gates, CI i PAY/SIF; altres 15 comprovacions estàtiques complementàries PASS. No són proves natives Node/MySQL.
- **Publicades però sense execució PHP nativa acreditada:** `web/tests/uc020c_stacked_writer_mysqli_offline_test.php`, `sif/tests/Offline/Uc020cStackedSnapshotParityOfflineTest.php` i contracte Node `web/tests/uc020c_stacked_source_contract_test.cjs`. Versionades al preflight i al workflow.
- **Sense cap execució SQL:** diagnosi agregada read-only `web/database/diagnostics/2026_10_17_uc020c_stacked_snapshot_postmigration_readonly.sql`; falta prova InnoDB de dues sessions, revisió dels triggers per DBA i grants efectius (WEB només SELECT/INSERT, SIF SELECT; cap DROP/TRUNCATE/TRIGGER per a comptes d'aplicació).

**NO-GO:** falten claim i snapshot dual real, reconfirmació WEB, comprovació de la intenció fiscal PAY, Redsys sandbox, factura/PDF/AEAT, E2E DEV/PRE i autorització expressa de migracions/desplegament. No s'han modificat flags, servidors, dades, `original/` ni `codi-drive/`; PR draft, sense merge.
