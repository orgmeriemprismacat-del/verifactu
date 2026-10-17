# UC-112/34 · Auditoria independent i contractes de recuperació al main actual

**Data de tall:** 17/10/2026. **Repositori:** `orgmeriemprismacat-del/verifactu`. **SHA de main auditat:** `1d8538ad50af6da47e3db4f64a36acf041528d50`. **Estat:** PARCIAL / NO-GO E2E. Aquesta auditoria no pressuposa que una PR sigui integrada o desplegada.

**Fonts normatives consultades:** `AGENTS.md@8ece6077a291e927a528219a3fc70a4564fadaef`, `registre-decisions.md`, `PROTOCOL-DECISIONS-2026-10-11.md`, [DEC-UC112-RENEWAL-2026-10-16-01](../../../00-control/01-governanca/DEC-UC112-RENEWAL-2026-10-16-01.md), DEC-UC106 i DEC-FRAC. UC-115 segueix PAUSADA. La verificació del banc **no** es pot substituir per l'absència de callback.

## 1. Correcció de baseline després dels merges paral·lels

**SUPERADA PER aquest tall** la referència històrica dels dossiers 27/32 i del text antic de la PR #1010 a «vuit fitxers absents del manifest». En el main d'aquesta auditoria, `sif/config/pay-domain-deployment.json@ed6511e40884ec3a30455ffbce048158e8d9900f` conté **891 entrades `sifFiles`, cap duplicada, i els 8/8 fitxers de recuperació tant declarats com existents**:

- `src/Service/VerifiedIntentRetirementService.php` — `6e2ca59e8f9e8cc1ae9a2f76de3ae591a954f988`
- `src/Service/VerifiedCourseIntentRetirementService.php` — `60b25b66ce8aae52022557544fdb85835ca675f0`
- `src/Service/VerifiedSharedIntentRetirementService.php` — `7513656a93da9d78ac3a526f24021829b150ee03`
- `src/Service/VerifiedSharedIntentRetirementPolicy.php` — `277ac4990adae45d34c5c758f57bfbb229c36a87`
- `scripts/lib/verified-intent-retirement-cli.php` — `11ca374024bcf270c085177414f91c0c49ebb89d`
- `scripts/retire-verified-course-intent.php` — `9760efc5968699e24638ea68449390a35e043b77`
- `scripts/retire-verified-shared-intent.php` — `0dbf097812a0a4db9529f1ff0ef1d1ecf66f4e1f`
- `database/migrations/2026_10_16_000001_add_verified_course_intent_retirement.sql` — `27ad8e1933a08df99e26fd48013061e629dc9437`

**Això acredita declaració i existència en Git, no package construït, BD migrada, grant, execució de CLI ni deploy.** El manifest ha avançat de 888 a 891 entrades des del tall documentat al dossier 33. No sobreescriure'l amb el d'una PR antiga.

## 2. Recorregut auditat i propietaris

