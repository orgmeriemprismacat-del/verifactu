# UC-111 A111-01 — Reconciliació selectiva de PR #1109 (18/10/2026)

**Main revisat:** `055e37d75ff5981290f998a5560f0a9eaeb0a670`, arbre `fae4e2dcb34cc0ab80114215ecdd69e0aa6edf77`. Canvi respecte al tall anterior `6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6`: dos commits de UC-051, sense canvi al productor WEB JASOM. Codi WEB actual `web/ajax/enviarInscripcio.php` blob `1268f890a1018eb9e694fc6420eb4a186c57c9d9`.

**Font preservada:** PR #1109 HEAD `5590f675a666a05debc7dee6cb993d66aa9e2190`, arxivada a `archive/uc111-pr1109-before-reconcile-5590f67-20261018`. Aquesta reconciliació crea un commit nou sobre main sense merge ni copiar original/codi-drive. Decisions i governança: AGENTS, DEC-GOV-2026-10-11-01, DEC-USOC-JASOM-SALDOS-2026-10-15-01. Regla econòmica sense canvis.

## Lot d'integració de codi

- **WEB productor adaptat**: en `web/ajax/enviarInscripcio.php`, introduïts únicament els set deltes A111-01 del candidat #1109 sobre el fitxer actual de main. Comprovats punts únics: imports del helper/outbox; condició JASOM; preflight InnoDB abans d'UC107/IDPAG/SMTP; validació d'un únic `recent_titulat` i intent en replays; `recent_titulat(VALIDAT=0)` i `web_sif_integration_outbox` dins de la mateixa transacció WEB; eliminació d'INSERT post-COMMIT amb bind double; missatge d'error sanejat UC111. No es toquen funcions de preu, promocions acumulables, snapshots temporals/stacked, USOC o mutex UC107 existents.
- **Fitxers nous preservats**: vuit classes `web/inc/Uc111Jasom*.php`, dos diagnòstics SELECT, nou proves WEB offline i els dos dossiers de PR #1109 amb els seus blobs originals; provenen de l'HEAD arxivat i no substitueixen fitxers més moderns de main.
- **Frontera de comunicació**: el coordinador d'outbox té flag OFF i no fa crida PAY ni genera identificadors autoritatius. Fa inspect→resolve verificat→claim CAS→reinspect/re-resolve→stageCommitted HMAC client de **#1018**→ACK, o REVIEW_REQUIRED davant de timeout/resultat incert. No és un segon emissor fiscal. Sense endpoint cron per defecte.
- **Persistència**: `web.inscripcions`, `web.recent_titulat`, `web.uc107_enrollment_receipt`, `web.web_sif_integration_outbox`. Exigeix InnoDB/UNIQUE i connexió transaccional única; no aplica DDL. `web_sif_integration_outbox` és font d'intent, **no** prova de dades fiscals.
- **No implementat i no inventat:** resolució fiable d'identitat personal i snapshot fiscal aprovat (`Uc111JasomStageTrustedContextSource` és interfície sense un adaptador productiu autoritzat), worker CLI real que invoqui coordinador i desplegament/activació de #1018. Aquests punts són **dependències de codi real**, a més de config/BD; no es classifiquen com a simples proves pendents. El contracte no permet deduir persona de DNI o del formulari.
- **PR propietàries**: #1018 per API/transport PAY, #878 per quarantena upload, #965/#1044 per evidència privada, #915 per Secretaria. No copiar els seus fitxers ni activar flags.

## Validacions del lot

**Revisió estàtica i comparació Git:** aplicats els set deltes amb ancoratges d'aparició única sobre el blob de main `1268f890…`; comprovada retenció de CourseTemporalStackedSnapshotEnrollment, Uc019AffiliateEnrollmentPriceFreeze i Uc107EnrollmentWriteScope, absència d'INSERT post-COMMIT, unicitat de l'insert i de l'outbox. No s'han sobreescrit fitxers existents de main: els nous 21 paths de #1109 estaven absents del tall revisat.

**NO EXECUTAT en aquesta reconciliació:** PHP lint de l'arxiu gran adaptat, runners #1109 sobre aquest nou HEAD, MySQL InnoDB i locks de dues sessions, POST HTTP, SMTP, HMAC, Firefox/Chrome, Redsys, AEAT, DDL o E2E. Els PASS offline descrits al dossier #1109 són històrics del seu HEAD anterior, no s'atribueixen a aquest commit. Executar la prova estructural `php web/tests/uc111_jasom_stage_outbox_wiring.php` sobre un checkout del nou HEAD abans de GO, i les proves sense BD amb `php -n` com indiquen els propis fitxers.

**Estats**: DOCUMENTAT/IMPLEMENTAT EN BRANCA (alta JASOM i outbox); PROVAT només comprovació estàtica d'aquesta reconciliació; VERIFICAT hosting = no; DESPLEGAT = no; **UC-111 NO acabada**. No merge, migracions, FTP o flags.

