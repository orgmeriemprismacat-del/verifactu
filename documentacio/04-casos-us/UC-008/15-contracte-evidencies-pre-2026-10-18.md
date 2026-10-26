# UC-008 · Consolidació acotada del validador d'evidències PRE (18/10/2026)

**ESTAT: CANDIDATA EN BRANCA / UC OBERTA / NO-GO OPERATIU.** Sense merge, desplegament, FTP, DDL, execució de migracions, activació de flags ni ús de secrets reals.

## Fonts, SHA i decisions

- Base del lot: main 2d5d100555bb26e1e9e84a96ce5d5136bb31c919 (18/10/2026).
- S'han consultat AGENTS.md, el registre i protocol canònics de decisions, README dels canals, ENVIRONMENTS.md, dossier UC-008, issue #733 i PR relacionades.
- Font selectiva: PR #236, HEAD 9ea52829f4b98d676e47fc973f17d45d3e8fd385, validador blob 60cfd9941a7975ddeb5feb185e5a90c8b2f0daf4. És una font històrica tancada sense merge.
- Destí canònic a main: sif/scripts/validate-uc008-evidence.php, blob inicial 27c617f83fce6d0cb5ba3beae699ae9c21376509. S'ha preservat aquest fitxer i incorporat únicament el contracte absent, sense substituir-lo pel de #236.
- #758 (frontera intranet default-off) i #663 (journal OPEN atòmic dels productors) ja integrades a main. #864 (JS panell), #920 (idempotència/replay i AEAT), #1023 (preflight de menú DEV) continuen en branca i no es dupliquen. #819 (projector), #733 (deltes residuals) continuen com a dependències.
- S'apliquen decisions aprovades existents de traçabilitat, inalterabilitat i separació de desenvolupament, proves i desplegament. No es formula cap nova decisió funcional/fiscal ni s'aprova activació.

## Defecte i perímetre de correcció

El validador de main podia considerar coherent el conjunt de tres JSON si els controls antics eren true, sense exigir les evidències de bridge intranet, revisions Git concordants ni la frescor de cada arxiu. El recompte de menú acceptava valors textuals com "1" per la conversió a enter. Aquesta troballa és una discrepància de contracte comprovada per inspecció estàtica, no un error observat en PRE.

El nou helper pur sif/scripts/lib/Uc008EvidenceContract.php és invocat des del validador existent, sense xarxa ni SQL. Exigeix:
1. Valor extern SIF_UC008_EXPECTED_GIT_REVISION de 40 caràcters hexadecimals, igual a les dues revisions declarades a PRE, amb tres comprovacions explícites true.
2. Frescor de PRE, menú i gestor; timestamps ISO amb zona horària. Per defecte màxim de 86400 s, configurable amb SIF_UC008_EVIDENCE_MAX_AGE_SECONDS limitat a 300–604800 s i tolerància futura de 300 s.
3. Un únic objectiu de menú, com a enter estricte 1; bridge obligatori amb scope correcte, preproduction, API i panell a pay-pre.prisma.cat, read_only=true i production_authorized=false.
4. Dotze verificacions de bridge true: entorn, URL i path signat, key ID, força de credencials, panell, client intern i same-origin.

Es conserven els controls antics del validador de hashes SHA-256 dels JSON, rols, actions i absència de claus de secrets. **Ni un hash de fitxer ni ok=true són una attestació criptogràfica d'origen o un permís per desplegar.** Les evidències sintètiques de prova no són acceptació real.

## Recorregut i dependències posteriors

Productor SIF PRE: sif/scripts/verify-incidents-panel-preproduction.php **adaptat en aquest mateix lot** des de #236 amb els tres checks i els dos camps de revisió Git; rebutja revisions inexistents o divergents abans de llançar preflight, E2E o connexió BD. Un valor correcte de revisió només permet continuar les comprovacions, no n'acredita els resultats. Productor de gestor: sif/scripts/verify-incident-manager-evidence.php consulta errors_verifactu i sif_incident_action sense escriure. Per al menú i el bridge PRE **no hi ha productor canònic revalidat** compatible amb el contracte històric complet de #236; #1023 només inventaria DEV en mode de lectura. El validador final falla tancat fins que aquestes peces emetin dades vàlides reals. No s'han fabricat evidències PRE ni activat res.

