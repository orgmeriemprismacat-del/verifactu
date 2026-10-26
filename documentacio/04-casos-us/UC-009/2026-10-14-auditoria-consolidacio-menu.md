# UC-009 — Auditoria i consolidació selectiva del 14/10/2026

## 1. Tall, abast i criteri de vigència

Repositori `orgmeriemprismacat-del/verifactu`. Tall de lectura funcional: **`78e6878c15b86092f80fc294c69df74a97a77d6c`**; arbre `b67889ed369c932ac3bc1830112b423cca759050`. Base de publicació: **`7cb5a00398477989263df7ad8bc51eb1a85dcbe8`**, arbre `6b06ba379a3c786199e336c8c7dd5c2afe1a48b5`. El commit nou és fill directe del tall inicial: els seus vuit fitxers corresponen a GRUP V1, no al lot UC-009. `intranet/`, `AGENTS.md` i `codi-drive/` conserven els arbres/blobs revisats. No es reverteix aquell canvi ni s'afirma haver-lo auditat funcionalment.

Abast: entrada del worker AEAT, serialització, persistència d'intents i resultats, API d'operació, reconciliació, barrera del panell i promoció del diagnòstic de menú. Revisió estàtica dels serveis esmentats, no auditoria transitiva exhaustiva de cada repositori, mapper, emissor, verificador de fitxers o consumidor. S'han obtingut fonts seleccionades mitjançant GitHub; **no un checkout complet**. Només les fonts dels tests executats han estat materialitzades amb comprovació de blob prèvia.

Consultats `AGENTS.md`, el protocol i seccions pertinents del registre canònic de decisions, README dels canals/documentació, dossiers UC-009, PR relacionades i seguiments #723/#732. Aplicació de **DEC-GOV-2026-10-11-01** i **DEC-AEAT-UC009-2026-10-12-01**. No s'aprova cap regla fiscal, catàleg, excepció comercial, nou entorn ni autorització operativa. La petició actual autoritza consolidar codi/documentació, no executar migracions, desplegar o activar.

La vigència datada dels antecedents es reconcilia al [README](README.md) amb **SUPERADA PER** d'abast explícit. No s'esborren fonts ni es promociona UML no revalidat.

## 2. Integrat, en branca i absent al tall

| Peça | Evidència revisada | Estat real |
| --- | --- | --- |
| #774, HOLD persistent de control de flux | Head `f0e9b709755663664a31832fc34153a03d2ac049`, merge `c71bf635cb541924741f9a912099692a89e1c92c`; metadades GitHub i codi | Integrada. No tornar-la a implementar. Tres tests existents executats localment en aquest lot |
| #825, panell AEAT i notificacions | Head `ff45b5ab59628eb632cc4d7572e51c9fd49b21fa`, merge `8680b6e9076117ca7f89568e5208657442c6087b`; metadades i 83 paths consultats | Integrada, però les dues entrades UC-009 retornen 503 abans del bootstrap. No és un panell operatiu |
| Worker, context del ledger, API i reconciliacions | Lectura dels executables canònics indicada a la secció 3 | Presents a main. No s'assumeix execució per l'existència de classes |
| Diagnòstic `intranet/preflight-sif-registres-aeat-menu.php` | 404 al path canònic; font existent a `codi-drive/intranet-actual/` | Absència de promoció canònica confirmada; adaptada en aquest lot, encara no integrada fins a la fusió autoritzada |
| #213, font històrica | Head preservat `9a583db69eeaddf02b343050e1c833fdc752df71`, seguiment #732 | No recuperar tota la branca. Les 45 rutes i els 12 deltes del seu inventari no queden tots reconciliats aquí |
| #180, requisits històrics | Head preservat `7701368e9783d13f0a6cc144d7f0ea9674c0bf03`, seguiment #723 | L'arxiu administratiu no descarta requisits ni prova equivalència completa amb serveis nous |

