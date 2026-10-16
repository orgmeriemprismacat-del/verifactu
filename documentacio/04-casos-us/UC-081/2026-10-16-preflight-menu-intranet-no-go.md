# UC-081 — Complement de consolidació: inventari de menú Intranet (16/10/2026)

**Estat: CANDIDAT EN BRANCA / NO-GO operatiu.** Aquest lot només afegeix un diagnòstic CLI de lectura. No fa merge, desplegament, FTP, migracions, DML, activació de flags ni connexions als entorns. No dona UC-081 per acabada.

## Baseline i regles

- Base fixa de treball: main d86dbe48e24dc3156296b071f99cc0354ad4f418.
- AGENTS.md blob c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3; registre de decisions blob 384772e83d6d31df6d1cf3aa6fd5d7869bb4df0f; protocol DEC-GOV-2026-10-11-01 blob cbaed7b42c4f4134b3d9ecce75b8af2ecc1c63da.
- Contrastats README del repositori, de SIF i d'Intranet, sif/config/ENVIRONMENTS.md, dossier UC-008, fitxa històrica UC-081 i plantilla de PR. DEC-FRAC-2026-10-11 no modifica aquest diagnòstic.
- El lifecycle de PAY i l'API estan en main. Correccions de replays, closure_criteria i journal AEAT: [PR #920](https://github.com/orgmeriemprismacat-del/verifactu/pull/920), OPEN/DRAFT, head 4d12e3512a0116877e3ecf4cc6f9bdd8010f39fb; **no són a main**.
- Gestió d'errors JS en [PR #864](https://github.com/orgmeriemprismacat-del/verifactu/pull/864), OPEN/DRAFT; feed/avisos [issue #819](https://github.com/orgmeriemprismacat-del/verifactu/issues/819), OPEN. [Issue #733](https://github.com/orgmeriemprismacat-del/verifactu/issues/733) demana conservar específicament els deltes històrics de preflight i menú. No s'hi crea cap implementació competidora.

## Recorregut real i límits

Intranet /sif-verifactu.php, després de sessió i autorització, consulta ajax/sif/sifIncidents.php, que demana les lectures autoritzades al SIF per POST HMAC a /api/incidents/manage.php. El salt a gestió PAY es crea amb ajax/sif/sifPanelLaunch.php, signat i vinculat a l'entorn. El panell PAY /sif/incidencies/ i actions.php utilitzen sessió pròpia, CSRF, IncidentLifecycleService i els repositoris per ASSIGN, ADD_EVIDENCE, RESOLVE, DISMISS i REOPEN. errors_verifactu manté la capçalera; sif_incident_action manté el journal.

L'entrada de menú Intranet en la taula apartats no és autorització de resolució. SifIncidentPanelRuntimeGate falla tancat per defecte i limita l'overlay a DEV si s'activa explícitament, cosa que **no es fa en aquesta PR**. intranet/js/general_v5.js, citat per la pàgina, no hi és al directori canònic main, tot i trobar-se a original i codi-drive: la navegació i les dependències de la sessió no estan verificades com a release completa.

La font històrica codi-drive/intranet-actual/preflight-sif-verifactu-menu.php (blob 52a5b023095817364509fcf87ef26e93cc262a36) consulta apartats directament sobre una connexió llegat. No es copia: l'Intranet canònica disposa de ConnexioIntranet.php (blob 5ba6f1aab474a669c7531a25529f9bb52370a12f) i InvoiceReadDatabaseConnection.php (blob bf7e41629cb654bcf06f91af7b86f33c326efe63), que exigeixen SIF_ENV=development, DSN de lectura amb intra_dev, SELECT-only i cap fallback PROD. La taula apartats té les columnes necessàries al DDL intra_dev_greenfield_2026-10-10.sql (blob a4eb698f9d43ea5afd21059f82bbb4781cd041f8); el DDL versionat **no acredita taules o dades reals**.

## Canvi selectiu d'aquest lot

