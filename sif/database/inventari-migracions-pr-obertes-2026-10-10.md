# Migracions i taules pendents a PR obertes — 10/10/2026

> **Integració documental selectiva de #454 (10/10/2026):** aquesta auditoria descriu els commits històrics indicats, no un nou contrast MySQL de DEV/TEST/PRE/PROD. El CSV històric i els diagnòstics SQL/PHP de només lectura de #454 ja consten a `main`. Aquesta dada és exclusivament inventari documental: no s'han aplicat migracions ni creat taules. El recompte de 87 taules i 12 candidates és la fotografia del 10/10/2026, **no** un recompte actualitzat després de les fusions.

**Abast:** revisió de les llistes de fitxers de les 95 PR obertes observades a GitHub (primera pàgina de fins a 100 fitxers per PR), més lectura selectiva dels SQL. El mateix fitxer pot aparèixer en diverses PR, incloses PR stacked o reconciliacions; NO se sumen fitxers ni taules duplicades com si fossin noves. NO comprova desplegament real.

## 1. Dotze taules candidates addicionals, NO a main

| Taula nova candidata | PR de procedència | Estat / dependència |
| --- | --- | --- |
| debt_claim_case | #140, #224 | Dues versions diferents del DDL; triar contracte i provar upgrade |
| debt_claim_event | #140, #224 | Com l'anterior |
| group_pricing_snapshot | #210 | Candidat grups, no integrat |
| group_participant_change_execution | #147, #234 | Mateix blob SQL contrastat; PR #234 és stacked |
| group_participant_change_step | #147, #234 | Mateix blob SQL contrastat |
| enrollment_payment_flow_lock | #144 | Candidat de bloqueig per inscripció |
| invoice_origin_guard | #156, #209, #211 | Versions/rebases a reconciliar |
| sif_seed_migration | #212, #320 | Ledger de seeds: exigeix codi MigrationRunner coherent |
| usoc_financing_terms | #143 | Candidat USOC no integrat |
| novice_secretary_decision_journal | #364 | PR #390 hi afegeix columnes/índexs en dependència |
| historical_invoice_legacy_coverage | #222, #338 | Guard d'identitat històrica; contrastar propietat UC-011 |
| enrollment_fund_movement_provenance | #217 | Dependència del nou model econòmic de canvi de curs |

Comptatge: 12 noms de taula diferents candidats a afegir al catàleg de 87 noms declarats a main. Aquesta suma (99) és un **escenari potencial**, NO un esquema final aprovat, ni prova que hi siguin totes les taules exigides pel codi. Tampoc compta la taula dinàmica sif_schema_migration ja present en el runner.

## 2. PR amb migracions que amplien taules existents o reparen DDL

| PR | SQL / responsabilitat |
| --- | --- |
| #391 i #217 | Preparació additiva del conflicte course_change_event antic/nou; idèntic blob 9c914b416c62... per la migració compartida |
| #217 | Canvi d'estat econòmic, procedència de fons i evidència fiscal |
| #320 / #212 | 12 migracions UC-010 i ampliació del runner; el SQL de ledger de seeds comparat és idèntic |
| #390 | Afegir hashes i índexs de journal UC-111; exigeix #364 |
| #313 / #213 | Identificador RELEASE_ID a aeat_submission_attempt |
| #288 / #143 | Serialització de la decisió USOC |
| #223 / #152 | Canvi curs USOC; controls d'estat |
| #224 | Cancel·lació de notificació a notification_outbox |
| #147 | Addició d'idempotència a credit_balance, revisar solapament amb main |
| #338 / #222 | Identitat de factura legacy; pot afegir taula de cobertura i canviar el runner |

**Nota sobre duplicats:** #140 i #224 defineixen debt_claim_case i debt_claim_event, però els SQL llegits tenen hashes i continguts diferents. No desplegar ambdues definicions per ordre arbitrari. La mateixa taula pot tenir la mateixa semàntica nominal però diferents columnes/índexs. #234/#147 comparteixen exactament el blob de les taules group_participant_change*; #391/#217 comparteixen exactament el blob de preparació del canvi de curs.

## 3. Ordre de treball proposat

1. Congelar un commit candidat de main i una matriu de PR dependents i propietaris de cada migració.
2. Verificar les 87 taules declarades a main i els 12 noms nous candidats; comprovar també taules requerides pel codi PHP de PR encara no fusionades.
3. Resoldre el conflicte course_change_event mitjançant #391 abans de qualsevol bootstrap; confirmar compatibilitat posterior amb #217.
4. Reconciliar reconciliation_run i reconciliation_item, creades amb contractes divergents a main.
5. Reconciliar #140/#224 i la resta de migracions duplicades, sense canviar fitxers històrics aplicats.
6. Integrar per lots independents les migracions i el codi que les consumeix, especialment #320 (runner i triggers), #217 i #364→#390.
7. Fer proves MySQL en BD neta i en còpies restaurades de bases amb dades històriques, incloent reexecució, verificació de hash, FKs, índexs, triggers, locks, concurrència i recuperació de DDL parcial.
8. Inventari read-only per sif_dev, sif_test, sif_pre i BD de producció, amb les BD legacy WEB/intranet inventariades per separat.
9. Desplegar una única cadena aprovada DEV → TEST → PRE; producció només amb autorització, còpia/restauració i evidència completa.

## 4. No-go

No executar run-migrations.php contra els entorns de treball ni moure cap migració a main a partir d'aquest inventari sense les proves i els gates descrits a 00-control/06-desplegaments/auditoria-migracions-i-entorns-2026-10-10.md. Les PR obertes poden canviar mentre es revisen; abans d'un release, recalcular el manifest contra SHAs concrets.

**Sense operacions sobre cap servidor o BD remota en aquesta auditoria.**
