# UC-112/43 · Reauditoria independent postmerge: congelació pre-TPV i recuperació bancària

> **ACTUALITZACIÓ VIGENT · 17/10/2026:** el tancament focalitzat de codi CURS, la reconciliació d'`ID/id`, `IDPAG/idpag`, `payment.idpag` i `amount/IMPORT/import`, i les execucions natives dels dos serveis sencers es troben al [dossier UC-112/44](44-snapshot-identitat-imports-cur-php-native-2026-10-17.md). **41/41 + 10.100/10.100 PASS** al validador (inclòs `payment.IDPAG` i àlies monetaris), **25/25 + 10.100/10.100 PASS** al preparador (PHP 8.4.24, blobs byte-exactes); el runner global ara té **32 processos preparats, no executats en conjunt**. **SUPERADA PER UC-112/44** només la informació de proves menys completa i els recomptes 26/27/28 de les addendes històriques següents. Resten vigents la política de banc final sense càrrec, el NO-GO d'entorn i la reserva de places UC-115 PAUSADA. La PR #1096 és DRAFT, no integrada.


> **REVALIDACIÓ FINAL DE BRANQUES CONCURRENTS (17/10/2026):** `main@e61fb18b00840cf59219fb6d20077e73304e186c` ha avançat **38 commits** des de `8b7efc6d33391703e711e8cefd4119d20bb31c16`, amb 18 rutes afectades (principalment UC-106), **cap coincidència amb els 10 fitxers de la PR #1096**. Els blocs de recuperació ja integrats a main continuen fora dels deltes d'aquesta candidata. La PR segueix **DRAFT / NO MERGED**. La comparació d'integració `main` vs branca no equival a rebase, merge ni aprovació de deploy. El test local del nou preparador usa el mètode byte-idèntic i **no** acredita una prova PDO completa.

## Addenda executable 2 · UC-112 / saldo del preparador comercial CURS (17/10/2026)

**SUPERADA PER aquesta addenda** l'afirmació intermèdia que la #1096 modifica un únic fitxer runtime i que el runner general té 27 processos. El lot actual inclou **dos** fitxers runtime acotats al congelat CURS (validador d'intenció i preparador comercial), amb regressions separades; `sif/tests/run-uc112-selective-offline.php` té **28 subprocessos**, preparats però NO EXECUTATS tots en un checkout íntegre.

### Defecte, decisió preexistent i correcció real

La revisió de `sif/src/Service/CoursePaymentCommercialStager.php@a0ab69ce8be17fd3a87f80b97d6f305ed43366c8` a `main@c0f89f37e07c8784fd18b080a992276b56eab98a` ha mostrat que el mètode públic `stage()` normalitzava `requestedAmount`, `paidBefore` i `contractTotal` però **no comprovava dins del preparador** si el rebut era positiu ni si superava el saldo contractual abans de consultar o escriure `commercial_operation`. El controlador especialitzat `RedsysCoursePaymentIntentService` ja comprova el saldo pendent autoritatiu; aquest segon guard cobreix crides directes al preparador i impedeix persistir una fotografia comercial incoherent per una via que oblidés el preflight. No s'ha acreditat un cobrament indegut per Redsys.

**Codi publicat a la PR #1096, blob `52bdb95713075d6c8bd47417d2bc8d328b2248eb`:** abans de `findByIdempotencyKey` o de cap SQL, `assertFrozenReceiptWithinContract()` reutilitza cèntims exactes, denega rebut o contracte zero, diners previs negatius, deute ja exhaurit i `requested > contract - paid_before`. Utilitza resta per evitar suma susceptible de desbordament. Text monetari incorrecte → `422`; contradicció contractual → `409`. Manté la regla funcional aprovada `DEC-FRAC-2026-10-11-01`, sense definir descomptes nous ni tocar fiscalitat, reserves UC-115, altres serveis, esquema de BD o vies originals.

### Proves, camps i dependències

