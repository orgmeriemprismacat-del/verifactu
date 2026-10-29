# UC-063 · Reauditoria i correcció de recuperació CURS

> **Continuació:** [18 · Cobertura del nucli i retorn USOC](18-cobertura-nucli-i-retorn-usoc-2026-10-16.md). **SUPERADA PER l'ampliació de #993** la limitació a CURS i els recomptes del primer commit: lector CURS/USOC_ALUMNE i 50 casos. La resta d'aquest document conserva el tall i les evidències originals; cap merge o prova d'entorn queda implícit.

**Tall immutable:** `main@ac7ca979e6e9019bf425f60054038c9f60a8b6d4` (arbre `4acbe126b9719c44bcd8c030f28129cff73d4df5`). Reconsultat abans de preparar la publicació. **UC PARCIAL, no acabada; NO-GO operatiu.** Fonts completes recuperades selectivament via connector, no clon complet ni prova d'instal·lació. Els blobs de base i les execucions consten a [l'evidència](../../05-proves-i-evidencies/UC-063/2026-10-16-estat-recuperacio.json).

## Regles i límit de la revisió

Consultats AGENTS, README arrel/documentació/SIF, registre i protocol DEC-GOV-2026-10-11-01, DEC-FRAC-2026-10-11-01..06, DEC-INT-PACK-GRUP-2026-10-12-01, DEC-UC014-PAY-INTENT-2026-10-12, DEC-PAY-BILLING-CONFIRM-2026-10-12-01, dossiers UC-063/UC-112, configuració d'entorns i plantilla PR. Lectura dirigida del registre extens, sense revalidar tot el catàleg històric.

La intenció precedeix TPV; no és cobrament ni factura. Intenció caducada/no pendent exigeix conciliació, no una nova ordre automàtica. La matrícula persisteix segons DEC-UC106-2026-10-16-01; UC-115 continua PAUSADA. Es preserven els terminis històrics NULL i la distinció entre pagador, receptor fiscal i finançament USOC. Cap nova política fiscal, baixa acadèmica, renovació o activació es decideix aquí. REGAL continua aparcat.

La revisió cobreix el productor genèric i la seva recuperació, wrappers CURS/USOC/PACK/GRUP en els trams d'intenció, entrada signada/callback, worker com a frontera i consulta d'estat CURS. No certifica tots els assets/includes de les pantalles ni els executors fiscals, SMTP, PDF o AEAT de les UC dependents.

## Integració comprovada i fronts reservats

| PR | Estat consultat | HEAD |
| --- | --- | --- |
| #652 | MERGED, recuperació 23000/1062 | `76f02384b849ccde4e7575cb1a52b8e86cb915c6` |
| #875 | MERGED, ordre exacta al callback i caducitat genèrica | `7a9f8ad3665c6dffe3d36563fe7d482bc80a7854` |
| #898 | MERGED, journal/custòdia i locks | `fee07bfb70f9a69c421472534cdd336035a2bcd2` |
| #901 | MERGED, CLI | `f542e9dae8c763e5d89fa3748f3a33359f625114` |
| #904 | MERGED, checkout/gateway WEB-PAY | `445a4073a47dfe117b71e51eeed69b8e5697f4f5` |
| #984 | MERGED, contracte DS_ORDER/EUR/terminal i UTC CURS/USOC | `cfca2d251ceac7c64413f82dc3ec06a651b4e6af` |
| #986 | MERGED, dossier 16 postmerge | `d169d4a5cf84f70214907b70a91fff6e439fdcb2` |
| #989 | MERGED, reauditoria UC-112 i CI multizona | `7f68231dcbd455d1527435615edab159cfa20a75` |
| #960 | CLOSED sense merge propi, SUPERADA PER #984 | `6cd21028fd1b7fd035997df1a6920db8c3d6a7f2` |
| #955 | OPEN, propietària de README UC-063 | `a3c6b95cbb0ddc71fd5a7834050d5d2955e652fc` |
| #874 | OPEN, client PAY; no copiar de nou | `574c6c11839bfd9e91da0140596a3ab7dbf7833e` |
| #885 | OPEN, candidata d'integració de client/retorn | `a86de5f8436742b72bc2bca6dce276a74a80317f` |
| #852 | OPEN, assumpció escolar i serveis compartits | `0ea489d3a2e9fb3e01a5a84c448eacc77bfa6506` |
| #856 | OPEN, consentiment fiscal PACK/GRUP | `87fd02d5ba85e4db67459a2e6a4fd2c4fe4347a8` |
| #862 | OPEN, outbox GRUP | `a876f93e44c43fbddb2c61458db3963ba12c49db` |
| #962 | OPEN, bridge fiscal i classificador del resultat | `477a20406560a09c3128502e1ec09039702ba989` |

