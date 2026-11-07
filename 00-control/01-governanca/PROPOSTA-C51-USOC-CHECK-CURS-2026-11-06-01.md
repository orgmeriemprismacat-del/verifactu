# PROPOSTA — C51 · Substitució acotada del CHECK d'operació USOC (pendent de decisió)

**Data:** 2026-11-06 · **Issue:** #1604 · **PR:** #1606 (esborrany).  
**Estat:** PENDENT D'APROVACIÓ EXPLÍCITA. **Aplicació:** NO EXECUTADA. **Entorn:** només `sif_dev` de PAY-DEV.

## Evidència física aportada per la responsable, en lectura

Consulta `2026_11_06_c51_usoc_check_predecessor_readonly.sql` executada sobre MySQL 8.0.40:

| Evidència | Valor comprovat |
| --- | --- |
| `sif_dev.usoc_lifecycle_execution.chk_usoc_lifecycle_operation` | `(`OPERATION` = _utf8mb4'CANCELLATION')` — CHECK **ENFORCED YES** |
| `chk_usoc_lifecycle_state` | `REQUESTED`, `COMPLETED`, `REVIEW_REQUIRED` — **ENFORCED YES** |
| Migració històrica registrada | `2026_10_02_000032_add_usoc_lifecycle_execution.sql`: **1 coincidència de SHA** |
| Primera migració pendent registrada | `2026_10_02_000033_allow_usoc_course_change_execution.sql`: **0** |
| Files USOC actuals | **0** |

No hi ha dades USOC a reparar o migrar; això no elimina l'obligació de validar el CHECK original i totes les metadades al moment de l'execució.

## Causa

La restricció original admet `CANCELLATION`; la **primera migració pendent** incorpora `COURSE_CHANGE` mitjançant una única sentència canònica:

```sql
ALTER TABLE usoc_lifecycle_execution
    DROP CHECK chk_usoc_lifecycle_operation,
    ADD CONSTRAINT chk_usoc_lifecycle_operation
        CHECK (OPERATION IN ('CANCELLATION', 'COURSE_CHANGE'));
```

**No és una instrucció d'execució manual.** És el contingut immutable de la font `sif/database/migrations/2026_10_02_000033_allow_usoc_course_change_execution.sql`, SHA `6c01df85fc7fdf755b22ebf37cbf76e1f4f2f3d4571816e456df71f792fca980`.

El planificador C51 fa avançar l'inspector de 53 CHECKs al perfil *final* abans de considerar la migració pendent número 1. Per això retorna `existing CHECK clause differs from latest producer: usoc_lifecycle_execution.chk_usoc_lifecycle_operation`.

A més, la ruta actual `Uc010MigrationSafetyGuard::firstBlockRecoveryActions` impedeix la substitució canònica de CHECKs i `StructureDevTransitionAuthority::assertStatement` només admet els cinc triggers i dos CHECK aprovats prèviament. Canviar només l'inspector no completaria l'execució segura.

## Abast proposat (encara no aprovat)

1. Autoritzar **únicament** la substitució del CHECK `sif_dev.usoc_lifecycle_execution.chk_usoc_lifecycle_operation` de la forma original exacta `OPERATION = 'CANCELLATION'` a la forma exacta `OPERATION IN ('CANCELLATION','COURSE_CHANGE')` **a través del MigrationRunner canònic**, utilitzant la sentència indivisible `DROP CHECK + ADD CONSTRAINT` de la migració pendent #1 i registrant-la només després de postcondicions completes.
2. Mantenir `chk_usoc_lifecycle_state` immutable i comprovada.
3. Revisar el pla de lectura perquè reconegui **només** l'estat predecessor original acreditat quan la migració #1 encara no és registrada; no tractar-lo com a forma final ni com a migració aplicada.
4. L'autoritat per a aquesta substitució requereix permís físic explícit vinculat al mateix servidor/pla/revisió, prova en clon MySQL 8.0.40, còpia/restauració verificades i escriptors aturats. Sense això, **NO-GO**.
5. Després de l'execució autoritzada, exigir el CHECK final `ENFORCED YES`, revalidació de l'estat, zero canvis a files USOC i registre de la migració canònica sense editar manualment `sif_schema_migration`. No donar per aplicades altres 89 migracions.

**Prohibit:** `DROP TABLE`, `CONVERT TO CHARACTER SET`, DML, desactivar FK/CHECK, eliminar historial, alterar factures o inventar registres del ledger. La decisió anterior `DEC-MIGRACIO-SIF-DEV-SUBSTITUCIONS-ACOTADES-2026-11-06-01` continua limitada als seus cinc triggers i dos CHECK; la de les 19 col·lacions tampoc autoritza aquest nou objecte.

## Estat de treball

- Diagnòstic SQL i proves de procedència **VERIFICATS** pel resultat del servidor.
- Canvi de codi d'autorització d'aquesta tercera substitució: **PENDENT**, sense aprovació.
- Preflight prefix90 complet: **PENDENT / BLOQUEJAT**.
- SQL fiscal/estructural d'aquesta nova substitució: **NO EXECUTAT**.

Si la responsable aprova expressament només aquest tercer CHECK, cal registrar un nou acord amb ID propi i implementar-lo, provar-lo i revisar-lo **abans de desplegar o executar res**. Una resposta genèrica a una fase diferent no constitueix aquesta aprovació.
