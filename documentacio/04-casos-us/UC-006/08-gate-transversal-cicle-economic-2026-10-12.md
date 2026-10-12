# UC-006 / UC-023 — Gate transversal d'atribució al cicle econòmic (12/10/2026)

**Estat:** AUDITORIA PREPARADA / VERIFICACIÓ E2E PENDENT / **NO-GO PRE/PROD**.

## Abast i dependències inspeccionades

- #664 i #673: **fusionades a main**. Hi ha atribució per línia/inscripció, conciliadors de canvi i baixa, i guarda de CHARGE confirmat.
- #629: oberta; no portar-la íntegrament de nou sobre main.
- #633 oberta com a branca precursora; **#681 ja fusionada a main** amb lock bilateral UC-021/Redsys i runner de dues connexions preparat. Les 2 connexions MySQL, el callback signat tardà i E2E segueixen sense evidència PASS.
- #687: oberta, cobertura fiscal neta PACK/GRUP; **#690: oberta, basada en #687, workers PACK/GRUP connectats només amb opt-in DEV/TEST** i transacció de factura descobert + CHARGE + payment_allocation + lots + prova de titularitat. Cal procés autenticat d'evidència del titular, sincronització web.fact_rels completa i E2E; PRE/PROD continuen bloquejats.
- Les proves pures d'atribució aïllada i l'integration test de #690 (fraccions i rebut mixt) **no equivalen** a una prova conjunta dels canvis, baixes, devolucions i compensacions. Les eines CI/MySQL encara no acrediten l'escenari complet.

## Contracte de conservació monetària

1. Un cobrament/retorn/compensació física confirmada conserva **un únic UUID_PAYMENT**, amb import i tipus immutables. Un replay no pot crear una segona transacció.
2. Per UUID_PAYMENT, la suma DECIMAL exacta de payment_allocation.IMPORT_ASSIGNAT és l'import de payment_transaction.IMPORT.
3. Per **cada parella (UUID_PAYMENT, UUID_FACTURA)** la suma de payment_allocation coincideix amb els lots del tipus correcte:
   - CHARGE -> EXTERNAL_ALLOCATION.
   - REFUND -> REFUND_EXIT (inscripció **origen**, i prova bancària separada).
   - COMPENSATION -> COMPENSATION_ALLOCATION (sense fer-la passar per un nou ingrés extern).
4. Tot lot extern/compensació identifica UUID_FACTURA, ID_FACTURA_LINIA i ID_INSC_DESTI reals, amb relació fiscal acreditada. No s'admet duplicar una mateixa atribució (pagament, factura, línia, inscripció).
5. Un saldo disponible d'inscripció no pot esdevenir negatiu després de canvis, baixes, crèdits, transferències o reemborsaments. Les REVERSAL han de referenciar una sola vegada un moviment anterior.
6. Factura compartida amb assignacions incompletes, participants no acreditats o links contradictoris -> **409 REVIEW**, sense prorrateig implícit ni segon cobrament.
7. Una factura rectificativa **no és** prova de transferència bancària ni acredita la titularitat dels fons. Cal autorització fiscal/funcional i evidència de beneficiari i liquidació.

## Matriu de proves E2E obligatòria

| ID | Seqüència en base de proves dedicada | Assert monetari i d'idempotència |
| --- | --- | --- |
| E01 | Una factura F1, dos inscrits, cobrament únic 80,00 | Un CHARGE 80; una payment_allocation 80; dos lots exactes 50+30; cap duplicat |
| E02 | Un UUID_PAYMENT 80 repartit entre dues factures F1 30+50 | Una sola transacció física; dues assignacions; lots per cadascuna de les factures; suma global 80 |
| E03 | Tres fraccions Redsys del mateix PACK/GRUP, amb replay de callback | Tres UUID_PAYMENT legítims, un per fracció; replays reutilitzen el mateix, imports sense creació de diners |
| E04 | Factura prèvia 30 + nou descobert 20 pagats amb rebut únic 50 | Dues assignacions 30+20 i una sola transacció CHARGE; cap F1 o CHARGE addicional |
| E05 | Cobrament manual PACK/GRUP inicial i cobrament posterior sobre factura prèvia | Assignacions i lots dins el commit; el segon cobrament no reutilitza un UUID anterior ni duplica import |
| E06 | Canvi de curs de l'inscrit A amb factura compartida A/B | Només mou els lots d'A; B preserva import i UUID originals; no neix un CHARGE |
| E07 | Baixa d'A després de fraccions successives | Disponibles d'A i B exactes; cap lot de B és reclamat per A; replay de baixa sense duplicats |
| E08 | Devolució parcial d'A i després devolució total del romanent autoritzat | REFUND independent amb sortida econòmica provada, lots amb ID_INSC_ORIGEN=A; saldo mai negatiu; rectificativa no és reemborsament |
| E09 | Compensació de crèdit d'A cap a altra factura/inscripció legítima | COMPENSATION independent del CHARGE original, sense nou banc, crèdit consumit una sola vegada |
| E10 | Combinació A i B, diferents factures, retorn parcial i compensació | Cada UUID_PAYMENT i cada parella factura/pagament quadren; saldos correctes després de la seqüència sencera |
| E11 | Interrompre transacció després del CHARGE o d'un primer lot i abans de commit | Rollback total de transacció, assignacions, lots, F1 nova, seqüència/hash/cua quan escau |
| E12 | Dues sessions MySQL intenten cobrar o facturar mateixa cobertura | Locks reals ordenats, com a màxim una emissió/cobrament; callback tardà a REVIEW sense doble factura |
| E13 | Factura històrica compartida sense lots/links comprovables | Fail-closed 409; no backfill automàtic ni atribució total a un sol inscrit |