Llistats de fitxers contrastats per #955/#874/#885/#852/#856/#862/#962. Cap modifica `RedsysCoursePaymentStatusService.php` ni el workflow UC-063 en els heads indicats. No es toquen els seus paths. La presència parcial de millores del client/retorn a main no acredita integració de tot el delta de #874/#885.

**Dependència documental #955:** README de main encara diu «#875 no integrada»; la branca #955 encara presenta #960 com pendent. No s'edita aquest fitxer per competir amb el seu front. En reconciliar #955, enllaçar dossiers 16/17, reflectir #984/#986/#989 integrades, #960 superada i resultats locals amb SHA. La nota del dossier 16 permet trobar aquesta reauditoria sense substituir l'històric.

## Recorregut real, persistència i recuperació

| Pas | Entrada/consumidor real | Efectes i errors |
| --- | --- | --- |
| Preparació PAY | `web/pagina_efectuar_pagament_automatic.php` | Tall/drenatge, gateway/hosts, credencials abans d'intenció, token/gate de matrícula, revocació i confirmació fiscal. Error abans del formulari bloqueja preparació; no és autorització de cobrament. |
| Client intern | `web/SifRedsysCourseIntentClient.php` → `/api/redsys/course-intent.php` | POST HMAC, rol PAYMENT_CHANNEL, TLS/timeouts, resposta literal ordre/import/EUR/terminal/IDPAG. Timeout amb resultat incert exigeix reutilització/consulta, mai segona matrícula o càrrec cec. |
| Wrapper CURS/USOC | `RedsysCoursePaymentIntentService::createForPayCheckout` | Lector WEB autoritatiu, lock per inscripció, intenció no notificada única, snapshot/confirmació/importe i UTC. El stager comercial i la intenció són persistències diferents. USOC segons model explícit, no inferit només de descompte. |
| Altres entrades | `intents/create.php`, wrappers PACK/GRUP; REGAL identificat però aparcat | API genèrica POST/HMAC/rol, actor imposat pel servidor; PACK deriva al servei especialitzat. Els guards de reús dels wrappers preserven snapshot/operació. No s'ha certificat tot el seu settlement. |
| Intenció genèrica | `RedsysPaymentIntentService::create` → `RedsysPaymentIntentRepository` | `redsys_payment_intent`, snapshot immutable i PENDING. Format bancari literal abans del ledger REGAL, import exacte. Duplicat només 23000/1062 → FOR UPDATE; fila equivalent/vigent reutilitzada; divergència/no pendent/caducitat 409, alta amb termini invàlid 422, altra UNIQUE conserva excepció. Sense CHARGE, factura, document o correu en aquest servei. |
| Formulari | PAY → `inc/apiRedsys.php` | Ordre/import retornats per SIF, cèntims enters, HMAC_SHA512_V2. Retorn amb selector públic `view`, ordre/IDPAG a sessió privada. Retorn de navegador no confirma diners. |
| Recepció | `callback.php` → `RedsysSignatureValidator`, `RedsysOrderCriticalSection`, journal | Firma/comerciant, lock per ordre compartit amb worker; evidència signada commit independent abans del processament canònic. Clau retirada/desconegut/conflicte signat → quarantena/REVIEW. Una excepció posterior no esborra la recepció custodiada. |
| Callback canònic | `RedsysCallbackService` | Lock d'intenció i coincidència literal d'ordre/import/EUR/terminal. `redsys_notifications`; autorització vigent nova → `redsys_callback_queue`; KO → ERROR; primera autorització tardana/no pendent → REVIEW/incidència, sense job nou. Duplicat retorna job existent; no reconstrueix un job absent. |
| Worker | `process-redsys-callback-queue.php` → `RedsysCallbackWorker`/dispatcher | Recupera claims obsolets, fencing abans de processar, comprova journal, delega snapshot a handler. PROCESSED exigeix ok + UUID factura/pagament. Funcional 409/422 o intents esgotats → incidència; transitori → retry. La fiscalitat, documents privats, outbox/projecció WEB i notificació són responsabilitats posteriors UC-003 i canal; no s'han executat. |
| Consulta CURS | client de retorn → POST HMAC `/api/redsys/course-status.php` → `RedsysCoursePaymentStatusService` | Només SELECT; confirma existència d'ordre exacta/CURS/IDPAG. PENDING sense callback i caducat/invàlid → REVIEW en la candidata. VALIDATED amb job complet → CONFIRMED encara que passi el TTL després de cobrar; no amagar un cobrament existent. Sense job → PROCESSING, no autoritza reintent. |