1. **WEB:** `web/ajax/enviarInscripcio.php` conserva l'ID/IDPAG (DEC-UC106) i `web/pagina_efectuar_pagament_automatic.php` / `pagina_efectuar_pagament_grup_automatic.php` preparen el checkout del canal. El client de curs `web/SifRedsysCourseIntentClient.php` firma l'API interna; la sessió d'alumne i el seu dret a pagar són precondicions independents.
2. **PAY HTTP autenticat:** `sif/public/api/redsys/course-intent.php`, `group-intent.php` i `intents/create.php` verifiquen autorització d'actor/rol; el tall GRUP i el consentiment fiscal s'han de validar abans de qualsevol TPV. No confiar en import ni receptor del navegador.
3. **Congelació/creació:** stagers comercials -> `commercial_operation` (i línies/parts) -> `RedsysPaymentIntentService`/`redsys_payment_intent` amb `SNAPSHOT_JSON`, `EXPECTED_AMOUNT`, `CURRENCY`, `TERMINAL`, `DS_ORDER`, `EXPIRES_AT`; el reús exigeix coherència de la mateixa identitat comercial. No s'ha certificat reserva universal de places (UC-115 PAUSADA).
4. **Callback i incidència:** `sif/public/api/redsys/callback.php` valida signatura; `RedsysCallbackService` compara estat/venciment i destina autorització tardana o contradictòria a `REVIEW`, evidència signada i incident. `redsys_notifications`, `redsys_signed_callback_evidence`, `redsys_callback_queue`, claims i `payment_transaction` tenen valor de bloqueig de retirada.
5. **Consumidors postconfirmació:** worker de cua, servei de cobrament, assignacions, cobertura fiscal, factura immutable, registre/AEAT, PDF/QR i outbox/correu són circuits posteriors; la seva existència no prova finalització. GRUP/PACK poden tenir rebuts previs; no crear una segona factura ni alterar `payment_allocation`.
6. **Recuperació sense cobrament:** operador verifica al banc que l'ordre està definitivament tancada sense càrrec; aporta data UTC, actor, referència i digest d'evidència privada. CLI privada DEV/TEST en preview per defecte -> `VerifiedIntentRetirementService` amb locks de font/ordre, relectures, journal, cobertura i saldo -> `redsys_verified_intent_retirement` + `CANCELLED` + deslligament del punter actual quan correspongui. Només llavors una nova ordre pot passar pel checkout habitual. `--apply`, la BD i el banc **NO s'han executat** en aquest tall.
7. **Recuperació de contradiccions:** callback tardà, cobrament/claim/cua, prova bancària no concloent, relectura diferent, fiscalitat plural o import/terms divergents => `REVIEW` / conciliació, **no** generació automàtica d'una ordre nova. El lector status CURS és integrat; la identitat signada de consulta addicional correspon a #1019.

## 3. Matriu canònica / branques i contractes pendents

| Fitxer o àmbit | Estat a main@1d8538a | Acció i owner |
| --- | --- | --- |
| `RedsysPaymentIntentRepository.php@735edecb4` | **Ja consolidat**: exclusions durables amb ledger + `NOT EXISTS` | Preservar; no substituir |
| `RedsysCoursePaymentStatusService.php@eb6c9b1e` | **Ja consolidat**: custòdia signada i REVIEW | Prolongació de consulta amb identitat signada: **#1019**, no duplicar |
| Vuit fitxers de motor/CLI/DDL i manifest PAY `ed6511e4` | **Ja consolidats a Git**: declaració 8/8 | Migració només **preparada**; sense executar |
| `RedsysGroupPaymentIntentService.php@23f019d4` | **Adaptat** per caducitat a #981, **pendent de promoció** reús verificat/UTC/ordre literal | **#976** owner actual, candidat `6cf9ef904872ebe141eead5340bf7cbee13e54c0`; preservar outbox i WEB recents |
| `RedsysPackPaymentIntentService.php@fd3acea2` | **Adaptat** per #981, **pendent de promoció** fracció + exclusió bancària/UTC/ordre literal | **#856** owner, candidat `032574ecf55c74b2710b76d1ba38ab136421bcb4` |
| `VerifiedIntentRetirementService.php@6e2ca59e` | **Ja consolidat**, però **pendent d'adaptar** relectura de 5 termes i replay segur | **#976** owner, candidat `698585c38ab158ac98e9f1f7cb609c59b2ae238a` |
| `RedsysPaymentIntentService.php@4c6af797` | **Ja consolidat**, però **pendent d'adaptar** `EXPIRES_AT=NULL` vs buit/absent | **#852** owner, candidat `dc3de2f4a4bc32c457e48853860bb92fe2bcb3d5` |
| Prova read-only `sif/tests/run-uc112-main-consolidation-contract.php` | **En PR #1010**, no en main | **Adaptada aquí**: diagnòstic JSON, unicitat del manifest, prova bancària i gate CLI; no altera runtime |
| Dossiers 27/32/33, README i addenda de decisió | **En PR #1010**, no en main | **Documentació adaptada** en aquesta mateixa PR, històric preservat |

**Cap correcció funcional nova no s'ha duplicat dins de #1010.** Tot el contingut de #852/#856/#976 no és una release única ni una fusió autoritzada. No restaurar vies fiscals retirades, fonts originals ni secrets.

## 4. Contrast de procedència: codi-drive / original

