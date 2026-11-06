> **Actualització 06/11/2026 (després de la proposta).** La responsable ha aprovat expressament el canvi DEFAULT-only de les 19 taules amb «doncs canvia». Aquesta proposta històrica queda **SUPERADA PARCIALMENT** per [DEC-MIGRACIO-SIF-DEV-COLLATION-DEFAULT-2026-11-06-01](DEC-MIGRACIO-SIF-DEV-COLLATION-DEFAULT-2026-11-06-01.md), que fixa l'abast i manté els requisits de backup restaurable, clon i preflight. El fet d'haver aprovat l'abast NO acredita cap ALTER executat o verificat a la BD real.

# PROPOSTA (NO ACORDADA): normalitzar la col·lació per defecte de 19 taules a sif_dev

**Data:** 2026-11-06. **Issue:** #1604. **PR tècnica:** #1606 (esborrany, branca C51).  
**Estat de decisió:** PENDENT D'APROVACIÓ EXPLÍCITA. **Estat d'execució:** NO EXECUTAT.

## Evidència del destí real (phpMyAdmin, només SELECT)

- Servidor: sif_dev del PAY-DEV, UUID verificat al preflight; MySQL 8.0.40.
- 19/19 taules esperades visibles, totes BASE TABLE i InnoDB, CREATE_OPTIONS i TABLE_COMMENT buits.
- 19/19 tenen TABLE_COLLATION real `utf8mb4_unicode_ci`, mentre el catàleg immutable C51 `sif/src/Database/sif-baseline-check-contracts.json` exigeix `utf8mb4_0900_ai_ci`.
- `information_schema.SCHEMATA.DEFAULT_COLLATION_NAME` de sif_dev: `utf8mb4_0900_ai_ci` (ja correcte).
- Diagnosi contractual de columnes: `Comparades=98; exactes=98; diferents=0; absents=0`.
- 48 claus foranes relacionades observades; **0 FK de text amb charset/collation diferents** (resultat complet de phpMyAdmin aportat posteriorment).
- El catàleg ha contrastat les 98 columnes protegides: **98 exactes, 0 diferents, 0 absents**; l'esquema `sif_dev` ja té per defecte `utf8mb4_0900_ai_ci`.
- Cron C51 v6: `C51_CANONICAL_REVIEW_BLOCKED_UNCLASSIFIED` amb fingerprint acreditat per `SIF baseline CHECK reconciliation REVIEW: table engine/default/options/comment differs: course_change_economic_movement`. Zero DDL/DML/seed/registre.

## Alternativa preferent, condicionada a proves i permís nou

Normalitzar **únicament les propietats DEFAULT CHARACTER SET i COLLATE de la taula** a `utf8mb4` / `utf8mb4_0900_ai_ci`, amb la variant mínima `ALTER TABLE <taula> DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci`.

Aquesta variant és conceptualment diferent de `ALTER TABLE ... CONVERT TO CHARACTER SET`. La segona converteix columnes i no està proposada. Segons MySQL 8.0, canviar la col·lació per defecte de la taula afecta el valor per a *columnes futures* que no declarin charset/collation explícit; **les 98 columnes existents s'han de comprovar de nou després de la prova, sense pressuposar que queden intactes**.

Aquesta proposta no canvia el contracte del migrador, els SQL canònics, el ledger ni les dades de negoci. Una alteració de metadata pot crear bloquejos de DDL o implicar commit; exigeix finestra i reversibilitat acreditada.

## Taules exactes, mai ampliables per prefix o patró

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

## Criteris NO-GO / proves obligatòries

1. Guardar export i prova de restauració, inventari de metadades before/after de totes les taules (columnes, FK, CHECK, triggers, índexs, options, col·lació) i recompte de dades. Provar **en clon descartable MySQL 8.0.40**.
2. **Comprovat per SELECT: 48 FK observades i 0 divergències de charset/collation de FK de text.** Tornar a comprovar-les durant els preflights de clon i posteriorment al canvi.
3. Provar primer sobre la còpia que la forma DEFAULT-only és acceptada i no transforma ni reordena les 98 columnes, no modifica tipus, valors, índexs, FK o CHECK ni provoca regressions als consumidors.
4. Preflight amb `TABLE_COLLATION` inicial exacta (`utf8mb4_unicode_ci`) i altres quatre camps físics canònics; si divergeixen, bloquejar.
5. Qualificar un pla de 19 DDL acotats amb hashes, ordre, registre postflight i represa; mai saltar-se `MigrationRunner` o inventar `sif_schema_migration`.
6. Exigir **aprovació nova i explícita** de les 19 variacions DEFAULT-only, separada de la DEC dels cinc triggers i dos CHECK. Registrar qui ho autoritza, motiu, camp, taules i revocació.
7. Només després de la normalització exacta i verificació de totes les altres precondicions, repetir el `--plan --dev-transition-review` C51. No `--execute` per defecte.

## Alternatives descartades per falta de prova, no per criteri funcional

- `CONVERT TO CHARACTER SET`: canviaria la col·lació de columnes i podria afectar FK/semàntica.
- Relaxar els guards del C51 sense una prova d'equivalència física estricta.
- Fer ALTERs directament a phpMyAdmin o marcar migracions com aplicades manualment.
- Donar per aprovada aquesta normalització basant-se en DEC-MIGRACIO-SIF-DEV-SUBSTITUCIONS-ACOTADES-2026-11-06-01, que **només** abasta cinc triggers i dos CHECK.

**Referència MySQL:** https://dev.mysql.com/doc/refman/8.0/en/charset-table.html i https://dev.mysql.com/doc/refman/8.0/en/alter-table.html.

**Important:** aquest document només defineix una proposta per revisar. No inclou un fitxer executable de DDL i no atorga autorització per aplicar canvis a la BD.