Consultades les PR obertes del repositori i les cerques UC-009/nom del diagnòstic. No s'ha identificat un front que promogui aquest diagnòstic. No es toca `AGENTS.md`, el registre, `intranet/README.md` ni `documentacio/README.md`: hi treballen #843 (`8489d15f885dc17a0d3e16dc3b6da3d1369de8b0`), #853 (`4561491dfbb224eabc99681881d6c3d1a9acd568`), #860 (`4b03f62348810f32d61766b3cb5b8d235a6f3c56`) i els índexs #851/#859. S'han consultat metadades/descripcions de fronts, no tots els hunks de totes les PR.

#841, notificacions de pagament, continua OPEN/DRAFT a `44a1080dcbdb0238cd1023fb88e239b68007f40c` al tall de consulta. No és evidència de notificació AEAT lliurada. No s'implementa un consumidor competidor ni es reobren les proves REGAL expressament aparcades.

## 3. Recorregut comprovat estàticament i límits

### Remissió

El productor ha d'haver congelat el registre fiscal i creat la cua abans d'entrar en UC-009. No s'ha reauditat aquí cada canal productor d'`issueInvoice()` ni la generació PDF/QR; és la frontera amb emissió/documentació, no una funcionalitat que aquest worker hagi de recrear.

`sif/scripts/run-aeat-worker.php` exigeix CLI i selector TEST o PROD coherent amb configuració i endpoint. Manté preflight, release gate productiu, inspecció d'esquema i comprovació d'abast fiscal abans de processar. `SerialWorker` contrasta el context de transport, serialitza amb lock MySQL, considera el primer element pendent en ordre fiscal i respecta `REVIEW`, `DEAD_LETTER`, espera i HOLD persistent. La barrera no es retira en aquest lot.

`FiscalQueueProcessor` reclama amb context de propietat, valida payload i dependències de rectificació, crea l'intent abans del transport i separa la resposta remota de la confirmació local. `FlowControlledTransport` exigeix persistir el HOLD abans de xarxa; una fallada en guardar el temps d'espera posterior conserva el resultat i el HOLD i demana revisió.

`SoapTransport` reconstrueix l'XML del snapshot, comprova intent/evidència preassignats, inicia la custòdia privada abans de cURL, aplica mTLS/HTTPS/verificació TLS i conserva la resposta amb hash/HTTP. L'endpoint productiu exigeix release i el revalida en enviar. Ni construir el transport ni mostrar un preflight constitueix enviament.

### Errors i recuperació

Una fallada anterior a enviament segueix la política de fallada/reintent; resultat remot incert, resposta no verificable o fallada de custòdia posterior a la petició implica revisió, no reintent SOAP cec. El processador també tracta recuperació de claims obsolets i fallada local després d'un resultat remot terminal. La persistència efectiva i les curses entre dues connexions **no s'han executat**.

L'estat de cua `SENT` significa resultat remot processat, **no necessàriament acceptació fiscal**: cal consultar `ACCEPTED`, `ACCEPTED_WITH_ERRORS` o `REJECTED` del registre/intent.

### Operador i reconciliació

La ruta preparada és pàgina → JS same-origin → `intranet/ajax/sif/sifAeat.php` → `SifInternalAeatClient` → `sif/public/api/aeat/operations.php`. **Actualment s'atura al 503 incondicional de pàgina/bridge abans de sessió.** El codi posterior preservat no és un recorregut navegable acreditat.

El client canònic fixa host segons entorn, HTTPS, path signat coincident, HMAC i no redireccions. L'API exigeix POST, autenticació HMAC i READ; les dues mutacions exigeixen també RECONCILE. El bridge preparat comprova CSRF per mutacions. No s'han provat sessió, permisos, nonce ni CSRF en HTTP real.

`AeatReviewReconciliationService` bloqueja la cua REVIEW i l'últim intent, exigeix un resultat terminal persistent, destí/release coherents i resposta ancorada; compara el hash de la petició amb el snapshot immutable, confirma estat i registra actor/esdeveniment. `AeatEvidenceReconciliationService` exigeix l'últim intent UNCERTAIN, verifica parell privat, ancoratge independent SHA-256/HTTP 200, UUID, ordre, endpoint, mode, release i XML, analitza la resposta i concilia transaccionalment. **Cap dels dos torna a cridar SOAP.** No s'ha executat MySQL ni la verificació real del bundle privat.