- **EXECUTAT:** PHP 8.4.24 sobre **fragment funcional exactament coincident byte a byte** amb els mètodes privats publicats (1.058 bytes, FNV-1a32 `68220fe0`) i parser DecimalAmount equivalent per a imports de tipus string: **9/9 exemples PASS + 10.100/10.100 parelles de cèntims PASS**. `php -l` del fragment/harness PASS. **No és execució de la classe completa ni del runner publicat**.
- **ESTÀTIC EXECUTAT sobre GitHub:** 15/15 contractes PASS de 9 blobs seleccionats de la branca, inclòs guard abans de consulta, `422` per entrada malformada, existència de la regressió nativa i custòdia bancària ja integrada. No equival a PHP funcional.
- **PUBLICAT però NO EXECUTAT:** `sif/tests/run-uc112-course-staging-balance-no-db.php@1183221b41d0d8e6dcda026555efd3e48ec6952d`. Aquesta suite invoca **la classe completa** per reflexió, comprova 16 casos d'entrada, zero consultes al PDO sintètic davant imports invàlids i 10.100 combinacions de cèntims. Està declarada al runner global de **28** subprocessos, pendent d'execució en checkout complet.
- **Evidència versionada:** `documentacio/05-proves-i-evidencies/UC-112/2026-10-17-course-staging-frozen-balance-guard.json`.
- **Separació d'entorn:** no MySQL real, no codi del banc, no HTTP/worker/CHARGE, no AEAT/PDF/SMTP, no DDL ni flags. La implementació completa de reserva/capacitat continua PAUSADA a UC-115, i **sis** stagers mantenen `capacity_snapshot_json = null`. Aquesta addenda no els declara complets.

**No hi ha implementació competidora de #976 (GRUP), #856 (PACK F-01) ni #852 (F-03/genèric)**. El preparador CURS no figura als seus fitxers canviats i la #1096 continua draft, sense merge, deploy, FTP ni activació. `original/` i `codi-drive/` no s'han modificat.

## Addenda de consolidació executable · 17/10/2026 · UC-112 sense descompte

**SUPERADA PER aquesta addenda** la declaració inicial d'aquesta PR «només test/documentació, sense canvis de runtime» i el recompte «26 processos PHP» del runner posterior al nou cas. La PR #1096 incorpora ara **un únic canvi de runtime acotat** a un validador de cursos que no és propietat dels fronts #976/#856/#852, el seu runner PHP sintètic i l'enllaç dins la suite offline (27 subprocessos, encara NO EXECUTATS com a conjunt en aquest entorn).

**Defecte real reproduït a main (blob exacte `da2a66ad7aae2a73982a3f6ff3afe84afae7f0c1`):** a `sif/src/Service/CourseIntentSnapshotValidator.php`, la branca `$discount === null` retornava abans de validar `payment.contract_total` i `payment.paid_before`. El validador acceptava un rebut ordinari no descomptat superior al contracte, o que amb els cobraments anteriors excedia el total; també admetia un `contract_total` zero o invàlid i `paid_before` malformat quan el descompte era absent. Altres gates de checkout comercials ja validen el saldo autoritatiu i no s'ha provat cap càrrec indegut ni cap bypass E2E; aquesta fallada afecta la **defensa addicional del snapshot immutable**, no acredita una explotació bancària.

**Correcció publicada:** `sif/src/Service/CourseIntentSnapshotValidator.php@a458ba0ab7347f2957ae36751d07d5fb40ad8aab` (commit `e8e07439afa4ff4245096959605d0ff13be3c79f`). Quan no hi ha descompte i **només si** hi ha `contract_total` explícit, exigeix import contractual > 0, rebut dins del contracte i, si `paid_before` és present, que el cobrament acumulat no el superi. Normalitza l'import amb el parser monetari existent (cèntims exactes) i fa `409` per conflicte o `422` si el text monetari és invàlid. **No canvia** el camí descomptat ni obliga als snapshots antics sense `contract_total` a inventar dades; no toca fiscalitat, reserva de plaça UC-115, banc, worker ni eines legacy.