| Traça | Original (blob) | codi-drive (blob) | Canonical main (blob) | Classificació |
| --- | --- | --- | --- | --- |
| Pàgina curs | `8f3487a2` | `9b291ea0` | `361cfe89` | **Substituït** l'antic retorn V1; **adaptat** WEB/PAY amb guards d'entorn |
| Client curs signat | sense equivalència directa indicada | `81b6a19c` (PAY de referència) | `5d448ab6` (`web/`) | **Adaptat**, amb confirmació de cobrament i validació de resposta |
| Pàgina GRUP | `340b05b7` | `dc9f6b99` | `ca980c04` | **Adaptat**, conserva tall i verificacions; no copiar origen |
| Writer `enviarInscripcio.php` | `2c730d91` | `8bbb14c7` | `981782d9` | **Adaptat**: reserva IDPAG/guàrdies WEB; matrícula impagada persistent |

Els SHA abreujats d'aquesta matriu només són per facilitar-ne la lectura; els SHA complets del tall de main i dels executors consten més amunt. **Diferent de codi-drive/original no implica incorrecte.** No s'ha comprovat cap desplegament de PROD contra aquestes còpies, i no es declaren equivalències de producció.

## 5. Verificació i límits

**Executat ara via lectura directa dels blobs GitHub a main@1d8538a:** 19 assertions de codi/font i paquet **11 PASS / 8 FAIL estàtics**, amb 891 entrades úniques i 8/8 rutes presents. Els 8 FAIL corresponen a quatre fitxers de servei sota propietat de #976, #856 i #852, no a fitxers inexistents. **Composició estàtica separada, NO arbre executable:** els 8/8 predicats absents són presents als blobs candidats dels tres HEAD propietaris. Aquest contrast no prova un merge ni compatibilitat de totes les PR.

**Codi de prova publicat en aquesta PR:** contracte read-only ampliat de 19 a 22 comprovacions (tres nous gates), amb sortida llegible i opcional `--json`. Les tres noves comprovacions són declaratives; no s'ha executat el runner PHP complet contra un checkout físic de main en aquesta sessió. Els resultats `11/8` són de la inspecció GitHub de 19 condicions, **no** `php ...` executat.

**NO EXECUTAT (ajornat a proves d'entorn):** runners PHP complets, PHP 8.2/8.4 en 3 zones sobre checkout íntegre, MySQL 8 i concurrència, migració/grants, CLI `--apply`, banc extern, signatura Redsys, HMAC/HTTP, reclamacions tardanes reals, recheckout, worker/CHARGE/F1/assignacions, AEAT, PDF i SMTP; tampoc s'ha construït el paquet ni validat DEV/PRE/PROD. CI sense passos/logs no és PASS. Les proves històriques dels dossiers previs tenen els seus propis SHA.

**Resultat:** documentació i contracte de prova publicats a la branca #1010; implementació de codi funcional **PARCIAL A MAIN + COMPLEMENTS EN BRANQUES**. Cap merge, FTP, canvi de BD, flag, desplegament ni operació bancària. El tancament funcional depèn de promoció selectiva dels quatre deltes propietaris i comprovació posterior; el GO d'entorn es decideix separadament.
## 6. Execució local del nou detector (sense checkout de main)

El fitxer `sif/tests/run-uc112-main-consolidation-contract.php`, versió de branca `a4d776f9170c200cede64ecf9733dcffa6659ae2` (commit `f1f08bb72ecdec9a64339fe5871e775f6959e337`), s'ha inspeccionat íntegrament i copiat a un directori temporal aïllat per executar-lo amb **PHP 8.4.24**. Resultats **executats**, no inferits: `php -l` **PASS**; `--json` amb fixture sintètica positiva **22 PASS / 0 FAIL**, exit 0; fixture sintètica negativa amb quatre àmbits del runtime absents **14 PASS / 8 FAIL esperats**, exit 1. El primer cas negatiu ha evidenciat un fals positiu del checker de replay: comprovava noms de taula i ordre textual però no la lectura dels tres guards; ara exigeix `$check->fetchColumn()`, `$claim->fetchColumn()` i `$queued->fetchColumn()` previs al replay. També s'ha comprovat JSON vàlid i sortida no zero sense fitxers fonts (smoke de fixture buida).

**Límits de prova:** les fixtures són cadenes sintètiques i els fitxers copiats no inclouen el checkout complet de main. **No** es comptabilitzen aquests 22/22 com a PASS dels 22 contracts contra `main`, ni els 14/8 com a resultat d'execució PHP del runtime. Per a `main@1d8538a`, el resultat acreditat segueix sent la inspecció directa GitHub **11/19 PASS i 8/19 FAIL**. Tampoc s'han executat les suites de domini ni les proves d'entorn; informació exacta a [l'evidència JSON](../../05-proves-i-evidencies/UC-112/2026-10-17-main-1d8538a-contracts.json).

