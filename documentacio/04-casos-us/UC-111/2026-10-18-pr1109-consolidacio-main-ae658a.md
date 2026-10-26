# UC-111 / PR #1109 — reconciliació selectiva amb main (18/10/2026)

**Abast:** A111-01, alta JASOM i `recent_titulat` atòmics amb intent de staging WEB→PAY, coordinador i processador de remeses, dependència #1018. **Aquesta és una reconciliació de codi, no un merge ni un GO funcional o fiscal.**

## SHA, regla de procedència i vigència

- **Main destí fixat:** `ae658a01e82964281ab362dd01c89dd441b589c4` (arbre `b92484bb39768911e9cd8f47665add766537923d`).
- **Branca #1109 de procedència:** HEAD `2adf0f20acdc78000b103dd493be8c7497e5a3b9` (25 fitxers propis).
- **Ancestre original:** `055e37d75ff5981290f998a5560f0a9eaeb0a670`.
- **Branca d'arxiu immutable de treball:** `archive/uc111-pr1109-before-main-reconcile-2adf0f2-20261018` → HEAD antic, preservada abans del moviment de la PR.
- **Acció:** base_tree=main, transport selectiu de 25 blobs i aquest nou dossier; NO rebase/merge del graf històric antic, NO canviar original/codi-drive. S'evita perdre les millores dels fronts concurrents.

### Justificació de l'adaptació

1. `web/ajax/enviarInscripcio.php` a main **manté** el blob base `1268f890a1018eb9e694fc6420eb4a186c57c9d9`; el candidat #1109 és `642a15ab8c7aae43bb9aa4b19d578d7ecaa49ff8`. La transposició és exacta perquè els deltes de base continuen aplicant sobre els mateixos bytes. El writer manté UC107, preu WEB autoritatiu, USOC, promocions temporals/acumulables i no invoca PAY en la transacció acadèmica.
2. Els **altres 24 paths** eren absents a main i es porten únicament amb els blobs exactes de la PR. Es conserven scripts de diagnòstic SELECT, nou codi de frontera i tests, sense secrets, DDL ni cron.
3. Contrastats **10 dependències compartides** i totes 10 són blob-idèntiques entre merge-base i main: `Uc107EnrollmentWriteScope`, `Uc107EnrollmentReceipt`, `Uc107MysqliEnrollmentMutexStore`, `CourseRegistrationPriceGuard`, `CourseRegistrationPromotionGuard`, `CourseTemporalStackedSnapshotEnrollment`, `CourseTemporalPromotionEnrollment`, `Uc019AffiliateEnrollmentPriceFreeze`, `PublicWebMutationAuthorization` i `web_dev_greenfield_2026-10-10.sql`.
4. `main` manté separada la frontera PAY/SIF; el receptor HMAC i `SifNoviceEnrollmentStageClient` segueixen **en PR #1018**, no són dependències disponibles a main, ni es copien en aquesta PR. #878, #965, #1044 i #915 són altres fronts encara en branques.
5. **DEC-DOC-QUATRE-AMBITS-2026-10-17-01** ja integrada a main: dossier de la UC en documentació de **desenvolupament**, conservar fitxes/UML pendents i històric sense moure en bloc. Governança consultada: `AGENTS.md`, registre i protocol de decisions; `DEC-USOC-JASOM-SALDOS-2026-10-15-01` (grant només després de JASOM totalment cobrat i conciliat), `DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02` (Moodle username→WEB.USUARI per consultar matrícula). **No** deduir d'aquest últim una identitat estable de PERSONA per al dret econòmic, ni fiscalitat d'un preu sense prova immutable.

## Matriu completa de promoció (blobs exactes de la font)

