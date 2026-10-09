# UC-063 · Crear una intenció Redsys des de l'ecommerce

**Auditoria contrastada:** 2026-10-09. **Referència base:** main 3b50a7b5bbc08c70bb552cd4af3856e1ed1c2078. **Estat:** PARCIALMENT VALIDADA; no lliurable ni desplegament acreditat.

## 1. Objectiu, abast i límits

L'usuari confirma una compra o un pagament pendent; el canal servidor valida les dades comercials, configura el TPV, obté o reutilitza una intenció SIF immutable i signa el formulari que presentarà a Redsys. **Crear la intenció no acredita cobrament, no crea una factura i no autoritza mostrar un rebut.** El callback, la cua i la contabilització són UC-003/051/052, amb dependències UC-001/002/004. Els canals de compra depenen d'UC-014 (CURS), UC-015 (PACK), UC-016 (GRUP), UC-017 (REGAL), UC-019 (USOC) i de les regles de cobertura comercial compartides.

Actor funcional: comprador/pagador en un formulari web. Actors tècnics: adaptador servidor pay.prisma.cat i API interna SIF. Redsys intervé en una etapa posterior, no és actor de la inserció d'intenció. **Autorització verificable:** el backend intern utilitza firma HMAC, identificació i rols; això no prova per si sol l'autorització de l'usuari final a cada pantalla. No hi ha evidència inspeccionada de configuració o activació en PRODUCCIÓ.

### Precondicions i dades

* Captura/validació servidora d'origen, inscripció/reserva, deute encara pagable, situació de descomptes, titular, import exacte, divisa, terminal i vigència.
* La crida directa al servei principal exigeix DS_ORDER, SOURCE_TYPE, SOURCE_ID, EXPECTED_AMOUNT, CURRENCY, TERMINAL i SNAPSHOT no buit. IDPAG és opcional en el servei comú, però els orquestradors de CURS/PACK/GRUP apliquen regles pròpies.
* Els tipus executables acceptats pel servei principal són CURS, PACK, GRUP, REGAL i USOC_ALUMNE. No declarar operatius CANVI_CURS_DIFERENCIA ni FACTURA_ABANS_COBRAR.
* El DS_ORDER és l'identificador tècnic d'intent; no deduplicar cobraments legítims diferents només per IDPAG.

## 2. Els quatre estats

| Superfície | ORIGINAL immutable | ACTUAL PRODUCCIÓ | DESENVOLUPAT/main | FINAL objectiu |
| --- | --- | --- | --- | --- |
| CURS: preparació del TPV | original/web/pagina_efectuar_pagament_automatic.php: formulari Redsys generat de dades POST (l. 84-143) | **NO VERIFICAT** | codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_automatic.php: mode legacy o cutover; consulta intenció autoritativa només en cutover (l. 215-256); a main com a còpia de procedència, no al directori web/ | Adaptador final controlat a web/, sense dades comercials autoritatives del navegador |
| CURS: client SIF | no localitzat equivalent a original/web | **NO VERIFICAT** | codi-drive/pay-prisma-cat-canvis-verifactu/SifRedsysCourseIntentClient.php: HTTPS, signatura interna, comprovació d'host i resposta (l. 5-107) | Integració autenticada, abast per identitat, contracte provat i reconciliada amb UC-014 |
| PACK | original/web/PagamentGrupAutomatic.php i pàgines de pagament relacionades, sense equivalència 1:1 validada | **NO VERIFICAT** | sif/src/Service/RedsysPackPaymentIntentService.php; endpoint genèric intents/create.php amb derivació PACK | Snapshot econòmic i participant fixats, protegits i proves E2E |
| GRUP | original/web/realitzaPagamentGrupAutomatic.php i pàgina de grup | **NO VERIFICAT** | sif/public/api/redsys/group-intent.php i RedsysGroupPaymentIntentService.php; PR #240 pendent i conflictiu | Unicitat comercial, escandall de participants i fraccions compatibles amb la factura de grup |
| REGAL | original/web/realitzaPagamentRegalAutomatic.php i pantalles associades | **NO VERIFICAT** | sif/public/api/redsys/gift-intent.php i RedsysGiftPaymentIntentService.php | Token de comprador verificable, titular i import congelats, callback idempotent |
| USOC | flux d'inscripció/afiliació original; activació no acreditada | **NO VERIFICAT** | desviació de CURS dins RedsysCoursePaymentIntentService::create (l. 86-92) i createUsocIntent | Titular i desdoblament fiscal/finançament server-side, sense dades imposades pel navegador |
| Intenció SIF genèrica | no hi ha taula/redsys_payment_intent al codi ORIGINAL examinat (no equival a prova de BD antiga) | **NO VERIFICAT** | servei, repositori i migració redsys_payment_intent presents a main | Inserció/lectura idempotent i transaccional, collisions concurrentes tractades |
| Callback i worker | callback legacy al codi original; exemple de mutacions a inscripcions per IDPAG | **NO VERIFICAT** | sif/public/api/redsys/callback.php, RedsysCallbackWorker i dispatcher; PR #267 draft per fencing | Cobrament confirmat/correlacionat i mai deduït de l'intent |

