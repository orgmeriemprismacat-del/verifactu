# UC-088 — Reconciliació de la procedència immutable del CHARGE i les assignacions (18/10/2026)


> **CONCILIACIÓ SELECTIVA SOBRE MAIN VIGENT (18/10/2026):** `main@ad46034fa540eb50013149d2db46b833623e7eac`. La PR #1174 s'ha reconstruït amb `git tree` nou i un únic pare `main`, sense merge ni canvi del contingut funcional; commit inicial reconciliat `6910125802b700cdba30126fdd32a45086046ef5`. 3 paths originals, blobs preservats; guard 04634d0901e658769e7c990ab0834002e9e9f772; test 01891b1495556a65e64fe4d2b4653ed067d57900. L'HEAD previ ha quedat preservat en una branca `archive/` específica. El compare posterior a la reconstrucció era **1 commit davant / 0 darrere** i cap path aliè. Aquesta anotació **SUPERADA PARCIALMENT** les bases històriques citades més avall, que es conserven com a procedència. Ni aquests commits ni la reconciliació acrediten la suite PHP completa, MySQL/REDSYS/AEAT/SMTP/HTTP ni desplegament; la UC-088 multireceptor continua NO-GO.

> **ADDENDA DE L'AMPLIACIÓ DEL MATEIX LOT (18/10/2026, VIGENT):** després de la primera correcció per `payment_allocation`, s'ha verificat que `enrollment_fund_movement.UUID_PAYMENT` també existeix i uneix el lot al cobrament via `SharedReceiptFundCoverageRepository` (main blob `7ac5798ca0afba51a0b26ac00b4f6d98e392cca7`). Per coherència econòmica completa, `PackMultiRecipientAtomicResultGuard` ara exigeix el **mateix UUID_PAYMENT a cada lot** de `enrollment_allocations` persistides, a més de les assignacions de factura. El nou blob executable és `04634d0901e658769e7c990ab0834002e9e9f772`; unit test actual `01891b1495556a65e64fe4d2b4653ed067d57900`. **PASS local PHP 8.4.24:** git hash-object idèntic al blob GitHub, lint PASS i harness de 2 F1/1 CHARGE **9/9 PASS**, incloent dos negatius nous de lot aliè/missing (409/422). **SUPERADA PARCIALMENT** la descripció del primer tall segons la qual el control de `UUID_PAYMENT` es limitava a les assignacions fiscals. El guard segueix sent pur, no executa cap SQL ni acredita locks, unicitat real del cobrament, desplaçament de fons o fiscalitat; runner complet de GitHub NO EXECUTAT. Els 7 PASS i SHA del primer tall de sota es conserven com a antecedent, no com a HEAD vigent.

**Base exacta revisada:** `main@de7a8ff15cbea7c6d6f43dcd07510baee3ba7f2b`. **Perímetre:** només el guard pur `PackMultiRecipientAtomicResultGuard`, la seva unit test, i aquest dossier. **UC-088 global: DESENVOLUPAMENT PARCIAL / NO-GO.** No es connecta ni habilita l'executor N F1/1 CHARGE.

## Decisió, abast funcional i font de dades