**Prova PHP nativa publicada:** `sif/tests/run-uc112-course-frozen-nondiscount-no-db.php@9f233d4da29ae949bc97d6049166e7e3aa14cea0` (commit `d988ea41e0a370a9b841fd169c01f50d15f035d1`). Executada en **PHP 8.4.24** sobre còpia local de la classe i `SifException.php` exactes de GitHub: validador original SHA `da2a66...` **10 PASS / 6 FAIL**; després de la correcció SHA `a458ba...` **16 PASS / 0 FAIL**, exit 0. Sintaxi de les dues fonts i runner PASS. Els 16 casos cobreixen límits, fraccions, malformats, cèntims, contracte antic, compatibilitat d'imports amb descompte, DS source/IDPAG i divergència d'import. Aquest és el màxim resultat PHP reproduïble en l'entorn disponible, **no** una execució de tota l'aplicació.

**Enllaç de test:** `sif/tests/run-uc112-selective-offline.php` incorpora aquest runner com a nou subprocés (26 → **27**, només **preparats**, no executats tots). `sif/tests/uc112-pre-tpv-frozen-snapshot-contract.cjs` afegeix tres predicats per detectar que el guard ordinari continua abans de l'early return i que el runner està cablejat. Les comprovacions E2E, MySQL de dues sessions, banc i hosting es mantenen **NO EXECUTADES**, expressament ajornades.

**Ampliació de la regressió (executada i publicada):** el mateix runner PHP incorpora ara una matriu determinista de **10.100 parelles** de cèntims (`paid_before = 0..100`, `amount = 1..100`, `contract_total = 1,00 EUR`), comparant la decisió de la classe amb `paid_before + amount <= total`. Amb el codi de main original, **5.050 PASS / 5.050 FAIL** en matriu i **10 PASS / 6 FAIL** en exemples (exit 1). Amb el blob corregit exacte, **10.100 PASS / 0 FAIL** i **16 PASS / 0 FAIL** d'exemples (exit 0). Tot executat en PHP 8.4.24 sobre les mateixes fonts exactes, sense MySQL/banc. Blob final del runner: `4bbbce490ae71ce93fb4a6dc76a5b487e6a26460`. L'evidència JSON està a `documentacio/05-proves-i-evidencies/UC-112/2026-10-17-course-no-discount-frozen-balance-php.json`.

**Validació addicional local i estàtica:** `sif/tests/uc112-pre-tpv-frozen-snapshot-contract.cjs@d0852a0f84268912e0e9cb87200731ae13dcf749`, materialitzat byte a byte des de GitHub, ha superat `node --check` i `node --self-test` **5/5 PASS** a Node **22.16.0**. El contracte ampliat ha donat **25 PASS / 0 FAIL** en lectura estàtica independent de 17 blobs de la mateixa branca al connector GitHub. **No** s'ha executat el mode complet del Node runner sobre un checkout íntegre ni els 27 subprocessos del runner PHP global.

**Frontereres:** els sis stagers continuen amb `capacity_snapshot_json = null`; UC-115 està PAUSADA i no es decideix aquí la reserva. `paid_before` sense `contract_total` és una forma històrica preservada, no una certificació de saldo; els executors autoritatius segueixen obligats a revalidar el ledger SIF. No editar ni promocionar directament codi-drive/original.

**Data:** 17/10/2026. **Estat:** implementació selectiva de recuperació integrada a main; congelació comercial i fiscal parcial; tancament funcional complet i entorn **NO-GO**. Aquest document NO és una autorització de merge, deploy, FTP, DDL, dades, flags, banc ni AEAT.

## Baselines i font d'autoritat