| Ruta | SHA Git blob de #1109 | Acció |
|---|---|---|
| `documentacio/04-casos-us/UC-111/2026-10-17-alta-jasom-atomica-web.md` | `45b8712b5a9a513c7a0c3297fc77470ea3228d0a` | Promoció de blob exacte, sense canvis de codi |
| `documentacio/04-casos-us/UC-111/2026-10-17-intent-stage-outbox-web.md` | `e1f2579056d14179a13aca7bbda7677dd1882ea4` | Promoció de blob exacte, sense canvis de codi |
| `documentacio/04-casos-us/UC-111/2026-10-18-reconciliacio-pr1109-main.md` | `9d1bda3c14db148b9ac0cf843d952a79a5d9fc67` | Històric conservat amb addenda vigent |
| `web/ajax/enviarInscripcio.php` | `642a15ab8c7aae43bb9aa4b19d578d7ecaa49ff8` | Adaptat a main (base blob idèntic), no restauració legacy |
| `web/database/diagnostics/2026_10_17_uc111_jasom_atomic_preflight_readonly.sql` | `5c0326d1c52dfce83cb305867fc96944249e12ca` | Promoció de blob exacte, sense canvis de codi |
| `web/database/diagnostics/2026_10_17_uc111_stage_outbox_readonly.sql` | `caf6b2e1fdcca5278b6f55ac1f551ae1a2c32d00` | Promoció de blob exacte, sense canvis de codi |
| `web/inc/Uc111JasomEnrollmentLink.php` | `6609ca19b23108226edcd7b9670dc3f9f687853a` | Promoció de blob exacte, sense canvis de codi |
| `web/inc/Uc111JasomStageBatchProcessor.php` | `b786afee36c5038fc6edddd45c01479ab42360a6` | Promoció de blob exacte, sense canvis de codi |
| `web/inc/Uc111JasomStageDispatchCoordinator.php` | `e85a4b3ab677c2885dedc1a55c41b359dda46225` | Promoció de blob exacte, sense canvis de codi |
| `web/inc/Uc111JasomStageOutbox.php` | `cda8a850a28842245c9847a65491810953a5e0ea` | Promoció de blob exacte, sense canvis de codi |
| `web/inc/Uc111JasomStageOutboxDelivery.php` | `8a09d5aa0ab2365cf54788e6dac3ef6cf22ff939` | Promoció de blob exacte, sense canvis de codi |
| `web/inc/Uc111JasomStageRecoveryAssessment.php` | `757aae0e404283ec7b715d636790a485f75a1cb5` | Promoció de blob exacte, sense canvis de codi |
| `web/inc/Uc111JasomStageSourceInspector.php` | `7f72f5b0d5be0703a2d807a85881734451268696` | Promoció de blob exacte, sense canvis de codi |
| `web/inc/Uc111JasomStageTrustedContext.php` | `1197bebbb44ce20924fa6738eebdd8032321f811` | Promoció de blob exacte, sense canvis de codi |
| `web/inc/Uc111JasomStageTrustedContextSource.php` | `f8852b4c0c91ae3fb9f39249beafa16c2a00bd04` | Promoció de blob exacte, sense canvis de codi |
| `web/tests/uc111_jasom_atomic_link_fake_mysqli_offline.php` | `7d5ab74a4e9e6d979352cc6231209469bf545dab` | Promoció de blob exacte, sense canvis de codi |
| `web/tests/uc111_jasom_atomic_link_offline.php` | `944644f631769148f4f1159ff3267416b971638a` | Promoció de blob exacte, sense canvis de codi |
| `web/tests/uc111_jasom_dispatch_integrated_fake_mysqli.php` | `6c1dddebe6d698e827e5fcb3cf3084890c7f0416` | Promoció de blob exacte, sense canvis de codi |
| `web/tests/uc111_jasom_stage_batch_fake_mysqli.php` | `507f440b97061c98fd780bdc1c98654cffe7fb08` | Promoció de blob exacte, sense canvis de codi |
| `web/tests/uc111_jasom_stage_dispatcher_offline.php` | `005964a40eacbe6f62a8860fe9d7533d6c0c0f62` | Promoció de blob exacte, sense canvis de codi |
| `web/tests/uc111_jasom_stage_outbox_delivery_fake_mysqli.php` | `3a772b5ff1951356a990d328057c1911bdcdfdb7` | Promoció de blob exacte, sense canvis de codi |
| `web/tests/uc111_jasom_stage_outbox_fake_mysqli.php` | `96b1d78c17e7fdd0e3eb9840d40ed848a6a7ddc2` | Promoció de blob exacte, sense canvis de codi |
| `web/tests/uc111_jasom_stage_outbox_wiring.php` | `60f62ddaba8252e6fd24b57b7184bdaf1ed0256d` | Promoció de blob exacte, sense canvis de codi |
| `web/tests/uc111_jasom_stage_recovery_assessment_offline.php` | `92c07d702848702ca6dacf78f95a6973e7c360cc` | Promoció de blob exacte, sense canvis de codi |
| `web/tests/uc111_jasom_stage_source_fake_mysqli.php` | `1eacf4b2952f392ca8ecef1668495db0c9a4f25e` | Promoció de blob exacte, sense canvis de codi |

