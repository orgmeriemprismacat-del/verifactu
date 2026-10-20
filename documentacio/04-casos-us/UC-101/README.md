# UC-101 · Auditoria i consolidació del domini PAY, TLS i entorns

> **ESTAT VIGENT UC-101, 20/10/2026 — CINQUÈ LOT.** La fotografia anterior del realpath de secrets continua com a històric; queda **SUPERADA PER aquest lot** respecte a la reobertura del symlink i als errors no estructurats del preflight. La PR #1187 continua DRAFT / NO-GO, sense merge ni desplegament.

## Cinquè lot executiu — diagnòstic de secrets recuperable

### Defecte reproduït i codi corregit en branca

El loader anterior validava el path resolt del secrets INI però feia el parse del path original. Un enllaç simbòlic podia canviar entre les operacions. La nova versió utilitza **el path real ja validat** tant per comprovar permisos com per interpretar l'INI, i no deixa escapar warnings del parser. No hi ha evidència d'explotació real.

El preflight de domini anterior podia acabar en excepció no estructurada quan detectava un INI insegur, ambigu o invàlid. Ara captura aquesta fallada al seu perímetre de càrrega i escriu JSON amb ok=false, production_authorized=false, checks.runtime_secrets_loadable=false, configuration_error_code de llista tancada i exit 1, sense imprimir rutes ni credencials. Els codis són SIF_RUNTIME_SECRETS_LOCATION_UNSAFE, SIF_RUNTIME_SECRETS_AMBIGUOUS, SIF_RUNTIME_SECRETS_UNREADABLE, SIF_RUNTIME_SECRETS_INVALID i SIF_RUNTIME_SECRETS_LOAD_FAILED.

Un INI absent segueix permès en fixtures locals/TEST, però cap absència de credencials converteix DEV/PRE/PROD en GO. Les API natives, workers i política fiscal de cada UC es preserven.

### Fitxers i SHA (només implementats en PR)

| Font | Blob candidat Git | Acció |
|---|---|---|
| sif/config/load-runtime-secrets.php | d0a69a1d7916323239834d20136e3069ea100a1e | Adaptat, parser sobre realpath validat i warnings suprimits |
| sif/scripts/preflight-pay-domain.php | 080217bedc8d169e1c3c8ee22fe238f9c0ce4f13 | Adaptat, error JSON fail-closed |
| sif/tests/uc101_preflight_config_errors_no_db.py | 2c49c3559d31e91eee1955a89ffefc5d0c459e6b | Regressió de configuració sintètica nova |
| sif/tests/run-uc101-pay-domain-preflight-no-db.php | 03acbc8a2a8cefb0f587adc91598aac4e86a165a | Test existent reutilitzat, sense canvis |

**SUPERADA PER aquests SHA** la taula històrica del loader i preflight més avall. Original/ i codi-drive/ immutables, sense competir amb PR propietàries de cobrament, versions o AEAT.

### Resultat de proves locals sense intervenció del hosting

- **43 PASS / 0 FAIL:** nou Python/PHP 8.4.24 amb una còpia temporal, dependències de release reduïdes i casos INI privat, absent, sota public, symlink, invàlid i dues localitzacions simultànies.
- **138 PASS / 0 FAIL:** runner PHP preexistent contra els blobs actuals i runtime PAY deliberadament incomplet; dependències alienes a l'objectiu substituïdes per fixtures.
- Les suites anteriors s'han repetit amb el loader nou: **320** host/loader/router, **29** INI/symlink, **224** endpoints exactes amb configuració de negoci sintètica i **33** Apache/mod_php TLS local. Totes PASS; no hi ha BD ni xarxa externa.

En aquest tall són **787 comprovacions PASS / 0 FAIL** distribuïdes entre sis execucions, amb solapaments. No són 787 escenaris E2E independents. [Evidència JSON del cinquè lot](../../05-proves-i-evidencies/UC-101/2026-10-20-config-preflight-json-local.json). L'històric queda preservat.

**CI amb passos, PHP-FastCGI complet, DNS/TLS/SNI real, secrets físics, MySQL, Redsys, AEAT, SMTP, navegador, rollback i GO continuen NO EXECUTATS en aquest tall.** El certificat local sintètic no acredita el hosting. No s'ha fet merge, FTP, DDL, flags ni desplegament.


