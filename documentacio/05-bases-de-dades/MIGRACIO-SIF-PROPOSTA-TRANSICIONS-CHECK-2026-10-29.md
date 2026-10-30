# SIF — proposta de transicions CHECK limitades al laboratori

**Actualització30/10: ACORDADA per [EXEC20](../../00-control/01-governanca/EXEC-MIGRACIO-TRANSICIONS-CHECK-LAB-2026-10-30-20.md), només laboratori.** [Implementació, proves i límits](MIGRACIO-SIF-TRANSICIONS-CHECK-I-COMPLECIO-ESTRUCTURA-2026-10-30.md). La proposta original següent conserva el seu estat i comprovacions al tall76061595; les frases «no implementada/autoritzada» descriuen aquell antecedent.

## Proposta original al tall76061595

**PROPOSADA; NO AUTORITZADA, NO IMPLEMENTADA NI EXECUTADA.** Aquest document prepara una decisió revisable. No és una ordre d’aplicació ni una petició d’aprovació. La prohibició expressa de DROP/TRUNCATE continua vigent; [EXEC17](../../00-control/01-governanca/EXEC-MIGRACIO-TRANSICIONS-TRIGGERS-LAB-2026-10-29-17.md) només exceptua cinc noms de DROP TRIGGER als passos 15/16/18. No exceptua cap CHECK.

## Excepció exacta proposada

Set substitucions sobre **dos noms exactes**, exclusivament en laboratoris MySQL8 aïllats, acreditats per UUID/socket, amb xarxa desactivada i esquema migration_lab_*. Cap SQL a web_dev,gestio_dev,intra_dev,sif_dev o producció. La proposta no inclou DROP TABLE,TRUNCATE,GRANT/REVOKE, canvi de dades originals, activació fiscal, cobrament, SMTP, desplegament o merge.

| Pas original | Taula / CHECK | Valors predecessor→successor | Valors afegits |
| --- | --- | --- | --- |
| 38 | `withdrawn_course_debt_authorization` / `chk_withdrawn_auth_state` | 3→6 | `LINK_ISSUED`, `REDSYS_PENDING`, `SETTLED` |
| 78 | `uc090_postpayment_reviewer_grant` / `chk_uc090_review_action` | 7→8 | `UC090_RECONCILE_NOTIFICATION` |
| 80 | `uc090_postpayment_reviewer_grant` / `chk_uc090_review_action` | 8→11 | `UC090_AUTHORIZE_FAMILY_FISCAL`, `UC090_EXECUTE_FAMILY_FISCAL`, `UC090_SETTLE_FAMILY_PAYER` |
| 84 | `uc090_postpayment_reviewer_grant` / `chk_uc090_review_action` | 11→12 | `UC090_SETTLE_FAMILY_CREDIT` |
| 85 | `uc090_postpayment_reviewer_grant` / `chk_uc090_review_action` | 12→13 | `UC090_SETTLE_FAMILY_REFUND` |
| 86 | `uc090_postpayment_reviewer_grant` / `chk_uc090_review_action` | 13→14 | `UC090_NOTIFY_FAMILY_PAYER` |
| 87 | `uc090_postpayment_reviewer_grant` / `chk_uc090_review_action` | 14→15 | `UC090_RECONCILE_FAMILY_NOTIFICATION` |

El pas 1 ja disposa de recuperació sense DROP. El 76 repeteix exactament les set accions del CREATE67 actual: la via proposada és **DO0 amb contracte físic complet acreditat**, sense DROP redundant. Un CHECK absent, divergent, no enforced o d’origen desconegut continua en revisió. No s’adopta només pel nom ni s’infereix permís perquè una font futura figuri a la selecció.

## Pas38: atomicitat i dades preexistents

El 37 crea PREPARED_NOT_PAYABLE,CANCELLED,REVIEW_REQUIRED. El 38 afegeix sis columnes nullable: LINK_TOKEN_SHA256,LINK_EXPIRES_AT,UUID_INTENT,DS_ORDER,BILLING_SNAPSHOT_HASH,PAYER_SNAPSHOT_JSON; tres índexs únics de token,intent i ordre; tres estats nous; i la generated ACTIVE_ID_INSC que reserva la inscripció també durant LINK_ISSUED/REDSYS_PENDING. Això no crea un token, DS_ORDER, intenció, factura o cobrament. La història sense actuació runtime conserva NULL als camps nous.

La font38 separa quatre ALTER: ADD columnes/índexs (línies4–13), DROP CHECK (15–16), ADD CHECK (18–22) i MODIFY generated (29–33). MySQL8/InnoDB garanteix atomicitat d’una sentència compatible; no converteix aquestes quatre sentències ni el fitxer amb el ledger en una transacció única. El DROP separat deixa un interval amb CHECK absent. Una interrupció en aquell interval és REVIEW, sense avançar el ledger o reconstruir oportunistament el CHECK.

