# Revalidació dels bloquejos residuals — 12/10/2026

DEC-PR-HYGIENE-2026-10-12-01; encàrrec «revisa aquests bloquejos residuals doncs».
Base main 498b3c17bb8e5c0a0bb907cab3bbc03c1c7a2188; sis candidates obertes rellegides per contingut, no només per descripció.
Aquest dossier afina l'auditoria anterior: tres candidates requereixen correccions de codi addicionals, no només proves. No s'ha fusionat ni activat codi funcional en aquesta revisió.

## Troballes prioritàries abans de merge
### R234-A · Vincle d'actor incomplet
GroupParticipantChangeExecutionRepository::assertSameCommand compara set camps de la comanda però no ACTOR_ID. Els camins de replay dels coordinadors ADD/REMOVE tampoc comparen actor abans de retornar/reprendre el pla existent.
Reproducció real en PHP 8.3.6 amb el repo font: Reflection invoca assertSameCommand amb journal ACTOR_ID=actor-A i input actor-B, tots els altres camps iguals; no es produeix conflicte.
Conseqüència: un actor pot reutilitzar una clau d'un altre si té els altres camps. Cal vincular actor al contracte idempotent a repo i a tots dos coordinadors; definir transferència supervisada separadament si mai s'aprova.
No s'afirma explotació en producció: confirm remot no exposat.

### R234-B · Pas IN_PROGRESS sense titularitat
beginStep retorna el pas existent IN_PROGRESS, sense token/lease/claim nou. GroupParticipantAdditionCoordinator::runStep només omet l'operació si COMPLETED; altrament invoca academic/supplemental.
Reproducció amb mètode real i PDO fixture: dues crides beginStep sobre el mateix IN_PROGRESS tornen la fila; s'han fet només dos SELECT i cap claim.
Això demostra el camí de codi, no una carrera MySQL executada. Cal claim exclusiu, política d'interrupció/efecte incert i idempotència autoritativa del gateway abans d'activar.

### R320-A · Regressió respecte main
MigrationRunner font reemplaça expectedSchema() sense preservar l'excepció canònica de reconciliation_run/item (baseline setembre). inspect() font no conté els controls actuals de tipus/nullabilitat, FK ni índexs únics canònics de TPV.
Markers actuals presents a main i absents del candidat: reconciliation_run_canonical_unique_keys, reconciliation_item_canonical_unique_key, reconciliation_item_canonical_foreign_keys, _canonical_types.
Cal reconciliar el runner amb tots aquests controls; els guards UC010 ja fusionats no els substitueixen. No importar el runner font en bloc.

### R759-A · Preflight i repo discrepen sobre esquema correcte
preflight filtra la primera columna abans del COUNT. Un índex únic compost (ACTIVE_ID_INSC, REQUEST_ID) té primera fila coincident i count=1, tot i que no assegura unicitat només per inscripció. Tampoc es valida STORED GENERATED ni la CASE.
El repo font sí exigeix exactament una fila d'índex i expressió canònica. Cal compartir/alinear inspector i proves de l'índex compost/columna ordinary/expressió incorrecta abans de classificar migració aplicada.
El preflight no autoritza DDL (authorized_to_execute_migration=false), cosa que limita el risc immediat.
Replays existents precedeixen assertSerializationReady: l'autorització de peticions REQUESTED antigues sense índex és un punt addicional de reconciliació, especialment si hi ha duplicats preexistents. No s'ha reproduït amb MySQL.

## Matriu residual actual
| PR | Codi real pendent | Decisió pendent | Validació/operació pendent |
| --- | --- | --- | --- |
| #223 | Reconciliador supervisat i checkpoints per efecte; integració amb nucli actual/locks d'altres canals | No s'inventa autorització de replay d'efectes fiscals incerts | Segon pagador, dues sessions, crash injection |
| #234 | R234-A/B; gateway ADD i connexió REMOVE a engine canònic (ara WAITING_EXTERNAL) | Repricing global separat quan pertoqui | MySQL, gateway acadèmic i multifactura |
| #271 | Productors/consumidors GP2, URLs PrismaPayUrls i proves sense GTM; helpers ja main | TTL real, reemissió, allowlist/cutoff legacy | Cookie/303/navegador, migració d'enllaços, Redsys |
| #320 | R320-A; reconciliar runner/seed ledger/versionservice/12 SQL conjuntament | No nova regla funcional deduïda | Historial físic #597, MySQL, escriptors aturats durant DDL |
| #390 | Writer+journal+preclaim+sender connectats; guard de To ja existeix | Autorització del transport/recipient resolution quan sigui concreta | MySQL, SMTP auditat, timeout/incertesa, #311/#755 |
| #759 | R759-A i revisió de replays REQUESTED preexistents | Reconciliació justificada de duplicats si se'n detecten | Índex físic, DDL amb escriptors aturats, cursa MySQL |