1. intranet/SifIncidentMenuPreflight.php: avaluador pur i sense connexió; distingeix TARGET_ABSENT, DUPLICATE_TARGET_URL, CANDIDATES_TRUNCATED i TARGET_PRESENT_PENDING_MENU_AND_SESSION_VALIDATION. Mai retorna menu_ready=true, runtime_verified=true ni activation_authorized=true.
2. intranet/scripts/uc081-menu-preflight.php: CLI no HTTP, bloqueja altres entorns abans de carregar ConnexioIntranet; utilitza la frontera SELECT-only i tres SELECTs preparats per comptar l'URL exacta /sif-verifactu.php, llegir un màxim de tres coincidències i inventariar com a màxim cent candidats amb sentinella de truncament. No imprimeix errors SQL ni contrasenyes.
3. intranet/tests/test-uc081-menu-preflight.php: regressions de classificació, límits, errors d'inventari i fronteres de lectura; sense BD, xarxa, SMTP, AEAT ni navegador.

Classificació: els tres fitxers nous són **adaptats/pedents de promoció** d'aquesta branca; ConnexioIntranet i el lector restringit són **ja consolidats**; el preflight codi-drive queda **substituït funcionalment per la nova eina, només en aquesta branca**, conservant l'origen immutable; lifecycle PAY és **ja consolidat parcialment**, amb deltes propis de #920; error UI és **pendent en #864**; avisos són **pendents en #819**; general_v5.js i menú real, **pendents de determinar i validar**. original/ i codi-drive/ romanen intactes.

**SUPERADA PER aquest document, únicament quant a l'eina de diagnòstic:** qualsevol proposta de trasplantar directament el CLI de codi-drive sense adaptar-ne la frontera de connexió. No supera la fitxa funcional històrica ni els dossiers ni les regles de tancament de #920.

## Resultat, errors i recuperació

Executar només després de configurar un host CLI DEV autoritzat, amb SIF_ENV=development i les credencials privades de lectura de intra_dev: php intranet/scripts/uc081-menu-preflight.php.

- Exit 0 només significa diagnòstic read-only complet. Cal llegir status; ni TARGET_PRESENT ni ok=true certifiquen RBAC, sessió, menú o desplegament.
- Exit 2 / ENVIRONMENT_BLOCKED: no es consulta la BD, ni s'obre cap connexió. No elevar permisos ni activar cap flag com a resposta automàtica.
- Exit 2 / QUERY_FAILED: no s'exposen excepcions internes. Revisar permisos de lectura, DSN, esquema i les columnes de apartats abans d'intentar de nou de forma supervisada.
- TARGET_ABSENT / DUPLICATE_TARGET_URL / CANDIDATES_TRUNCATED: revisar l'inventari; no fa cap INSERT o DELETE. Una única URL tampoc acredita el nivell pare, ordre, ROLS_VISUALITZAR, permisos o assets de la pàgina.

El diagnòstic no és un substitut de la prevalidació/acceptació dels entorns ni del preflight PAY. No hi ha decisió aprovada de pare, ordre o rols d'una entrada nova; cal contrast amb el menú existent abans de qualsevol DML separada i autoritzada.

## Proves i evidència del lot

**Execució local PHP 8.4.24, exactament sobre els tres fitxers nous abans de publicació:**
- php -l dels tres PHP: 3 PASS.
- php intranet/tests/test-uc081-menu-preflight.php: 24 PASS, 0 FAIL.
- SIF_ENV=production i SIF_ENV=preproduction sobre el CLI: ENVIRONMENT_BLOCKED, exit 2 esperat en ambdós casos.

Aquestes proves són unitàries/estructurals i de CLI sense BD. **NO EXECUTAT:** lectura real intra_dev, MySQL/índexs, permisos/menú/sessió reals, transport HTTP/HMAC i CSRF, navegador, CI d'aquesta branca, MySQL/concurrència/callers AEAT de #920, E2E, SMTP/outbox, PRE/PROD o desplegament. La quarantena incondicional del runner alternatiu de notificacions es conserva. Les verificacions diferides dels altres fronts es mantenen diferides.

**Conclusió:** el delta específic de diagnòstic del menú està implementat en branca i provat localment; el UC-081 global continua PARCIAL i NO-GO fins que s'integrin/revalidin els fronts, les dades, les decisions pendents i l'entorn. No s'autoritza cap merge, desplegament, migració o activació.