La transformació tècnica preferida, **encara no implementada ni autoritzada**, conservaria el primer ALTER additiu i combinaria els altres efectes exactes en un fragment tancat:

```sql
-- PROPOSTA NOMÉS; NO EXECUTAR. Cal qualificació i autorització limitades.
ALTER TABLE withdrawn_course_debt_authorization
  DROP CHECK chk_withdrawn_auth_state,
  ADD CONSTRAINT chk_withdrawn_auth_state CHECK (
    STATE IN ('PREPARED_NOT_PAYABLE','LINK_ISSUED','REDSYS_PENDING',
              'SETTLED','CANCELLED','REVIEW_REQUIRED')
  ),
  MODIFY COLUMN ACTIVE_ID_INSC BIGINT GENERATED ALWAYS AS (
    CASE WHEN STATE IN ('PREPARED_NOT_PAYABLE','LINK_ISSUED','REDSYS_PENDING')
      THEN ID_INSC ELSE NULL END
  ) STORED;
```

No es modifica el SQL canònic ni el seu SHA. Cal registrar i provar l’equivalència tècnica i compatibilitat d’aquest fragment a MySQL8.0.40 abans d’incorporar-lo al guard. La referència [MySQL Atomic DDL](https://dev.mysql.com/doc/refman/8.0/en/atomic-ddl.html) descriu garanties per sentència; no és un rebut d’execució local ni un rollback del conjunt de la migració.

Per a files acreditades del predecessor de tres estats, el valor generated antic i nou coincideix. Un estat parcial extern amb CHECK de sis estats però expressió antiga podria canviar cel·les derivades per a LINK_ISSUED/REDSYS_PENDING. Aquest perfil requereix revisió separada i comprovació de duplicats prospectius; no es promet preservació literal de totes les cel·les ni es corregeixen files per fer-lo encaixar.

## UC090: procedència del CHECK i permisos

Els sis ALTER UC090 ja agrupen DROP+ADD en una sola sentència; no s’han de separar. Cada successor conté estrictament totes les accions prèvies. Els CREATE/ALTER adjacents dels fitxers80/84–87 també han de completar totes les postcondicions abans del registre. No es creen files de grant, contactes, eleccions o resultats. Ampliar els codis acceptats per una columna no concedeix permisos a cap actor.

El guard haurà d’acreditar el darrer productor registrat i el primer pendent contigu. El postflight d’un pas antic només podrà admetre un successor quan el ledger canònic acrediti la transició. La presència d’un nom futur a la selecció no autoritza adoptar el seu CHECK. La via continua essent MigrationRunner amb el mateix lock/ledger; sense taules d’intents alternatives ni reparació manual del registre.

## Contractes i proves que falten

Preflight SELECT-only: target aïllat i versions/UUID/socket, SHA originals/runtime, selecció contigua i ledger conservat; engine i charset/collation; totes les columnes/ordre/defaults/EXTRA/generated; índexs/unique/prefixos/visibilitat; FK i pares; CHECK exacte/enforced i col·lisions a tot l’esquema; visibilitat de triggers i absència qualificada. Contrast de dades amb els predicats predecessor/successor i de duplicats prospectius de generated/token/intent/order. Divergència: revisió sense UPDATE,DELETE,REPLACE,IGNORE o desactivació de restriccions.

Després de cada fragment: revalidació del context, postflight físic i de dades, registre natural només després de completar el fitxer. DDL complet abans del registre: represa per equivalència completa. Replay exacte: DO0, zero DDL i zero registres nous. CHECK absent després del DROP antic: revisió, sense presumir un intent autoritzat. No invocar serveis runtime de permisos, liquidació, deute o notificació com a preflight.

**Les set substitucions no s’han executat ni provat en MySQL en aquesta proposta.** Falten proves de cada predecessor→successor; només els dos noms permesos;76 sense DROP; dades/ledger/counters preservats; interrupció després del DDL abans del registre; error induït dins ALTER amb predecessor intacte; col·lisions, clauses divergents/NOT ENFORCED, perfils parcials no suportats, duplicats i targets protegits rebutjats abans de connexió. El límit38 continua rebutjat mentre aquests treballs i l’autorització no estiguin resolts. També falta qualificar tots els passos intermedis abans de poder provar el prefix88.

## Dos defectes UC090 independents de l’excepció DROP

L’observació contrastada de main `bb95be488c51ab96be01252af434f083fad696b6` i la font de #1410 coincideixen en els cinc blobs següents. [#1295](https://github.com/orgmeriemprismacat-del/verifactu/pull/1295) consta fusionada a [`114f744b19020754465f27495a38a13b940c0ad1`](https://github.com/orgmeriemprismacat-del/verifactu/commit/114f744b19020754465f27495a38a13b940c0ad1); no és una UC globalment absent de main. El [dossier UC090 vigent](../../documentacio/04-casos-us/UC-090/README.md) i els tancaments41/42 separen integració i activació. Les notes antigues de DRAFT es conserven com a història.

| Font PHP observada | Git blob | Contracte incompatible |
| --- | --- | --- |
| [LateDiscountPostpaymentCaseAccess](../../sif/src/Service/LateDiscountPostpaymentCaseAccess.php) | `2e938a0ddf4afb27207b76967a2f2bdec9c7a5f4` | 11 accions; constructor rebutja les quatre següents |
| [LateDiscountFamilyCreditSettlementService](../../sif/src/Service/LateDiscountFamilyCreditSettlementService.php) | `f2ac236a71572bdac916bf9ef01a676d12ccc3c7` | `UC090_SETTLE_FAMILY_CREDIT` a la línia97 |
| [LateDiscountFamilyAttestedRefundSettlementService](../../sif/src/Service/LateDiscountFamilyAttestedRefundSettlementService.php) | `232a9259564f16bc233be6c90ab42a54b04cf3f4` | `UC090_SETTLE_FAMILY_REFUND` a la línia80 |
| [LateDiscountFamilyNotificationContactService](../../sif/src/Service/LateDiscountFamilyNotificationContactService.php) | `b3ec7c7da082c491ef8da11f78a59184281f5773` | `UC090_NOTIFY_FAMILY_PAYER` a la línia83 |
| [LateDiscountFamilyNotificationReconciliationService](../../sif/src/Service/LateDiscountFamilyNotificationReconciliationService.php) | `a089adcb6c7fcc7fc7a7f7f0e25457213de7c49a` | `UC090_RECONCILE_FAMILY_NOTIFICATION` a la línia73 |

El constructor LateDiscountPostpaymentCaseAccess rebutja aquests quatre codis abans de SQL: `UC090 approval action not configured.` **S’ha executat realment el constructor de producció en PHP8.4.27, sense connexió/socket/credencials de BD ni serveis de negoci: cinc casos, una acció existent acceptada i les quatre exclusions reproduïdes.** No són quatre recorreguts de negoci correctes ni una suite UC090 completa. Les onze accions de l’allowlist són un recompte estàtic; només una s’ha instanciat com a baseline. Es conserva separada la primera fallada del harness.

El segon defecte és de capacitat. El CREATE67 defineix ACTION_CODE VARCHAR(30) NOT NULL; el CHECK87 incorpora `UC090_RECONCILE_FAMILY_NOTIFICATION`, de 35 caràcters. Les 146 migracions revisades no eixamplen posteriorment aquest camp. Les fonts exactes67/87 observades a main coincideixen amb els SQL canònics locals. Amb SQL mode estricte, VARCHAR(30) no pot allotjar aquest codi. **No s’ha fet INSERT de prova ni es reclama un error MySQL reproduït.** Ampliar el CHECK o reparar només l’allowlist no resol la capacitat.

Són dos defectes concrets de contracte codi/DDL. No s’han de reclassificar com a mera QA de hosting pendent a #1403. Les proves històriques UC090 conserven els seus blobs i abast; no es declaren coberts aquests cinc casos del constructor.

## Correcció mínima proposada, coordinada amb UC090

Afegir exclusivament els quatre codis existents a ACTIONS fins a 15, conservant els onze anteriors, codis desconeguts rebutjats, rols fiables, grant viu per REQUEST_ID+ACTOR_ID+ACTION_CODE, caducitat/revocació, comprovacions de font/empremta i transacció. Sense wildcard, bypass, autogrant o segon authorizer. **No s’ha modificat l’allowlist PHP ni cap consumidor de negoci.**

Preparar una migració additiva nova, posterior al fitxer88, que eixampli només ACTION_CODE a VARCHAR(64) NOT NULL amb utf8mb4/utf8mb4_unicode_ci exactes i preservi cel·les, ordre, PK,índexs,FK,CHECKs i altres atributs.64 és una elecció tècnica de capacitat proposada; el mínim literal necessari és 35. No amplia l’allowlist funcional. **Aquest SQL no està creat ni implementat:** es mantenen les 146 fonts i el binding actuals, sense alterar retrospectivament67/87 o editar hashes/ledger a mà. Incorporar-lo requerirà regenerar els plans i evidències des de les fonts i provar l’eixamplament abans de provisionar aquell codi.

La correcció necessitaria regressions de les quinze accions exactes, codis desconeguts/rols invàlids, els quatre consumidors amb authorizer real i els gates de grant absent/revocat/caducat o actor/REQUEST_ID aliens, més la migració de capacitat en laboratori amb preservació/interrupció/replay. Cap prova del constructor permet afirmar banc, SMTP, hosting o flux econòmic complet.

## Fonts canòniques pinades de la proposta

| Pas | Font | SHA256 del codi SQL |
| --- | --- | --- |
| 1 | [2026_10_02_000033_allow_usoc_course_change_execution](../../sif/database/migrations/2026_10_02_000033_allow_usoc_course_change_execution.sql) | `6c01df85fc7fdf755b22ebf37cbf76e1f4f2f3d4571816e456df71f792fca980` |
| 37 | [2026_10_12_000012_add_withdrawn_course_debt_authorization](../../sif/database/migrations/2026_10_12_000012_add_withdrawn_course_debt_authorization.sql) | `1074b0d1384f557ac36f01fc990f3026c82bcb4c2fc707370ebfc56e186ae3b2` |
| 38 | [2026_10_12_000013_withdrawn_debt_restricted_pay_link](../../sif/database/migrations/2026_10_12_000013_withdrawn_debt_restricted_pay_link.sql) | `68e87360efb93afb4cd0b0468095fe760f300753a95c370a20fc9abca61d1a9c` |
| 67 | [2026_10_27_000095_uc090_commercial_authorities](../../sif/database/migrations/2026_10_27_000095_uc090_commercial_authorities.sql) | `cff14eed7fd3ce8bd202b4e51e5ae727fb1b7f73bd5dc8859ae63462bf4c2054` |
| 76 | [2026_10_27_000104_uc090_refund_review_grant](../../sif/database/migrations/2026_10_27_000104_uc090_refund_review_grant.sql) | `728f6427c02e909ea232ed52f7fc658f43b3fe3c1b9a8c430617f9abd143fe0f` |
| 78 | [2026_10_28_000105_uc090_notification_recovery_grant](../../sif/database/migrations/2026_10_28_000105_uc090_notification_recovery_grant.sql) | `60cd8b7c41562a66c9e05ef4c962cbebd7c8fbf89aabb33ce7c8c10b6b0ec9ef` |
| 80 | [2026_10_28_000107_uc090_family_fiscal_allocation](../../sif/database/migrations/2026_10_28_000107_uc090_family_fiscal_allocation.sql) | `03a448e704be0401eb2a4f0c143d18cf6925ff64f3aaf030754cc367689fded2` |
| 84 | [2026_10_28_000111_uc090_family_credit_settlement](../../sif/database/migrations/2026_10_28_000111_uc090_family_credit_settlement.sql) | `8635c5a7b0ad18db08a712ac215c88adfbf5f96c957841eda81f64cf94df5dd9` |
| 85 | [2026_10_28_000112_uc090_family_refund_attestation](../../sif/database/migrations/2026_10_28_000112_uc090_family_refund_attestation.sql) | `ee865d2b80883137a27e40de109d75b64531484ea115ff71b0d76f1acc40da3e` |
| 86 | [2026_10_28_000113_uc090_family_notification_contact](../../sif/database/migrations/2026_10_28_000113_uc090_family_notification_contact.sql) | `827c96d10c3ddca98346ed0ee3525eeb7879a1470b74301b1630d6618c4e71ff` |
| 87 | [2026_10_28_000114_uc090_family_notification_reconciliation](../../sif/database/migrations/2026_10_28_000114_uc090_family_notification_reconciliation.sql) | `6f4a53debc3b918d5ceffa26b1fb36b376efd0c69a41051e407b39ab52785943` |

Autoritat funcional: [deute i autorització separats](../../00-control/01-governanca/DEC-UC006-BAIXA-DEUTE-ENLLAC-2026-10-12-01.md) i [elecció del pagador UC090](../../00-control/01-governanca/DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01.md). El registre conté EXEC-UC090-DESENV-COMPLET-INTEGRACIO-2026-10-28-01 i EXEC-UC090-MAIN-VERIFICAT-2026-10-28-01; aquests acords no concedeixen permisos a persones concretes ni autoritzen aquestes transicions de laboratori. [AGENTS](../../AGENTS.md) i el [protocol de decisions](../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md) exigeixen registrar una eventual aprovació abans o amb la implementació.

Aquest document conté fonts de codi/DDL i resultats agregats, sense dumps, files personals, secrets o fingerprints de dades. El [tram27–37](MIGRACIO-SIF-CREACIONS-COMERCIALS-LAB-2026-10-29.md) continua sent preparació local; cap aplicació real ni activació queda acreditada aquí.