El recorregut funcional inclou lectura/launch INTRANET amb sessió, rol, CSRF, client HMAC, panell SIF via sif/public/sif/incidencies/actions.php i IncidentLifecycleService, repositoris, workers productors i projecció d'avisos. Tancar una incidència no repara factures, pagaments, PDF ni reenviaments AEAT; la reparació correspon a la UC afectada.

## Classificació dels fitxers d'aquest lot

- sif/scripts/validate-uc008-evidence.php: **ADAPTAT** sobre canònic; no suplantat per font antiga.
- sif/scripts/verify-incidents-panel-preproduction.php: **ADAPTAT** sobre canònic, checks i fingerprint PRE de #236 abans de fer preflight/E2E.
- sif/scripts/lib/Uc008EvidenceContract.php: **NOU**, funció pura acotada.
- sif/tests/run-uc008-evidence-contract.php: **NOU**, regressió reproduïble sense BD.
- codi-drive/ i original/: **SENSE MODIFICACIONS**; la resta de procedència figura al dossier 14 de #864 i als dossiers canònics previs, sense pressuposar-ne la integració.
- Panell JS, lifecycle, projecte intranet, workers, projector, clients: **JA CONSOLIDATS PARCIALMENT O PROPIETAT D'ALTRES PR** segons les fonts indicades; no modificats en aquest lot.

## Proves, estat i límits

Execució PHP 8.4.24 local, sobre els dos fitxers nous de contingut verificat: dos php -l PASS, 20 PASS / 0 FAIL del runner (un control positiu només sintètic i 19 casos adversos). Rebutja bridge absent, host erroni, camps incomplets, revisions divergents, timestamps caducats o futurs i recompte mal format. El test no connecta a MySQL/HTTP ni toca entorns.

NO EXECUTAT: suite global PHP/MySQL ni concurrència real, validador i productor complets dins un checkout integral, CI del nou HEAD, HTTP/ACL/CSRF/sessió/launch, navegador, SMTP, AEAT, PDF, PRE/PROD i E2E real. Les proves d'entorn expressament ajornades continuen ajornades. **Les proves locals no validen la configuració efectiva.**

## Pendents de codi i entorn

Cal configurar i provar la revisió Git del productor PRE SIF ara adaptat i reconciliar el productor de menú/bridge PRE i timestamps amb l'esquema esperat, així com sessió real, menú/rols/assets, política de gate PRE, sortides redactades, anti-replay i lifecycle #920, UI #864 i projector #819. No promoure en bloc el general_v5.js ni els AJAX de codi-drive. Cal provar en entorns autoritzats el mateix SHA desplegat, els hosts, configuració HMAC, estat real de migracions, fixtures sintètiques, seqüència ASSIGN → ADD_EVIDENCE → RESOLVE, journal, i verificar correlació d'evidències.

**SUPERADA PARCIALMENT PER AQUEST LOT** la idea que els tres JSON amb checks antics són suficients per declarar verificació UC-008; els requisits històrics i el dossier anterior continuen preservats. No es declara acabada la UC ni superats els gates fiscals o operatius.


## Continuació del 18/10: bridge PRE sense BD ni duplicació del front de menú

**Codi nou en aquesta mateixa candidata #1159, no integrat a main:** 
- intranet/SifUc008BridgeEvidence.php: comprovació pura de dotze invariants del contracte, host PAY-PRE HTTPS i paths signats exactes, URL sense query/fragment/credencials ni ports alternatius, fortalesa de secrets sense retornar-ne el valor, constructors canònics del client HMAC i del launch, i inspecció read-only dels JS/PHP same-origin existents.
- intranet/scripts/uc008-bridge-preflight.php: entrada exclusivament CLI, entorn preproduction obligatori abans de carregar cap dependència, output JSON de bridge amb errors redaccionats. No fa SQL, peticions HTTP ni signatura real; no genera una evidència de menú ni autoritza activació.
- intranet/tests/test-uc008-bridge-evidence.php: 23 casos previstos sobre clients canònics i fitxers reals amb configuració sintètica. El workflow uc008-evidence-contract inclou lints, aquesta suite i comprovació de sortida bloquejada a production.

