# UC-111 — Revalidació sobre main i guard estricte de VALIDAT (16/10/2026)

**Abast i tall verificats.** `main@d86dbe48e24dc3156296b071f99cc0354ad4f418`. Àmbit: UC-111 A111-01…12 i únicament les dependències del recorregut JASOM. Aquest document registra evidència nova i no revalida globalment els dossiers del 09/10. No és un GO d'entorn, ni certifica desplegament. Sense modificacions a `original/`, `codi-drive/` ni `main` en aquesta branca.

## Regla vigent, fonts i resultat

- Regla **ACORDADA**: `DEC-USOC-JASOM-SALDOS-2026-10-15-01`, a `00-control/01-governanca/`: secretaria aprova/denega sense concedir saldo; dret promocional nominatiu únic només amb JASOM íntegrament cobrat i conciliat; parcialment consumible, vigència preservada i **codi no obligatori**. El benefici del destí no és un cobrament bancari. Validació fiscal d'entorn separada.
- Font de la decisió manual: `WEB.recent_titulat.VALIDAT`, de JASOM real i **una única fila**. Els valors canònics són `0` pendent, `1` aprovat, `2` denegat. PDO pot retornar `0/1/2` com `int` o `string`. No admetre `NULL`, booleans, floats, zeros no canònics, notació científica ni cadenes corruptes com a decisions.
- **Defecte nou independent A111-01/A111-03:** `(int) $raw` a cinc lectors SIF (quatre serveis i un repositori) podia transformar `NULL/false/'x'` en `0`, o `'1junk'` en `1`. Es corregeix amb `NovicePromotionLegacyStatus::fromDatabase()` i fallada tancada 409; no canvia l'acceptació de valors legítims.
- Font històrica: `original/web/ajax/enviarImatgeSocRecentTitulat.php` blob `7be648bf...`, `codi-drive/web-actual/ajax/enviarImatgeSocRecentTitulat.php` i `web/ajax/enviarImatgeSocRecentTitulat.php` blob **igual** `5719ff2b...` a main. La igualtat entre codi-drive i main **no** el fa segur; PR #878 el posa en quarantena.
- La funció de secretaria en main segueix **503 incondicional abans de qualsevol include**, blob `b65a832d...`; l'origen `codi-drive/intranet-actual/ajax/alumnes/sendMsgValidatProfessorNovell.php` és `98c90c8f...`, però no és substitut executable. Els claims de dossiers antics sobre aquest handler queden **SUPERATS PER** #762/#900 quant a runtime; l'històric es conserva.

## Traça real dels dotze passos (no confondre classe present amb caller connectat)

| Acció | Entrada → servei / persistència | Estat i recuperació |
| --- | --- | --- |
| A111-01 Alta JASOM | `web/ajax/enviarInscripcio.php` → `inscripcions/recent_titulat`; stager `NovicePromotionEnrollmentStager` → `commercial_operation/discount_validation` | Stager integrat, **caller real i snapshot de preu autoritatiu no acreditats**; el guard brut és aquest lot. Sense staging no s'ha de fabricar l'origen des d'un callback |
| A111-02 Justificant | `web/ajax/enviarImatgeSocRecentTitulat.php` → còpia pública legacy; `NovicePromotionEvidenceService` → `discount_evidence` + storage privat | Pont segur absent/no verificat; **PR #878** quarantena, **#965** MIME/custòdia immutable, ambdues DRAFT. No reactivar el pujat antic |
| A111-03 Secretaria | `intranet/js/alumnes-validar-descomptes.js` → POST `sendMsgValidatProfessorNovell.php` → writer WEB/journal SIF/projector/outbox | **503 actiu a main**, sense mutació ni email. #915 (preclaim i checkpoints) i #878 (validacions) pendents, diferents de la correcció pura de lector SIF aquí |
| A111-04 Concessió | `NovicePromotionInvoiceLinkService`, `GrantService`, `GrantReconciler` → `factura/fact_rels/payment_allocation/novice_promotion_grant/commercial_entitlement` | Al servidor exigeix factures íntegres pagades i import conciliat, participant i aprovació; replays aprofiten dret únic, sense saldo prematur. CLI conciliador només TEST, no se n'acredita worker PROD |
| A111-05 Codi compatible | `CodePreparationService` → outbox xifrada; `PrivateMailWorker` | Opcional per decisió 15/10. Transport real, seguretat dels destinataris i reintents SMTP requereixen comprovació; no exposar token |
| A111-06 Consum | `NovicePromotionRedemptionService` → application/ledger | Consum/reserva de promoció nominativa, no CHARGE; connector WEB de destí i concurrència E2E no acreditats |
| A111-07 Canvi | `NovicePromotionCourseTransferReviewService` i confirmadors → transferències | Polítiques presents; caller intranet i fiscalitat de canvi E2E no acreditats |
| A111-08 Baixa derivada | `NovicePromotionDerivedBalanceActivationService` + reviews → derived_balance | Sense conversió automàtica a diners; cal revisar causa, traça i rectificativa |
| A111-09 Consum derivat | `NovicePromotionDerivedBalanceRedemptionService` → derived_application | No duplicar consum ni caducitat; E2E del destí pendent |
| A111-10 Procedència | `NovicePromotionLineageSnapshotService` → snapshot d'events/aplicacions | Lectura/auditoria existent; enllaç real dels canals pendent |
| A111-11 Review refund JASOM | `NovicePromotionRootRefundReviewService` → review/freeze | Bloquejar noves aplicacions mentre es determina recuperació; no executar reemborsament automàtic |
| A111-12 Refund/recovery | `NovicePromotionRootRefundExecutionService` i serveis de recovery | Evidència externa, fiscalitat i verificació de recuperació pendents |