## 18/10/2026 — Revalidació post-PAY abans d'ACK (lot de continuació)

**Main contrastat:** `de7a8ff15cbea7c6d6f43dcd07510baee3ba7f2b` (no s'ha modificat).
**Propietària del canvi:** PR #1109, sense PR competidora ni merge.
**Blobs publicats:**
- `web/inc/Uc111JasomStageDispatchCoordinator.php` — `e85a4b3ab677c2885dedc1a55c41b359dda46225`.
- `web/tests/uc111_jasom_stage_dispatcher_offline.php` — `005964a40eacbe6f62a8860fe9d7533d6c0c0f62`.
- `web/tests/uc111_jasom_dispatch_integrated_fake_mysqli.php` — `6c1dddebe6d698e827e5fcb3cf3084890c7f0416`.

**Defecte revalidat:** el coordinador llegia la matrícula, el rebut/intent i l'autoritat de persona/preu abans de fer `stageCommitted()` a PAY, però després d'una resposta positiva podia confirmar `ACKNOWLEDGED` sense tornar a comprovar l'origen WEB. Una modificació de `inscripcions`, `recent_titulat`, `uc107_enrollment_receipt`, l'estat de claim o la prova d'identitat/preu durant el POST podia produir un ACK inconsistent amb la font ja canviada.

**Correcció executable:** després de validar la resposta PAY i abans de l'ACK, `Uc111JasomStageSourceInspector::inspect(..., 'PROCESSING', sameClaimToken)` torna a verificar la mateixa font i `Uc111JasomStageTrustedContextSource::resolve()` torna a llegir la procedència privada; `Uc111JasomStageTrustedContext::validate()` recalcula el segell complet d'identitat i fiscalitat. Qualsevol diferència, error o revocació entra a `REVIEW_REQUIRED/SOURCE_CHANGED`, sense ACK ni segona crida PAY. Si la mutació remota ja s'havia confirmat, la resposta s'ha de consultar via recuperació #1018, no repetir el staging automàticament. `ACKNOWLEDGED` només és possible després de tres relectures d'autoritat coherents. **Aquesta comprovació no és una transacció distribuïda**: encara hi pot haver una cursa posterior, resolta per idempotència, journal i conciliació de fonts reals.

**Proves afegides:** als dos runners propietaris s'afegeixen canvis de persona, matrícula i pèrdua de proveïdor *després* de PAY però *abans* d'ACK; s'actualitzen els recomptes esperats de tres lectures d'autoritat i cinc lectures de font del coordinador/claim. A més, s'ha reparat un error de càrrega dels dobles del runner pur que, en carregar el coordinador primer, podia provocar redeclaració de classes.

**Execució nativa real acotada:** PHP CLI 8.4.24 amb `-n`, sobre una còpia local byte-idèntica del blob Git `e85a4b3a...` (`git hash-object` verificat). `php -n -l` del coordinador i del runner de validació local: PASS. Exercici determinista de coordinador amb interfície de font, inspector, claim, validació i client PAY simulats: **24 PASS / 0 FAIL**, incloent happy path, deriva després de PAY, autoritat perduda, timeout, resultat PAY desconegut, fallada d'ACK, fallada de review i dos flags OFF. Aquesta prova nativa **NO és** l'execució dels dos runners GitHub actualitzats: aquests continuen **NO EXECUTATS** sobre checkout complet del seu HEAD. No atribuir-los 56/28 PASS històrics com a resultat nou.

**Pendents reals de desenvolupament:** proveïdor independent autoritzat amb prova estable d'una única persona i snapshot fiscal congelat per JASOM; worker/CLI de remeses integrat sense activació per defecte; articulació amb el client signat de #1018. No inventar dades fiscals a partir de `DNI`, `inscripcions.USUARI`, navegador ni de l'event hash. Pending PRE/PROD validation, MySQL de dues sessions, HTTP TLS/HMAC real, recuperació de timeout i coherència fiscal. La decisió `DEC-USOC-JASOM-SALDOS-2026-10-15-01` continua íntegra; cap dret abans de validació i cobrament íntegre conciliat.

**SUPERADA PARCIALMENT** per aquest increment la descripció anterior de només dues lectures d'autoritat i quatre lectures de font, així com la idea que un ACK podia seguir immediatament una resposta PAY vàlida sense un tercer contrast de WEB. Es conserva el text històric com a procedència.

**Estat:** DOCUMENTAT i IMPLEMENTAT *en la PR #1109*, PROVAT només al perímetre natiu acotat indicat; VERIFICAT MySQL/WEB→PAY/E2E NO; DESPLEGAT NO; **UC-111 NO ACABADA**. No es fa merge, FTP, BD, SMTP ni activació de flags.

### Proves natives del HEAD actual — actualització que SUPERA el «NO EXECUTAT» anterior

**Codi executable i proves exactes de GitHub verificats amb `git hash-object`:**
`Uc111JasomStageDispatchCoordinator.php` (`e85a4b3a...`),
`Uc111JasomStageTrustedContext.php` (`1197bebb...`),
`Uc111JasomStageTrustedContextSource.php` (`f8852b4c...`),
`Uc111JasomStageOutbox.php` (`abd2dfc0...`),
`Uc111JasomStageSourceInspector.php` (`7f72f5b0...`),
`Uc111JasomStageOutboxDelivery.php` (`8a09d5aa...`),
`uc111_jasom_stage_dispatcher_offline.php` (`005964a40...`) i
`uc111_jasom_dispatch_integrated_fake_mysqli.php` (`6c1dddeb...`).
Tots els **8 lints `php -n -l` PASS** (PHP CLI 8.4.24).

- `php -n web/tests/uc111_jasom_stage_dispatcher_offline.php`:
  **65 PASS / 0 FAIL**, amb tres noves regressions post-PAY.
  S'ha reparat la fixture de canvi d'IDPAG: després de dos `array_shift()`,
  la tercera observació pendent és índex `0`, no `2`.
  El primer intent va reproduir el FAIL de fixture; la correcció està publicada,
  els blobs coincideixen i la reexecució final és verda.
- `php -n web/tests/uc111_jasom_dispatch_integrated_fake_mysqli.php`:
  **32 PASS / 0 FAIL**, incloent els serveis reals d'inspector/CAS/ACK
  i simulació de deriva de persona i estat de `recent_titulat`
  després de resposta PAY.
- Regressió local suplementària, coordinador remot byte-idèntic amb dobles
  simplificats i verificació estricta dels errors/resultats: **24 PASS / 0 FAIL**;
  no és part dels runners GitHub i no s'afegeix al seu recompte.

**Continua NO EXECUTAT:** MySQL 8 real (dues connexions, aïllament i deadlocks),
PHP amb xarxa WEB→PAY, HMAC/TLS d'entorn, permisos, captura de canvis durant
HTTP real, SMTP, dades i factures reals, consum de worker autoritzat i E2E.
Els tests offline acrediten **política i flux del codi**, no connexió a BD real
ni desplegament. Cap flag, DDL, merge, SMTP, FTP o desplegament.

### Preflight WEB complet abans de crear matrícula — actualització 18/10/2026

**Defecte comprovat:** `Uc111JasomStageOutbox::assertReady()` només verificava per `SELECT ... LIMIT 0` les columnes inicials d'enqueue (`REQUEST_UUID`, `SOURCE_KIND`, etc.). El consumidor post-COMMIT també necessita `ATTEMPTS`, `NEXT_ATTEMPT_AT`, `LAST_ERROR_CODE` i marques temporals per claim/ACK/review. Una WEB amb taula parcial podia superar el preflight abans d'IDPAG/SMTP, registrar la matrícula i quedar bloquejada més tard per manca de columnes.

**Canvi en #1109:** s'amplia el `SELECT LIMIT 0` existent a totes les columnes exigides per l'esquema del `web/database/schema-next/web_dev_greenfield_2026-10-10.sql` (font main blob `1268df21...`), sense crear migració ni segona cua. Preflight continua exigint InnoDB i UNIQUE completes `REQUEST_UUID` + `IDEMPOTENCY_KEY`; una columna absent fa refusar l'alta `JASOM+novell` **abans del primer efecte durable**, no un enrolament sense cua.

**Blobs i proves actuals:**
- `web/inc/Uc111JasomStageOutbox.php` blob `cda8a850a28842245c9847a65491810953a5e0ea`.
- `web/tests/uc111_jasom_stage_outbox_fake_mysqli.php` blob `96b1d78c17e7fdd0e3eb9840d40ed848a6a7ddc2`.
- PHP 8.4.24 `php -n -l` dels dos fitxers **PASS** (bytes del runtime iguals als blobs publicats).
- Runner propi del repositori `php -n web/tests/uc111_jasom_stage_outbox_fake_mysqli.php`: **79 PASS / 0 FAIL**; set nous controls de columna.
- Fixture complementària no publicada, amb el helper real i `mysqli` sintètic que refusa schema antic: **16 PASS / 0 FAIL** (no confondre amb 79).
- Reexecució dels altres dos runners de coordinació sobre l'Outbox nou: **65 PASS + 32 PASS / 0 FAIL**, amb blobs Git verificats.
- **NO EXECUTAT:** esquema/migracions/taules físiques en BD real; múltiples connexions MySQL, DDL, cap email o resposta HTTP del hosting.

Aquest lot és una comprovació de **presència**, no una prova íntegra de tipus, defaults, índexs secundaris o contingut real del hosting. Els diagnòstics read-only de WEB-DEV/PRE i els controls d'aïllament continuen ajornats. Cap activació de worker/flags, pujada a hosting, merge ni modificació fiscal. **UC-111 PARCIAL**.
