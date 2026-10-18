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