> **TALL ACTUAL UC-101 (20/10/2026) — CORRECCIONS TÈCNIQUES + EVIDÈNCIA EXECUTADA.** El control d'ubicació física del fitxer privat supera la situació anterior en què la ruta de secrets només es donava per privada per convenció. S'ha afegit una barrera fail-closed contra INI reals o symlinks que resolen sota `public/`. Les proves locals han fet **606 PASS / 0 FAIL**, però amb transport i configuracions sintètiques. **La UC continua NO-GO de desplegament i validació d'infraestructura**.

## Quart lot executiu — secrets físicament fora de public i HTTP natiu verificat

### Implementació actualitzada, encara només en PR

- `sif/config/load-runtime-secrets.php`: després de resoldre la ruta INI, i abans de `parse_ini_file()`, compara `realpath()` amb el `public/` canònic. La ruta igual o descendent de `public/` i els symlinks cap a aquest perímetre donen `SIF_RUNTIME_SECRETS_LOCATION_UNSAFE`. Un fitxer privat existent fora de l'arrel pública manté el comportament previst. Un fitxer absent en entorns de prova continua sent opcional; l'host HTTP encara és verificat. **No s'han canviat valors de secrets, usuaris MySQL, imports ni cap writer fiscal.**
- `sif/tests/uc101_private_secrets_boundary_no_db.cjs`: nou test que fa servir còpies exactes dels dos PHP en un arbre descartable i crea INI estrictament sintètics dins/fora de public, symlinks en les dues direccions i absència de fitxer.
- `sif/tests/uc101_native_issue_callback_local.py`: copia, sense editar-los, l'endpoint d'emissió i el callback Redsys de main juntament amb loader/router/autoload; substitueix **només en el directori temporal** `config/sif.php` per un bloqueig sintètic que deixa un marcador si s'hi arriba. Les peticions HTTP de host incorrecte tornen 421 i no arriben al marcador; les correctes s'aturen deliberadament amb error 500 sintètic, **sense base de dades**.
- `sif/tests/uc101_apache_tls_local.py`: test aïllat amb Apache 2.4.68, mod_php 8.4 i certificat autofirmat temporal. Comprova regles .htaccess reals, TLS de loopback, 302 GET, 400 POST HTTP, 404 de fitxers privats, 421 per a host PAY creuat i absència d'efectes sobre el marcador de negoci. Necessita Apache, mod_php i OpenSSL locals; **no és prova del certificat, vhost o proxy real de Comvive**.
- El workflow de UC-101 invoca les regressions PHP/Node de secret privat i HTTP natiu que no requereixen DB. El test Apache és **optatiu/manual** perquè les dependències mod_php són diferents del runner genèric FastCGI.

### Proves locals executades i SHA de procedència

| Ordre/escenari | Resultat | Límits |
|---|---|---|
| PHP 8.4.24, driver de loader/router exacte amb 4 entorns | **320 PASS / 0 FAIL** | HTTP loopback; no API completa; driver ad hoc local |
| `node sif/tests/uc101_private_secrets_boundary_no_db.cjs` | **29 PASS / 0 FAIL** | Arbre temporal de només dades fictícies, sense HTTP/BD |
| `python3 sif/tests/uc101_native_issue_callback_local.py` | **224 PASS / 0 FAIL** | Endpoints PHP exactes; configuració SIF fictícia, cap pagament/factura |
| `python3 sif/tests/uc101_apache_tls_local.py` | **33 PASS / 0 FAIL** | Apache real LOCAL + certificat autofirmat; no FastCGI remot |
| **Total d'aquesta iteració** | **606 PASS / 0 FAIL** | No sumar com a E2E amb els 500 PASS històrics que cobreixen parts superposades |

Els PHP verificats corresponen als blobs `load-runtime-secrets.php@a666c909f51ff85f20b3159595408ed3de6b9a59`, `PayWebRouter.php@d529838ba972b9bf1e6d8d3ad96e85557b93d7e8`, `factures/issue.php@cc3d2cbb112459745ab16c2b3775b39fa5d22a11`, `redsys/callback.php@9f9f95b3a0851f1847fb673dec18ba3057570de7` i `sif/public/.htaccess@a9f4142d8c1d5fb24fa99ce5bf97fde8f02d4292`. Els runners de Node/Python nous també coincideixen amb els Git blobs locals. [Evidència JSON completa](../../05-proves-i-evidencies/UC-101/2026-10-20-uc101-runtime-secrets-and-apache-local.json).