- [DEC-UC088-PAGAMENT-CONJUNT-MULTIRECEPTOR-2026-10-16-01](../../../00-control/01-governanca/DECISIONS-UC088-PERIMETRE-MULTIRECEPTOR-2026-10-16.md) (ACORDADA funcionalment, **PENDENT VALIDACIÓ FISCAL**) exigeix un cobrament real, `UUID_PAYMENT` immutable, N assignacions exactes i només N factures legítimes. Un mateix `DS_ORDER` no autoritza crear dos CHARGE.
- `sif/src/Repository/PaymentRepository.php`, main blob `4071b452edd61bfe9c9f59756daf01061ef8c104`, escriu `payment_transaction.UUID_PAYMENT` i `payment_allocation(UUID_PAYMENT, UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO)`. La prova del guard només és significativa si el caller aporta **files de SIF rellegides sota els locks de la mateixa transacció**, no JSON de navegador ni dades reconstruïdes amb un cobrament aliè.
- #806 ja va integrar el planner i l'atomic result guard pur; #856 manté preflight de consentiment fiscal per inscripció en DRAFT; #1099 integra PACK/GRUP en DRAFT; #1144 i #1164 són correccions focalitzades no integrades. No confondre implementat a branca, integrat a main i desplegat.
- Amics (#948) **APARCAT**; UC-098 llibres històrics d'altra societat i no venuts actualment, sense reactivar-los.

## Defecte reproduït sobre la classe real

El guard de `main` (blob `a2b0dd191120aede33dd68088f5b87ba4cab7fc6`) verificava `DS_ORDER`, `IDPAG`, l'import i les sumes per F1 però **no exigia ni comparava `UUID_PAYMENT`**. Si el caller passava les assignacions de dues transaccions econòmiques diferents però amb imports i factures coincidents, `assertMatches()` podia validar falsament la fotografia com un sol CHARGE. És un **defecte provat en el guard pur, no un incident de producció acreditat**: el guard encara no és un executor connectat.

**Correcció:** validar el `uuid_payment` del CHARGE amb el normalitzador UUID existent, exigir-lo a cadascuna de les `invoice_allocations` i comparar-lo abans del quadre final d'import. Diferència de pagament = **409**; absència/format invàlid = **422**; normalització de majúscules compatible. El guard no fa cap `SELECT`, cobrament, emissió o mutació, i **no pot assegurar per si sol que la consulta SQL de l'executor retorni exactament un CHARGE**. Caldran el claim bancari únic, bloquejos i verificació post-escriptura.

## Recorrregut i recuperació

`WEB/PAY → Redsys validat → intent congelat/consentiment → lector SIF bloquejat → planner de cobertura → executor N F1/1 CHARGE (ABSENT) → files persistides de payment_transaction/payment_allocation i fons → PackMultiRecipientAtomicResultGuard::assertMatches`.

- **Precommit:** discrepància d'`UUID_PAYMENT`, receptor, factura, import, lot o titularitat provoca denegació i rollback de la transacció que en el futur invoqui el guard. No s'han creat ni executat les transaccions d'aquest executor en el lot.
- **Postcommit:** fiscal_queue/AEAT, PDF/QR, outbox i la projecció WEB.fact_rels es recuperen per reintent, mai per nova emissió o nou CHARGE. És contracte pendent de prova E2E.
- Notificacions/consulta: ni l'ancoratge escalar `uuid_factura` de la cua ni un participant donen accés indiscriminat a totes les factures dels altres receptors.

## Matriu de consolidació i fonts

| Fitxer | Estat | Acció |
| --- | --- | --- |
| `sif/src/Service/PackMultiRecipientAtomicResultGuard.php` (main blob `a2b0dd191120aede33dd68088f5b87ba4cab7fc6`) | **Ja consolidat com a guard pur / defecte acotat** | **Adaptat en branca:** comparació de `UUID_PAYMENT`; blob nou `3ee0a5190f65ce8b0975d8926ae02bc3d9730400` |
| `sif/tests/Unit/PackMultiRecipientAtomicResultGuardTest.php` (main blob `f51de331155f3decbaa993225c45ca0de9c4a489`) | Suite existent | **Adaptat:** fixtures amb UUID i nous casos negatius; blob `c46182b375ccf0da90323c67da20caadc3a8fe61` |
| `sif/src/Repository/PaymentRepository.php` (main blob `4071b452edd61bfe9c9f59756daf01061ef8c104`) | **Ja consolidat**, font del UUID i les assignacions | Sense canvis |
| `sif/src/Service/PackMultiRecipientReceiptPartitionPlanner.php` | A main com a planner pur; enduriment de NIF a #1164 DRAFT | **Pendent promoció #1164**, no editar |
| `sif/src/Repository/PackMultiRecipientLockedCoverageRepository.php` | A main, delta NIF a #856 DRAFT | **Pendent promoció al propietari #856**, no competir |
| `sif/src/Service/SharedReceiptFiscalDocumentReader.php` | Main amb lector precommit, també al manifest #976 | **Ja consolidat**; l'ordre dels locks s'ha advertit al propietari #976, no editar |
| `codi-drive/`, `original/`, canals WEB/PAY | Fonts històriques / altres fronts | **Sense promoció**: no contenen contracte canònic equivalent de `UUID_PAYMENT` per a aquest guard nou; no restaurar escriptures fiscals antigues |

**SUPERADA PARCIALMENT** la idea que comparar només `DS_ORDER`, `IDPAG`, import i factures acrediti *per si sol* la procedència de totes les assignacions d'un CHARGE. No es supera el gate fiscal ni l'absència d'executor; conservar els antecedents UC-088/00..05 i les decisions.

## Proves i evidències (separades)

1. **Local PHP 8.4.24 (EXECUTAT):** còpia exacta del guard modificat verificada amb `git hash-object` = `3ee0a5190f65ce8b0975d8926ae02bc3d9730400`; lint PASS. Harness sintètic amb excepció compatible i dues factures de 100 € / un cobrament de 200 €: **7 PASS, 0 FAIL**, incloent CHARGE correcte, assignació aliena 409, missing 422, pagament missing/invàlid 422, UUID majúscules vàlid, import alterat 409.
2. **Control negatiu reproduït (EXECUTAT):** revertides només les dues addicions d'aquesta classe a la còpia local, `git hash-object` = blob original `a2b0dd191120aede33dd68088f5b87ba4cab7fc6` i lint PASS. El mateix cas d'assignació aliena retorna èxit (0) en comptes de 409: **FAIL funcional del guard original, confirmat**.
3. **Proves versionades NO EXECUTADES en arbre complet:** la classe unitària ampliada, el runner existent `php sif/tests/run-pack-multi-recipient-no-db.php` i la resta del workflow `.github/workflows/uc015-pack-multi-recipient-preflight.yml`, que ja observa les rutes afectades. No afirmar PASS de la suite GitHub fins a execució.
4. **NO EXECUTAT / expressament ajornat:** MySQL/locks/dues sessions, callback Redsys i claim signat, HTTP, fiscal_queue/AEAT/XML, PDF/QR, SMTP/outbox, WEB.fact_rels real, DEV/PRE/PROD. El test sintètic no acredita un executor ni cap entorn.

## Pendents bloquejants

Confirmació fiscal per inscripció, elegibilitat fiscal de cada emissor/receptor, executor real transaccional N noves F1/1 CHARGE sota locks, consulta exacta de totes les assignacions del mateix `UUID_PAYMENT`, prova d'unicitat del CHARGE bancari i replay/rollback complet, integració selectiva dels fronts propietaris #856/#1099/#1144/#1164, i verificacions d'entorn ajornades.

**Sense merge, desplegament, FTP, migracions SQL, secrets, dades reals, flags ni escriptures a `original/` o `codi-drive/`.**