**Contrast de procedència:** l'antic codi codi-drive/intranet-actual/preflight-sif-verifactu-bridge.php de #236 (blob 7c9fd37c367ce227c616501315ba161c7fef854d) contenia el contracte original, però no s'ha copiat literalment ni s'ha escrit a codi-drive. A main els clients canònics SifInternalIncidentClient.php (blob 4d5142da474e0d2cd839e19439d3197b49c740cb) i SifPanelLaunchToken.php (blob 69d9de368ee0aaa576abc360c503b7568e43c259) ja validen entorns/hosts i són reutilitzats com a constructors de verificació.

**Proves noves efectivament executades en PHP 8.4.24 local**, amb el blob exacte de la classe de bridge 2a0dae1512902b18265d5b710df5086351224d52:
- php -l de la classe: PASS.
- Control pur amb factories simulades, fixtures JS/PHP locals, sense xarxa ni BD: **16 PASS / 0 FAIL** (URLs PROD, HTTP, query, port, credencials en URL, entorns no PRE, secrets febles, paths erronis, constructor que falla i absència del JS).
- php -l del CLI blob b6cef947c6c263dfe3b17f49668b790d0275fb52: PASS.
- Execució real d'aquest CLI amb SIF_ENV=production: exit 2 i UC008_PRE_BRIDGE_ENVIRONMENT_BLOCKED, sense carregar clients, BD ni secrets.
- **NO EXECUTAT encara** el runner de 23 casos amb els dos constructors PHP canònics exactes en checkout complet, ni proves amb claus/configuració reals. Els 16 PASS de factories simulades no són 23 PASS ni certificació de bridge real.

**Bloqueig real de menú PRE:** #1023 (UC081) és només un inventari DEV de apartats i continua en branca. ConnexioIntranet.php hereta InvoiceReadDatabaseConnection.php, que al main actual només permet development/test i comprova les BDs intra_dev/sif_test_uc001_identity_intra. Sense una decisió de connexió PRE de lectura restringida, no pot generar de forma segura la peça menu PRE de l'evidència. No s'ha creat cap lector competidor, SQL ni writer. El productor bridge nou es manté separat i no s'incrusta automàticament en cap JSON de menú fictici. Cal acordar amb el front propietari del menú com realitzar inventari de intra_pre només de lectura, i revalidar l'evidència abans del GO.

**Estat independent:** contracte bridge implementat en branca, parcialment provat en entorn local sintètic, sense verificació PRE. Històric #236 preservat; SUPERADA PARCIALMENT només la manca de preflight bridge reutilitzable sense accés BD, no la manca de productor menu PRE. UC-008 continua oberta, sense merge ni desplegament.


## Continuació: consumidor de lectura intranet i contracte de JSON

Al main revisat, intranet/js/sif-verifactu.js (blob 17fc401500ad96c636547168d5e2f430f7127276) acceptava una resposta HTTP amb JSON sense camp ok, perquè només comprovava json.ok === false. En load(), summary absent s'interpretava com objecte buit i saveValidatedSummary() el persistia com un resum validat amb zeros; incidents absent es visualitzava com una llista buida. Això podia confondre indisponibilitat del SIF amb inexistència real d'incidències, un defecte funcional del UC-008. No està cobert pel JS del panell SIF que porta la #864.