- Tall inicial de main: **eedccad53b4b5a67bbdd7dc786590c71ec746fcd**.
- Revalidació durant l'auditoria: **8d903b28153c158827b72cdb220baea7fa833452**; comparació Git de 113 commits d'avanç i 0 reversions, concentrats en UC-063/UC-106. Cap dels 15 fitxers examinats en els 22 controls del contracte UC-112 ha canviat en aquest salt.
- Integració bancària prèvia: **PR #1077 MERGED**, commit **66495067d3dc8b65868de3b5e1a017ceb46eca06**. **No** equival a integrar completament les branques propietàries #976, #856 i #852.
- AGENTS.md revisat, registre-decisions.md blob **3bec19bac4effc3b2b12569475ad79b7a05c624a** al tall inicial, protocol DEC-GOV-2026-10-11-01, DEC-UC112-RENEWAL-2026-10-16-01 blob **df79bd23b0ca882f40330ec87be2b6e4878c01cd**.
- Dossier vigent UC-112/42 blob **2e887094cb4feb4788d0f24890272e3c159064ed**. La fitxa històrica documentacio-pendent-validacio/06-fitxes-funcionals/uc-112.md blob **fa43118ff3429f44b6570987e99a317a7210298f** continua DRAFT / NOT_COMPLETE; l'UML històric uc-112-congelar-snapshot-abans-tpv.md blob **f78048720332750388ff58cfdb6e89268f899b70** és font de contrast i no s'ha elevat automàticament a decisió.

**Dues dimensions diferents:** (a) congelar producte/edició, import, descompte, places, pagador, receptor i fiscalitat abans del TPV, que és l'abast original de la UC-112; (b) expiració, custòdia bancària i recuperació segura d'una intenció. #1077 completa selectivament la dimensió (b) en codi main, però no demostra universalment (a). Una prova estàtica del codi no acredita tampoc el desplegament.

## Regla vigent i responsabilitats

La decisió **DEC-UC112-RENEWAL-2026-10-16-01** aprova «Nou intent verificat»: ni el silenci del callback, ni un KO del navegador, ni la caducitat demostren absència de cobrament. Només l'operador, després de comprovar que el banc confirma ordre **definitivament tancada i sense càrrec**, pot aportar actor, referència, digest de custòdia i hora UTC. El motor fa la verificació estructural i conciliació SIF; **no consulta el banc**. Manté intenció/snapshot antic, matrícula impagada i factures/pagaments ja existents. El successor passa pel checkout normal, mai per una prolongació silenciosa.

