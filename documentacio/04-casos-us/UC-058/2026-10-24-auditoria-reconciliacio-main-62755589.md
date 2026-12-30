# UC-058 — auditoria de consolidació a main 62755589 (24/10/2026)

**Estat: AUDITORIA ESTÀTICA I RECONCILIACIÓ DOCUMENTADES · NO-GO FUNCIONAL.** No equival a implementació completa del paquet UC-002/023/047/058 ni a acceptació/activació. No s'han efectuat merge, FTP, deploy, migracions, flags, SMTP, CHARGE, F1, AEAT ni operacions de BD.

## 1. Tall reproduïble, instruccions i propietaris

- `main@62755589d449ea8ba2ce49a43f37bf2987e4bd74` (commit de #1284, 24/10 05:16Z).
- `AGENTS.md` blob `8ece6077a291e927a528219a3fc70a4564fadaef`. Governança: `00-control/01-governanca/registre-decisions.md` blob `b32c36bf4fa5aa77fd99dc1319b7717d26b953a3`; consultats el protocol de decisions, DEC-FRACCIONAMENT i `DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01.md` (blob `932cf7043623445c28e4ace0a4a9c16bdb7ffebd`). S'han llegit README general, documentació, SIF, dossier UC-058 i fonts dels serveis.
- PR font **#1221** DRAFT: head `5307d5803e3f12e32498af8d522577d2a57af615`, base antiga `38b9f05253c668960c848f3a91224ff63683ff0a`, compare contra main actual **95 commits behind / 2 ahead**, 51 paths històrics; **NO promoure-la en bloc**.
- Fonts encara obertes: **#969** `0c453c9540709fc103aab0f225e39085a5aa853e`, **#1020** `dc16d5ead813c8b548d273bdd910b38a5a4e5d8d`, **#1220** `1c6500bac7c2b002edd357313aa4e1086c3aa38c`. La divergència de les PR no prova absència de codi.
- Integracions posteriors al tall de #1221: inspector #1252, circuit manual #1262 i manifest, productor/worker CURS i manifest selectius, correccions de COMMIT/ACK; **#1284 fusionada a main** `c852ffb33b83d2f5b74858715e5dba9e8337626b` → `62755589...`. Dossiers 24/10 en aquesta carpeta.
- Dependències del paquet: UC-002 #1218, UC-023 #1235/#1238, UC-047 #946/#976 i acceptació ajornada expressament a [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239). Conservar owners: no obrir implementacions competidores.

## 2. Recorregut i límits verificats per lectura de codi

**CURS ordinari:** Redsys signat / callback processat → `sif/scripts/process-redsys-callback-queue.php` construeix `RedsysLegacySyncingProcessor` amb `CoursePaymentNotificationService`; el processament SIF i la projecció WEB són els productors previs al missatge immutable `COURSE_PAYMENT_CONFIRMED` amb clau `NOTIFY|COURSE_PAYMENT_CONFIRMED|ORDER:<DS_ORDER>`. Existeix també la ruta `process-redsys-course.php` amb l'enqueue; no equiparar el retorn visual `respostaOkPagamentAutomatic.php` amb una prova fiscal. El productor deriva identificadors fiscals, recipient hash, IDPAG, inscripció, import decimal exacte i snapshot del rebut; en replay manté el resum històric i compara camps immutables.

**Consum privat CURS:** `process-course-notification-outbox.php` selecciona fins a 20 PENDING vençuts; consulta de SENT/SENDING/FAILED/CANCELLED només lectura, i PENDING no vençut sense claim. Dry-run valida plantilla i destinatari, no CHARGE ni SMTP. En enviament real: controls d'entorn/flags, WEB/recipient, `payment_transaction` CHARGE/CONFIRMED **i** `course_payment_fiscal_link` concordants abans del claim; `NotificationOutboxDeliveryService::claim()` és transaccional i el worker repeteix la comprovació fiscal i del destinatari després del claim i abans de SMTP. Errors preclaim deixen PENDING; deriva pre-SMTP després del claim → FAILED/PRE_SEND_CONFLICT i revisió. Excepció o `send()===false` després d'intentar SMTP → SENDING ambigu, **sense replay automàtic**. `SENT` prova acceptació de transport, no lliurament a bústia. No s'ha provat que el PDF fiscal s'adjunti al correu; el dry-run declara `document_attached=false`.

**UC-002/023 rebut manual:** `Uc023PostcommitManualNoticeRuntime` només considera l'outbox després de COMMIT SIF i projecció `PROJECTED` de la família WEB; doble flag OFF per defecte. `ManualCourseReceiptNoticeService` verifica CHARGE i document fiscal i exigeix COMMIT confirmat de l'enqueue; ACK perdut/ambigu → revisió de la mateixa identitat, mai nou CHARGE/F1. #1284 diferencia PENDING recent, reutilització SENDING/SENT amb UUID/idempotència vàlids i resultats inconsistents. `ManualCourseReceiptDeliveryWorker` i CLI privat imposen autorització de transport separada, només DEV, i no reintenten SENDING. L'endpoint `sif/public/api/payments/manual-notice.php` conté **503 incondicional abans de dispatch**. La Consulta alumne i `SAVE_SEND` (alumne + Secretaria via intranet/`getauthSecretaria()`) són un altre circuit: no incorporar-los a SMTP de rebuts.

**Inspector:** `NotificationOutboxStatusInspector` i `inspect-notification-outbox.php` fan lectura privada de fila més fins a cinc intents, sense payload/recipient/secret, mutacions ni SMTP. Manifest PAY actual conté les dues rutes necessàries. És codi versionat, **no certificació de fitxers al hosting**.

**Persistència:** `notification_outbox`, `notification_delivery_attempt`, `payment_transaction`, `course_payment_fiscal_link`, assignacions fiscals/inscripció i projecció WEB. No modificar models fiscals ni migrar taules en aquesta auditoria. Documents de factura/QR (UC-078 i dependències) i comprovació HTTP/descàrrega resten fora de l'acceptació d'aquest tall.

## 3. Matriu de promoció: main versus branca, codi-drive i original

| Fitxer / peça | Estat al tall main | Motiu / acció |
| --- | --- | --- |
| `sif/src/Service/CoursePaymentNotificationService.php` | **JA CONSOLIDAT** | Blob main = #1221 `1203153a67ea95d7d502e8fe83210497f621d4fe`; no duplicar productor |
| `sif/scripts/process-course-notification-outbox.php` | **JA CONSOLIDAT** | Blob idèntic `9c3c032568bccd3961509f6bd61c1d66c9476c72`; no activar SMTP |
| `sif/src/Service/NotificationOutboxStatusInspector.php` | **JA CONSOLIDAT** | Blob idèntic `6b058ed2cd57db17af7dff7887e085c803e090ef` |
| `sif/scripts/inspect-notification-outbox.php` | **JA CONSOLIDAT** | Blob idèntic `5440b7a9dc4e19a163541d45338d6b6eff286226` |
| `sif/tests/Contract/uc058-consumer-ownership-no-db.php` i `sif/tests/run-uc058-contracts-no-db.php` | **JA CONSOLIDATS** | Blobs main = #1221 `abcb5829...` i `f7d274be...`; execució nativa ajornada |
| `sif/tests/run-uc058-replay-pure.php`, `run-uc058-worker-preflight-pure.php`, `run-uc058-status-inspector-pure.php`, `run-uc058-inspector-release-manifest-no-db.cjs` | **JA CONSOLIDATS** | Blobs main = #1221, no repetir promoció |
| `sif/config/pay-domain-deployment.json` | **ADAPTAT / CANÒNIC MÉS NOU** | main `efda9d2ec98f4b2ac31b2f394b6a27fe24225315`, 1042 `sifFiles` úniques; dues rutes inspector exactament una vegada. #1221 usa manifest més antic: NO sobreescriure |
| `sif/src/Repository/NotificationOutboxRepository.php`, `NotificationOutboxDeliveryService.php` | **JA CONSOLIDATS / EVOLUCIONATS** | Reutilitzar idempotència, claims i ACK de commit, no rescatar versió antiga de branca |
| `sif/src/Service/Uc023PostcommitManualNoticeRuntime.php`, `ManualCourseReceiptNoticeService.php`, `ManualCourseReceiptDeliveryWorker.php`, endpoint 503 i CLI manuals | **JA CONSOLIDATS, HOLD OPERATIU** | #1284 i integracions manuals posteriors; no confondre codi amb activació |
| `sif/tests/Unit/CoursePaymentNotificationContractTest.php` | **PENDENT DE PROMOCIÓ SELECTIVA PEL FRONT #1221** | main blob `efd6a87e...`, **5 mètodes**; #1221 blob `5b50613c...`, **8 mètodes**. Resten 3 regressions de snapshot històric, identitat immutable i projecció històrica corrupta. Fitxer ja portat per #1221: **no crear duplicat ni editar des d'aquest front** |
| `documentacio/04-casos-us/UC-058/README.md` | **PENDENT DE RECONCILIACIÓ AMB OWNER #1221** | main blob `62181024...` i capçalera de 16/10 desfasada; candidata #1221 diferent, però no importar-la sense revalidació post-#1284 |
| `sif/scripts/README.md`, `sif/tests/README.md` | **PENDENT DE RECONCILIACIÓ DOCUMENTAL AMB #1221** | main blobs `89b51d5d...` / `dd596a64...`; contingut de PR més llarg no s'ha de reemplaçar en bloc sense preservar main |
| Dossiers UC-058 de 24/10 a `main` | **JA CONSOLIDATS COM A DOCUMENTACIÓ HISTÒRICA DELS CANVIS** | Inclou promoció CURS/inspector, rebut manual, ACK transaccional, manifest i #1284; no extrapolar-ne PASS funcional |
| `codi-drive/web-actual/MailSMTP.php` | **SUBSTITUÏT PER DISSENY CANÒNIC** | Antiga crida PHPMailer directa a `send()` sense journal SIF: NO promocionar al SIF |
| `codi-drive/pay-prisma-cat-canvis-verifactu/respostaOkPagamentAutomatic.php` i `original/web/respostaOkPagamentAutomatic.php` | **SUBSTITUÏTS/ADAPTATS** | `web/respostaOkPagamentAutomatic.php` ja és el retorn WEB canònic; ni GET email històric ni vista d'èxit poden fer de productor fiscal/outbox |
| Confirmació d'adjunt PDF, rutes/ACL/cron al hosting | **PENDENT DE DETERMINAR EN ENTORN** | No inferir política d'adjunt ni desplegament per la presència de fonts |

La diferència d'origen **no** converteix una adaptació en incorrecta. `original/` i `codi-drive/` s'han consultat, no modificat.

## 4. Proves i resultats

- **PASS estàtic 13/13**: invariants executats sobre contingut llegit del SHA de main amb JavaScript/V8 del connector (no és PHP/Node natiu). Comprovats: manifest 2/2 sense duplicats; doble flag CURS; doble guard fiscal; SMTP ambigu; clau i snapshot immutable; inspector SELECT-only; postcommit tipificat; 503 predispatch; ACK transaccional; wiring callback CURS; flags manuals; ACK de COMMIT d'enqueue. No modifica dades.
- **PASS revisió de blobs**: els fitxers de codi i runners esmentats com «idèntics» s'han consultat a main i a #1221 i comparat per SHA.
- **FAIL funcional reproduït: cap**. La diferència de cobertura **5 vs 8** és un pendent de promoció, no un FAIL de l'aplicació.
- **NO EXECUTAT per ajornament explícit #1239**: runners PHP/Node natius, `php -l`, PDO fake, 24 suites UC-002, MySQL8/InnoDB, concurrència, SMTP, builder PAY, cron, HTTP/503, permisos, QR/PDF, E2E, Redsys i AEAT. No afirmar PASS natiu/funcional.

## 5. Pendents i accions sense solapament

1. **Owner #1221:** revisar i promocionar selectivament els tres mètodes de test absents de `CoursePaymentNotificationContractTest.php` sobre el blob main actual; revalidar README UC-058, scripts i tests contra els dossiers de 24/10. No fusionar #1221 antiga sobre main (95 behind; manifest actual més ampli). Conservar històric i anotacions **SUPERADA PER**.
2. **Owners UC-002/023/047:** confirmar el wiring postcommit, ACK perdut, projector de família WEB, `summaryWriterDb` i gates de primera F1; no escriure un segon sender/writer en aquest front. Les PR draft no equivalen a codi absent si ja s'ha integrat un blob.
3. **Qualificació de release:** comparar manifest `sifFiles` amb artefactes efectius/overlay privat sense PHP públic addicional, confirmar PDO MySQL8/taules, credencials separades, SMTP de proves i policy de destinatari. No activar fins a les verificacions ajornades i autorització expressa.
4. **Decisions/funcionalitat de correu:** no presumir un PDF adjunt ni una prova de recepció només perquè existeixi SENT. Qualsevol canvi de política comercial/fiscal requereix decisió registrada i validació corresponent.

**Conclusió exacta:** productor i worker CURS, inspector, contractes bàsics, manifest i codi preparatori de rebut manual ja existeixen a main, a diferència del relat històric de #1221. **La UC-058 no es marca implementada completament dins el recorregut conjunt**, perquè resta reconciliació de cobertura documental/de proves i dependències inter-UC, amb acceptació d'entorn expressament ajornada. Aquest dossier és una addenda, no una substitució silenciosa del registre de decisions ni de les PR propietàries.


## 6. Reauditoria 25/10/2026 — vigència dels guards i recuperació postcommit

**Aquesta secció supera els estats de branca i pendents de reconciliació dels apartats 1, 3 i 5 quan es refereixen al HEAD antic de #1221.** L'històric anterior es conserva; les regles funcionals no canvien.

### Tall consultat directament

| Font | SHA / blob |
| --- | --- |
| main | `175bb506144a2b13223f310a83e5a79e8eb4536f` |
| #1221 oberta / draft | `733330015f3348df2d0b10738e2cb5e77932d77d` |
| Compare main → #1221 | 8 commits ahead / 0 behind, 18 paths; cap manifest ni recuperador CLI modificats |
| #1218 oberta / draft | `cefd4e74bcc10a0613b268476dbf0729490764bc` |
| Recuperador UC-023, main i #1218 | `ebff96abe25fd1297ad4b9b596f72a1f7a71dd67`, idèntic |
| Runtime UC-058 main | `108040d44df7de448f72580cf4de8063a5b156fd` |
| Runtime UC-058 #1221 | `4f7b40d964964a14847be78c349d1e6733651b7c` |
| Dispatcher #1221 | `beae2df997ca6336223a02d969fbc965301d4b62` |
| Resum UC-047 main | `f1175de84ee35b44b31b750837b6e122eac9073b` |
| Projector UC-023 main | `14faa796f5dc95f3e4104e304b16f8221a486002` |

AGENTS, README general/documentació/SIF, plantilla PR, protocol, registre, decisions de fraccionament i decisió del paquet conjunt rellegits. #1239 manté l'ajornament; aquesta auditoria no el revoca.

### Troballes traçades

**R1 — recuperació conjunta incompleta (pendent d'implementació al propietari #1218).**
`recover-uc023-web-family.php` descobreix inscripcions amb CHARGE/CONFIRMED i assignacions INSTALLMENT_PAYMENT; sense --apply només inspecciona. Amb --apply autoritzat invoca exclusivament `CourseInstallmentFamilyWebProjection::sync` i retorna PROJECTED. No reconstrueix una identitat fiscal per cada UUID_PAYMENT ni invoca `Uc047PostcommitInvoiceSummaryRuntime` o `Uc023PostcommitManualNoticeRuntime`. El mateix blob és a main i al HEAD actual #1218. Per tant, el retorn PROJECTED del CLI no acredita resum VERIFIED ni avís encuat. Exemple derivat de la lectura: F1+CHARGE confirmats, projecció/resum/encolament interromputs, recuperació WEB reeixida → els dos passos posteriors continuen sense executor en aquest CLI. És una absència de wiring observada al codi, no una prova d'incidència real en entorn. No crear un segon recuperador des d'UC-058.

**R2 — gates preparats però no integrats (propietari #1221).**
Main encara té la signatura afterCommit de quatre arguments i el primer guard PROJECTED + flags; no conté els mètodes `verifiedUc023Projection` i `verifiedUc047Summary` de la candidata. #1221 exigeix l'ACK WEB amb factura i inscripció originals, UUID_PAYMENT original, import decimal positiu i retry_payment=false, més resum UC-047 VERIFIED del mateix cobrament, amb invoice_count positiu i sense nous moviments. L'import projectat és de la família: no s'ha d'interpretar com l'import individual d'un rebut. El servei d'encolament continua rellegint CHARGE, factura, assignació, fons i destinatari. La candidata afegeix límits Throwable independents dels consumidors postcommit i conserva ok=true / safe_to_repeat_settlement=false després del COMMIT fiscal. És codi en branca, no una protecció ja integrada a main ni comportament PHP executat aquí.

**R3 — reconciliació de #1221 feta en branca; no repetir-la.**
El relat antic «95 behind» queda superat: compare actual 8 ahead / 0 behind. La candidata conserva les cinc proves inicials i afegeix les tres regressions de replay; main continua amb cinc mètodes (blob `efd6a87e0beaf2e5e6ea6fde08e18d1a181267d3`) i #1221 amb vuit (blob `5b50613c16149f178946936ab23120f018e34832`). README UC/scripts/tests i decisions tenen deltes additius a la mateixa candidata. El pendent és integració revisada del delta i acceptació conjunta, no tornar a programar aquestes peces.

### Contracte pendent del recuperador, sense nova decisió funcional

1. Recuperar només identitats originals persistides i inequívocament confirmades per cada cobrament admissible; discrepància/ambigüitat → PENDING/REVIEW, mai nou CHARGE/F1.
2. Després de PROJECTED verificat de la família, reprendre el resum UC-047 del UUID_PAYMENT original.
3. Només amb el resum VERIFIED i els arguments tipificats de #1221, reprendre l'encolament UC-058 idempotent.
4. Informar per separat projecció, resum i outbox. Una fallada de resum/avís conserva el cobrament confirmat i retry_payment=false.
5. Reutilitzar els serveis i autoritzacions existents. SENT/SENDING reutilitzats no autoritzen SMTP ni reenviament; inspecció per defecte continua sense efectes.

Aquests punts concreten DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01 i els contractes existents; no creen política fiscal/comercial ni autoritzen flags, CLI amb efectes, transport o cutover.

### Evidència d'aquesta continuació

12/12 predicats estructurals JS/V8 executats sobre les fonts llegides: absència de gate UC047 a main; presència del gate i coincidències originals de factura/cobrament/inscripció a candidata; estat d'outbox tipificat; arguments originals passats pel dispatcher; no repetir settlement; recuperador només projector, sense resum/avís ni retorn individual de UUID_PAYMENT; delta #1221 sense canvis al recuperador. Compare i recompte de mètodes contrastats directament amb GitHub. Aquesta evidència és textual/estructural: **no és execució PHP, reproducció funcional, prova PDO ni acceptació de la recuperació**.

**Estat:** auditoria documental actualitzada; codi d'aquest increment sense canvis. PHP/lint, suites, MySQL8, concurrència, HTTP, SMTP, E2E i hosting no executats, d'acord amb #1239. Sense merge, desplegament ni activació. UC-058 continua parcialment integrada + millores en #1221 + recuperació inter-UC incompleta; no declarar el conjunt implementat completament.