## Recorregut i recuperació

- `JASOM + novell`: mutex acadèmic UC107 → preflight InnoDB `inscripcions`, `recent_titulat` i `web_sif_integration_outbox` (forma i claus úniques) abans d'IDPAG/correus; un únic COMMIT WEB vincula inscripció, fila `VALIDAT=0`, outbox `PENDING` i rebut UC107.
- Fora del COMMIT, el nou `Uc111JasomStageBatchProcessor` (sense entrada CLI pública ni scheduler) selecciona fins a 20 pendents elegibles; abans d'enviar res el coordinador exigeix una font autoritativa `Uc111JasomStageTrustedContextSource` (encara absent) i fa el claim CAS, revalidació i transport signat de #1018 (no integrat).
- PAY positiu: tercera relectura de matrícula/identitat/preu abans d'ACK; només `PENDING_VALIDATION` verificat pot marcar `ACKNOWLEDGED`. Timeout, font canviada, resposta incorrecta o ACK incert → `REVIEW_REQUIRED` o PROCESSING bloquejat, sense reenviament cec. El recovery PAY de #1018 només classifica, no activa replays automàtics.
- El staging **no** és concessió promocional ni cobrament. Secretaria #915, custòdia #965/#1044, grant #1046 i altres consumidors romanen independents; la UC completa continua parcial.

## Proves executades i límits

**Revisió estàtica en aquest tall:** 25 paths inventariats amb SHA; 24 inexistents a main, writer main idèntic a l'ancestre; 10 dependències compartides byte-idèntiques; altres fronts no sobreescrits. Comparar després de moure la branca el diff final de la PR i comprovar que main és pare directe.

**PHP 8.4.24 local, `php -n` sobre dos blobs Git exactes** (directori local temporal):
- `Uc111JasomStageBatchProcessor.php` blob `b786afee36c5038fc6edddd45c01479ab42360a6`: lint PASS.
- `uc111_jasom_stage_batch_fake_mysqli.php` blob `507f440b97061c98fd780bdc1c98654cffe7fb08`: lint PASS; **62 PASS / 0 FAIL**.
- És una prova offline de remeses amb `mysqli` simulat, no DB/HMAC/HTTP. Les suites històriques del HEAD anterior conserven procedència però **NO es declaren reexecutades** sobre el nou arbre complet.

**NO EXECUTAT:** lint de l'escriptor WEB complet en aquest tall, suite UC111 completa, MySQL 8/dues sessions, schema físic, HMAC/TLS real, browser, proveïdor d'identitat, fiscalitat, Redsys/AEAT/SMTP, DEV/PRE/PROD, migracions i E2E. Verificar només en entorn aïllat i autoritzat, sense executar un runner que reinicialitzi BD real.

## Pendent de codi i decisió

- [Issue #1173](https://github.com/orgmeriemprismacat-del/verifactu/issues/1173): manca l'adaptador autoritatiu d'identitat de persona única i la foto fiscal congelada a l'alta; no inventar-la de DNI, USER, formulari, hash de cua o tarifes presents.
- Falta l'entrada CLI injectada i autoritzada (el batch processa només si una entrada privada li proporciona coordinador, font i client signat; els dos opt-ins són OFF per defecte), les dependències #1018 i proves d'integració. **No activar cap flag**.
- Revalidar l'estat de les PR propietàries abans d'una integració autoritzada a main. Sense GO fiscal/operatiu, cap SMTP, DDL, migració, FTP, deploy ni merge.

**Estat:** DOCUMENTAT i IMPLEMENTAT en PR #1109; PROVAT: 62 casos offline delimitats; VERIFICAT en entorn: NO; DESPLEGAT: NO; UC-111 completa: NO. L'històric anterior es conserva; **SUPERADA PARCIALMENT per aquest dossier** la fotografia antiga de base i de nombre de commits endarrerits.

**Revalidació addicional del nou main:** el primer candidat amb pare `ad46034fa540eb50013149d2db46b833623e7eac` no es va publicar, perquè `main` avançà abans del moviment protegit de la branca. Els tres commits nous són exclusivament d'índexs i classificació documental (decisió DEC-DOC), sense solapament amb cap dels 25 fitxers de #1109. Aquest dossier descriu el nou pare `ae658a01e82964281ab362dd01c89dd441b589c4`; el candidat anterior va quedar com a objecte Git no referenciat, no com a PR ni desplegament.