**Recuperació no automatitzada:** conciliació d'intenció caducada, journal en revisió, resultat bancari incert i notificació sense job. Aquesta correcció no crea un recuperador econòmic, no reencola ni canvia snapshots. L'estat només informa; una incidència exigeix el procediment financer corresponent. PDF disponible/entregat no es dedueix de CONFIRMED.

## Defectes reproduïts i correcció acotada

1. Base `RedsysCoursePaymentStatusService` blob `0e703aaba7572f0a1d069222be9166ce6a3cfe0f`: si no hi ha notificació, retorna PENDING sense mirar EXPIRES_AT. Reproduït amb data passada, pròxima passada UTC, calendari impossible i text invàlid.
2. La consulta per DS_ORDER sota col·lació permissiva pot retornar una fila amb caixa diferent; el lector només comprovava CURS/IDPAG. Reproduït amb doble PDO que entrega aquella fila, i amb ordre emmagatzemada absent. És fallada del contracte lector, no prova de fuga HTTP o cobrament real.

**Canvi executable únic:** aquest servei compara també DS_ORDER literal amb l'entrada ja normalitzada pel contracte preexistent; no altera el trim de l'API. Sense notificació, tracta termini no buit com UTC estricte, amb round-trip de calendari; caducat/invàlid → REVIEW. NULL/buit històric es conserva. No persisteix REVIEW ni cap baixa. CANCELLED/REVIEW i notificacions ERROR/VALIDATED mantenen prioritat. S'afegeix regressió driver-free amb les classes completes i repositoris reals, que rebutja qualsevol SQL diferent dels tres SELECT esperats.

## Contrast de procedència i consolidació

| Fitxer necessari | Classificació al tall | Resolució |
| --- | --- | --- |
| `web/SifRedsysCourseIntentClient.php` | ADAPTAT, ja consolidat en els trams llegits | Main `5d448ab6...` vs drive `81b6a19c...`: confirmar facturació, origen HTTPS estricte, wire EUR/ID/ordre i transport. Preservar millores; #874/#885 segueixen candidates, no assumir deltes sencers integrats. |
| `web/pagina_efectuar_pagament_automatic.php` | ADAPTADA | Main `361cfe89...` vs drive `a3a56208...` i original `8f3487a2...`: gates servidor, intenció abans d'HTML, cèntims i retorn privat. No promocionar de nou; sense tocar el front #885. |
| `web/inc/PayCourseReturnContext.php`, `PayCourseStatusClient.php` | JA CONSOLIDATS com a peces presents; paritat HTTP pendent | Lectura estàtica de sessió privada i client HMAC. No prova de tots els assets/rutes. |
| Drive `CoursePaymentReturnStatus.php` / `SifRedsysCourseStatusClient.php` | SUBSTITUÏTS en el recorregut privat canònic llegit | Drive requereix order/idPag a query i valida menys el retorn. No copiar-lo per resoldre l'estat; preservar privacitat de main. |
| API, servei/repositori d'intenció i callback/journal/worker | JA CONSOLIDATS per les responsabilitats traçades | Nucli SIF canònic, sense equivalent SIF a l'arrel PAY de drive inventariada. No restaurar escriptures legacy. SHA al manifest. |
| `RedsysCoursePaymentStatusService.php` | ADAPTAT en aquest lot des del canònic | Correcció de lectura/reconciliació descrita; no trasplantament de drive. |
| `run-uc063-course-status-offline.php` | NOU canònic de prova | 23 casos, connexió simulada que rebutja escriptures i consultes inesperades. |
| `.github/workflows/uc063-offline-idempotency.yml` | ADAPTAT | Triggers/lint del lector i dependències; tres runners en UTC/Madrid/Tokyo; job MySQL preservat íntegre. |
| Dossier 16 / nou dossier 17 / evidència | ADAPTAT / NOUS revalidats | Històric conservat amb SUPERADA PER limitada al tall; README reservat a #955. |
| Includes/assets no llegits íntegrament i configuració real hosting | PENDENT DE DETERMINAR | No diagnosticar absència ni declarar aplicació completa. |