UC-115 (reserva/capacitat) continua **PAUSADA**; no s'activen flags ni s'inventa una reserva. Tractament multireceptor F-01 (#856), escolar F-03 (#852), GRUP complet (#976), PAY de cursos/USOC, receptor UC-069 i altres propietaris continuen independents. Els camps històrics EXPIRES_AT = SQL NULL poden continuar legítimament sense TTL en vies específiques; una data buida o malformada d'una intenció existent NO es tracta com SQL NULL.

## Recorregut real comprovat i límits

1. **Origen WEB/PAY.** La ruta web/pagina_efectuar_pagament_automatic.php exigeix CourseBillingConfirmation::requireConfirmed amb versió/nonce servidor abans de SifRedsysCourseIntentClient::create. Les variants especialitzades disposen de les seves fronteres. La ruta genèrica SIF public/api/redsys/intents/create.php autentica HMAC intern, comprova rol i RedsysGenericIntentSourceGuard: una signatura no permet esquivar el preflight dels canals restringits. Confirmació uniforme de receptor en tots els canals: NO CERTIFICADA.
2. **Congelació comercial.** CoursePaymentCommercialStager, PackPaymentCommercialStager, GiftPurchaseCommercialStager, GroupInvoiceCommercialStager, UsocCommercialStager i PrismaStudentCourseCheckoutService registren PRICE_SNAPSHOT_JSON i TAX_SNAPSHOT_JSON en commercial_operation, amb operació/línies i diferents versions de regla. CommercialTaxSnapshotGuard vincula emissió amb UUID_OPERATION i TAX_SNAPSHOT_JSON; drift fiscal denegat abans d'emetre. L'abast i versió homogènia de tots els blocs no són universals.
3. **Limitació de places reproduïble per lectura.** Els sis preparadors anteriors persisteixen explícitament capacity_snapshot_json = null. Això és evidència de **cobertura absent/parcial** de la reserva congelada, no un test PASS ni una aprovació per vendre sense plaça. Depèn d'UC-115 i de la política de capacitat pendent; no reconstruir des de codi-drive/original.
4. **Intenció i idempotència.** redsys_payment_intent desa DS_ORDER literal, EXPECTED_AMOUNT, CURRENCY, TERMINAL, SOURCE_TYPE/ID, SNAPSHOT_JSON, STATUS i EXPIRES_AT. Reús genèric PENDING compara termes congelats amb rerelectura FOR UPDATE, comprova venciment UTC exacte i evidència bancària; la recuperació de col·lisió MySQL 23000/1062 utilitza el mateix gate. GRUP/PACK busquen intents no notificats per IDPAG i obligació comercial, bloquegen i comproven que no existeixin journal signat, notification, payment, claim ni queue abans de tornar a oferir DS_ORDER. Absència d'esquema necessari no prova absència de càrrec.
5. **Resposta bancària.** public/api/redsys/callback.php custodia l'evidència signada, utilitza RedsysOrderCriticalSection i diferencia REVIEW de notificació validada; RedsysCallbackService compara DS_ORDER literal, import, EUR/divisa i terminal. La primera autorització tardana de PENDING caducat passa a REVIEW/incidència, sense nou job normal. La notificació i redsys_callback_queue passen al worker i processadors propis. No inferir factura, assignació acadèmica, PDF/QR, correu o AEAT només d'una intenció.
6. **Recuperació.** VerifiedIntentRetirementService i les façanes VerifiedCourseIntentRetirementService/VerifiedSharedIntentRetirementService (scripts privats retire-verified-course-intent.php i retire-verified-shared-intent.php) requereixen prova bancària final, locks de font/ordre, lectura autoritativa i comprovació de tots els termes. Si el recorregut és apte, escriu redsys_verified_intent_retirement, marca l'intent anterior CANCELLED i deslliga únicament el punter que encara li pertany. Per defecte, dry-run; ús restringit DEV/TEST, sense endpoint HTTP ni càrrec/factura ficticis. La migració és font versionada **no aplicada**.
7. **Errors i reconciliació.** Snapshot insuficient o termes divergents → 4xx/409; venciment malformat o passat → denegació; callback contradictori o càrrec/custòdia ja existent → REVIEW/conciliació, mai nou intent automàtic; caiguda de worker o cua → inspecció/reprocessament idempotent del canal, no repetició de CHARGE. La prova d'intercalacions entre entrada signada i lectura FOR UPDATE exigeix MySQL 8 de dues sessions i està expressament ajornada.

**Persistències afectades o consultades:** commercial_operation, commercial_operation_line, redsys_payment_intent, redsys_signed_callback_evidence, redsys_notifications, redsys_callback_queue, payment_transaction, payment_external_receipt_claim, redsys_verified_intent_retirement, enrollment_payment_flow_lock, factura/factura_linia/factura_registres i payment_allocation només als processos postcobrament que pertoquen. Notificacions, PDF/QR, outbox i AEAT són efectes de treballadors propis i **no** han estat executats en aquesta auditoria.

## Matriu de procedència i promoció selectiva

| Fitxer o conjunt | SHA Git de main / font | Estat verificat |
| --- | --- | --- |
| sif/src/Service/RedsysGroupPaymentIntentService.php | **74e7e2d9709b99be9e47fca4be9a15d8fdc29de1** | **Ja consolidat** des de #1077; delta GRUP originat a #976, sense fusionar #976 en bloc. |
| sif/src/Service/RedsysPackPaymentIntentService.php | **6dd4ecb02d8889fd2ee755cce871e967713dbbe3** | **Ja consolidat** selectivament; #856 continua propietària de F-01, no promocionar-la sencera. |
| sif/src/Service/RedsysPaymentIntentService.php | **9fe759bab50da2eb146896023b79256a31628f10** | **Ja consolidat** selectivament; #852 conserva F-03 fora del canvi. |
| sif/src/Service/VerifiedIntentRetirementService.php | **698585c38ab158ac98e9f1f7cb609c59b2ae238a** | **Ja consolidat**, motor compartit sense crear segona via administrativa. |
| sif/src/Repository/RedsysPaymentIntentRepository.php | **735edecb4cd2247693c1fd6e1a6786937d054204** | **Ja consolidat**; exclusion només ledger de retirades verificades + CANCELLED; si manca migració, bloqueig conservador. |
| sif/src/Service/CommercialTaxSnapshotGuard.php | **1c245f5bd3ca01473752c060672e9345daf93d32** | **Ja consolidat**; protecció fiscal abans de numerar, no garanteix plaça. |
| web/pagina_efectuar_pagament_automatic.php | **361cfe89ca969c24c8742a84da45db31609c5d6** | **Adaptat** respecte codi-drive/PAY **a3a5620864a31368edae63c0cd378f57c8ea87aa** i original **8f3487a2ecd45ba5852d6b84c693a486262fbbd0**; versió/nonce i client SIF. |
| web/pagina_efectuar_pagament_grup_automatic.php | **ca980c040e5e756fd8410367c0a7add3a1d08038** | **Adaptat** respecte codi-drive/PAY **4cdc1443a2dfef4e2b37989cde773ffad5f27561** i original **340b05b79de4a94e8868890ccb2605d38ee3c26d**; integració funcional completa propietària #976. |
| web/PagamentCursAutomatic.php; web/realitzaPagamentAutomatic.php | **36c2a6e15d49f04662fe0ad6d0a76dc847a20364** / **25dec43354acb7d369650c93e8800129b2ee87d4** | **Adaptats** vs codi-drive/PAY **65523a6ba8d70c0edb2d29844d4870fb41d056ec** / **ac472b2073243441d1a74fcc7b7eb26e115da42d**. No restaurar escriptors legacy. |
| web/ajax/enviarInscripcio.php | **31d3dcfc6195232a8b50dab12d74b49c3f5fec5e** | **Adaptat** vs codi-drive/web-actual **8bbb14c764ca4e576ef5da61812e7a3775a5c970** i original **2c730d9193ff36b698d341e329a8f77273e3f089**; congelació de places/versions segueix pendent de determinar funcionalment, no de copiar l'origen. |
| Fonts originals i codi-drive restants del recorregut | Fonts de contrast només; no equivalència 1:1 amb sif/src | **Substituïdes** com a runtime fiscal directe o **pendents de determinar** si s'han d'adaptar per altres UC; cap fitxer promocionat. |

Aquest contrast prova hashes, presència i contractes seleccionats dels fitxers comparats, **no un diff semàntic exhaustiu de tots els arbres**. Una diferència amb original no és per si sola un error. No s'han modificat original/ ni codi-drive/.

## Annex · traçabilitat per fitxer executable i límit de consum

| Fitxer (sif/ llevat de web/) | SHA blob verificat | Classificació i frontera |
| --- | --- | --- |
| src/Service/CoursePaymentCommercialStager.php | **a0ab69ce8be17fd3a87f80b97d6f305ed43366c8** | Ja consolidat; PRICE/TAX presents, CAPACITY null; regla de preu legacy-pending-balance-v1. |
| src/Service/PackPaymentCommercialStager.php | **9c372e6fd9a32cb8b8af12e8aeecef90b5502518** | Ja consolidat; PRICE/TAX presents, CAPACITY null; pack-authoritative-v1; F-01 d'altre propietari. |
| src/Service/GiftPurchaseCommercialStager.php | **e3220fb94ea6e0c728b2c1113760864e3c34b340** | Ja consolidat; PRICE/TAX presents, CAPACITY null; gift-purchase-v1; dret de regal i correu postcobrament no deduïts d'aquesta classe. |
| src/Service/GroupInvoiceCommercialStager.php | **e35702677880436af0f7cb648fc9c1f6c12be381** | Ja consolidat; PRICE/TAX presents, CAPACITY null; legacy-group-v1; conciliació propietària GRUP. |
| src/Service/UsocCommercialStager.php | **88f238ef853c6f64fb08770e54db96b7aa4d54bf** | Ja consolidat; PRICE/TAX presents, CAPACITY null; regles usoc-student-v1/usoc-entity-v1 diferents. |
| src/Service/PrismaStudentCourseCheckoutService.php | **b9d6f71770e36272ddc2b60cf04f6cc3d9fb78b6** | Ja consolidat; PRICE/TAX presents, CAPACITY null; validació de regla Alumne PrisMa. |
| src/Service/CourseIntentSnapshotValidator.php | **da2a66ad7aae2a73982a3f6ff3afe84afae7f0c1** | Ja consolidat; comprova curs/inscripció/import i descompte, però no acredita reserva universal. |
| src/Service/RedsysCoursePaymentIntentService.php | **debecacd26c09614a96fe161a466c3406722da5b** | Ja consolidat en el seu perímetre; crea/reusa CURS/USOC amb guard de TTL i preflight; dependències UC-063/106. |
| public/api/redsys/intents/create.php | **1b64fdab5f1cc029dc0626d135e8c196148c97c2** | Ja consolidat; entrada signada amb límit de SOURCE_TYPE, no via alternativa per eludir el stager. |
| public/api/redsys/course-intent.php | **2628916530eb4f653702f71daacb7bb95e9dd9d0** | Ja consolidat; entrada especialitzada CURS; autenticació/configuració d'entorn encara per comprovar al servidor. |
| public/api/redsys/group-intent.php | **8bc144196a0b9b109a40568703895cbadd2c4dc6** | Ja consolidat; entrada especialitzada GRUP; desplegament PAY sense evidència aquí. |
| public/api/redsys/gift-intent.php | **eb6b80e1accffde023d928d39747cf749ee8107c** | Ja consolidat; entrada especialitzada REGAL; no confirma dret ni notificació. |
| src/Service/RedsysCallbackService.php | **fbbbe4430615c08f9d7e659bae877c82e54a1221** | Ja consolidat; banc, import, terminal, REVIEW i encolament; no revalida places al callback. |
| public/api/redsys/callback.php | **15bf0259ffab16f13c4c5ee31626a3db17a25e14** | Ja consolidat; custòdia signada/lock d'ordre, incidència en REVIEW. |
| src/Service/RedsysCallbackWorker.php | **9ed38792d5c23dbac187b4b8b2e27320b38388e6** | Ja consolidat; consumidor de cua i reintents, funcionalitat completa d'UC-003 fora de la promoció UC-112. |
| src/Service/InvoiceService.php | **c3fa418373b14752b1ad90b1e86c2776dfcd6127** | Ja consolidat; emissió fiscal/moviment i cues de documents, provar per circuit sense duplicar owner. |
| src/Repository/NotificationOutboxRepository.php | **40e45329e0ce462b345871d7519d4a52abc56282** | Ja consolidat; idempotència de sortida, no prova SMTP. |
| src/Service/CoursePaymentNotificationService.php | **945c7c8be60f951d1670d2df5d994d5e27c587fb** | Ja consolidat, encola després de les condicions pròpies del curs; correu real NO EXECUTAT. |
| src/Service/PackPaymentNotificationService.php | **54d48c0d029279e9d244cdd4e16baa08c2abb0ad** | Ja consolidat, notifica segons rebut PACK; correu real NO EXECUTAT. |
| src/Service/GroupPaymentNotificationService.php | **56b71c993914d16af7b48ed0678032002477866c** | Ja consolidat, exigeix dades responsables abans d'intent atòmic; correu real NO EXECUTAT. |
| src/Service/GiftPaymentNotificationService.php | **081002e4883f1e1be9c66d413757737388a542c6** | Ja consolidat, sortida de REGAL; correu real NO EXECUTAT. |
| scripts/retire-verified-course-intent.php | **9760efc5968699e24638ea68449390a35e043b77** | Ja consolidat, wrapper CLI privat, no invocat amb dades reals. |
| scripts/retire-verified-shared-intent.php | **0dbf097812a0a4db9529f1ff0ef1d1ecf66f4e1f** | Ja consolidat, wrapper CLI privat, no invocat amb dades reals. |
| web/SifRedsysCourseIntentClient.php | **5d448ab6b97cc2a29b5bbb4fba683176072099b6** | Adaptat al contracte PAY/SIF; no es restableix la signatura legacy. |
| web/pagina_efectuar_pagament_taller_automatic.php | **0772493ed894014fe9d97599465c1a34dc5b2c3e** | Pendent de determinar pel contracte congelat complet en el seu canal: inspecció de presència/SHA, no E2E. |
| web/pagina_efectuar_pagament_regal_automatic.php | **54397e4acf61cc97bc70b21b53e2d2cb3eeb9cb3** | Pendent de determinar pel contracte congelat complet en el seu canal: inspecció de presència/SHA, no E2E. |

Cap de les files «ja consolidat» constitueix una certificació per si sola de l'operació completa. Fitxers fiscalment sensibles dependents d'altres UC no són candidats a substitució des de codi-drive ni original.

## Proves i evidència d'aquest nou tall

- **PASS · 22/22, FAIL 0:** controls estàtics independents sobre **15 fitxers font** llegits de main@eedccad53... via blobs GitHub. Sis preparadors PRICE+TAX; guard fiscal; callback i identitat; WEB confirmació; entrada HMAC; reús genèric/1062/UTC; GRUP/PACK lock+5 fonts; retirada bancària; manifest amb dependències i sense duplicats. El compare eedccad53...→8d903b28... preserva els 15 paths; aquests resultats són una revisió estructural, no proves PHP.
- **PASS · Node 22 sintaxi** per la font exacta del nou script sif/tests/uc112-pre-tpv-frozen-snapshot-contract.cjs. **PASS · 5/5 self-tests sintètics** de predicats positius/negatius. Script publicat amb el blob SHA contrastat localment; la prova sobre un checkout complet no s'ha executat.
- **NO EXECUTAT:** node sif/tests/uc112-pre-tpv-frozen-snapshot-contract.cjs sobre checkout complet i els **26 processos PHP** del runner ja integrat sif/tests/run-uc112-selective-offline.php, perquè aquest entorn té accés connector GitHub però no checkout local íntegre. No comptar-los com PASS.
- **NO EXECUTAT, ajornat expressament:** MySQL de dues sessions, dades reals, callback HMAC/Redsys real, conciliació bancària, flux de pagament/factura, AEAT, PDF/QR, outbox/SMTP, proves d'entorn DEV/TEST/PRE/PROD, construcció física i desplegament. GitHub Actions no executa passos recuperables i **no és un gate** ni es reintenta.
- **Sense canvi de runtime de negoci en aquesta PR:** s'hi afegeixen només aquesta auditoria i una regressió de només lectura; el codi productiu UC-112 ja ha estat incorporat per #1077. No es dupliquen fitxers propietaris.

## Bloquejos i properes comprovacions per categoria

**Codi/decisió:** completar contracte transversal de capacity_snapshot, reserva amb TTL i revalidació de plaça d'UC-115 quan deixi d'estar PAUSADA; harmonitzar versions/receptor fiscal segons decisions dels canals; no deixar que un PASS del lector bancari encobreixi aquestes absències. La concurrència callback/journal/retirement és el principal risc pendent de prova MySQL, no un FAIL reproduït aquí.

**Propietaris:** #976 (GRUP i integració), #856 (PACK F-01), #852 (genèric F-03), UC-106/107/063/069/115 i fronts de promocions/preus. **No** aplicar deltes competidors a fitxers d'aquestes PR; contrastar els seus HEAD contra main abans d'una eventual integració autoritzada.

**Configuració i entorn:** auditar migració redsys_verified_intent_retirement, índexs, InnoDB i esquemes en DEV/TEST; verificar secrets HMAC/configuració Redsys de manera privada, source roles, bloquejos i estat dels flags sense activar-los; posteriorment transaccions concurrents, casos de càrrec tardà, cobrament i documents fins a outbox/AEAT. Mai iniciar la retirada sense evidència de tancament bancari real. Cap d'aquests passos ha estat fet aquí.

**SUPERADA PER UC-112/42 i aquesta reauditoria** la fotografia anterior «la recuperació selectiva només és a la PR #1077». **No superades:** la manca de reserva/places homogènia ni les proves d'entorn i concurrència. La UC-112 **no** es declara finalitzada globalment.