## 7. Revalidació del main avançat i estat de CI (17/10/2026)

Després dels commits d'aquesta auditoria, `main` ha avançat de `1d8538ad50af6da47e3db4f64a36acf041528d50` a `04f2d65dadc08b91f0449bb32157fe5e251b5dd2` (14 commits). El compare limita els canvis a UC-106/107, els seus documents i els seus canals; **els set blobs UC-112 revisitats (manifest, grup, pack, motor, genèric, repositori, status) són idèntics** entre aquests dos SHAs. Per això es conserva el diagnòstic estàtic **11 PASS / 8 FAIL** per a aquest contracte de fonts al `main` posterior; no s'ha fet un E2E ni inferit que els altres canvis siguin innocus per a tota l'aplicació.

**GitHub Actions** run [38979801064](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38979801064) del HEAD de la PR #1010 després de les actualitzacions: jobs PHP 8.2 i PHP 8.4, estat GitHub `failure`, i **0 passos retornats en ambdós jobs**. Classificació: `CI_BLOCKED / PHP NO ACREDITAT`; no són vuit FAIL de funcionament del runtime ni els quatre blocs de codi pendents. Lint i fixtures locals del detector sí s'han executat independentment. Vegeu les dades exactes a [l'evidència versionada](../../05-proves-i-evidencies/UC-112/2026-10-17-main-1d8538a-contracts.json).

## 8. Correcció de desenvolupament al front #852 (17/10/2026)