**Correcció selectiva en branca, sense canviar endpoints, gates ni rols:** intranet/js/sif-verifactu.js exigeix resposta HTTP correcta i objecte JSON amb ok === true; només desa resums amb totals enters no negatius, totals coherentment ordenats i by_status amb comptadors vàlids. Un resum absent/malformat manté el comportament de dades indisponibles o darrera còpia validada, no zero nou. El llistat absent o no array també és error, no llista buida. No es fa cap escriptura fiscal ni reintent automàtic de mutació.

**Nova prova** intranet/tests/uc008-intranet-read-contract.test.cjs, amb 24 casos de lectura previstos: executa les funcions reals extretes del JS canònic, sense HTTP extern, i diferencia resposta vàlida amb 0 incidències de dades absents, invalid JSON, HTTP 403/500, network, llistat invàlid i CSRF/same-origin. El workflow del lot incorpora node --check i la prova. **Prova local executada posteriorment (Node, funcions aïllades copiades del blob GitHub 7cf1ee866d0764159966d88713a54729343a127c): 20 PASS / 0 FAIL**, validant respostes JSON, CSRF/same-origin, totals/zero, errors i llistat. El node --check del runner local aïllat passa. **NO EXECUTAT** encara el runner versionat de 24 casos sobre el fitxer canònic sencer, ni el node --check del bundle GitHub, ni navegador/sessió real. No atribuir 24 PASS o E2E al test local. El flux SIF principal, el HTML intranet, el backend HMAC i els workers romanen intactes.

**Procedència i propietat:** JS intranet abans adaptat i integrat per #758 (font codi-drive consultada en el dossier UC008/14). El delta actual és una correcció nova sobre el blob de main, no una còpia de l'original. #864 conserva la propietat del JS sif/public/sif/incidencies/app.js, #920 del lifecycle i #1023 del diagnòstic de menú. El script general_v5.js i els seus AJAX continuen pendents d'inventari/ACL/CSRF; no es copien en bloc.

## Seguiment addicional: coherència de recompte, cache i bridge (18/10/2026)

**Reconciliació:** main observat de7a8ff15cbea7c6d6f43dcd07510baee3ba7f2b, 69 commits després de la base inicial de la #1159. El compare original-main actual retorna 180 paths i cap coincidència amb els onze paths d'aquest lot. Cap rebase, merge ni force-push. La #920 ha avançat en el seu propi lifecycle; no se'n duplica el treball.

**Defecte JS verificat per inspecció:** el backend de summary assegura que total és la suma dels estats i open_total és OPEN + IN_PROGRESS; el list retorna count igual a la longitud. Tot i la validació bàsica anterior, el JS de lectura intranet podia acceptar totals contradictoris o una llista parcial. A més, sessionStorage.setItem podia fallar després d'una consulta SIF correcta i mostrar-la com a indisponible.

**Codi adaptat:** a intranet/js/sif-verifactu.js, validSummary comprova els comptadors per estats, sencers segurs i sumes; validIncidents exigeix count igual al nombre de files, IDs positius i estats/prioritats vàlids. La cache conserva tots els estats validats; rebutja cache incompleta o data invàlida i tolera storage bloquejat sense alterar una resposta remota correcta. JS blob 9204edc687b995f210f41fd35f96b3140d658ffc.

**Execució real limitada:** l'arxiu JS i el runner Node de GitHub (blob a7a7f7a71ed4ad87e5cfec11501631d48d9f6d70) han compilat en V8. El contingut del runner s'ha executat en V8 amb els mòduls Node de fitxers, paths, assercions i process simulats, contra el contingut real del JS: **36 PASS / 0 FAIL**. No és Node CLI natiu ni navegador, HTTP, sessió, ACL o E2E. No s'atribueixen aquestes proves a GitHub Actions.

**Frescor de bridge:** el preflight PRE independent ja emet checked_at. Ara el helper SIF Uc008EvidenceContract comprova també aquest timestamp del bridge per separat de menu.checked_at, amb el mateix límit temporal. Això impedeix embolcallar un bridge antic dins d'un menú nou. El runner PHP afegeix dos negatius (caducat i sense timestamp); **22 casos preparats, NO EXECUTATS** en el nou SHA. Els 20 PASS inicials són del tall anterior, no d'aquesta modificació.