**Nota:** codi-drive és font de comparació, no carpeta executable definitiva; la mera presència del fitxer no prova desplegament. No s'ha modificat original/.

## 3. Flux comprovat i alternatives

**Flux A — CURS:** PagamentCursAutomatic::mostrar / __mostrarPagamentTargeta construeix el formulari de captura; pagina_efectuar_pagament_automatic.php, en cutover, crida SifRedsysCourseIntentClient::create; el client fa POST signat a /api/redsys/course-intent.php. L'endpoint exigeix PAYMENT_CHANNEL, consulta context real mitjançant LegacyCourseSnapshotRepository i construeix intenció a RedsysCoursePaymentIntentService::create. L'orquestrador congela l'operació comercial, controla pendents/fraccions i invoca RedsysPaymentIntentService::create. Després, la pàgina utilitza ds_order i amount retornats i signa paràmetres Redsys. Desactivat el cutover, la pàgina manté el flux legacy sense crear intenció SIF. No hi ha acreditació de quin mode opera a producció.

**Flux B — PACK:** /api/redsys/intents/create.php autentica i exigeix algun rol configurat a redsys.intent_create_roles; quan SOURCE_TYPE=PACK invoca RedsysPackPaymentIntentService::create, que incorpora referències de l'operació comercial. Falta prova de la identitat del client i del snapshot a cada pantalla final.

**Flux C — GRUP:** /api/redsys/group-intent.php exigeix PAYMENT_CHANNEL i bandera de cutover; RedsysGroupPaymentIntentService reconstrueix context de llegat i cobraments pendents. El PR #240 no està integrat i afecta el mateix endpoint genèric.

**Flux D — REGAL:** /api/redsys/gift-intent.php utilitza autenticació interna i RedsysGiftPaymentIntentService. Cobertura completa navegador→signatura→callback encara no acreditada.

**Errors comuns:** camp o snapshot invàlid → rebuig; mateix DS_ORDER i dades semànticament equivalents → mateix UUID i idempotency_reused=true; mateix DS_ORDER amb diferències → conflicte; abandonament bancari → PENDING no cobrat; callback fora de termini → conciliació UC-003/051/052, no marcar-lo cobrament automàticament; factura prèvia i canvi acadèmic entre inici i notificació → política de cobertura i conciliació abans de decidir la destinació fiscal.

## 4. Codi, base de dades i evidències exactes

| Component | Ruta en main i línies | Blob SHA consultat | Fet contrastat |
| --- | --- | --- | --- |
| API genèrica | sif/public/api/redsys/intents/create.php:19-83 | 5cb65378b29414193b3838c38bc632db09faf798 | POST, autenticació HMAC, role gate, actor servidor, deriva PACK |
| API curs | sif/public/api/redsys/course-intent.php:28-96 | cc708611a4134b61a9aa0375cd4a09a7feddbce3 | POST signat, PAYMENT_CHANNEL, dades consultades del llegat |
| API grup | sif/public/api/redsys/group-intent.php:23-96 | 8d77c02ff45287bb358a60dc1f9b58662feb4057 | POST, role gate, flag cutover |
| API regal | sif/public/api/redsys/gift-intent.php:21-78 | 3dc04cdc585196b3ea4c810f2f792b1e4e35a0f3 | POST signat i handler regal |
| Servei intenció | sif/src/Service/RedsysPaymentIntentService.php:21-94,230-275,287-383 | acc973a82d664ca75aa01dd84aa684d7141ddbc4 | Validacions, canonicalització, mateixa ordre vs conflicte |
| Repositori | sif/src/Repository/RedsysPaymentIntentRepository.php:7-19,81-109 | 6ae977bf6e9cfb4ce0a0c2eaac38965abfa91414 | Cerca per DS_ORDER, INSERT; altres lectures de referència |
| Migració | sif/database/migrations/2026_06_19_000002_create_redsys_payment_intent.sql:1-21 | 3f8dafc33169ead2bc64bb09292e93f2f4465f60 | Clau única DS_ORDER, UUID, import, snapshot JSON, PENDING, índexs |
| Client curs | codi-drive/pay-prisma-cat-canvis-verifactu/SifRedsysCourseIntentClient.php:5-107 | 81b6a19ce97c2f03a161fc4fe894abb2c1cc044b | HMAC sol·licitud i resposta SIF |
| Pantalla curs | codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_automatic.php:215-308 | a3a5620864a31368edae63c0cd378f57c8ea87aa | Tall condicionat, merchant data, formulari HMAC_SHA512_V2 |
| Pantalla original | original/web/pagina_efectuar_pagament_automatic.php:84-175 | 8f3487a2ecd45ba5852d6b84c693a486262fbbd0 | Construcció legacy de formulari Redsys |