**Correcció real de codi publicada, encara NO integrada:** la [PR propietària #852](https://github.com/orgmeriemprismacat-del/verifactu/pull/852) ha restaurat al servei genèric `RedsysPaymentIntentService.php@93f879c02d7b0eee68340fadcd65c004bb42fe1c` (commit `2ddfdbb7123582e6c13d6b197c7b34defed48e38`) els contractes bancaris de main que la branca F-03 havia perdut: `DS_ORDER` literal 4–12, EUR, terminal 1–3, validació de tots tres **abans** del guard escolar i SQL. **Es mantenen** `GroupSchoolPayerTakeoverGuard` i l'excepció estricta `EXPIRES_AT===null` històrica. Aquesta correcció s'ha fet dins de la mateixa PR #852, **sense crear implementació competidora** a #1010.

Verificació directa GitHub: tres mètodes idèntics byte a byte als de main i deu controls de reconciliació **10/10 PASS**. Nou runner versionat `sif/tests/run-uc112-generic-bank-identity-owner-no-db.php@d13c10eb51e7aa680898be3f2d63ae86145bfd47`, 28 casos de Reflection + 10 `create()` fail-before-SQL, invocat pel workflow PHP 8.2/8.4 de la PR. Lint amb PHP 8.4.24 **PASS**, i 38/38 PASS executats en reproducció local **sobre classe parcial mirall**, amb bytes del runner verificats, **no** sobre el checkout complet. [Dossier 35 al front propietari](https://github.com/orgmeriemprismacat-del/verifactu/blob/feat/f03-school-assumption-atomic-guard-20261014/documentacio/04-casos-us/UC-112/35-identitat-bancaria-abans-guard-escolar-pr852-2026-10-17.md) i [evidència](https://github.com/orgmeriemprismacat-del/verifactu/blob/feat/f03-school-assumption-atomic-guard-20261014/documentacio/05-proves-i-evidencies/UC-112/2026-10-17-pr852-bank-identity-reconciled.json).

Els **8 FAIL estàtics a main** no desapareixen per aquesta correcció en branca: el main fixat continua sense el `NULL` genèric estricte de #852 i els tres deltes #976/#856. Comparació dels HEADs separats dels owners: 11/11 predicats localitzats, **no** arbre combinat, CI real ni E2E. Integració selectiva, proves del SHA resultant, MySQL i entorn continuen pendents. Cap merge/DDL/flags/deploy.

## 9. Contracte de promoció: paquet #976 enrere respecte del main (17/10/2026)

Revalidat `sif/config/pay-domain-deployment.json` de main `ed6511e40884ec3a30455ffbce048158e8d9900f` (**891 entrades SIF**), i del HEAD propietari #976 `7834898f0cffdb6eb969fd3b375addb4180ac0e6` (**879 entrades**): **12 rutes SIF absents a la candidata**. D'aquestes, les lectures directes al HEAD de #976 han acreditat que **11 fonts no hi existeixen físicament**, i la restant (`scripts/verify-redsys-callback-queue-health.php@406dcb8356e207b9b6932a3b4ab6c8b5dfb6d6d1`) no és la versió posterior de main. Hi manquen també 1 ruta WEB i 16 rutes WEB-runtime del main actual. No és una absència del paquet main ni dels vuit UC-112, ja acreditats.

La llista SIF exacta és: `public/api/redsys/group-status.php`, `scripts/inspect-redsys-callback-queue.php`, `scripts/verify-redsys-callback-queue-health.php`, `src/Service/RedsysGroupPaymentStatusPolicy.php`, `src/Service/RedsysGroupPaymentStatusService.php`, `src/Service/NotificationMailComposer.php`, `src/Service/NotificationMailTransportInterface.php`, `src/Service/NotificationManualAcceptanceReconciliationService.php`, `src/Service/NotificationPhpMailerTransport.php`, `src/Service/NotificationPreSendRetryService.php`, `src/Service/PrivatePaymentNotificationWorker.php` i `scripts/run-payment-notifications.php`.

**Bloqueig de promoció (no implementació absent d'UC-112):** reconciliar la branca propietària amb les dependències de main, sense copiar un JSON solt ni restablir un worker/SMTP anterior. [Comentari concret registrat a #976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976#issuecomment-6226607434). **No s'ha editat el manifest de #976** perquè la correcció ha d'incloure 11 fonts que han estat assumides per altres fronts; no fer una implementació competidora. Sense merge/rebase/paquet/FTP, DDL, flags ni desplegament.

## 10. Tall de control més recent i CI de la candidata (17/10/2026)

La branca `main` ha passat de `04f2d65dadc08b91f0449bb32157fe5e251b5dd2` a `d62aa464a578a53a29b91347f5f04a01dcc250b2` (3 commits). El compare confirma modificacions a l'entorn de finançament/lectors **UC-019**, no als set blobs de manifest/serveis UC-112 revalidats. Tanmateix, les noves interaccions de `UsocIntentSnapshotValidator` i dades finançades **requereixen executar-se en el checkout integrat** abans de certificar el circuit USOC: no es converteix una comparació de fitxers en un PASS del recorregut.

El [run UC-112 #38981719892](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38981719892) de la candidata #1010 retorna dos jobs PHP 8.2/8.4 `failure`, però la consulta expressa dels seus passos retorna **`[]` als dos jobs**. Estat **CI_BLOCKED / PHP no acreditat** en el checkout GitHub, no un FAIL funcional acreditat d'UC-112. El local PHP 38/38 del front #852 continua limitat al mirall aïllat i al blob exacte del test, com consta al dossier 35.

## 11. Implementació addicional GRUP a la PR propietària #976 (17/10/2026)

**Publicat a la branca de l'owner, NO A MAIN:** `RedsysGroupPaymentIntentService.php@269d74d84c1905b0766147683b64d92aa5e35a76` (commit `2ad79824060d2b73ac0666b5c1b414b1069a25b3`) limita `findUnnotifiedBySource` a `GRUP + SOURCE_ID + IDPAG`, exclou només retirades bancàriament verificades i fa lectura bloquejada `FOR UPDATE` dins la transacció comercial. Reutilitza `RedsysPaymentIntentRepository@735edecb4cd2247693c1fd6e1a6786937d054204`, **mateix blob que main**, sense canviar el ledger ni els imports. Conserva `EXPIRES_AT` estricte, `DS_ORDER` literal, els guards i l'outbox del front.

**Prova realment executada (PHP 8.4.24):** `php -l` del test i repositori **PASS**. Repo i autoload copiats íntegres, bytes verificats amb `git hash-object`; **11/11 comprovacions de consulta SQL i fallback amb PDO sintètic PASS**. Les dues comprovacions de connexió al servei no es podien executar sobre el checkout parcial, i per tant **NO** es declara el runner complet 13/13 PASS: les dues han donat `FAIL` al harness per manca del servei físic, però la lectura directa del source GitHub de #976 acredita els dos predicats estàtics (6 arguments i ordre transacció/lock/lookup). El workflow de #976 inclou el runner per validar l'arbre complet quan hi sigui. **MySQL8 real, concurrència/locks, HMAC, Redsys i E2E NO EXECUTATS**.

**Bloqueig de release acreditat:** sobre `main@e3d5c96187f775ad2e154fab5a8975ff9ccbfcda`, manifest PAY `2b5ebe6a6fb9496efa2a26e19d610f451a74eb59` = 900 SIF /124 WEB /650 WEB-runtime; #976 `7834898f0cffdb6eb969fd3b375addb4180ac0e6` = 879/123/633, per tant **39 rutes main absents**. 37 fonts ni existeixen a #976; una és antiga i una altra coincideix però no està declarada. Entre les noves, `RedsysGenericIntentSourceGuard.php` és **ja integrada a main** en el front UC-051; no restaurar fallback antic. No s'ha copiat el JSON main sobre una branca sense les fonts. A #976 s'ha publicat un validador read-only de paritat i un workflow propi; amb Node local **9/9 contraproves sintètiques PASS**, però el gate real continuarà **NO-GO** fins a reconciliació dels propietaris. [Dossier complet a la branca #976](https://github.com/orgmeriemprismacat-del/verifactu/blob/integration/uc016-grup-unificat-20261016/documentacio/04-casos-us/UC-112/36-grup-locked-scope-i-release-main-parity-2026-10-17.md) i [evidència](https://github.com/orgmeriemprismacat-del/verifactu/blob/integration/uc016-grup-unificat-20261016/documentacio/05-proves-i-evidencies/UC-112/2026-10-17-owner976-grup-locked-scope-manifest-parity.json).

Aquesta revalidació **SUPERADA PER** l'estat antic de lookup GRUP de #976 sense `IDPAG/FOR UPDATE` i actualitza el recompte històric de 38 a 39 omissions per al main més recent. **No supera** la regla de verificació bancària ni els NO-GO de fiscals, migració, configuració, tests d'entorn o desplegament. #1010 continua sent només auditoria/test/documentació; no crea una implementació runtime competidora.

## 12. Runner PHP de #976 finalitzat per a proves disponibles sense checkout complet (17/10/2026)

**SUPERADA PER aquest tall** la interpretació dels dos `FAIL` del harness parcial com a errors del servei GRUP: eren comprovacions no executables sense materialitzar el fitxer complet. L'owner #976 ha publicat `run-uc112-grup-retirement-locked-scope-no-db.php@702ae367ed33752d4ca3784421f804c2a5bc0bc0` (commit `12ea10c71ff18302958250d9aad15ef131212f22`), amb `--repository-only` explícit. **PHP 8.4.24 executat** sobre exactes blobs de repo i autoload: `php -l` **PASS** i **11 PASS / 0 FAIL / exit 0**, amb **2 comprovacions del servei NO EXECUTAT** (no ocultades com a pass). El workflow del checkout complet continua invocant el mode estàndard, que exigeix les 13. Dos checks de callsite **PASS estàtics independents** sobre `RedsysGroupPaymentIntentService@269d74d84c1905b0766147683b64d92aa5e35a76` llegit directament de GitHub. [Evidència owner #976](https://github.com/orgmeriemprismacat-del/verifactu/blob/integration/uc016-grup-unificat-20261016/documentacio/05-proves-i-evidencies/UC-112/2026-10-17-owner976-grup-locked-scope-manifest-parity.json).