**Dependències reals pendents:** menú PRE (front #1023 i lector intra_pre read-only sense modificar la frontera actual DEV/TEST), JS panell #864, lifecycle/AEAT #920, projector #819, navegació/ACL/CSRF, proves natives PHP i Node, MySQL, concurrència/rollback, sessions/HMAC/navegador i E2E autorizat. UC-008 continua oberta. Cap merge, FTP, DDL, secret, flag, migració ni desplegament.

## Revalidació PHP nativa exacta (tanda 18/10)

[Evidència completa](../../05-proves-i-evidencies/UC-008/2026-10-18-php-native-contract.md). El validador de timestamps de `Uc008EvidenceContract` ja no accepta calendaris/segons impossibles que el parser de PHP normalitza sense excepció. Prova del defecte reproduïda en el blob anterior; dos negatius nous afegits. El helper corregit (blob `97cae32fa1b0733364ad5f56b23f4bc1b7ce71f2`) i el runner (blob `10ae3146a77d053096e111676408dd57ae7c78b3`) s'han executat amb PHP 8.4.24 CLI, **24 PASS / 0 FAIL**, els dos lints PASS i blobs locals comprovats byte a byte mitjançant Git hash-object.

Bridge PHP (classe blob `2a0dae1512902b18265d5b710df5086351224d52`, CLI `b6cef947c6c263dfe3b17f49668b790d0275fb52`): lints natius PASS i guard `SIF_ENV=production` exit 2 amb el codi esperat; helper provat amb 20/20 casos sintètics locals i factories simulades. **NO** és una execució del runner oficial de 23 casos amb clients PHP canònics ni prova del frontend complet.

**SUPERADA PARCIALMENT** per aquestes execucions la declaració històrica de «22 casos PHP preparats però no executats», exclusivament pel runner pur de contracte ara ampliat a 24. No supera els gates de sessió/menu PRE, MySQL, concurrència, HTTP, navegador, fiscalitat, CI o desplegament. Fonts antigues, rutes i proves pendents conservades. #1159 continua en branca DRAFT.

## Revalidació del cache per sessió autenticada

**Problema:** el lector intranet conservava un resum validat en `sessionStorage` sota una clau fixa, reutilitzable després d'un canvi de sessió autenticada en la mateixa pestanya si el SIF passava a indisponible. No s'hi desa el llistat, però el resum operatiu d'un altre usuari tampoc no s'ha d'oferir com a fallback.

**Codi selectiu nou:** `intranet/sif-verifactu.php` emet `data-cache-scope` de 128 bits aleatoris per sessió, independent del CSRF; `intranet/js/sif-verifactu.js` construeix una clau de cache v2 associada a l'scope i falla tancat si no és vàlid. No s'emmagatzemen CSRF, identitats, factures ni claus HMAC com a marcador.

**Proves:** [dossier d'evidència d'aïllament](../../05-proves-i-evidencies/UC-008/2026-10-18-session-cache-isolation.md): `intranet/sif-verifactu.php` blob `a3ba91f13f04c4cdb38224f4836648ca48a782d3` verificat i PHP 8.4.24 lint PASS; extracció exacta del bloc PHP del marcador amb 6/6 comprovacions natives de sessions sintètiques; JS blob `996d20f0694bbda4f2f8e8566645430d0f45b351` i runner blob `602074749d4052a5a0bb38b93d87b4f89a52ce4d`, **39/39 PASS amb V8 i mòduls Node simulats** (no navegador ni Node CLI natiu). El workflow inclou el lint de la pàgina.

**SUPERADA PARCIALMENT** la clau de cache global v1 en el perímetre de codi d'aquest lot, sense acreditar canvis reals de sessió, logout, ACL o navegació fins a E2E autoritzat. Es conserva el flux default-off i la dependència de menú PRE (#1023), lifecycle (#920), JS SIF (#864) i notificacions (#819). Sense merge, desplegament, DDL, flags ni migració.
