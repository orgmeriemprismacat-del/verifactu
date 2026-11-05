# EXEC-MIGRACIO-TRANSICIONS-CHECK-LAB-2026-10-30-20

**Estat: ACORDADA, 30/10/2026 (Europe/Madrid).** Aprovació expressa de la responsable
al xat de migració #1410: «doncs aplica i continua», després de l'explicació
«que implica fer aquestes substitucions?». L'explicació delimitava l'autorització
a implementar i provar en laboratoris aïllats la proposta versionada a
[`76061595`](https://github.com/orgmeriemprismacat-del/verifactu/blob/76061595d66387fed6041427ac7b5bb67ebd7620/documentacio/05-bases-de-dades/MIGRACIO-SIF-PROPOSTA-TRANSICIONS-CHECK-2026-10-29.md).
No és una autorització d'aplicació a DEV o producció.

## Problema, regla exacta i alternativa

Els SQL canònics substitueixen dues restriccions per ampliar els estats/accions
ja previstos pel codi i decisions existents. Conservar la restricció antiga
impediria els valors nous encara que s'afegís una segona restricció. Es descarta
eliminar les proteccions, modificar dades per fer-les encaixar, saltar fitxers,
editar el ledger o crear un segon runner.

**SUPERADA PARCIALMENT PER aquesta excepció** la prohibició original de DROP,
exclusivament per aquestes set substitucions en laboratoris MySQL8 aïllats:

| Pas original | Taula | Nom exacte | Successor |
| --- | --- | --- | --- |
| 38 | withdrawn_course_debt_authorization | chk_withdrawn_auth_state | 3→6 estats |
| 78 | uc090_postpayment_reviewer_grant | chk_uc090_review_action | 7→8 accions |
| 80 | uc090_postpayment_reviewer_grant | chk_uc090_review_action | 8→11 accions |
| 84 | uc090_postpayment_reviewer_grant | chk_uc090_review_action | 11→12 accions |
| 85 | uc090_postpayment_reviewer_grant | chk_uc090_review_action | 12→13 accions |
| 86 | uc090_postpayment_reviewer_grant | chk_uc090_review_action | 13→14 accions |
| 87 | uc090_postpayment_reviewer_grant | chk_uc090_review_action | 14→15 accions |

Conservar tots els valors previs; DROP+ADD en la mateixa sentència atòmica.
Al38 combinar també la modificació exacta de la columna generated, després
de qualificar el predecessor, les dades i les claus úniques prospectives.
76 repeteix el CHECK del67: només no-op acreditat, sense DROP redundant.
Un CHECK absent, divergent o no enforced és revisió; no és intent recuperable.
L'excepció anterior dels cinc noms de triggers d'EXEC17 es manté delimitada.

## Abast, proteccions i traçabilitat

Només esquemes `migration_lab_*` amb socket/UUID/versió verificats, contenidors
sense xarxa ni ports. Cap SQL, inclòs SELECT, a web_dev,gestio_dev,intra_dev,
sif_dev o producció. Continuen prohibits DROP TABLE,TRUNCATE, altres DROP CHECK,
seeds, GRANT/REVOKE, activació fiscal, cobrament, reemissió/modificació de
factures històriques, nous hashes/AEAT per importació, SMTP, desplegament i merge.

Únic MigrationRunner, lock i ledger canònics. Fonts anteriors immutables;
registre natural només després del postflight físic i de dades complet de cada
fitxer. Preflight SELECT-only, origen del CHECK acreditat pel ledger, represa
després de DDL abans del registre, replay sense treball i divergències en revisió.
No invocar serveis operatius com a diagnòstic estructural.

Es continua la qualificació dels passos intermedis i posteriors, sense confondre
aquesta autorització amb proves superades. Les dues correccions de contracte
UC090 documentades (quatre codis PHP absents i VARCHAR insuficient) s'aborden
dins l'encàrrec de compatibilitat amb el codi existent, sense concedir permisos
ni adoptar funcions alienes d'UC011. La capacitat es corregeix amb una migració
additiva nova; no es reescriuen SQL o SHA històrics.

Fonts funcionals: [deute de baixa](DEC-UC006-BAIXA-DEUTE-ENLLAC-2026-10-12-01.md),
[elecció del pagador UC090](DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01.md).
Normes: [AGENTS](../../AGENTS.md), [protocol](PROTOCOL-DECISIONS-2026-10-11.md).
Execució anterior: [EXEC19](EXEC-MIGRACIO-CREACIONS-COMERCIALS-LAB-2026-10-29-19.md).

**DOCUMENTAT.** IMPLEMENTAT/PROVAT segons el codi i evidències posteriors;
cap VERIFICAT al hosting ni DESPLEGAT. La data 2026-10-29 dels paquets és el
namespace de la release; l'aprovació d'aquesta excepció és del30/10/2026.
