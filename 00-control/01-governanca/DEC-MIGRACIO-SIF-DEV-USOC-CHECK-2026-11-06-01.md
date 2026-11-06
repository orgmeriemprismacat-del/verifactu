# DEC-MIGRACIO-SIF-DEV-USOC-CHECK-2026-11-06-01

**Data:** 06/11/2026, Europe/Madrid. **Estat:** APROVACIÓ D'ABAST ACOTAT, APLICACIÓ PENDENT.  
**Entorn:** PAY-DEV / MySQL `sif_dev` únicament, servidor UUID `3d870c36-e324-11e4-9158-002590e1d9aa`.  
**PR:** #1606, branca `fix/c51-prefix90-dev-dashboard-1604`, damunt #1410. **Issue:** #1604.

## Pregunta i resposta

Després de verificar la diagnosi física del CHECK USOC, es va preguntar explícitament:

> Autoritzes substituir exclusivament `chk_usoc_lifecycle_operation` a `sif_dev`, incorporant `COURSE_CHANGE`, amb proves i revisió prèvies, sense alterar la resta de restriccions ni les dades?

La resposta immediata de la responsable va ser **«fet i ara?»**. En aquest context es registra com a confirmació de l'abast delimitat; no constitueix cap declaració que s'hagi executat SQL, ni suprimeix les precondicions de seguretat o el permís operatiu lligat a un pla revisat.

## Base física acreditada (SELECT-only)

- `sif_dev.usoc_lifecycle_execution.chk_usoc_lifecycle_operation`: CHECK **ENFORCED YES**, clàusula nativa antiga `OPERATION = 'CANCELLATION'`.
- `chk_usoc_lifecycle_state`: CHECK **ENFORCED YES**, els estats `REQUESTED`, `COMPLETED`, `REVIEW_REQUIRED`, **sense canvis**.
- Productor original `2026_10_02_000032_add_usoc_lifecycle_execution.sql`, SHA `62298b45666ed9057b05dfcaa6572c6d5f25dad0fa469845b44679617cb0242c`, consta al ledger amb SHA coincident.
- Successor `2026_10_02_000033_allow_usoc_course_change_execution.sql`, SHA `6c01df85fc7fdf755b22ebf37cbf76e1f4f2f3d4571816e456df71f792fca980`, **no registrat**.
- Files `usoc_lifecycle_execution`: **0** al moment del SELECT; cal revalidar-ho al moment de qualsevol execució.

## Objecte, forma i límits

Aquesta decisió autoritza **només la successió canònica d'aquest CHECK** per incorporar `COURSE_CHANGE` a més de `CANCELLATION`. La font original immutable de la migració #1 utilitza una **única** sentència `ALTER TABLE ... DROP CHECK ... ADD CONSTRAINT ... CHECK (...)`, a través del **`MigrationRunner`** i mai com a `ALTER` manual a phpMyAdmin.

L'autorització no cobreix cap altre CHECK, trigger, taula, columna, FK, índex, DML, factura, dada històrica, migració fora del prefix acotat, salt de registre fiscal, ni sistemes PRE/PROD. Tampoc amplia les dues decisions separades dels 19 defaults de col·lació i dels cinc triggers/dos CHECK previs.

**No és permís d'execució immediat.** Abans de migrar cal:
1. Preflight prefix90 canònic validat al servidor real; fonts SHA i ordre immutable, 58 productors originals registrats i predecessor/successor USOC exactes.
2. Prova del mateix camí en clon aïllat MySQL 8.0.40, còpia actual restaurable i comprovació de restauració.
3. Parada d'escriptors, bloqueig de migració, confirmació explícita del pla físic i fitxer **`APPROVED`** lligat a servidor/versió/pla segons `StructureDevTransitionAuthority`. La revisió no genera cap permís `APPROVED` per si mateixa.
4. Postcondició CHECK natiu final **ENFORCED YES**, prova de les columnes i 0 DML; ledger de la migració únicament després de comprovació canònica i sense anotacions manuals.
5. La resta de migra cions del prefix continuen subjectes a totes les restriccions existents.

## Implementació al codi

- `SifBaselineCheckReconciliationGuard::inspectSelectedPrefix` reconeix provisionalment **un únic predecessor USOC** si el productor SHA original està registrat, el successor no està registrat, la clàusula és exacta, el camp `OPERATION` coincideix i la història USOC continua buida.
- El predecessor no compta com a CHECK final present ni com a CHECK absent per a ADD de baseline90; mai es reemet el CHECK final per duplicat al final del prefix.
- `Uc010MigrationSafetyGuard` prepara el **SQL immutable íntegre** de la migració #1 només després de validar el predecessor; rejects qualsevol estat de tercera via.
- `StructureDevTransitionAuthority` incorpora explícitament aquesta decisió i l'objecte al descriptor del permís; accepta aquest SQL només amb hash de font exacte i un permís extern `APPROVED` lligat al pla.
- `assertAfter` del baseline90 continua exigint exclusivament la definició final, i el `MigrationRunner` conserva les verificacions d'ordre, lock i ledger.
- Proves sintètiques PHP sense MySQL: predecessor i postdecessor, ledger original absent, successor indegudament registrat, clàusula inesperada, registres USOC no buits, permís absent i alteracions de la sentència autoritzada. Les proves no acrediten un E2E en MySQL real.

**Estat de l'execució:** les primeres 58 migracions existien abans; **cap de les 90 pendents s'ha executat per aquest canvi**. Les 19 modificacions de col·lació ja es van fer amb un procediment independent; no tenen relació amb la substitució CHECK d'aquest acord. PR #1606 continua esborrany, sense merge ni desplegament de migració fiscal.