**SUPERADA PER el quart lot:** la manca de guard de realpath físic dels secrets en configuració existent. **NO SUPERADA:** la necessitat de demostrar el DocumentRoot real, permís de lectura/secrets, SNI/cadena de certificat, front HTTP de totes les API en l'entorn final, Redsys sandbox, MySQL, SMTP, AEAT, navegadors, backups i rollback abans del GO. Encara no hi ha merge ni desplegament.


> **ESTAT VIGENT DE CODI · 20/10/2026, tercer lot:** la limitació anterior «guard HTTP 421 només al checkout» queda **SUPERADA PER aquest lot** quant als endpoints SIF que carreguen la configuració canònica. La barrera de Host/SIF_ENV s'ha afegit a config/load-runtime-secrets.php per a HTTP, inclosa absència d'INI, sense tocar config/sif.php (front #915), l'API d'emissió, les signatures Redsys ni cap escriptura. **NO-GO per a la infraestructura**; no s'ha certificat el vhost/hosting.

## Tercer lot: frontera HTTP comuna de les API natives

### Fonts i execució real

La revisió estàtica de main identifica **47 fitxers PHP sota sif/public/api/**: la majoria utilitzen el contracte config/sif.php, que carrega config/load-runtime-secrets.php, abans de PDO i de l'acció de negoci. L'endpoint temporal **api/dev-course-preflight.php** té guard propi DEV/host/token abans de delegar a un script que carrega la configuració. També es troben 4 entrades del panell sota sif/public/sif/ i 2 de manteniment, que carreguen configuració protegida. L'inventari està incorporat a la nova regressió per detectar futures API que ometin el contracte.

**El canvi executable** a sif/config/load-runtime-secrets.php resol la configuració privada de manera habitual; després de les variables SIF_* del procés o de runtime-secrets.ini comprova HTTP_HOST contra l'host PAY autoritzat per SIF_ENV via la classe canònica PayWebRouter::isExpectedPayHost(). Si manca INI, igualment aplica el control abans de retornar false. En HTTP amb host desconegut, port, sufix o altre entorn, retorna **421 sense resposta amb dades, cookies ni redirect**. No es modifica la política de signatura bancària, HMAC, rols ni les cadenes fiscals. En CLI/phpdbg no hi ha cap control HTTP; els workers i les migracions continuen amb les seves regles vigents.

L'entrada d'emissió POST i el callback Redsys es revisen explícitament perquè arriben al carregador abans de PDO en el recorregut sintàcticament admissible. Un GET incorrecte o sobre malformat rebutjat per un endpoint **abans** de carregar configuració pot continuar rebent el 405/400/422 propi de l'endpoint, sense executar cap operació. No s'afirma que tots els errors HTTP siguin 421. Tampoc es declara que aquest gate substitueixi el host del vhost Apache ni validi TLS.

**Fitxer adaptat:** sif/config/load-runtime-secrets.php, base main b831ddb7c221eba40179f2da6cedc5dd00ee47d6 → blob candidat **5e358c9390d0df6e61d2ce393ae7b6a75b822660**. Classificació: *adaptat en PR, pendent d'integració*, no substitució de codi-drive. El manifest PAY de main (blob 97af56ef41c3b03c002fc9d0aed8d137c8bb585b) ja inclou config/load-runtime-secrets.php i PayWebRouter.php: **no cal cap modificació competidora** sobre el manifest propietari d'altres PR.

**Ampliació posterior del mateix lot:** la regressió Node HTTP real, quan es pugui executar amb el repositori complet, revisarà també sif/public/sif/versions/index.php (sessió del panell) i sif/public/maintenance/verifactu-document-runtime.php (diagnòstic temporal), amb host creuat i cap cookie/sessió. El runner revisa estàticament que cap API, pàgina de panell o endpoint de manteniment coneguts hagin perdut la càrrega de configuració canònica. S'ha comprovat la **sintaxi V8** del nou runner (blob e3cec00a862adf8370a13f323ed238c79b1c02c8), però **NO se n'ha executat l'E2E amb el repositori complet**.

El preflight, ara en blob **6dbae3c8e212458999ea476d449beaca667718e0**, ja no duplica el mapa d'entorns: consulta PayWebRouter::expectedPayHost(), reutilitzat pel checkout i pel carregador privat. Després del refactor, el runner exactament publicat (blob 03acbc8a2a8cefb0f587adc91598aac4e86a165a) ha tornat a passar **138 PASS / 0 FAIL** en un arbre reduït amb dependències simulades i sense BD/HTTP. S'han efectuat també 60 comprovacions auxiliars, sense errors, amb SIF_ENV tant del procés com d'INI privat sintètic. No són tests de la release íntegra.

### Evidència nova i límits

| Comprovació | Resultat |
|---|---|
| PHP 8.4.24: php -l del loader amb blob Git exacte | **PASS** |
| PHP HTTP 127.0.0.1, quatre entorns, SIF_ENV de procés / INI privat sintètic, hosts creuats, resposta 421, CLI exempt | **169 PASS / 0 FAIL** (loader exacte amb router reduït de fixture, **no** les API completes) |
| Node 22: parsing V8 del runner nou sif/tests/uc101_native_api_host_http_no_db.cjs | **PASS estàtic** |
| Test versionat de l'API real d'emissió POST, Redsys callback i inventari de 47 endpoints / panells / manteniment | **PUBLICAT EN BRANCA / NO EXECUTAT** amb repo complet |
| CI GitHub, Apache/TLS real, preproducció/producció, MySQL, Redsys, AEAT, SMTP, FTP | **NO EXECUTAT / NO-GO** |

[**Registre JSON de la prova limitada amb loader exacte**](../../05-proves-i-evidencies/UC-101/2026-10-20-native-host-loader-local.json).
El nombre 169 és evidència del carregador i del transport sintètic, **no** 169 proves E2E de la UC ni una execució verificada dels endpoints fiscals. La regressió més profunda inclou peticions sintètiques reals a issue.php i callback.php, però no es declararà PASS fins que pugui executar-se i s'hagin inspeccionat els resultats.

### UML d'activitats ampliat per al control transversal

~~~mermaid
flowchart TD
  H[HTTP arriba a PAY] --> M{Mètode i payload admès pel controlador?}
  M -->|No| R[Error HTTP específic sense efecte]
  M -->|Sí| S[Carrega configuració SIF i secrets privats]
  S --> E{Host coincideix amb SIF_ENV?}
  E -->|No| Q[421, sense PDO/cookie/redirect]
  E -->|Sí| A[Autenticació pròpia: HMAC/rol o signatura Redsys]
  A -->|No| D[4xx sense operació autoritzada]
  A -->|Sí| B[Servei de la UC propietària i persistència]
  C[Worker/CLI] --> K[Sense comprovació HTTP Host]
  K --> V[Guards CLI d'entorn, permisos i dades vigents]
~~~

**SUPERADA PER la protecció comuna** la reserva de l'anàlisi anterior que els endpoints /api/ no tenen cap control de host a nivell PHP; es preserva com a advertiment vigent que **la protecció del proxy/vhost és una condició addicional independent**. L'operativa de DNS/TLS/DocumentRoot i els certificats i secrets físics dels quatre hosts segueixen pendents de prova amb permisos del hosting.


> **RECONCILIACIÓ MAIN 20/10/2026 (sense merge):** el primer baseline 2e896a69ed75921cf65d157b1264f8590341eec5 es conserva com a fotografia històrica i queda **SUPERADA PER** el nou base 0e2d556e8c12c67d9f3e128f37069dbf1ea2de54 per a l'estat d'integració actual. Els canvis que han entrat a main són d'UC-087/116 i dependències, **sense cap dels 10 paths d'UC-101**. La candidata s'ha reconstruït en un únic commit sobre aquest main, amb **els 10 blobs Git de la candidata anterior exactament preservats** i comparació inicial 1 ahead/0 behind. HEAD anterior fee2a12c35b9dbd79852023214be4d327e6706c9 conservat a la branca archive/uc101-pr1187-before-main-sync-fee2a12-20261020. Aquesta reconciliació NO ha executat tests nous, NO ha fet merge a main, desplegament, FTP, DDL ni flags. Si main torna a avançar, cal revalidar abans de promocionar.

> **CONTINUACIÓ EXECUTIVA 20/10/2026 — SUPERADA PARCIALMENT la fotografia inicial.** A la PR #1187 s'han afegit el guard PHP d'host real per SIF_ENV, la comprovació de runtime privat sense avantpassats de public, 2 regressions executables, el contrast HTTP loopback i les proves de release adaptades. **NO-GO d'entorn.** Les observacions del primer lot i els SHAs d'origen es conserven a continuació com a històric.

**Fonts de la continuació:** [Evidència JSON local exacta, 500 PASS i límits](../../05-proves-i-evidencies/UC-101/2026-10-20-pay-host-local.json) i [topologia/variables operatives a ENVIRONMENTS](../../../sif/config/ENVIRONMENTS.md). Tots dos són documents de codi candidat, **no** de desplegament real.

## Segon lot executable: Host PAY i runtime privat

1. L'allowlist de PAY a Apache accepta tots quatre FQDN; no és una prova de coherència amb SIF_ENV del procés PHP. Sense afirmar exposició real, la nova barrera al principi de sif/public/pay-web.php rebutja amb **421 Misdirected Request** l'host discrepant abans de cap cookie, token o render. DNS sense sensibilitat a majúscules, però sense ports, sufixos estranys o X-Forwarded-Host com a autoritat.
2. PayWebRouter::privateCheckoutRoot() s'usa a sif/public/pay-web.php i sif/scripts/preflight-pay-domain.php: només ruta absoluta, realpath de directoris, rebutja mateix public/, descendents, **avantpassats**, symlink dins public i fitxers no-directori. Admet checkout en directori privat separat. Això **no acredita** el DocumentRoot físic del hosting.
3. Preflight manté tres gates estrictes de PAY per SIF_ENV: host esperat, URL base de retorn i callback directe Redsys. web/tests/pay_domain_release_test.cjs proporciona les tres variables a les fixtures de release i verifica els gates nous, evitant un fals FAIL. web/tests/pay_domain_apache_test.cjs afegeix la negativa 421 de PAY d'un altre entorn sobre Apache TLS **encara no executada**.
4. No es toca PayBrowserPrivacy.php (candidata #1006/#1099), el runner global PAY (#884), el manifest de release compartit, original/, codi-drive/ ni les API de pagament/fiscalitat d'altres UC. El manifest main 97af56ef41c3b03c002fc9d0aed8d137c8bb585b ja conté els tres PHP de runtime editats.

### Codi publicat només en branca, amb procedència verificable

| Arxiu | Blob Git del segon lot |
|---|---|
| sif/src/Http/PayWebRouter.php | d529838ba972b9bf1e6d8d3ad96e85557b93d7e8 |
| sif/public/pay-web.php | d14ea7c8b781a39635aabcac606e48bb8ba1d6a3 |
| sif/scripts/preflight-pay-domain.php | 029d7f78287cbfdc66e63f47f3298836c09223d1 |
| sif/tests/run-uc101-pay-domain-preflight-no-db.php | 03acbc8a2a8cefb0f587adc91598aac4e86a165a |
| sif/tests/run-uc101-pay-runtime-boundary-no-db.php | 5e2833ad72e2473856c4c5e4affa56ab48c3f2bd |
| web/tests/uc101_pay_http_host_no_db.cjs | 033e3da8c211759e602e8b57608375dae84e88f5 |

Els SHA dels fitxers PHP de runtime, dels dos runners PHP i del runner HTTP Node coincideixen amb les còpies locals provades. Els fitxers de tests Apache/release i workflow estan actualitzats a la mateixa PR però no constitueixen una acceptació d'entorn.

### Evidències executades en aquest tall

| Ordre / escenari | Resultat i limitació |
|---|---|
| php -l (5 PHP del lot) | **PASS**, PHP 8.4.24 |
| php sif/tests/run-uc101-pay-domain-preflight-no-db.php | **138 PASS / 0 FAIL**, dependències de release alienes substituïdes per fixtures, sense BD/HTTP |
| php sif/tests/run-uc101-pay-runtime-boundary-no-db.php | **190 PASS / 0 FAIL**, router i entrada PHP exactes; fixtures de secrets/rutes/privacy, sense HTTP |
| node web/tests/uc101_pay_http_host_no_db.cjs | **172 PASS / 0 FAIL**, PHP HTTP real local (127.0.0.1), Node 22.16.0 i fixtures de privacy/secrets; no Apache/TLS |
| Test complet de release, Apache/TLS i E2E extern | **NO EXECUTAT**, falta runtime/hosting; no atribuir PASS |
| GitHub Actions UC-101 (run 39366085369) | **failure amb job 118443142288 i steps=[]**: execució PHP de CI NO ACREDITADA |

Els tests de loopback no tenen dades reals ni fan peticions externes, bancàries o fiscals. No han certificat configuració efectiva del servidor. **No fer merge, desplegament, DDL, FTP ni activar flags** per aquests resultats.

### Pendents i límits específics

- La barrera HTTP PHP 421 protegeix **sif/public/pay-web.php**; les API natives /api/ i els callbacks segueixen el seu propi codi d'autenticació/signatura. Cal acreditar vhost/proxy/host→SIF_ENV real per a tot public/, i no donar la UC per acabada pel fet que el checkout ja sigui fail-closed.
- DNS i TLS servits, SNI/cadena i renovació, actualització de secrets/DB reals, vhosts, logs, treballadors i retorns bancaris exigeixen proves d'entorn autoritzades i evidència separada.
- Les PR #1006/#1099 són propietàries d'altres canvis de privacy i manifest; #884 del runner PAY global. No s'ha creat una implementació competidora.
- **SUPERADA PER aquesta continuació:** la indicació antiga de manca de comprovació de host al checkout i la manca de control d'avantpassats del DocumentRoot. No se supera ni la necessitat de verificació de les API natives ni el NO-GO d'entorn.


**Tall:** 20/10/2026. **Main inicial:** 2e896a69ed75921cf65d157b1264f8590341eec5. **Estat:** implementació parcial a main + correcció de configuració en branca; **NO-GO operatiu**. No s'ha comprovat el hosting real.

## Abast, regla vigent i decisions

La UC-101 governa la identitat de domini, TLS, webroot, headers, gestió privada de secrets i aïllament DEV/TEST/PRE/PROD. **No és un cas d'emissió fiscal**, no genera factures ni modifica pagaments, inscripcions, outbox o AEAT. La fitxa estructurada històrica assigna genèricament events fiscals i registres de negoci a aquesta UC; no hi ha evidència d'aquest requisit per a una inspecció operativa de només lectura.

Governança: [AGENTS.md](../../../AGENTS.md), [registre de decisions](../../../00-control/01-governanca/registre-decisions.md), DEC-GOV-2026-10-11-01, DEC-BD-CREDENCIALS-2026-10-15-01, DEC-UC014-GO-CODI-DEV-2026-10-14-02 i DEC-UC014-REDSYS-EMAIL-WEB-2026-10-14-03. Aquesta correcció reforça la topologia acordada i **no aprova cap nova excepció ni modifica criteris fiscals**.

| SIF_ENV | WEB | PAY | SIF BD |
|---|---|---|---|
| development | web-dev.prisma.cat | pay-dev.prisma.cat | sif_dev |
| test | cap WEB TEST oficial | pay-test.prisma.cat | sif_test |
| preproduction | web-pre.prisma.cat | pay-pre.prisma.cat | sif_pre |
| production | www.prisma.cat | pay.prisma.cat | factures |

A WEB PROD es conserva la BD gestio fins al cutover a web expressament autoritzat. En PAY-DEV, la topologia descriu DocumentRoot htdocs/public i runtime htdocs/private/checkout-release, però l'host real, els permisos i el certificat no s'han revalidat.

## Recorregut real comprovat al codi

1. El productor WEB obté l'origen PAY del mateix entorn amb **web/inc/PrismaPayUrls.php**. **web/.htaccess** redirigeix només GET/HEAD de compatibilitat WWW→PAY amb 302 i conserva query/path; no redirigeix POST ni callbacks. Els nous POST van directament a PAY.
2. En PAY, **sif/public/.htaccess** accepta només FQDN PAY de l'allowlist, bloqueja POST per HTTP (400) i rutes privades (404), redirigeix GET/HEAD HTTP a HTTPS i emet capçaleres de privacitat. Aquesta allowlist accepta els quatre PAY FQDN: **no és per si mateixa una verificació que HTTP_HOST sigui el domini propi de SIF_ENV**. L'host/vhost/proxy efectiu s'ha de comprovar al servidor.
3. Per a navegació i pagaments legacy en fase de tall, **sif/public/pay-web.php** i **sif/src/Http/PayWebRouter.php** resolen un conjunt explícit de rutes i mètodes des de **sif/config/pay-web-routes.php**, i carreguen el handler dins el runtime privat SIF_PAY_WEB_ROOT. Ruta absent: 404; mètode no admès: 405; falta runtime/dependència: 503, sense promesa d'operació.
4. Les dues API internes **sif/public/api/factures/issue.php** i **sif/public/api/payments/register.php** exigeixen POST i fan servir **InternalApiAuthenticator**, que autentica HMAC del cos/mètode/ruta, identificador, actor/rol, timestamp i replay de request-id persistit. Les autoritzacions específiques s'executen abans dels serveis i escriptures. No és correcte dir que no hi ha autenticació en aquests fitxers actuals; tampoc inferir-ne l'ACL real d'Apache.
5. **sif/public/api/redsys/callback.php** usa una frontera diferent: POST, sobre de signatura, intenció, evidència bancària i cua de callback. El worker, l'ACK i la reconciliació formen part dels fluxos Redsys propietaris d'altres UC. Cap retorn OK/KO o HTTP 200 sense condicions pot servir de prova de cobrament/factura.
6. Els processos configuren **sif/config/load-runtime-secrets.php** amb secrets fora de public i **sif/config/SifDatabaseCredentialBoundary.php** imposa base de dades física i credencial pròpia per entorn. Les notificacions, correus, PDF i workers depenen dels seus circuits i no es dupliquen per la UC-101.

### Errors, recuperació i garanties

- Host no autoritzat, HTTP POST o fitxers secrets: bloqueig sense efecte de negoci; no degradar a HTTP ni convertir POST en GET.
- Manca de runtime PAY: 503; no executar fitxers directament des de codi-drive/original ni habilitar vies retirades.
- URL de callback o retorn Redsys d'un altre entorn: **preflight CLI NO-GO**. La correcció d'aquest lot contrasta SIF_REDSYS_EXPECTED_PAY_HOST, SIF_REDSYS_RETURN_BASE_URL i SIF_REDSYS_CALLBACK_URL amb SIF_ENV, també amb el runtime privat incomplet. No exposa secrets, consulta xarxa o obre BD.
- Error TLS/cadena/SNI, proxy o secrets: solucionar el servidor en la finestra operativa, repetir gate i registrar evidència; no fer rollback fiscal, migració automàtica ni reobrir transaccions.
- Error de callback: respectar reintents/registre d'evidència d'aquella UC, sense fer una segona escriptura fiscal; en rollback del domini mantenir PAY disponible per les ordres ja creades i drenar les callbacks legacy per DS_ORDER.

## Matriu ORIGINAL / CODI-DRIVE / MAIN / CANDIDATA

| Fitxers necessaris i blob Git de main | Comparació i estat | Acció UC-101 |
|---|---|---|
| web/.htaccess (26ea0d10) | codi-drive/web-actual/.htaccess (eafeb7b8) i original/web/.htaccess (53239f8f) històrics; **ja consolidat**, originals **substituïts** selectivament | Conservar redirects, no restaurar l'antic codi ni l'Apache 2.2 |
| sif/public/.htaccess (a9f4142d) | sense equivalent PAY canònic al llegat; **ja consolidat** | Mantenir headers/denegacions; verificar host real |
| sif/public/pay-web.php (6e902ab0), sif/src/Http/PayWebRouter.php (42669808) | transport PAY adaptat a handlers legacy, no equivalent executable directe; **ja consolidat** | Conservar runtime privat i allowlist |
| web/inc/PrismaPayUrls.php (f430a9e5), sif/config/pay-web-routes.php (4e671f34) | topologia i rutes explícites; **ja consolidat** | No sobreescriure |
| sif/config/SifDatabaseCredentialBoundary.php (605cd2bd), sif/config/load-runtime-secrets.php (b831ddb7) | model segregat actual; **ja consolidat** | Mantenir dades privades fora de HTTP |
| sif/public/api/factures/issue.php (cc3d2cbb), sif/public/api/payments/register.php (0dad5dad) | HMAC i rols actuals; **ja consolidat** | No reimplementar API |
| sif/public/api/redsys/callback.php (9f9f95b3) | signatura/cua actuals, antics callbacks no intercanviables; **ja consolidat** | Depèn dels propietaris Redsys |
| sif/scripts/preflight-pay-domain.php (a862d60d) | preflight existent; **adaptat en branca, pendent de promoció** | Tres comprobacions host/origen SIF_ENV |
| sif/tests/run-uc101-pay-domain-preflight-no-db.php | nou runner **pendent de promoció** | 138 assertions de regressió aïllada |
| Configuració Apache/vhost, DNS, TLS i secrets del hosting | fora de Git; **pendent de determinar** | Proves per host i evidència de runtime |

Un hash diferent d'original/codi-drive no implica defecte. No s'han editat aquestes còpies. Les millores de main es mantenen.

**Solapaments i dependències:** #884 OPEN (runner PAY global) no es toca; els manifests de release PAY compartits per #1060/#1099 i altres fronts tampoc, per no crear una implementació competidora. Abans d'una futura release s'haurà de reconciliar que aquest preflight versionat es publiqui en l'artefacte adequat. #568 CLOSED/UNMERGED és font històrica, no evidència d'integració. UC-038/039/046/083, callbacks i workers queden fora del canvi funcional d'aquesta PR.

## UML revalidat

### Components ACTUAL

~~~mermaid
flowchart LR
  W["WEB: URL per entorn + GET 302"] --> P["PAY Apache/.htaccess"]
  P --> R["pay-web.php + PayWebRouter"]
  R --> X["Runtime privat checkout"]
  P --> A["API SIF POST"]
  A --> H["HMAC, rol, request-id"]
  H --> DB["BD SIF aïllada"]
  P --> C["Redsys callback signat"]
  C --> Q["Intent, evidència, cua"]
  F["Preflight CLI només lectura"] -.-> P
  F -.-> X
  F -.-> E["Orígens segons SIF_ENV"]
~~~

### Seqüència FINAL del gate (sense efecte econòmic)

~~~mermaid
sequenceDiagram
  actor T as Responsable tècnica
  participant F as Preflight CLI
  participant E as Configuració privada
  participant H as DNS/TLS/Apache real
  T->>F: Verificar host/entorn, URLs i runtime
  F->>E: Llegir SIF_ENV i comparar orígens
  alt Manca o discrepància
    F-->>T: NO-GO, ok=false, exit 1
  else Comprovacions locals correctes
    F-->>T: Evidència local, NO és GO PROD
    T->>H: Comprovar DNS, TLS, vhost, webroot, API, callbacks
    alt Fallada o dada desconeguda
      H-->>T: NO-GO; corregir i repetir
    else Evidència real completa
      H-->>T: Candidat a autorització formal separada
    end
  end
~~~

**SUPERADA PER aquest contrast només quant a l'absència d'autenticació dels endpoints PHP actuals:** [UML històric UC-101](../../../documentacio-pendent-validacio/07-uml-integrat/uc-101-domini-tls-separacio-entorns-pay-prisma.md). Es conserva la [fitxa estructurada històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-101.md) amb les seves limitacions; no es promociona en bloc ni es canvien decisions antigues.

## Proves, evidències i postflight

| Tipus | Prova/evidència | Resultat |
|---|---|---|
| Estàtica | main, AGENTS, decisions, rutes, permisos, fonts i PR | REVISAT amb SHAs |
| Local PHP 8.4.24 | sintaxi del preflight i runner | **PASS**, sense errors |
| Local PHP 8.4.24 | runner de prova host PAY, 4 entorns + negatives host/retorn/callback + absència de secrets | **138 PASS / 0 FAIL**, execució amb fixtures de dependències no rellevants, cap HTTP/BD |
| GitHub Actions | nou workflow UC-101 | NO EXECUTAT fins a job amb passos acreditats |
| Entorns | DNS/SNI/TLS vigent, HTTPS, Apache, headers 2xx/3xx/4xx/5xx, deny de private/config, tokens, API anònima, vhosts, BD i secrets | **NO EXECUTAT** |
| E2E bancari/fiscal | Redsys sandbox, cues/workers, correu, AEAT, restauració i rollback real | **NO EXECUTAT**, dependències externes |

**Gate pendent per entorn:** verificar certificats i renovació, host efectiu, IP/ACL i proxy fiable; no exposició de fitxers privats/SQL/backup; denegar POST anònim sense efectes; no filtrar URL/token/PII als logs; comparació exacta de segells/configuració i secrets diferents; crons per versió; callback signada només amb clau del mateix entorn; backup, procediment de rollback i evidència PRE. La verificació FTPS del dia 11/10 és històrica i no acredita el certificat servit avui.

**Conclusió:** cap merge, desplegament, FTP, DDL, activació de flag o aprovació fiscal. La UC-101 **no es considera acabada** fins a evidència de l'entorn real i GO formal.