## Bloquejos que no s'han de repetir com a absència de codi
- #223 ja té orquestrador, GET_LOCK i marca FISCAL_EXECUTING; manca recuperació supervisada completa.
- #234 ja té pont canònic amb imports exactes i UC-74 integrat via #764; manca el circuit operatiu.
- #271 ja té tres helpers GP2 canònics i proves OpenSSL integrats via #763; no productors connectats.
- #320 ja té guards/inspector SELECT-only via #760; no migrador complet reconciliat.
- #390 ja té handler incondicionalment 503 via #762 i guard candidat de To-address; no sender acreditat.
- #759 ja té guard físic abans de petició nova; no equival a preflight coherent ni proves MySQL.

## Evidència i límits
PHP 8.3.6 CLI, mètodes reals de #234, PDO de prova sense connexió: sortida
```text
CONFIRMED: assertSameCommand accepts actor-B against actor-A journal
CONFIRMED: beginStep returns existing IN_PROGRESS twice with only SELECT, no ownership claim
```
Aquesta execució confirma defectes; no és una suite de regressió PASS ni carrera de dues connexions.
R320-A/R759-A: contrast estàtic dels blobs/consultes. Cap DDL, BD, SMTP, hosting ni E2E executats.
Sis PR continuen obertes; les fonts històriques es mantenen preservades. Bloquejos anotats també en les descripcions.

## Fonts exactes
- 223:sif/src/Service/UsocCourseChangeExecutionService.php: f4be57bd0de2192514b9344a437077b196b9f3f5.
- 223:sif/src/Repository/UsocLifecycleExecutionRepository.php: 0ed0d3e1ccbd9915d072b0ec84e5846800e6c927.
- 234:sif/src/Service/GroupParticipantAdditionCoordinator.php: 4c956fa20a9b787ad04caadb2b2eda5fff55a100.
- 234:sif/src/Service/GroupParticipantRemovalCoordinator.php: 34fb0fd5575adedb1e8996a7c235d1e88f10f317.
- 234:sif/src/Contract/GroupParticipantAcademicGatewayInterface.php: e111b9776aa366155e23efe17d7e1d86f45903cc.
- 271:codi-drive/web-actual/DescompteGrup.php: 1f3398d967301763147f083633433f85a1e9b9bb.
- 271:sif/tests/Integration/GroupedPaymentAccessTokenBoundaryTest.php: 278904d1269169194c7ee6b7098e692fc6243998.
- 320:sif/src/Database/MigrationRunner.php: 00f2093610a5779aa8a8c7f054a0a23f17f32f82.
- 320:sif/database/migrations/2026_10_08_000011_normalize_uc010_legacy_active_lock.sql: 47e6b127121494df3956ccd99434f79c3360c4b7.
- 390:sif/src/Service/NotificationOutboxDeliveryService.php: 99dbf76ff298bbc9f2755ce60115a6f4b1b18e48.
- 390:sif/src/Service/NoviceSecretarySmtpRecipientGuard.php: 6fde0f098d09344a02113aada0b1c96a2ecb2634.
- 759:sif/src/Repository/UsocValidationDecisionRepository.php: a3879d486361b68704e554ba223802dda5816068.
- 759:sif/src/Service/UsocValidationDecisionService.php: e183adca94e3e92f26251b83835a654424f5bc56.
- 759:sif/scripts/preflight-usoc-validation-serialization.php: 6844f2aa5c5b905e6255197603189fd696e50eec.
- GroupParticipantChangeExecutionRepository #234: 79db3bc27ba538b5cfaa436d06e7e22d0b2c76cc.
- MigrationRunner main: e1485e75e7f55318acb3a53bd981bf949bac5434.
- #223 head 749c1789aad748f538d1272572474075b14bb489.
- #234 head 1ca494262ccbde03eaeecc080ea84a8ed029a4c6.
- #271 head 9844c88b40909f9b4ae64872cf2a97f93e8a5461.
- #320 head 4fe00f3d81189c988c98003b0e4e0337d3e6744f.
- #390 head ed88cd6f8c296cfd79bcb0a7556479506cc09f17.
- #759 head 2a0e9457f851786cfd0c17afe8ec7e48b330f24e.