## Incidència independent localitzada durant la traça: alta WEB no atòmica (P0, no implementada aquí)

A `web/ajax/enviarInscripcio.php` del main revisat, el **COMMIT d'`inscripcions` es fa a la línia 872** i l'`INSERT INTO recent_titulat (ID_INSC)` ve **després, línies 880–887**, sense comprovar `$stmt2->execute()`. Si aquesta segona inserció falla, queda una matrícula JASOM amb petició `novell` però sense fila pendent; l'stager SIF rebutja l'origen i la secretaria no pot processar-lo. En aquesta ruta WEB tampoc s'observa cap crida directa a `NovicePromotionEnrollmentStager::stage`.

**Dependència i prova requerida:** la correcció ha d'anar coordinada amb els propietaris de matrícula WEB/UC-107 (PR #937 fusionada i altres fronts actius), mantenint el mutex i la reserva comercial: inserir `recent_titulat` dins la mateixa transacció, comprovar `execute/affected rows`, garantir idempotència a reintents i generar un staging durable amb identitat i preu autoritatius després del COMMIT. Provar fallada de la segona inserció + retry i una matrícula JASOM confirmada; el resultat esperat és cap confirmació òrfena i una única operació SIF. **No es toca `web/ajax/enviarInscripcio.php` en aquest lot**, perquè comparteix àmbit amb altres PR de matrícula; no s'inventa una crida SIF sense contracte d'identitat i snapshot aprovat.

## Inventari de codi i procedència d'aquest lot

| Fitxer | Blob main d'origen | Classificació |
| --- | --- | --- |
| `sif/src/Service/NovicePromotionEnrollmentStager.php` | `e922a0f4` | **ADAPTAT**: validació estricta pendent JASOM; conserva transaccions i preus |
| `sif/src/Service/NovicePromotionSecretaryDecisionProjector.php` | `4d560e66` | **ADAPTAT**: rebuig abans d'aprovar/denegar i snapshot íntegre |
| `sif/src/Service/NovicePromotionDecisionReconciler.php` | `b71841b3` | **ADAPTAT**: només reconcilia `0/1/2` reals; no infereix estats |
| `sif/src/Service/NovicePromotionSecretaryNotificationService.php` | `c3e1b2d4` | **ADAPTAT**: comparació de notificació amb decisió sense coerció |
| `sif/src/Service/NovicePromotionLegacyStatus.php` | nou | **NOU**: contracte únic i fail-closed |
| `sif/tests/Unit/NovicePromotionLegacyStatusTest.php` i `sif/tests/run-uc111-legacy-status-pure.php` | nous | **NOU**: sis proves offline amb PDO fictici sense connexió i regressions de coerció |
| `web/ajax/enviarInscripcio.php`, `sif/src/Service/NovicePromotionGrantService.php`, `sif/src/Service/NovicePromotionInvoiceLinkService.php` | `1ed5040a`, `370dc6fc`, `97578f64` | **JA CONSOLIDATS**: no restituir el codi d'origen; call sites i full-payment E2E per verificar |
| `intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php`, `web/ajax/enviarImatgeSocRecentTitulat.php` | `b65a832d`, `5719ff2b` | **PENDENTS DE PROMOCIÓ SEGURA** per #915/#878, mantenir 503/quarantena |
| `sif/src/Service/FilesystemNovicePromotionPrivateEvidenceStorage.php`, `sif/src/Service/NovicePromotionEvidenceService.php` | `2cd4e5d9`, `47544cff` | **PENDENTS**: #965; no duplicar ni desactivar garanties |
| `intranet/ajax/alumnes/mostrarPromocioDocentNovell.php`, `intranet/js/alumnes-mostrar-alumne-uc111.js` | absents de main | **PENDENTS**: #970, consulta inactiva i manquen consumidors revalidats |
| `sif/src/Repository/NoviceSecretaryDecisionJournalRepository.php` | `68b96c75` | **ADAPTAT**: checkpoints journal rebutgen `VALIDAT` cru no canònic; #817 tancada sense merge, runner històric sense tocar |
| `sif/src/Service/NoviceSecretaryOutboxDeliveryGate.php` + gates SMTP | `15f6698c` | **JA CONSOLIDATS parcialment** a main, cap activació ni SMTP real en aquest lot |
| `original/` i `codi-drive/` | fonts històriques diferents | **REFERÈNCIA / NO MODIFICATS** |

