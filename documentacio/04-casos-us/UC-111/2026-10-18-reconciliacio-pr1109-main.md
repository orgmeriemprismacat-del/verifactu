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

## Continuació 18/10/2026 — remesa acotada del staging WEB→PAY (NO ENTRYPOINT)

**Abast real d'aquest increment**: s'implementa un **processador reutilitzable de remeses** que consumeix el `Uc111JasomStageDispatchCoordinator` existent per injecció. **No** es construeix cap identitat o preu fiscal, ni es crea un daemon, scheduler, script CLI d'entrada, endpoint HTTP, servei actiu o configuració nova de flags.

**Fonts publicades a la mateixa PR #1109**:
- `web/inc/Uc111JasomStageBatchProcessor.php` — blob `b786afee36c5038fc6edddd45c01479ab42360a6`, **nou**.
- `web/tests/uc111_jasom_stage_batch_fake_mysqli.php` — blob `507f440b97061c98fd780bdc1c98654cffe7fb08`, **nou**.
- Base contrastada d'aquesta sessió: `main@de7a8ff15cbea7c6d6f43dcd07510baee3ba7f2b`; l'alta canònica WEB i la política fiscal UC-128 del main no han estat modificades. La clienta HMAC, receptor i recovery continuen en #1018 OPEN/DRAFT.

**Contracte executable del lot:** `run(mysqli $webDb, int $limit=10)` exigeix `PHP_SAPI=cli`, `SIF_ENV=test|development` i les dues habilitacions explícites `UC111_STAGE_OUTBOX_DISPATCH_ENABLED=1` + `SIF_NOVICE_ENROLLMENT_STAGE_ENABLED=1`, totes comprovat **abans del primer SELECT**. Aquesta condició al codi no equival a activar-les al hosting. Remesa màxima **20**, `SELECT SOURCE_ID` read-only, `STATUS=PENDING`, cap `CLAIM_TOKEN`, cap ACK anterior, menys de 5 intents i `NEXT_ATTEMPT_AT` vençuda, ordenat per `o.ID`, límit com a paràmetre preparat. Es valida tota la remesa (IDs enters canònics, sense duplicats) abans de cridar el coordinador; si és inconsistent, **0** crides. La selecció NO és autoritativa: cada `dispatch()` torna a fer lectura d'origen, resolució autoritativa, CAS, verificació post-PAY i ACK/review segons els guards de #1109. El processador no fa reintents implícits i només retorna `selected`, `acknowledged` i `not_acknowledged`, **sense IDs personals o missatges d'excepció**. Un error individual no es presenta com a ACK ni autoritza cap segona petició.

**Prova executada a la sessió:** PHP CLI 8.4.24, `php -n -l` dels dos fitxers: **2 PASS**. Runner real en còpia fidel dels blobs GitHub (SHA calculat amb `git hash-object`, coincident als dos): `php -n web/tests/uc111_jasom_stage_batch_fake_mysqli.php` — **62 PASS / 0 FAIL**. Cobreix tres denegacions abans de SQL, límits 0/21/negatius, falta de dispatcher, ordre/consulta/camps, remesa buida, errors individuals, sense reintent, absència de fuites i entrades invàlides/duplicades, errors de prepare/bind/execute/bind_result/fetch simulats. Es va corregir una declaració de `mysqli` al propi test perquè `class_exists()` no veiés la declaració incondicional del mateix fitxer; la versió final és la que té 62 PASS.

**Límits i dependències sense superar:** el parser SQL del test és un doble sintètic; no acredita execució MySQL ni locks/concurrència, canvis simultanis entre SELECT i CAS, HMAC/HTTPS, autoritat real ni recuperació després de resposta perduda. El `trusted source` no té implementació autoritzada al repo; `inscripcions.USUARI` de DEC-UC106 només acredita correspondència acadèmica, no persona fiscal única. `course_enrollment_pricing_snapshot` només cobreix variants promocionals, i `CourseBillingConfirmation` del checkout posterior no és un snapshot d'alta JASOM. **No es pot construir el proveïdor amb suposicions**. Les fonts d'identitat/fiscalitat i un CLI d'execució explícit continuen **PENDENTS DE CODI I DECISIÓ**, no de proves d'entorn. La PR #1109 no adquireix la propietat de #1018 ni activa secrets o DDL.