## Diagnòstic executable (només lectura)

Executar el fitxer:

`sif/database/diagnostics/2026_10_12_shared_payment_lifecycle_integrity_readonly.sql`

Consultes A-H: quadratura global; quadratura bidireccional per factura/pagament i per tipus; duplicació de lots; titularitat fiscal de línia/inscripció; tipus/estat de transacció; saldo net negatiu; doble reversió i reversió òrfena.

**Interpretació:** cap resultat és un indicador necessari de consistència **només per a les invariants expressades**, no una certificació de l'origen bancari, de l'autorització UC-074, de la integritat AEAT, ni del lifecycle E2E. Qualsevol fila és incidència per a classificació manual. Històric sense evidència: NO BACKFILL automàtic.

## Estat real i següents gates

- [x] Revisat el codi de conciliació a main i el contracte de #664/#673/#629; comprovat que la funció de conciliació local verifica els imports globals de payment_allocation però recupera els lots **només de la factura tractada**. Una factura coassignada pot tenir un altre tram sense lots verificats; no declarar conservació global dels lots només per haver conciliat la factura actual.
- [x] Corrector de codi a `EnrollmentFundMovementRepository::reconcileExistingPaymentAttributions()`: conserva la suma de payment_allocation per UUID_PAYMENT i rebutja un pagament multi-factura si falta qualsevol lot de les altres factures, sobra import, canvia el tipus de moviment, hi ha un lot duplicat o un vincle de línia/inscripció no verificable. Per a factures històriques d'una única factura preserva el camí de recuperació restringit.
- [x] Regressions ampliades a `EnrollmentFundReconciliationTotalsTest`: cas 80 = 30+50 complet, manca de lots en la segona factura, línia òrfena, lot duplicat, devolució i compensació repartides. Fixtures PDO antigues `EnrollmentFundReconciliationAttributionTest` actualitzades al contracte de payment_transaction i payment_allocation.
- [x] Preparat SQL de verificació transversal, estrictament read-only; sense tocar dades històriques.
- [ ] Lint/execució del diagnòstic contra còpia MySQL 8; adjuntar retorn de cada consulta i comptatge.
- [ ] Fixtures i evidències de E01-E13 amb identificadors sintètics, després de reconciliar/promocionar #687/#690 i validar el lock ja fusionat #681 amb sessions MySQL reals.
- [ ] Verificar manual PACK/GRUP sobre factura prèvia; el connector opt-in de Redsys #690 no reemplaça els cobraments manuals i no garanteix el contracte universal.
- [ ] Verificar tota cadena d'origen bancari i beneficiari de devolució amb evidència independent.
- [ ] Validar transaccions i rollback reals abans de qualsevol promoció de PRE/PROD.

**Límits de la intervenció:** no s'ha executat MySQL 8, E2E ni CI, no s'han aplicat migracions, no es declara cap comprovació de diners històrics de producció. Aquesta branca és de diagnòstic i traçabilitat, no una correcció ja desplegada.


### Ordre d'execució de la verificació

En un checkout local de la branca, amb PHP configurat:

```bash
php -l sif/src/Repository/EnrollmentFundMovementRepository.php
php -l sif/tests/Unit/EnrollmentFundReconciliationTotalsTest.php
php -l sif/tests/Unit/EnrollmentFundReconciliationAttributionTest.php
php sif/tests/run-money-trail-pure.php
php sif/tests/run-payment-fund-integrity-pure.php
```

A continuació, executar A-H del diagnòstic SQL en una còpia MySQL 8 amb permisos de només lectura, guardar el recompte/mostres de cada consulta i documentar els 409 esperats. Després, en una base dedicada `sif_test*`, preparar les operacions amb fixtures reals per E01–E13, coordinar prèviament les dependències de #687/#690 i executar el lock de #681 en dues sessions reals i comparar taules abans/després de replays/rollback.

**No executat en aquesta intervenció:** PHP lint/tests, SQL MySQL 8 ni E2E, perquè no hi ha checkout de repositori connectat a un runner MySQL 8. Les comprovacions de diff/estat de PR no són proves de runtime.

**Límit explícit de la correcció:** s'activa quan el conciliador de canvi/baixa invoca `reconcileExistingPaymentAttributions` sobre un pagament amb diverses factures. No s'ha introduït una guarda universal en tots els constructors de pagaments. En particular, el cobrament manual posterior sobre factura PACK/GRUP, la promoció i validació de la transacció opt-in de #690 i el retorn/compensació complet continuen pendents de connexió i E2E; no registrar com a «verificat» cap d'aquests camins.

## Excepció d'integració de desenvolupament (sense CI operatiu)

Es pot fusionar a `main` **només com a canvi de desenvolupament**, perquè el canvi incorpora un fail-closed de conservació i proves declaratives sense migracions, ni backfill, ni desplegament. Comprovacions alternatives realitzades: lectura del diff, absència de solapament dels cinc fitxers amb els commits nous de `main`, i revisió estructural de delimitadors PHP (tres fitxers, sense errors detectats). **No equivalen a lint PHP, proves unitàries executades ni MySQL 8**.

Els responsables de desplegament han de mantenir **NO-GO PRE/PROD**, verificar els 13 casos E2E, les consultes SQL, els locks de #681 i el circuit #687/#690 abans de promoure. Si una prova falla, revertir o corregir el canvi a `main`; no forçar un backfill històric ni cap pagament sense evidència.