La BD defineix UNIQUE(DS_ORDER), però **els SELECT i INSERT de RedsysPaymentIntentService::create es fan separadament**. Sota carrera, un segon INSERT pot fallar per la unicitat: no s'ha localitzat dins d'aquest mètode un tractament que converteixi aquesta col·lisió en reús equivalent o conflicte tipificat. Cal prova MySQL concurrent i una correcció coordinada amb altres PR que editen el repositori.

## 5. Traçabilitat acció → pantalla → codi → dades → UML → proves

| Acció | Pantalla / endpoint | Classe / mètode | Dades | Diagrama | Prova existent o exigida | Estat |
| --- | --- | --- | --- | --- | --- | --- |
| A01 Confirmar CURS | PagamentCursAutomatic::mostrar; pagina_efectuar_pagament_automatic.php | SifRedsysCourseIntentClient::create; RedsysCoursePaymentIntentService::create | inscripcions, context llegat, operació comercial | Seq. CURS, activitat CURS | RedsysCoursePaymentIntentServiceTest, RedsysCourseCutoverBoundaryTest; execució pendent | Implementat en fonts; no provat ara |
| A02 Validar actor/canal | /api/redsys/course-intent.php; /api/redsys/intents/create.php | InternalApiAuthenticator::authenticate | internal_api_request | Seq. genèrica | InternalApiAuthenticatorTest; permís denegat a verificar | Implementat; no provat ara |
| A03 Congelar snapshot | endpoints → servei comú | RedsysPaymentIntentService::create | redsys_payment_intent | Classes, seq. i estats | RedsysPaymentIntentTest | Implementat; no provat ara |
| A04 Reutilitzar/conflicte | endpoint genèric | findByDsOrder; sameIntent; insert | UNIQUE DS_ORDER | Activitat genèrica | RedsysPaymentIntentTest + nova carrera SQL | Parcial: prova concurrent pendent |
| A05 Preparar PACK | /api/redsys/intents/create.php | RedsysPackPaymentIntentService::create | operació comercial, snapshot PACK | Seq. PACK | RedsysPackPaymentIntentServiceTest, E2E pendent | Implementat al SIF; canal no verificat |
| A06 Preparar GRUP | /api/redsys/group-intent.php | RedsysGroupPaymentIntentService::create | snapshot de grup, saldo, UUID_OPERACIO | Seq. GRUP | RedsysGroupPaymentIntentServiceTest, PR #240 | Parcial, no desplegat acreditat |
| A07 Preparar REGAL | /api/redsys/gift-intent.php | RedsysGiftPaymentIntentService::create | reserva regal, snapshot | Seq. REGAL | RedsysGiftPaymentIntentServiceTest | Parcial |
| A08 Preparar USOC | /api/redsys/course-intent.php | RedsysCoursePaymentIntentService::createUsocIntent | inscripcions i cobertura USOC | Seq. CURS, branca USOC | RedsysUsocPreproductionScriptTest | Parcial |
| A09 Signar/enviar a TPV | pagina_efectuar_pagament_automatic.php | RedsysAPI::createMerchantParametersV2/createMerchantSignatureV2 | DS_MERCHANT_*; credencial de l'entorn | Seq. CURS | Boundary formulari + E2E amb Redsys sandbox | Desenvolupat en codi-drive; no verificat prod |
| A10 Recepció posterior | /api/redsys/callback.php | RedsysCallbackService, Dispatcher, Worker | redsys_notifications, redsys_callback_queue i transaccions posteriors | Estats i components | RedsysAsyncFlowTest, RedsysCallbackWorkerTest | Fora de creació, frontera UC-003 |