### Persistència, documents i notificacions

El recorregut es recolza en `fiscal_queue`, `aeat_submission_attempt`, `aeat_flow_control`, el registre/factura i `errors_verifactu`, amb journal operacional i evidència privada de petició/resposta. Els repositoris i verificadors invocats no s'han tots reauditat internament ni provat contra dades reals. XML/evidència AEAT no substitueix custòdia del PDF/QR de factura.

Les incidències poden alimentar el circuit de notificacions integrat per #825. S'ha llegit `intranet/cli/sync-sif-notificacions.php` i `SifIncidentSyncApplication`: CLI → ConnexioIntranet → flag de sincronització, BD física `intra_dev`, origen DEV, HTTPS/path, actor/rols i audiència → client signat `incidentSyncPage` → runner de projecció. No s'ha executat el runner ni reauditat totes les seves dependències, cursor, persistència o UI. **No s'afirma projecció completa, correu enviat ni SMTP operatiu.**

### Pins principals de lectura

Tots corresponen al tall inicial; la revalidació de base no canvia aquestes fonts. Són blobs, no commits. Els pins d'execució complets són al manifest d'evidències.

| Ruta | Git blob |
| --- | --- |
| `sif/scripts/run-aeat-worker.php` | `eae36bc415181f69ac015cfa9942ceea0058589c` |
| `sif/src/Aeat/SerialWorker.php` | `e909da264a039b3a75da8f39d1af03299cd16080` |
| `sif/src/Service/FiscalQueueProcessor.php` | `4f0e52916def2356de34888830f3bfb5fc8c9263` |
| `sif/src/Aeat/SoapTransport.php` | `ad26a6bd08236020633d1637a77bfa0cf0481419` |
| `sif/public/api/aeat/operations.php` | `47373efa16bc032e05dd2a1904c6e9aad6e27bb7` |
| `sif/src/Service/AeatReviewReconciliationService.php` | `e19537fe35ebea8bc72dd991eac8f608ce41f5fd` |
| `sif/src/Service/AeatEvidenceReconciliationService.php` | `e570122e08a7478951ddf3583f7a9d763af66f37` |
| `intranet/SifInternalAeatClient.php` | `f2f4923f4712184a82bd7f3a22aac42d89b4ebc5` |
| `intranet/cli/sync-sif-notificacions.php` | `016f46427626b775360c6e4d1a7ac510e2cb137e` |
| `intranet/SifIncidentSyncApplication.php` | `40f3f0ad5fb09c1089dab7bd27c7ceaa9db2ac10` |

## 4. Comparació i consolidació per fitxer del lot

El prefix de procedència de les sis peces del panell és `codi-drive/intranet-actual/`. Es conserva immutable en aquest lliurament. No s'ha necessitat restaurar `original/`; l'equivalència transitiva de sessió/menú històrics queda pendent de determinar, no es declara absent per manca d'un mateix path.

