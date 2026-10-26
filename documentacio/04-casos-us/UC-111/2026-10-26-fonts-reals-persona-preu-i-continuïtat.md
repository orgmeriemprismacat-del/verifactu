# UC-111 A111-01 · contrast de fonts originals i continuïtat acadèmica (26/10/2026)

**Abast:** PR #1109, sense fusionar ni activar. Auditoria de dependències estrictament sobre dades WEB acadèmiques, identificació del titular de dret i preu comercial/fiscal JASOM. **No és una decisió comercial nova**; l'única concessió per persona després del cobrament íntegre ja està aprovada per `DEC-USOC-JASOM-SALDOS-2026-10-15-01`. Es conserva `original/` i `codi-drive/` com a fonts de contrast, sense copiar cap escriptor insegur.

## Fonts contrastades i límits de confiança

| Font real | Fet comprovat | Autorització que NO atorga |
| --- | --- | --- |
| `original/web/ajax/enviarInscripcio.php` blob `2c730d9193ff36b698d341e329a8f77273e3f089` | `inscripcions` desa ID, DNI, nom/cognoms, `A_PAGAR`, `USUARI`, `IDPAG`; `recent_titulat.ID_INSC` només si JASOM + novell | No acredita autenticitat del DNI, factura, pagament ni unicitat vitalícia |
| `codi-drive/web-actual/ajax/enviarInscripcio.php` blob `8bbb14c764ca4e576ef5da61812e7a3775a5c970` | Reprodueix alta i fila recent; el preu legacy es desa a `A_PAGAR` | No prendre el POST com a font fiscal immutable |
| `DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02` blob `8d86ed9dbf83204a034d8aeb9c9deed15cffe623` | `inscripcions.USUARI` és correspondència Moodle→matrícula, automàtica i sense validació manual de Secretaria | No demostra identitat global entre edicions, documents diferents o col·lisions |
| `sif/src/Repository/StudentProfileReadRepository.php` blob `2ed96a8ad9ae9f374e44c34fc7a61865809b6ad0` | Perfil acadèmic per `inscripcions.ID` | No és un directori independent de persones verificades |
| `web/database/migrations/2026_10_14_course_enrollment_pricing_snapshot.sql` blob `5e3abb9f9aefbbeea66d60768e1b7ab80ce0d9e5` | Snapshot de promocions `UNIQUE/MEETING` vinculades a matrícula/IDPAG, amb base/descompte/net | No cobreix totes les matrícules JASOM ni la fiscalitat general |
| `web/inc/CourseBillingConfirmation.php` blob `b36e5a8e67f991aa7dec92895748f9e53cb7ce21` | Dades fiscals confirmades a checkout PAY, amb nonce/sessió i posterior congelació a intent SIF | No prova que hi hagi consentiment fiscal persistent ja durant l'alta WEB |
| `sif/database/migrations/2026_09_16_000004_add_commercial_operation_and_fiscal_fields.sql` blob `00519e69952fad9ed62bcd5116b005b26b76e82c` | `commercial_operation_party.PARTY_KEY` és de la participació d'una operació; l'esquema no declara registre únic de persones | No assumir que `PARTY_KEY` ja existeix per al primer staging ni que és verificat universalment |
| `sif/src/Service/NovicePromotionEnrollmentStager.php` blob `e922a0f49319b64d90bc901f3c11559d819addc0` | Verifica que JASOM, `recent_titulat` pendent, `DNI` i nom coincideixin, que `A_PAGAR=NET` del snapshot rebut i que un replay no canviï el participant | La comprovació d'igualtat no demostra per ella mateixa l'origen autoritatiu de `canonical_party_key` ni de la classificació fiscal |
| `documentacio-pendent-validacio/06-fitxes-funcionals/uc-111.md` blob `d09761b2e423076075869cf270d66ca8b3b3c568` | DN-111-DEC-01…19 ja documenten elegibilitat, validació manual, unicitat per persona, import pagat i ús futur | No fixen una obligació comercial nova d'introduir un `VERIFIED_PERSON_DIRECTORY` |

**Conclusió sobre #1173:** cal tractar-la com a **adaptació d'arquitectura i de procedència verificable de dades**, no tornar a preguntar si el saldo JASOM es concedeix una sola vegada. La classe `Uc111JasomStageTrustedContext` exigeix `VERIFIED_PERSON_DIRECTORY` i SHA del preu; validar l'etiqueta i un hash no equival a tenir-ne la font. No inventar una taula, una aprovació de Secretaria, un `PARTY_KEY` des de DNI/USUARI ni un snapshot fiscal des de `A_PAGAR`.

## Codi implementat en aquesta continuació

`web/inc/Uc111JasomEnrollmentFacts.php` consulta amb `mysqli` preparat, en la mateixa connexió WEB, una única fila JASOM vinculada a `recent_titulat` pendent. Observa `ID`, `IDPAG`, curs/edició, `USUARI`, document, nom, cognoms, `A_PAGAR` i estat/descompte **només per detectar modificacions entre lectures**. Retorna un SHA-256 de continuïtat i l'IDPAG; no retorna PII ni resol identitat global o fiscal. Les files múltiples, els estats diferents de pendent, les dades incompletes i errors SQL fallen tancats.