## Dependències i prova

- #900/#937/#938: **fusionades** el 16/10; això no habilita secretaria. #589/#590/#598/#762: fusionades i preparatòries.
- #915 (journal abans del commit WEB + outbox), #878 (endpoints i upload), #965 (custòdia) i #970 (lectura intranet): **PR obertes DRAFT, no main**. **#817 està tancada sense merge**; hi ha guard/journal parcial integrat a main per altres vies, que no equival a tall de servei activat. Totes requereixen reconciliació d'últim SHA; no duplicades aquí.
- Aquest lot només canvia lectura/validació del `VALIDAT` brut en serveis SIF sense connexions ni activació, sense migració, sense escriptura fiscal ni SMTP. La fallada es propaga com a conflicte 409/rollback on correspon.
- **Proves disponibles:** `php sif/tests/run-uc111-legacy-status-pure.php` (7 mètodes, PDO fictici, cap accés real); `php sif/tests/run-uc111-pure-tests.php` (contracte #817, no modificat); `php sif/tests/run-uc111-tests.php` **exigeix MySQL i queda diferit**. El resultat d'execució concret s'ha de documentar sobre el SHA del HEAD de PR, mai heretar 537/821/156 PASS dels dossiers antics.
- **NO EXECUTAT / verificació d'entorn posterior:** MySQL 8, dues sessions de concurrència, DDL/migracions, HTTP real, cookies/CSRF/rols, titulacions i retenció, enviament SMTP, Redsys, DEV/PRE/PROD, CI i E2E. Configuració privada HMAC/SIF/WEB, credencials segregades i versió de claus: comprovar en preflight autoritzat, sense exposar secrets. Sense merge/desplegament/FTP/flags per aquest lot.

**Límit d'acceptació:** aquesta correcció elimina coercions del `VALIDAT` en els cinc lectors esmentats. Encara existeixen validacions/coercions a `sif/public/api/novice-promotion/manage.php` (#915/#878) i `intranet/LegacyNoviceValidationLookup.php` (#915); coordinar amb aquests fronts abans del cutover. **UC-111 global: PARCIAL / NO-GO**.


## Continuació 16/10/2026 — receptor A111-01 de staging WEB → PAY, per integrar amb el front de matrícula

**Contracte implementat en aquesta mateixa candidata #1018:** nou `sif/public/api/novice-promotion/stage.php` (HMAC i rol específic `SIF_NOVICE_ENROLLMENT_STAGE_ROLES`, POST només, `SIF_NOVICE_ENROLLMENT_STAGE_ENABLED` **OFF per defecte**). Valida l'ID de matrícula sense casts numèrics, `canonical_party_key` de backend, imports decimals exactes, `price_rule_version` i `tax_snapshot` obligatori. L'actor signat de WEB pot fer `stage_jasom` després del COMMIT de `inscripcions` **i** `recent_titulat`. El servei `NovicePromotionEnrollmentStager::stage` torna a llegir WEB, exigeix decisió pendent, comprova `A_PAGAR` igual al preu net, participant JASOM i idempotència única. No crea factures, correus, saldos ni decisions.

**Client WEB servidor:** `web/inc/SifNoviceEnrollmentStageClient.php` prepara `POST /api/novice-promotion/stage.php` amb HMAC, `NOVICE_ENROLLMENT_CHANNEL`, HTTPS, host PAY exacte per entorn i sense redirects; exigeix `SIF_NOVICE_ENROLLMENT_STAGE_ENABLED=1` configurat explícitament quan s'autoritzi. No s'ha connectat a cap formulari, JS, callback Redsys ni al servei de matrícula en aquesta PR.

**Dependència bloquejant del front WEB (PR #1000/#973/#978):** `web/ajax/enviarInscripcio.php` encara insereix `recent_titulat` **després** del COMMIT d'`inscripcions`, sense comprovar `execute()`; això s'ha notificat al front propietari. No es pot activar el staging fins que aquest segon registre sigui atòmic, es persisteixi una intenció durable de reintentar la crida PAY i WEB produeixi un `canonical_party_key` estable i un snapshot de preu/taxes **autoritatiu i verificat**. El receptor no pretén garantir la fiscalitat d'un valor que el backend WEB encara no ha calculat ni certificat. No restaurar SQL fiscal antic ni generar identitats amb dades del navegador.

**Proves:** `php sif/tests/run-uc111-stage-input-pure.php` (gates i inputs sense BD); `php web/tests/uc111-enrollment-stage-client-pure.php` (destins/env, flag OFF sense xarxa). **MySQL, HMAC real, enviament HTTPS, errors entre COMMIT WEB i stage SIF, dues sessions i E2E no executats**. Config/DDL/flags/PROD no modificats, cap merge o desplegament.