| Peça necessària | Classificació | Acció i límit |
| --- | --- | --- |
| `sif-registres-aeat.php` | Adaptat i ja consolidat | Font `30608ac6...`; canònic `7d8650c8...`. Preservar 503 i cos preparat. No copiar la pàgina antiga per activar-la |
| `ajax/sif/sifAeat.php` | Adaptat i ja consolidat | Font `402c67bf...`; canònic `a8f1ad5e...`. Preservar barrera i client canònic |
| `js/sif-registres-aeat.js` | Adaptat; revisió parcial del contingut | Font `7c3cfbab...`; canònic `444a8b52...`. S'han llegit les accions principals i el preflight, no el diff exhaustiu ni executat navegador |
| `css/sif-registres-aeat.css` | Ja consolidat, idèntic | Mateix blob `49bd28c1f952c21e2d2c273d503c10a6fbd4368a` als dos paths |
| `SifInternalAeatClient.php` | Adaptat i ja consolidat | Font `c35d8094...`; canònic `f2f4923f...`. Conservar restriccions d'entorn/host/path/TLS més noves; diferent no significa incorrecte |
| `preflight-sif-registres-aeat-menu.php` | Pendent de promoció al tall; adaptat en aquesta branca | Font `8582d4dc05a6ec33b17ec71374003ea950709375`. Entrada CLI canònica nova, sense bootstrap HTTP ni secrets |
| `SifAeatMenuDiscovery.php` | Adaptació nova del diagnòstic | Extracció de consultes i contracte de resultat, errors redaccionats i comprovació completa de lectura |
| `ConnexioIntranet.php` + `InvoiceReadDatabaseConnection.php` | Ja consolidats; reutilitzats sense canvi | Substitueixen la dependència antiga per la frontera preparada de lectura DEV/TEST. No s'estén a PRE/PROD |
| Sessió, actor, menú general, assets i permisos | Pendent de determinar/qualificar transitivament | No promocionar tot `inc/` ni restaurar escriptures fiscals legacy per completar el panell |
| Workflow específic UC-009 | Adaptat | Afegeix triggers/lint/execució de diagnòstic i del runner de barrera existent; conserva proves anteriors |
| Dossier/README/evidència nous | Consolidació documental acotada | Enllaços i vigència datada; fitxes/UML històrics no promocionats en bloc |

## 5. Defectes reproduïts i contracte del diagnòstic adaptat

S'ha executat una còpia exacta de la font amb dobles sintètics, sense BD: (1) `execute()=false` produïa exit 0 i `ok=true`; (2) una excepció de connexió exposava literalment el missatge sintètic. Són dos **FAIL reproduïts dels criteris**, no incidents observats en producció. Les regressions del codi adaptat els cobreixen.

La font original ja usava `ok` com a descobriment sense duplicats; l'absència de menú no prova per si sola un error. Es conserva aquest significat i s'afegeixen `discovery_complete`, `menu_entry_unique`, **`ready_to_activate=false` sempre** i estat explícit del panell. El nou diagnòstic no qualifica RBAC, sessió, API PAY ni autoritza inserir el menú.

