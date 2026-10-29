# UC-063 — Contractes tècnics actuals: endpoints, dades, estats i recuperació

**Versió auditada (no entorn desplegat):** \`main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7\`. **Data:** 29/10/2026. **Classe documental:** desenvolupament / contracte de codi; no és una ADR nova ni un nou requisit fiscal. Complementa la [fitxa funcional i auditoria canònica](27-auditoria-documental-uml-sif-2026-10-29.md); els fitxers 01/02/03 romanen com a històric i exemples. Consulta [matriu d'acceptació actual](29-matriu-acceptacio-tracabilitat-2026-10-29.md) abans de proclamar comportament provat.

## 1. Fronteres, responsabilitats i components reals

| Frontera | Fitxer de codi a main | Responsabilitat real al tall |
| --- | --- | --- |
| Pàgina CURS | [web/pagina_efectuar_pagament_automatic.php](../../../web/pagina_efectuar_pagament_automatic.php) | Guard comercial, confirmació i generació del formulari bancari només amb ordre/import retornats |
| Client CURS | [web/SifRedsysCourseIntentClient.php](../../../web/SifRedsysCourseIntentClient.php) | POST intern HMAC-SHA256, HTTPS verificat, comparació de DS_ORDER/import/IDPAG/EUR/terminal a la resposta |
| Entrada CURS | [course-intent.php](../../../sif/public/api/redsys/course-intent.php) | HMAC, PAYMENT_CHANNEL, cos màxim 65.536 bytes, IDPAG canònic; crea amb \`RedsysCoursePaymentIntentService::createForPayCheckout\` |
| Entrada PACK genèrica | [intents/create.php](../../../sif/public/api/redsys/intents/create.php) | HMAC, rols \`redsys.intent_create_roles\`; \`RedsysGenericIntentSourceGuard\` admet PACK i WITHDRAWN_COURSE_DEBT, no altres orígens |
| Entrada GRUP | [group-intent.php](../../../sif/public/api/redsys/group-intent.php) | HMAC, PAYMENT_CHANNEL, flag de tall, confirmació fiscal i orquestrador de grup |
| Entrada REGAL | [gift-intent.php](../../../sif/public/api/redsys/gift-intent.php) | HMAC, PAYMENT_CHANNEL, confirmació i doble gate de cutover/drenatge; canal no acreditat com a activat |
| Consulta CURS | [course-status.php](../../../sif/public/api/redsys/course-status.php) | HMAC, PAYMENT_CHANNEL, cos màxim 4.096 bytes, identificadors canònics; només lectura amb quarantena |
| Servei genèric | [RedsysPaymentIntentService.php](../../../sif/src/Service/RedsysPaymentIntentService.php) | Normalització exacta, validació snapshot, guàrdies de cobrament/descompte, alta/reús, bloqueig i conciliació |
| Servei CURS | [RedsysCoursePaymentIntentService.php](../../../sif/src/Service/RedsysCoursePaymentIntentService.php) | Context comercial autoritatiu, saldo/confirmació, lock per inscripció, TTL i reús |
| Serveis PACK/GRUP | [PACK](../../../sif/src/Service/RedsysPackPaymentIntentService.php), [GRUP](../../../sif/src/Service/RedsysGroupPaymentIntentService.php) | Condicions comercials, límits de receptors/fraccions, staging sota transacció |
| Persistència | [RedsysPaymentIntentRepository.php](../../../sif/src/Repository/RedsysPaymentIntentRepository.php) | Cerca, \`FOR UPDATE\`, INSERT, lectura i marcat REVIEW |
| Retorn read-only | [RedsysCoursePaymentStatusService.php](../../../sif/src/Service/RedsysCoursePaymentStatusService.php) | Projecció de notificació signada, journal, cua i resultats; no canvia la comptabilitat |
| Frontera posterior | [RedsysCallbackService.php](../../../sif/src/Service/RedsysCallbackService.php), [RedsysCallbackWorker.php](../../../sif/src/Service/RedsysCallbackWorker.php) | UC-003/051/052: recepció, verificació, encolat i efectes posteriors, fora de l'alta UC-063 |

Les classes són PHP reals; les capes en els UML no impliquen que WEB i SIF comparteixin procés PHP o base de dades. [Entorns](../../../sif/config/ENVIRONMENTS.md) defineix el mapatge i els secrets per DEV/TEST/PRE/PROD. Les pantalles llegades d'\`original/\` i \`codi-drive/\` només són fonts comparatives, no executables canònics. La Intranet no és actor necessari de l'alta de la intenció; intervé en altres UCs de descomptes, pagaments i administració, sense mutació directa d'aquesta UC.

## 2. Contractes HTTP observats al codi

**Totes les rutes següents són POST interns; no s'hi ha fet cap crida HTTP en aquesta auditoria.** La firma de petició i el rol provenen d'\`InternalApiAuthenticator\`, no de camps lliures del JSON. Els codis 4xx són deliberats, però no s'ha verificat la paritat de reverse proxy o hosting.

| Ruta | Entrades de negoci llegides / guàrdies | Resposta de codi | Particularitats |
| --- | --- | --- | --- |
| \`/api/redsys/course-intent.php\` | \`idpag\`, \`requested_amount\`, \`terminal\`, \`billing_confirmation\`; PAYMENT_CHANNEL | \`{"ok":true,"intent":{...}}\` | HMAC; validació IDPAG abans de legacy; TTL \`redsys.course_intent_ttl_seconds\` (per defecte 1800 s), classe exigeix 300–86.400 s |
| \`/api/redsys/intents/create.php\` | \`source_type\`, resta del payload genèric (\`ds_order\`, \`idpag\`, \`source_id\`, \`expected_amount\`, \`currency\`, \`terminal\`, \`snapshot\`, \`expires_at\`); actor/rol signats | \`{"ok":true,"intent":{...}}\` | PACK deriva a servei propi; WITHDRAWN_COURSE_DEBT passa pel servei genèric amb flag i entorn DEV/TEST; CURS/GRUP/REGAL/USOC han d'emprar entrada específica |
| \`/api/redsys/group-intent.php\` | \`idpag\`, \`requested_amount\`, \`terminal\`, \`billing_confirmation\`; PAYMENT_CHANNEL | \`{"ok":true,"intent":{...}}\` | \`SIF_REDSYS_GROUP_CUTOVER_ENABLED\`; cal revisar el front independent #976 |
| \`/api/redsys/gift-intent.php\` | \`gift_id\`, \`terminal\`, \`billing_confirmation\`; PAYMENT_CHANNEL | \`{"ok":true,"intent":{...}}\` | \`SIF_REDSYS_GIFT_CUTOVER_ENABLED\` + \`SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED\`; REGAL aparcat/NO-GO |
| \`/api/redsys/course-status.php\` | \`ds_order\`, \`idpag\`; PAYMENT_CHANNEL | \`{"ok":true,"payment":{"ds_order":...,"idpag":...,"status":...,"queue_status":...,"uuid_factura":...,"uuid_payment":...}}\` | Entrada read-only, dades fiscals identificatives només en condicions de resultat terminal comprovat |

**Retorn de l'alta genèrica:** \`uuid_intent\`, \`ds_order\`, \`status=PENDING\`, \`idempotency_reused\` (booleà), \`idpag\`, \`source_type\`, \`source_id\`, \`expected_amount\`, \`currency\`, \`terminal\`. Els orquestradors poden adaptar el seu retorn al contracte del canal; **el client CURS comprova específicament el camp \`amount\`**, a més de la resta d'identitats. Ni el snapshot complet ni les dades fiscals privades formen part del contracte genèric de resposta.

**Validacions compartides actuals:**
- \`DS_ORDER\` nova: literal string ASCII amb expressió \`^[0-9]{4}[A-Za-z0-9]{0,8}$\`, sense \`trim\`, case-fold o cast; la consulta d'estat admet forma històrica ASCII alfanumèrica de 4–40 caràcters, però compara exactament l'identificador guardat.
- \`IDPAG\`: int positiu o representació decimal canònica; rebutjar booleans, floats, zeros inicials, espais i overflow.
- Import: decimal EUR exacte, màxim dos decimals, positiu; no acceptar valors subcèntim ni usar float per comparar el rebut bancari.
- \`terminal\`: als orquestradors de CURS/PACK/GRUP es comprova representació numèrica d'1–3 dígits. \`source_type\` només es valida per la ruta autoritzada.
- Reintent de \`DS_ORDER\` PENDING: exactament mateix snapshot/camps + no caducat + absència d'evidència bancària; si divergeix, 409 i conciliació, sense reescriure l'operació.

**Errors principals**, segons \`SifException\`: 400 entrada/lectura HTTP, 401 autenticació, 403 rol, 404 consulta d'estat no trobada, 405 mètode, 409 conflicte de negoci/estat, 422 identitat/payload invàlid i 503 servei indisponible. CURS/genèric/status capturen 5xx sense filtrar rutes o secrets (\`REDSYS_COURSE_INTENT_UNAVAILABLE\`, \`REDSYS_INTENT_CREATE_FAILED\`, \`REDSYS_COURSE_STATUS_UNAVAILABLE\`); no extrapolar exactament aquesta política d'error a tots els endpoints especialitzats sense prova pròpia.

**Important:** el contracte de resposta exitosament calculat **no** acredita que s'hagi signat el formulari, ni que Redsys hagi autoritzat el càrrec; no exposar UUID de factura o pagament en un estat PENDING com si fos confirmació.

## 3. Dades, constraints i transaccions

Taula principal: [migració \`2026_06_19_000002_create_redsys_payment_intent.sql\`](../../../sif/database/migrations/2026_06_19_000002_create_redsys_payment_intent.sql), InnoDB, \`UUID_INTENT\` PK, \`DS_ORDER\` UNIQUE, \`IDPAG\`, \`SOURCE_TYPE/SOURCE_ID\`, \`EXPECTED_AMOUNT DECIMAL(12,2)\`, \`CURRENCY\`, \`TERMINAL\`, \`SNAPSHOT_JSON JSON\`, \`STATUS\`, \`CREATED_BY\`, \`EXPIRES_AT\` i dates; col·lació de la migració \`utf8mb4_unicode_ci\`. Un SELECT que troba la fila segons la col·lació **no demostra equivalència literal de DS_ORDER**. L'índex únic protegeix duplicats SQL; la validació semàntica evita que el sistema reutilitzi una ordre aliena.

| Persistència addicional | Enllaç verificat o funció | Frontera |
| --- | --- | --- |
| \`redsys_notifications\` | \`DS_ORDER\` de callback signat; consulta i comprovació literal en servei | UC-003 |
| \`redsys_signed_callback_evidence\` | Custòdia durable de signatura i hash vinculada a \`DS_ORDER\`; migració [14/10](../../../sif/database/migrations/2026_10_14_000001_add_redsys_signed_callback_evidence.sql) | UC-003/051 |
| \`redsys_callback_queue\` | **NO conté DS_ORDER** en la migració base: \`UUID_INTENT\` FK a \`redsys_payment_intent.UUID_INTENT\`, \`NOTIFICATION_ID\` FK a \`redsys_notifications.ID\`, \`STATUS\`, \`RESULT_JSON\`, \`UUID_FACTURA/UUID_PAYMENT\`, \`ATTEMPTS\`; [migració de cua](../../../sif/database/migrations/2026_06_19_000003_create_redsys_callback_queue.sql) | UC-003/052 |
| \`payment_transaction\` | Fets de cobrament post-callback, correlació per DS_ORDER; no és escrit per la simple creació | UC-002 i dependències |
| \`payment_external_receipt_claim\` | Evita reús quan existeix \`RECEIPT_KEY='DS_ORDER|...'\` | Control compartit |
| \`redsys_payment_intent_revocation\` i retirada verificada | Relacions de revocació / cancel·lació; [migració 12/10](../../../sif/database/migrations/2026_10_12_000010_add_redsys_intent_revocation.sql) | Fluxs de recuperació/UC-112 |

**Transaccions i concurrència:** \`RedsysPaymentIntentService::createInternal\` adquireix transacció pròpia només si el caller no la manté; el commit té barrera d'ACK i el rollback és best-effort. \`persistFencedIntent\` fa SELECT inicial, INSERT, i recupera només SQLSTATE \`23000\` / MySQL \`1062\`; un reús rellegeix sota \`FOR UPDATE\` i compara \`DS_ORDER\`, IDPAG, origen, import, divisa, terminal, snapshot JSON canonicalitzat, actor i venciment. També comprova **cinc fonts** abans de retornar la intenció: evidència signada, notificació, cobrament, claim extern i cua. Qualsevol consulta bancària fallida falla tancada: no es tracta com a “sense cobrament”.

CURS imposa \`GET_LOCK('sif:uc014:course:' + SOURCE_ID, 8)\` amb alliberament verificat, i limita alhora reintents CURS/USOC d'una mateixa inscripció. PACK i GRUP poden obrir transaccions pròpies de staging; en GRUP existeixen bifurcacions de lectures WEB/selecció/UC-091 i de compres compartides. **No** afirmar atòmic un commit entre dues BD diferents sense estudiar l'orquestrador concret. La recerca de dades WEB ha de respectar la connexió autoritzada del mateix entorn; la Intranet no participa necessàriament a la transacció de la intenció.

**Schema implantat:** **NO VERIFICAT** contra \`sif_dev\`, \`sif_test\`, \`sif_pre\` ni producció. Les migracions a Git no certifiquen execució sobre MySQL. No executar les suites destructives sobre bases amb dades reals.

## 4. Estats reals i visibilitat de resultats

No confondre tres màquines d'estats:

| Àmbit | Valors observables significatius | Interpretació |
| --- | --- | --- |
| \`redsys_payment_intent.STATUS\` | \`PENDING\`, \`CANCELLED\`, \`REVIEW\` (altres = incoherent en lector CURS) | Preparació/revocació/revisió; no \`CONFIRMED\` bancari |
| \`redsys_notifications.STATUS\` | \`RECEIVED\`, \`VALIDATED\`, \`ERROR\`, \`REVIEW\` | Resultat de recepció/verificació del callback |
| \`redsys_callback_queue.STATUS\` | \`QUEUED\`, \`RETRY\`, \`PROCESSING\`, \`PROCESSED\`, \`INCIDENT\` | Processament asíncron posterior; no equival per si sol a factura íntegra |
| Projecció \`course-status\` | \`PENDING\` / estat d'espera o venciment, \`PROCESSING\`, \`REJECTED\`, \`CANCELLED\`, \`REVIEW\`, \`CONFIRMED\` | Lectura inferida només a partir d'identitat, notificació i cues concordants |

El servei d'estat retorna \`CONFIRMED\` **només** amb notificació validada, cua PROCESSED, UUID de factura i pagament no buits, i \`RESULT_JSON\` coherent amb aquests UUID i un estat terminal admès. Un KO signat coherent produeix \`REJECTED\`, i una quarantena o contradictori porta a \`REVIEW\`. El resultat de la cua pot contenir etapes AEAT/document/PDF encara pendents; per tant \`CONFIRMED\` del cobrament **no** significa que l'AEAT ja hagi acceptat el registre ni que el document s'hagi entregat. Les dades de retorn no es projecten entre ordres, intents o notificacions diferents.

## 5. Seguretat, privacitat, operació i desplegament

- **Confiança:** HMAC intern sobre petició, identificador de request, marca temporal/nonce i rol; compravenda del navegador sempre revalidada en servidor. \`created_by\` ve de l'actor HMAC, mai del JSON públic.
- **Exposició:** JSON de creació genèrica sense snapshot complet ni NIF/adreça; consulta d'estat exigeix identificadors vinculats i suprimeix UUIDs en quarantenes; enllaços de retorn públics no substitueixen la consulta interna autenticada.
- **Auditabilitat:** DS_ORDER literal, UUID_INTENT, \`CREATED_AT\`/\`UPDATED_AT\`, snapshot congelat, journal signat, notificacions, job, claims i traça fiscal posterior. Els logs no han d'incloure claus HMAC, dades bancàries ni PII completa.
- **Reintents:** un reintent web no pot inventar una nova ordre si ja hi ha rebut bancari, callback en cua, intenció incoherent o expiració. Fallida d'ACK de commit obliga a reconciliació i a no repetir cecs el cobrament.
- **Configuració:** HMAC/rol, secret, host HTTPS, cutover, confirmació fiscal, TTL i extensions PDO/OpenSSL/mbstring són per entorn. Preflights a [scripts PRE](../../../sif/scripts/preflight-redsys-course.php) i [entorns](../../../sif/config/ENVIRONMENTS.md). No confondre flags documentats amb flags actius.
- **Desplegament:** ruta SIF \`sif/public/\` sota DocumentRoot de PAY, WEB separat. DDL/flags/FTP/host i proves TPV queden fora d'aquesta PR documental.
- **Observabilitat:** no declarar cap mètrica concreta, alarma activa o retenció temporal d'errors que no s'hagi verificat en la configuració desplegada. El monitoratge de cua i incidències és dels UC-003/051/052.

Per a la vista de classes sobre els constructors PHP del tall auditat, vegeu el [diagrama de classes 27 §4.7](27-auditoria-documental-uml-sif-2026-10-29.md#47-classes-i-dependencies-php-actuals). La validació de Mermaid en aquesta PR és estructural; no s'afirma renderització automatitzada.

## 6. Contractes compartits i compatibilitats

- [Decisions de fraccionament](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md): cada cobrament confirmat no cobert pot comportar nova factura, però **no** una nova factura quan es crea la intenció.
- [Cobrament preexistent / factura anticipada](../UC-004/README.md): si hi ha factura vigent abans del cobrament, les assignacions posteriors no emeten una segona factura.
- UC-015 / UC-016 / UC-088 / UC-091 / UC-130 tenen escopes de selecció, receptor, quote i staging pròpies; la UC-063 **no** transforma tota selecció multi-receptor en una intenció genèrica sense autorització del comandament dedicat.
- UC-106/112/116: identificació canònica, recuperació bancària i justificants de descompte. Els guards actuals poden rebutjar pagaments que l'esquema històric permetia.
- **No estan acreditats:** el merge i QA global de la candidata GRUP #976, totes les variants REGAL, verificació de dades reals, operacions amb AEAT, enviament correu i desplegament.

## 7. Checklist tècnica de manteniment

- [x] Components, classes, rutes, identitats, estats i SQL contrastats estàticament amb main@6a92f061.
- [x] Taules, PK/FK de la cua i fonts de bloqueig bancari documentades des de codi/migracions.
- [x] Error contract, caducitat, transaccions, entorns i límits de seguretat distingits de prova E2E.
- [ ] Execució de tests i comprovació de configuració/DDL física: **pendent de QA d'entorn**, no document absent.
- [ ] Confirmació que #976 i qualsevol front concurrent preserva aquests contractes: **pendent d'integració d'aquella PR**.
- [ ] Correspondència futura de la versió SIF efectiva amb declaració responsable global: **pendent de lliurament de producte**, no una declaració per UC.
