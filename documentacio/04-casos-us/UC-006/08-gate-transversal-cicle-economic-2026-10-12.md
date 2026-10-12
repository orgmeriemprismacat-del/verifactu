# UC-006 / UC-023 — Gate transversal d'atribució al cicle econòmic (12/10/2026)

**Estat:** AUDITORIA PREPARADA / VERIFICACIÓ E2E PENDENT / **NO-GO PRE/PROD**.

## Abast i dependències inspeccionades

- #664 i #673: **fusionades a main**. Hi ha atribució per línia/inscripció, conciliadors de canvi i baixa, i guarda de CHARGE confirmat.
- #629: oberta; no portar-la íntegrament de nou sobre main.
- #633 i #681: obertes. El lock entre canals empresa/UC-021 i Redsys no es considera verificat amb 2 connexions MySQL.
- #687: oberta, cobertura fiscal neta PACK/GRUP; #690: oberta i basada en #687. Prepara una única transacció de factura descobert + CHARGE + payment_allocation + lots + prova de titularitat. No és evidència de pas E2E a PRE/PROD.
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
- [x] Preparat SQL de verificació transversal, estrictament read-only; sense tocar dades històriques.
- [ ] Lint/execució del diagnòstic contra còpia MySQL 8; adjuntar retorn de cada consulta i comptatge.
- [ ] Fixtures i evidències de E01-E13 amb identificadors sintètics, després dels merges/coordinació #687/#690 i lock #681.
- [ ] Verificar manual PACK/GRUP sobre factura prèvia; les implementacions actuals no garanteixen contracte universal.
- [ ] Verificar tota cadena d'origen bancari i beneficiari de devolució amb evidència independent.
- [ ] Validar transaccions i rollback reals abans de qualsevol promoció de PRE/PROD.

**Límits de la intervenció:** no s'ha executat MySQL 8, E2E ni CI, no s'han aplicat migracions, no es declara cap comprovació de diners històrics de producció. Aquesta branca és de diagnòstic i traçabilitat, no una correcció ja desplegada.