La lectura comprova prepare, bind, execute, store_result, bind_result i fetch, rebutja files invàlides/UTF-8 incorrecte i elimina dades parcials davant error. Com que `mysqli_stmt::fetch()` pot retornar NULL també per truncament, es comprova el recompte contra `num_rows` després de `store_result`. Referències primàries: [fetch](https://www.php.net/manual/en/mysqli-stmt.fetch.php) i [store_result](https://www.php.net/manual/en/mysqli-stmt.store-result.php). Els dobles comproven fallades a cadascuna de les dues consultes; el driver MySQLi real continua pendent.

```sh
php intranet/preflight-sif-registres-aeat-menu.php
```

Només CLI. Per HTTP retorna 404 abans de carregar dependències; aquest guard s'ha revisat estàticament, **no provat amb servidor HTTP**. Exit 0 = una única entrada trobada; exit 2 = absent o duplicada; exit 1 = lectura/configuració fallida. Cap exit autoritza activació. Només SELECT preparats sobre `apartats`: `ID`, `ICONA`, `NOM`, `NIVELL`, `URL`, `ID_NIVELL_PARE`, `ROLS_VISUALITZAR`, `ORDRE`. Les cadenes de rols es mostren, no s'interpreten ni aproven.

Dependències canòniques: `SIF_ENV=development` amb `intra_dev`, o `test` amb la fixture local ja definida `sif_test_uc001_identity_intra`; `SIF_LEGACY_INTRANET_DB_DSN`, `_USER` i `_PASSWORD` privats. No es crea una BD INTRANET TEST oficial ni s'autoritzen dades productives. El lector existent només accepta aquestes fronteres i SELECT; no s'ha modificat. Cal verificar esquema i permís SELECT abans d'una prova real autoritzada. El diagnòstic no inclou l'antic carregador de secrets ni cap credencial.

## 6. Proves executades i reproducció

PHP **8.4.24 CLI**, fonts seleccionades amb hashes contrastats. Resultats finals, sense sumar dues vegades les cinc configuracions negatives incloses en els 41 escenaris:

| Prova | Resultat | Abast |
| --- | --- | --- |
| Diagnòstic nou | **41 escenaris / 188 comprovacions PASS, 0 FAIL** | Dobles de connexió, errors a dues consultes, neteja, truncament/recompte, UTF-8 i cinc subprocessos CLI del lector real amb configuració sintètica rebutjada abans de MySQL |
| Runner existent del panell bloquejat | **8 PASS, 0 FAIL** | GET/POST/PUT/HEAD representats en includes CLI de les dues entrades completes; no HTTP ni sessió |
| Tests existents de FlowControlledTransport | **3 mètodes PASS, 0 FAIL** | HOLD previ, fallada de persistència posterior i espera de 300 s; PDO/transport dobles |
| PHP lint | **13 fitxers PASS** | Dotze fonts del manifest i reproductor; no lint de tot el repositori |
| Font antiga del diagnòstic | **2 FAIL reproduïts abans de l'adaptació** | Execució amb retorn false ignorat i error intern exposat; dades sintètiques |
| Suite completa `sif/tests/run-uc009-tests.php` | **NO EXECUTAT** | Manquen pdo_mysql, mbstring, MySQL i checkout complet; no s'ha executat `TestDatabase::fresh()` ni migracions |
| HTTP/JS real, MySQL/concurrència, certificats/AEAT, PDF/QR, notificacions/SMTP, hosting | **NO EXECUTAT** | No extrapolar els PASS locals ni els PASS històrics de #825 |

```sh
php intranet/tests/test-uc009-menu-discovery.php
php intranet/tests/run-uc009-panel-disabled.php
php documentacio/05-proves-i-evidencies/uc009-consolidacio-2026-10-14/comprova-lot.php /ruta/al/snapshot
```

El reproductor contrasta tots els blobs abans d'incloure codi, fa lint i reutilitza els tests existents. Rebutja un snapshot diferent amb exit 2; és evidència datada, no un nou runner general ni substitut de CI/MySQL. [Manifest i resultats](../../05-proves-i-evidencies/uc009-consolidacio-2026-10-14/resultats.json). El workflow conserva les proves estàtiques/client ja existents i afegeix les del lot; l'edició del workflow **no acredita la seva execució remota**.

## 7. Pendents separats i criteri de lliurament

**Codi, consolidació o decisions pendents:** completar l'inventari de deltes #732, especialment configuració/templates i proves no revalidades; tancar la dependència transitiva i el tall de sessió/RBAC/menú sense treure la barrera prematurament; mapar els requisits #723 de subsanació/anul·lació, mapper, fiscalitat i documents als serveis actuals. L'absència d'una classe antiga no prova absència funcional; una rectificativa tampoc substitueix automàticament subsanació/anul·lació. No es reobre F3 ni es converteixen pendents fiscals en decisions aprovades. No es declara que tota la UC només esperi proves d'entorn.

**Configuració, dades i proves posteriors:** prova positiva MySQLi del diagnòstic sobre esquema autoritzat; MySQL 8 aïllat per ledger/cua/reconciliació i dues connexions; estat físic de migracions, sense deduir-lo del fitxer SQL; sessió real/rols/CSRF/HMAC/menú; certificat privat i release/endpoints per entorn; petició/resposta AEAT TEST amb evidència privada; coherència d'estats i recuperació sense segon enviament; projecció de notificacions i documentació PDF/QR quan intervinguin. No s'ha fet cap connexió a hosting, importació, activació, desplegament o SMTP. Es respecten les verificacions ajornades.

**Lliurament d'aquest lot:** codi adaptat + dependències canòniques reutilitzades + tests/workflow + dossier/pins. **Pendent de revisió i fusió autoritzada. UC-009 NO TANCADA, PRE/PROD NO-GO.** La fusió eventual tampoc acreditaria E2E ni eliminaria el 503.
