# UC-107 · Preflight del journal UC-106 i reserva atòmica de rebuts PACK/GRUP

**Increment executable de 16/10/2026.** Font revalidada:
`main@d86dbe48e24dc3156296b071f99cc0354ad4f418` (després de
les fusions de #1008 i #1011). Candidata independent:
`fix/uc107-preflight-batch-schema-20261016`.

**No crea una nova regla funcional:** continua vigent
[DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01](../../../00-control/01-governanca/DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01.md):
DNI/CURS/ANY/MES, `INSC CURS` 0/1, impagats inclosos, sense caducitat
acadèmica automàtica. Tampoc substitueix
[DEC-UC107-CONFIRMATION-V2-2026-10-16-02](../../../00-control/01-governanca/DEC-UC107-CONFIRMATION-V2-2026-10-16-02.md),
que manté el rebuig dels tokens V1 als lectors privats CURS/TALLER.

## Incidències corregides per aquest lot

### 1. Una dependència del journal UC-106 es comprovava massa tard

`web/inc/Uc107EnrollmentReceipt.php` verificava que `inscripcions` i
`uc107_enrollment_receipt` fossin InnoDB a `begin()`. Els tres escriptors
CURS/USOC/TALLER després feien `receipt->start()` (autocommit, durable)
**abans** de `Uc107EnrollmentWriteScope::startJournal()` (journal UC-106
via una connexió WEB independent). Si faltava
`course_enrollment_attempt_journal` o no era InnoDB, es podia deixar
`uc107_enrollment_receipt.STATUS=STARTED` sense IDPAG ni correu.
El següent intent requeria reconciliació operativa innecessària.

**Adaptació:** per canals individuals `CURS`, `USOC`, `TALLER`, el
preflight de `begin()` consulta els motors de **tres taules**, no dues.
Manca o motor no InnoDB = fallada tancada
`UC107_JOURNAL_SCHEMA_REQUIRED`/`UC107_INNODB_REQUIRED` abans de reclamar
el rebut, reservar IDPAG o enviar SMTP. PACK/GRUP mantenen el requisit
separat de dues taules: depenen del journal propi de producte.

Aquest preflight no certifica credencials/connexió independent de UC-106,
ni equival a aplicar les dues migracions WEB pendents. Qualsevol error
posterior al preflight continua generant resultat incert i no un reintent cec.

### 2. Reserva parcial en rebuts de lot

`Uc107EnrollmentBatchScope::startReceipts()` inseria els rebuts
`STARTED` un per un. Si fallava el component N, els N-1 anteriors
continuaven guardats en autocommit, encara que no hi hagués IDPAG,
transacció de matrícula o SMTP.

**Adaptació:** `Uc107EnrollmentReceipt::startBatch()` comprova tots els
components sota els locks acadèmics, exigeix canal PACK/GRUP homogeni i
**la mateixa connexió mysqli**, i executa **un únic INSERT multi-row**
sense `IGNORE`, `ON DUPLICATE` ni transacció de negoci nova. La
sentència InnoDB és atòmica: o tots els `STARTED`, o cap. La inserció
segueix sent durable abans d'IDPAG/SMTP, i els rebuts `ID_RESERVED` i
`COMMITTED` es continuen actualitzant en els punts previs al COMMIT de
matrícula i del producte. No es canvien els journals/replay de PACK/GRUP,
la IDPAG compartida legítima ni els imports/preus.

Les fallades un cop s'ha reservat IDPAG o enviat SMTP **continuen
requèrint revisió**, mai un reenviament o segona matrícula automàtics.

### 3. Aïllament de schema del batch abans de confirmar

`Uc107EnrollmentBatchScope::assertOwned()` comprova també que
`store->databaseScope()` encara coincideix amb la BD WEB fixada en
`begin()`, a més de comprovar cada lock. Un canvi de BD en la connexió
abans d'IDPAG, durant el lot o abans d'ack `COMMIT` falla amb
`UC107_DATABASE_SCOPE_CHANGED` en lloc de reconèixer un resultat
del schema equivocat. No es desplaça el mutex a SIF/PAY.

## Procedència del canvi i classificació

| Fitxer | Base main (blob) | Classificació |
| --- | --- | --- |
| `web/inc/Uc107EnrollmentReceipt.php` | `1ffeb11115573956500de39404a73e8adad446cb` | **Adaptat**: preflight per canal i multirow INSERT atòmic |
| `web/inc/Uc107EnrollmentBatchScope.php` | `e0547f11f2ebf26082f4b528f920f6b2d669b374` | **Adaptat**: mateixa BD i `startBatch()` |
| `web/tests/fixtures/uc107_receipt_mysqli_model.php` | `d51ceb5fba2d556690ae466bab03f3db2c1e87b4` | **Adaptat**: model de tres taules per individus i INSERT atòmic, fallada injectada |
| `web/tests/uc107_attempt_receipt_offline_test.php` | `fc398d66e1d85c534b659af2a55a9cd6550120d0` | **Adaptat**: expectativa per journal UC106 absent |
| `web/tests/uc107_writer_scope_offline_test.php` | `42c2e1bebd762ff91d7ac858023db29ba88355b8` | **Adaptat**: canvi de schema en batch |
| `web/tests/uc107_batch_receipt_offline_test.php` | `510a8591e4d05e654b62ef399e84a2a184d88003` | **Adaptat**: fallada del segon component sense primer STARTED orfe |

`web/ajax/enviarInscripcio*.php`, `web/DescompteGrup.php`,
`web/ajax/enviarInscripcioPack.php`, `sif/`, `original/`,
`codi-drive/` i `sif/config/pay-domain-deployment.json`:
**ja consolidats per #1008/#1011 o no tocats en aquest increment**.
No s'encavalca amb #1000 (preu CJ amb pricing OFF), #1012 (UC-106),
#976 (UC-016 SIF GRUP) ni amb els escriptors REGAL/AMICS aparcats.

## Proves preparades i requisits posteriors

- **Revisió estàtica:** codi, ordre de la nova operació i dependències
  revisats contra els blobs fixats. El canvi no exigeix flags ni nous DDL.
- **Proves preparades, NO EXECUTADES ara per ajornament exprés:**
  `php web/tests/uc107_attempt_receipt_offline_test.php`,
  `php web/tests/uc107_batch_receipt_offline_test.php`,
  `php web/tests/uc107_writer_scope_offline_test.php`. Inclouen
  simulació sense MySQL real; executar-les al tall final acordat.
- **NO EXECUTAT:** PHP lint natiu, MySQL dues sessions, HTTP,
  cookies/fragment PAY, SMTP, Redsys sandbox, AEAT, E2E, CI verd,
  aplicació de migracions, proveïment WEB-DEV/PRE o desplegament.
  Les 17 `UC107-FIN-01..17` continuen a
  [PROVES-DIFERIDES-FINAL-DESENVOLUPAMENT.md](../../05-proves-i-evidencies/UC-107/PROVES-DIFERIDES-FINAL-DESENVOLUPAMENT.md).

**Límits de la UC global:** el core consolidat per #1008/#1011 i aquest
enduriment no equivalen a PAY/WEB desplegats. Recuperació autenticada
d'enllaços V1 històrics, validació operativa dels esquemes, preu TALLER,
conveni USOC i els fronts REGAL/AMICS apartats es mantenen separats.
**No merge automàtic ni GO de producció** per aquest dossier.

## Nota postintegració — 16/10/2026

La [PR #1024](https://github.com/orgmeriemprismacat-del/verifactu/pull/1024)
**s'ha fusionat a `main`** amb merge
`d457be972dbef5c3a3f210e652a7c494d8e2f3ca`.
Els vuit fitxers s'han rellegit en el nou main i els seus blobs
coincideixen exactament amb el head
`9e67d369a20bbbe40424726a9f063e8615d135d7` (8/8).

Aquesta nota **SUPERADA PARCIALMENT PER #1024** la qualificació
històrica «només candidata en branca». No acredita proves executades,
configuració física de hosting, migracions WEB aplicades, DDL, FTP,
flags ni desplegament. Continuen expressament ajornades les 17
proves UC107-FIN; codi integrat no és un GO operatiu.