**Pendent de promoció confirmat des de drive: cap** en l'abast revisat. Això no certifica totes les dependències transitives. Original i drive només s'han llegit; no s'hi desenvolupa ni s'hi modifica res.

## Proves del lot i estats independents

PHP CLI **8.3.6**, font de base comprovada per SHA de blob. Candidat = base + delta acotat publicat; classes completes, cap mètode extret/substituït ni SifException simulat. PDO i files SQL simulats, no MySQL.

| Comprovació executada | Resultat |
| --- | --- |
| Nou runner contra lector base exacte | **FAIL reproduït: 17 PASS / 6 FAIL**, exit 1; variants dels dos defectes, no sis defectes independents |
| `php -d date.timezone=<zona> sif/tests/run-uc063-offline.php` | **36/36 × 3 PASS** |
| `php -d date.timezone=<zona> sif/tests/run-uc063-expiry-probe.php` | **2/2 × 3 PASS** |
| `php -d date.timezone=<zona> sif/tests/run-uc063-course-status-offline.php` | **23/23 × 3 PASS** |
| Zones | UTC, Europe/Madrid, Asia/Tokyo; **183 execucions**, no 183 requisits diferents |
| Lint PHP | **36 fitxers PASS** del snapshot canònic; llista exacta al manifest, no tot el repo |
| YAML del workflow / sintaxi Bash dels run blocks | **PASS local**, no execució Actions |
| MySQL 8, dues sessions, col·lació efectiva, HTTP/HMAC, banc, worker fiscal, SMTP/PDF/QR/AEAT i E2E | **NO EXECUTAT / ajornament d'entorn preservat** |
| PHP 8.2/8.4 a Actions | Consultar checks del SHA publicat; aquests PASS locals són PHP 8.3.6 |

**DOCUMENTAT:** aquest lot i evidència. **IMPLEMENTAT:** base de productor/callback a main; correcció lector i CI només en branca fins a integració autoritzada. **PROVAT/VERIFICAT:** contractes offline i lint indicats, no tot el circuit. **DESPLEGAT:** no acreditat ni executat. No es transforma failure d'Actions sense passos en FAIL de negoci o PASS; incidència històrica #793.

## Pendents de codi i dependències

- Integrar aquest delta només després de revisió i autorització expressa; no s'ha fet merge.
- Reconciliar l'índex amb #955 i revalidar #874/#885 contra main, sense restaurar clients/pantalles antics. Defecte i prova d'estat queden resolts en aquesta branca, no a main.
- #962 continua propietària del contracte `status` escalar del bridge fiscal compartit, projecció i comprovació transaccional de documents. No s'edita el bridge ni el classificador aquí.
- #852/#856/#862 conserven assumpció escolar, consentiment plural i notificacions GRUP. No són un bloqueig universal de la mera creació d'intenció ordinària, però no certificar els seus recorreguts com implementats a main.
- Recuperació operativa d'intenció incerta/caducada i notificació sense job requereix conciliació; no hi ha renovació automàtica implementada en aquest lot. USOC té creador diferenciat; el lector d'estat revisat admet CURS, no s'ha ampliat a USOC.

## Configuració, dades i proves d'entorn posteriors

Respectar ajornament de proves d'entorn fins al final del desenvolupament: MySQL/InnoDB dues connexions i índexs/col·lacions, wrappers i transaccions, imports/preus/conveni reals, UTC PHP/MySQL, identitats HMAC separades, WEB/PAY del mateix entorn, comerç/terminal/callback/gateway i flags/drenatge. No es connecta a BD operativa ni es llança `TestDatabase::fresh()`.

Després: timeout de preparació amb intenció ja creada, recàrrega, caducitat sense callback, callback tardà/KO/replay/contradicció, cancel·lació, cua perduda, recuperació worker i un únic efecte econòmic; fracció/factura prèvia segons UC-003/004/014/112. SMTP, PDF/QR/custòdia i AEAT es validen en les seves fronteres. No s'infereix que la migració històrica estigui buida o pendent a partir d'aquestes proves sintètiques.

**Lliurament parcial de codi, proves, CI i documentació. Cap merge, desplegament, FTP, migració de BD, nova tarifa, correu ni activació de flags.**
