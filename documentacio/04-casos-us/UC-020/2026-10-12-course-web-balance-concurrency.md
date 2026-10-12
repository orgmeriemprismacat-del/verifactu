# UC-020 / CURS — projecció WEB davant de dos workers concurrents

**Data:** 2026-10-12 · **Issue:** #786 · **Estat:** correcció preparada en branca; MySQL 8 i E2E pendents; PRE/PROD NO-GO.

## Defecte verificat (estat previ de main)

`CourseLegacyPaymentSyncService::sync` llegia primer el total net de `payment_transaction` confirmats per IDPAG i després feia `UPDATE inscripcions SET PAGAMENT = ?` sense transacció/bloqueig sobre la fila WEB. Dues sincronitzacions fora d'ordre podien deixar el saldo WEB inferior al ledger SIF.

Exemple: el worker A veu 50.00, B veu 100.00, B escriu 100.00, i després A escriu 50.00. SIF no perd les transaccions; falla la projecció WEB.

## Regla tècnica adoptada (sense nova decisió comercial)

El SIF conserva l'autoritat econòmica. La projecció CURS segueix:

1. Refusar transacció SIF preexistent (`PDO::inTransaction()`), per evitar snapshots antics de REPEATABLE READ.
2. Exigir una transacció WEB pròpia (sense transacció ambient), comprovar-ne l'inici i executar `SELECT ... FROM inscripcions WHERE ID = ? AND IDPAG = ? FOR UPDATE`.
3. Validar el contracte de la matrícula i **després del lock** consultar el SUM fresc dels moviments SIF `CONFIRMED`. No tornar a utilitzar una lectura prèvia.
4. Actualitzar PAGAMENT, DATA PAG, INSC CURS i l'anotació amb la mateixa semàntica existent; comprovar explícitament l'èxit del commit o fer rollback. Rebutjar transaccions WEB externes per evitar reconèixer el callback abans que la projecció persisteixi.
5. Si cal un ajust REFUND/COMPENSATION, no aplicar `MAX(PAGAMENT)` a cegues: el saldo pot disminuir legítimament, però sempre s'ha de derivar del SIF actual.

No es genera cap factura, CHARGE ni registre fiscal nou en aquesta sincronització. El lock WEB serialitza dos workers CURS sobre el mateix ID_INSC. No substitueix la idempotència i els locks dels processos de liquidació SIF.

## Proves de codi

`php sif/tests/run-course-legacy-projection-pure.php` (sis regressions de concurrència + dues proves històriques de CURS):
- canvi de 50.00 a 100.00 entre inici de worker i adquisició de lock: s'escriu 100.00;
- REFUND confirmat que redueix el total a 70.00 després de 100.00: projecció 70.00;
- error de lectura SIF: rollback WEB i cap escriptura;
- SIF transaction activa amb snapshot potencialment antic: fallada abans de bloquejar WEB;
- WEB transaction ja oberta: rebuig abans de consultar SIF;
- WEB COMMIT fallit: excepció, rollback i cap persistència confirmada;
- regressions existents: total parcial i límit del contracte.

**Resultat local actualitzat:** 8 proves unitàries PASS amb PHP 8.4.24, i `php -l` dels dos fitxers PHP PASS. Acreditació limitada a mocks PDO; els fitxers PHP del servei, de la prova de carrera i de la prova històrica comparats per SHA Git amb GitHub. La carrera real MySQL 8 encara no està acreditada.

## Validació real MySQL 8 — PENDENT, obligatòria abans de GO

Fer-la en dues bases **descartables** separades (mai sobre dades reals, mai executar `DROP` a `sif_dev`, `web_dev` o producció). Fer servir com a exemple `sif_projection_race_test` i `web_projection_race_test` amb taules InnoDB i tipus DECIMAL.

1. Preparar matrícula ID=710/IDPAG=700, A_PAGAR=120.00, PAGAMENT inicial=20.00 i un CHARGE SIF de 50.00. Validar amb SELECT de només lectura.
2. Connexió WEB 1: `BEGIN; SELECT ID FROM inscripcions WHERE ID=710 FOR UPDATE;` i mantenir el lock.
3. Iniciar worker A sobre curs 710 amb connexions SIF/WEB independents: ha d'esperar el lock WEB **abans** de llegir el saldo SIF.
4. Afegir i confirmar un segon CHARGE de 50.00 al SIF mitjançant el **fixture de proves** (no un pagament real).
5. Iniciar worker B sobre la mateixa matrícula. Fer COMMIT de connexió WEB 1; esperar que tots dos workers acabin.
6. Consultar `SUM` SIF = 100.00, WEB.PAGAMENT = 100.00, cap doble factura ni doble CHARGE.
7. Repetir invertint l'ordre dels workers i amb reintent antic; provar REFUND justificat, excepció/rollback i deadlock/retry. Inspeccionar temps de bloqueig i `DATA PAG`/`OBSERVACIONS`.

**No s'ha executat aquesta prova real:** aquí no hi ha driver `pdo_mysql` ni connexió MySQL acreditada. No afirmar reproducció concurrent MySQL fins desar els logs a la issue #786.

## Àrees que requereixen auditoria separada

- `LegacySyncRepository::syncPackFullPayment` escriu PAGAMENT=A_PAGAR sense rellegir SIF: revisar casos de reintents, devolucions i operacions posteriors. No alterar el circuit legacy sense contracte de ledger equivalent.
- GRUP legacy usa lock i guard de regressió; PACK/GRUP compartit verifica assignacions i lots i té lock WEB. Falta prova MySQL de les garanties i del cicle de compensacions.
- Revisar projectors USOC/transferències, reintegracions i mutacions directes WEB/Intranet per trobar `UPDATE inscripcions.PAGAMENT` sense sincronització d'origen.
- Respectar separació BD `sif_*` vs `web_*`, no confondre saldo acadèmic amb autoritat econòmica, i deixar PRE/PROD NO-GO fins a evidència.

## Auditoria de vies legacy relacionada

L'issue #791 identifica la projecció PACK_FULL_PAYMENT que fa `PAGAMENT = A_PAGAR` sense verificar saldo actual SIF, i el risc d'import GROUP_PAYMENT calculat abans del lock WEB. Aquesta PR #789 només resol CURS; no declarar tancament transversal fins a revisar #791. Els camins compartits atòmics i els callbacks legacy necessiten proves separades.