`web/inc/Uc111JasomStageDispatchCoordinator.php` compara l'empremta a tres punts: abans del primer `resolve`, després del claim i abans de PAY, i després del resultat PAY abans d'ACK. Qualsevol divergència pre-PAY deixa REVIEW_REQUIRED sense petició; post-PAY exigeix revisió manual sense nou POST i sense ACK. Continua requerint font independent i contracte HMAC de #1018: **aquesta nova lectura no desbloqueja #1173**.

Tests afegits o ajustats:
- `web/tests/uc111_jasom_enrollment_facts_fake_mysqli.php` prova l'API real amb mysqli sintètic, canvis de document/nom/USUARI/import/edició, bad SQL, fila duplicada i sortida sense dades personals.
- `web/tests/uc111_jasom_dispatch_integrated_fake_mysqli.php` i `web/tests/uc111_jasom_stage_dispatcher_offline.php` injecten deriva del testimoni a la segona i tercera lectura; els dos camins han de quedar en REVIEW_REQUIRED, amb zero o un sol POST respectivament.

**QA:** implementació i fixtures publicats a #1109. Proves PHP d'aquest nou HEAD, MySQL real i E2E **NO EXECUTADES** en aquest tall; només s'ha contrastat estaticament el contracte de fonts. No reutilitzar xifres de PASS d'un HEAD anterior.

## Treball pendent concret, sense demanar una regla comercial nova

1. Identificar, amb proves de procedència, quin registre existent garanteix **mateixa persona entre matrícules** o justificar una clau canònica inequívoca. `USUARI` és per a titularitat acadèmica i `DNI` no és per si mateix autenticitat documental.
2. Confirmar quin registre WEB/SIF conserva el preu **fiscal** contractual autoritzat de JASOM abans del primer staging. `A_PAGAR` dona el net acadèmic, no tots els components fiscals. La confirmació fiscal ordinària es fa al checkout, en un altre moment.
3. Si la font encara no existeix, documentar la dependència i elegir adaptació mínima del pipeline entre l'alta acadèmica i l'emissió/confirmació fiscal; no fer cutover d'identitat o import amb heurístiques.
4. Implementar `Uc111JasomApprovedSourceFactory` només després d'acreditar les dues fonts reals, després fer proves amb #1018 PAY/HMAC i dues sessions MySQL. Cap DDL/FTP/cron/flag fins a autorització posterior.

**Estats:** DOCUMENTAT aquest contrast; IMPLEMENTAT només testimoni de continuïtat i guards en PR, sense merge; PROVES DE NOU HEAD pendents; VERIFICAT ENTORN NO; DESPLEGAT NO. No promocionar el document o els tests a GO funcional.

## Evidència d'aquesta continuació — 26/10/2026

SHAs dels blobs de codi/fixtures recuperats i revalidats al GitHub de la PR:
- lector `web/inc/Uc111JasomEnrollmentFacts.php`: `d94a368ef84732f735a0eea7d37ce8b64d16fb97`;
- coordinador `web/inc/Uc111JasomStageDispatchCoordinator.php`: `1da607a2a078df4fa1904fed5a0f447f9de258b8`;
- runner de lector `web/tests/uc111_jasom_enrollment_facts_fake_mysqli.php`: `b9aeecee04e5ce6c797af52668d9e287f430c4b2`;
- runner integrat `web/tests/uc111_jasom_dispatch_integrated_fake_mysqli.php`: `83cf43513a28aab9ff2981ca9497cea2a210f987`;
- segon runner coordinador `web/tests/uc111_jasom_stage_dispatcher_offline.php`: `d188e07e290fcf8bcdabc2ac9a7aaed22e182cc8`.

**Comprovacions estàtiques de la composició**: lectura vinculada a inscripció amb `mysqli` preparat, denegació d'estat que ja no és pendent, cap creació de `PARTY_KEY`, tres testimonis abans/després de PAY, i escenaris de deriva en els dos runners. La comprovació de text del dossier mateix s'ha de mantenir separada de l'estat real del codi. Les proves PHP dels nous blobs **NO han estat executades**; no hi ha evidència de MySQL real ni d'HTTP signat. L'augment de cobertura no elimina la necessitat d'acreditar les fonts de #1173 ni constitueix una aprovació fiscal nova.

## Automatització QA sense dades reals (mateix lot)

Workflow nou `.github/workflows/uc111-jasom-academic-witness-offline.yml`, **només PR cap a main o dispatch manual**, PHP 8.4 sense BD. Inclou `php -l` dels cinc PHP rellevants i l'execució amb `php -n` de les tres bateries:
`uc111_jasom_enrollment_facts_fake_mysqli.php`,
`uc111_jasom_dispatch_integrated_fake_mysqli.php`,
`uc111_jasom_stage_dispatcher_offline.php`.

**GitHub Actions del commit `d4ab3286d7c8260850a6140094bd38386487e3c4`:** run [40289765414](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/40289765414) `failure`, job `witness-offline` completat sense passos (`steps=null`). El workflow general UC-111 run [40289765251](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/40289765251) també figura `failure` amb `steps=null`. Per tant, no s'ha executat cap `php -l` ni cap test d'aquest nou lot a GitHub. No atribuir aquesta fallada a la lògica PHP sense logs/passos, però tampoc declarar CI PASS. Les comprovacions estàtiques de SHAs/encaix de ruta sí s'han executat.

**Nota de seguretat:** no introduir credencials de producció, MySQL, PAY, HMAC ni execucions fiscals al nou workflow. La prova real de MySQL 8, permisos i concurrència continua dins la fase d'entorn posterior, sense activar el worker fins al cutover autoritzat.