**SUPERADA PARCIALMENT** només la frase històrica que no existia *cap* processador de remeses: ara hi ha la selecció/iteració **en branca**, però el worker operatiu i el proveïdor autoritatiu continuen absents. **DOCUMENTAT i IMPLEMENTAT EN BRANCA**, **PROVAT 62 PASS offline**, **VERIFICAT MySQL/HTTP/hosting: NO**, **DESPLEGAT: NO**, **UC-111: PARCIAL/NO-GO**. Cap merge, desplegament, FTP, migració, flag, correu, pagament ni contacte PAY.

**Enduriment del contracte de la remesa:** el constructor ja no accepta un `object` amb un mètode `dispatch` qualsevol, sinó exclusivament la classe propietària `Uc111JasomStageDispatchCoordinator` (PHP type-hint), carregada des del mateix canal WEB. El runner declara un doble de prova amb aquest nom abans de carregar el processador. Això evita que una implementació no auditada suplanti casualment el coordinador de claims. Canvi inclòs en els dos blobs finals de la línia anterior; el runner **continua 62 PASS / 0 FAIL** després del canvi. No converteix per si mateix el sistema en operatiu sense `Uc111JasomStageTrustedContextSource` autoritzat, client #1018 i verificació d'entorn.

### Estat transversal de dependències — 18/10/2026 (actualització del HEAD)

Nou seguiment del bloqueig **real de codi/autoritat**: [issue #1173](https://github.com/orgmeriemprismacat-del/verifactu/issues/1173), sense branca competidora. El selector de remeses d'aquest lot **NO** és un worker operatiu, perquè `Uc111JasomStageTrustedContextSource` no té cap implementació autoritzada i el client HMAC `#1018` segueix només en PR. La decisió de procedència personal/fiscal és PENDENT, no substitueix `DEC-USOC-JASOM-SALDOS-2026-10-15-01` ni `DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02`.

Nova reconsulta de **main `4373d23079c819a4cda4d4c48468ed105eaf46a3`**: 23 commits després de `de7a8ff15cbea7c6d6f43dcd07510baee3ba7f2b`, **cap dels 18 paths tocats** coincideix amb els paths UC-111/#1109, i `web/ajax/enviarInscripcio.php` continua blob `1268f890a1018eb9e694fc6420eb4a186c57c9d9`. La PR #1109 encara no és main; no confondre la seva mergeability amb implementació integrada. Comparar de nou en el moment de qualsevol integració autoritzada.

## Reconciliació posterior: main @ae658a01e82964281ab362dd01c89dd441b589c4 (18/10/2026)

La fotografia anterior del main i els recomptes d'endarreriment queden **SUPERATS PARCIALMENT** per [la reconciliació selectiva sobre main actual](2026-10-18-pr1109-consolidacio-main-ae658a.md). Les decisions, els deltes i les proves històriques romanen preservats. La PR #1109 continua DRAFT/NO-GO: #1018, proveïdor d'identitat/preu #1173 i E2E pendents. Cap merge, DDL, flag, FTP ni desplegament.

**Nota de governança (main @ae658a01e82964281ab362dd01c89dd441b589c4):** DEC-DOC-QUATRE-AMBITS-2026-10-17-01 integra quatre finalitats documentals. UC-111 continua en `documentacio/04-casos-us/UC-111/` com a desenvolupament, sense moure originals ni documentació pendent de validar. El primer candidat basat en ad46034fa540eb50013149d2db46b833623e7eac no es va publicar a la branca perquè main avançà en els índexs.
