# DEC-MIGRACIO-SIF-DEV-COLLATION-DEFAULT-2026-11-06-01

**Data:** 06/11/2026, Europe/Madrid. **Estat de la decisió:** ACORDADA — només l'abast definit a continuació.
**Aplicació a la BD real:** PENDENT. **PR:** #1606 (draft, damunt #1410). **Issue:** #1604.
**Font d'aprovació:** resposta explícita de la responsable «doncs canvia», immediatament després de la diagnosi 19/19 col·lacions per defecte divergents, 98/98 columnes canòniques i 48 FK amb 0 incompatibilitats, i de la recomanació de normalitzar exclusivament els defaults de les 19 taules. Aquesta aprovació no dispensa còpia actual restaurable, comprovacions prèvies, prova en clon ni finestra de baix trànsit.

## Regla acordada i límits exactes

A **`sif_dev` de PAY-DEV**, MySQL servidor UUID `3d870c36-e324-11e4-9158-002590e1d9aa`, i **només** a les 19 taules que segueixen, substituir el DEFAULT de taula `utf8mb4_unicode_ci` per `utf8mb4_0900_ai_ci`, conservant `utf8mb4`.

Forma DDL autoritzada, repetida només quan el preflight confirma el default antic:

```sql
ALTER TABLE `sif_dev`.`<nom_literal_de_la_llista>`
    DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
```

1. `course_change_economic_movement`
2. `course_change_event`
3. `course_change_phase_event`
4. `credit_balance`
5. `discount_evidence`
6. `enrollment_cancellation_case`
7. `enrollment_fund_movement`
8. `enrollment_fund_movement_provenance`
9. `novice_promotion_application`
10. `novice_promotion_application_transfer`
11. `novice_promotion_code_outbox`
12. `novice_promotion_derived_application`
13. `novice_promotion_derived_balance`
14. `novice_promotion_email_challenge`
15. `novice_promotion_grant`
16. `novice_promotion_root_refund_recovery`
17. `novice_promotion_root_refund_review`
18. `usoc_lifecycle_execution`
19. `usoc_validation_decision`

**Exclusions expresses**: no `CONVERT TO CHARACTER SET`; no `MODIFY/CHANGE COLUMN`, DML, seeds, factures, salts de seqüència, estat AEAT, ledger `sif_schema_migration`, CHECK, triggers, FK, índexs, usuari/rols, ni cap taula addicional. La DEC separada dels cinc triggers i dos CHECK no amplia aquesta decisió ni viceversa. Tampoc s'autoritza PROD/PRE o activació fiscal.

## Fet físic acreditat a la data

La consulta SELECT-only sobre `sif_dev` confirma 19 BASE TABLE/InnoDB, `CREATE_OPTIONS` i `TABLE_COMMENT` buits, totes amb DEFAULT de taula real `utf8mb4_unicode_ci`, mentre el contracte C51 espera `utf8mb4_0900_ai_ci`.

Una altra consulta SELECT-only confirma:
- Default de BD `sif_dev`: `utf8mb4_0900_ai_ci` (ja correcte).
- 98 columnes contractuals: **98 exactes, 0 diferents, 0 absents**.
- 48 FK observades: **0 incompatibilitats de charset/collation entre FK de text**.
- Les col·lacions de les columnes existents no es canvien per normalitzar el DEFAULT de taula.

El canvi anterior al preflight està bloquejat per `SIF baseline CHECK reconciliation REVIEW: table engine/default/options/comment differs: course_change_economic_movement`. Zero migracions SQL executades en les proves v1–v6.

## Implementació i precondicions obligatòries

- Eina operativa de suport: `c51-default-collation-19.php`, SHA-256 `cb6c657308be9ac724bea1daa08f0912a3c5e300500af36671ec50b7af0718b1` (fitxer de lliurament al xat, no del runtime qualificat C51).
- Desplegament **separat** a `htdocs/scripts/` privat i invocació PHP CLI via panell Comvive; no substituir el SIF actiu ni executar migracions canòniques.
- La preparació `--self-test` comprova 19 taules, 98 columnes i la forma de les 19 sentències SQL, **sense MySQL**. No acredita un clon MySQL real.
- Preflight de l'eina: entorn development, DSN exacta `sif_dev`, UUID, MySQL 8.0.40, els 19 perfils, les 98 columnes, 48 FK amb zero diferències de text, i *migration advisory lock* canònic; cap ALTER si falla.
- Canvi exactament DEFAULT-only taula per taula; informes de noms canviats/saltats, postflight de defaults, columnes, índexs, constraints i FK.
- **Backup actual verificat i prova de restauració en clon** abans de la primera execució, més finestra sense altres migracions o escriptors crítics. L'eina no pot acreditar l'existència/recuperabilitat del backup (`database_backup_verified_by_script=false`).
- MySQL DDL realitza commits implícits; una fallada després del primer ALTER pot deixar aplicació parcial. L'eina informa `PARTIAL_OR_UNCERTAIN_CHANGE_REVIEW_REQUIRED` i bloqueja reexecucions automàtiques.
- Repetir el preflight canònic C51 només després de constatar i registrar les postcondicions; NO executar prefix90 automàticament.

**Estats:** DECISIÓ ACORDADA; PHP OPERATIU PREPARAT i PROVAT en mode pur; MYSQL REAL NO EXECUTAT; CLON/RESTORE PENDENT DE PROVA; MERGE i desplegament PENDENTS.

**Guies MySQL:** https://dev.mysql.com/doc/refman/8.0/en/charset-table.html i https://dev.mysql.com/doc/refman/8.0/en/alter-table.html.

## Alternatives

- Relaxar el catàleg per acceptar defaults heretats: no triat per la responsable.
- Convertir totes les columnes: fora d'abast per riscos d'índexs/FK i comparacions.
- Reescriure SQL fiscal o inventar assentaments del ledger: prohibit.