## 6. Reorganització i decisions

* **Conservar sense tocar:** original/ íntegrament; sif/ intacte fins que correccions dirigides superin proves.
* **No traslladar ara:** versions completes de codi-drive/web-actual ni codi-drive/pay-prisma-cat-canvis-verifactu a web/. Cal verificar com es serveixen realment les pàgines i analitzar conflictes amb PR #227 i #240.
* **No duplicar:** RedsysPaymentIntentService, repositori, clients i signador del TPV entre UC-014, 015, 016, 017 i 063. La UC-063 documenta el contracte compartit.
* **Conservar històrics:** documentacio-pendent-validacio/06-fitxes-funcionals/uc-063.md i documentacio-pendent-validacio/07-uml-integrat/uc-063-crear-intencio-redsys.md.
* **Incorporar documentació contrastada:** fitxa, inventari, matriu i UML a documentacio/04-casos-us/UC-063/. Aquest moviment no implica reescriptura ni desplegament de codi.

## 7. Blocadors i criteris d'acceptació

**B1 / crític:** comparar i reconciliar PR #227 (toca RedsysPaymentIntentRepository i course-intent), #240 (intents/create), #267 (worker), #211 (callback), i PRs UC-014/015/017/019 de tall; diverses divergeixen de main. Cap merge funcional automàtic sense rebase, proves i revisió de regressions.

**B2 / crític:** test MySQL controlat de dues creacions simultànies amb mateixa ordre/payload idèntic i diferent. Exigir exactament un registre i resultat tipificat, no error intern genèric; revisar transacció, READ COMMITTED/REPEATABLE READ i conflicte unique.

**B3 / crític:** E2E de cada canal contra pagament de prova amb claus/configuració pròpies; importar evidència amb DS_ORDER/UUID anonimitzats, registre, versions del codi i comprovació que no hi ha CHARGE abans del callback verificat.

**B4 / crític:** casos RI-01 factura empresa ja emesa, RI-02 denegat→nou DS_ORDER, RI-03 fraccions, RI-04 bloqueig d'URL coberta, RI-05 callback tardà sobre baixa/canvi, RI-06 diferència de curs no implementada com a tipus.

**B5:** demostrar permisos d'usuari i abast en tots els formularis, protecció CSRF quan es fa servir sessió/navegador, defensa de paràmetres client, API HMAC i configuració de merchant host/callback.

**B6:** confirmar paritat del codi amb preproducció/producció i els permisos SQL; no inferir de main. CI separat de tests locals. Sense evidència de desplegament l'estat **DESPLEGAT és NO VERIFICAT**.

### Declaració de verificació

**DOCUMENTAT:** revisió parcial amb SHA, fitxa i traçabilitat. **IMPLEMENTAT:** servei + migració + canals parcials visibles en fonts. **PROVAT:** hi ha tests al repositori, però no s'han executat com a part d'aquesta auditoria. **VERIFICAT:** les propietats de codi explicitades estan contrastades estàticament, no el seu comportament E2E. **DESPLEGAT:** NO VERIFICAT. **LLIURABLE:** NO; fins a B1-B6.

Per a UML de superfícies i fluxos, vegeu 02-uml-actual-final.md. Per a l'acceptació i les evidències, vegeu 03-proves-i-riscos.md.

## 8. Complement de recuperació de col·lisió (branca de treball)

El tractament tipificat de UNIQUE DS_ORDER, absent al `main@eda2f15`, s'ha afegit únicament a `audit/uc-063-race-ds-order-2026-10-09`. El servei captura `PDOException` **només** per SQLSTATE 23000, errno 1062, rellegeix DS_ORDER `FOR UPDATE`, comprova `sameIntent`, reutilitza UUID equivalent i retorna conflicte 409 per dades diferents. No està provat a MySQL ni desplegat. Les mancances de concurrència identificades a la secció 4 són la fotografia de `main`; vegeu [04 · Traçabilitat, UML i proves](04-carrera-ds-order-2026-10-09.md).
