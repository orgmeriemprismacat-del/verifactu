# UC-008 — Revalidació independent de main i dependències (21/10/2026)

**ESTAT: auditoria estàtica i runner nou en branca, no a main. UC-008 PARCIAL / NO-GO.** Aquest document complementa les fonts #1176, #864, #920, #1159 i #1023; no substitueix decisions ni documentació històrica.

## 1. Fonts i tall immobilitzat

Repositori: orgmeriemprismacat-del/verifactu. Primer tall contrastat de main: **63f92dfe6c2729b8c673183febbf61f670a03aad**. Tall de main actualitzat abans de crear la branca: **bf492db536817dd200d075a8308df656cd75fb84**. Branca nova: **audit/uc008-main-gap-revalidation-20261021**, creada exactament des del segon SHA; els blobs UC-008 dirigits conservaven els SHA de la matriu. El canvi de main entre tots dos talls correspon a un altre front, no a una promoció UC-008.

S'han llegit AGENTS.md, README, el registre de decisions, el protocol de governança, el dossier UC-008 de main, el dossier integrador, els HEAD de les PR i l'issue #733. Les fonts històriques original i codi-drive són exclusivament de contrast i no s'han editat.

| PR o dependència | Estat revisat | HEAD o font |
| --- | --- | --- |
| #758, Intranet OFF i només DEV | MERGED, integrat en main | a894ca9cfe86a4b82d360e030a3b0cc41f33b10a |
| #663, journal OPEN dels workers | MERGED, integrat en main | e1da4748f79990b78dc5771d4646d6ffbcd87bb4 |
| #1176, candidata UC-008/081 composta | OPEN/DRAFT, fora de main | 5d5d3265cd4f559cbb1bc66af198c16a8d9a7f97 |
| #864, errors i reintents del panell | OPEN/DRAFT, propietària | 8cece654a141f8e97e16058d1a5f2ffa2ae80e6d |
| #920, replay/lifecycle i AEAT | OPEN/DRAFT, propietària | 7a00dd7acf616dd6f68e98382218c10b0750f154 |
| #1159, evidències PRE | OPEN/DRAFT, propietària | 2786c2cbe9176301876af5b35e0e61836bdf6388 |
| #1023, menú DEV | OPEN/DRAFT, propietària | 7fe1895ba9519e23491a84038e9e30e285d2a960 |
| #1193/#819, notificacions | OPEN/DRAFT; HEAD canviant | verificar abans d'importar |
| #236 / #315, fonts antigues | CLOSED sense merge, SUPERADES PARCIALMENT | #236 9ea52829f4b98d676e47fc973f17d45d3e8fd385; #315 5f3442f642335eb18ca090f581cbd4cb00a30987 |
| #733, deltes històrics | Issue oberta | seguiment no resolt |

## 2. Recorregut de la UC-008 i errors

1. **Pantalla Intranet.** La ruta intranet/sif-verifactu.php passa pel SifIncidentPanelRuntimeGate. Sense flag exacta 1, entorn DEV i bootstrap de sessió llegible, respon 503 abans de sessió o dependències. El bootstrap inc/comprovarSessio.php té deserialització amb allowlist i revalida actor/rols. La presència de la pàgina al repo no acredita els assets, menú o permisos efectius del hosting.
2. **Consulta de resum, llista i detall.** El JS fa POST same-origin a intranet/ajax/sif/sifIncidents.php; el servidor aplica CSRF, sessió, actor i llista blanca summary/list/view. SifInternalIncidentClient signa la petició HMAC cap a sif/public/api/incidents/manage.php; l'API verifica actor/rol, firma, timestamp i anti-replay. IncidentLifecycleService consulta errors_verifactu i sif_incident_action; les dades fiscalment sensibles no s'han d'exposar a la projecció pública.
3. **Llançament del gestor.** Intranet AJAX sifPanelLaunch.php emet formulari signat per SifPanelLaunchToken; PAY sif/public/sif/incidencies/index.php valida la firma amb PanelLaunchAuthenticator, crea sessió pròpia, CSRF i 303. Host/path han de correspondre estrictament a DEV/TEST/PRE/PROD; cap fallback implícit a PROD.
4. **Mutacions del panell PAY.** POST sif/public/sif/incidencies/actions.php tramita assign, evidence, resolve, dismiss, reopen amb IncidentLifecycleService i repositoris d'incidència/journal. S'han de respectar transicions, idempotència de clau+payload, rol, criteris/evidència de tancament, rollback i control de concurrència. UC-008 registra incidències: no fa ella mateixa rectificació fiscal ni reprocessa factures.
5. **Obres automàtiques.** Workers Redsys, document i AEAT obren incidències amb OPEN atòmic després de #663. El cens d'històric sense OPEN és el SQL de només lectura sif/database/diagnostics/2026_10_12_uc008_missing_open_journal_readonly.sql. No existeix autorització de backfill.
6. **Notificacions.** El servei canònic utilitza la categoria SIF_INCIDENCIA; el projector alternatiu utilitza SIF_INCIDENT i identitats d'origen potencialment incompatibles. El sync alternatiu intranet/scripts/sync-sif-incidents.php conté exit(2) abans de connexions. Els dos sistemes no es poden activar alhora ni conciliar sense inventari i decisió (#819/#1193).
7. **Fallada o resultat incert.** En una interrupció després del POST pot haver-hi un COMMIT no observat: no s'ha de repetir amb clau nova. #1176 prepara marcador de sessió pre-POST i recuperació autoritativa read-only per actor, incidència, tipus, correlació i clau byte-exacta del journal, retornant REVIEW_REQUIRED quan no es pot demostrar el registre. A main aquestes peces són encara absents. La recuperació entre dispositius i l'expiració/control de pendents no s'han acreditat.

## 3. Matriu selectiva de procedència

| Fitxer o conjunt | SHA del blob a main, si existeix | Classificació |
| --- | --- | --- |
| intranet/SifIncidentPanelRuntimeGate.php | f80cd6e3d36231613b0afdd021ba0f588cc6428b | JA CONSOLIDAT, OFF/DEV |
| intranet/sif-verifactu.php | 0f66a1b015c9189459e80ef3677038339ccf4f2a | ADAPTAT; nou handoff pendent #1176 |
| intranet/js/sif-verifactu.js | 17fc401500ad96c636547168d5e2f430f7127276 | ADAPTAT; nou cache pendent #1176 |
| intranet/ajax/sif/sifIncidents.php | f9d09ae67f3551374b9cebe0dc442b7c7d04b56a | ADAPTAT read-only; revisió de sessió pendent #1176 |
| intranet/ajax/sif/sifPanelLaunch.php | cb0408b3bfdc539adaa8c8582eecd283e6ce84c4 | ADAPTAT signat; revisió de sessió pendent #1176 |
| intranet/inc/comprovarSessio.php | d5a14eb918583ba487a547574c0c5df4635c324a | JA CONSOLIDAT, allowlist i actor |
| intranet/SifInternalIncidentClient.php | 4d5142da474e0d2cd839e19439d3197b49c740cb | ADAPTAT, HMAC/entorn/redirect segurs |
| intranet/SifPanelLaunchToken.php | 69d9de368ee0aaa576abc360c503b7568e43c259 | ADAPTAT, sense PROD implícit |
| sif/public/api/incidents/manage.php | f7bb29912f3cad2cb9ca713d53b0f300df42741b | JA CONSOLIDAT |
| sif/public/sif/incidencies/actions.php | a3b3d80685a3ce9562b38441fe6f266640d201f7 | JA CONSOLIDAT parcial; recovery pendent #1176 |
| sif/public/sif/incidencies/app.js | b3c1c87c317e6d3a63860cbb9c54abd465aee198 | JA CONSOLIDAT parcial; gestió de resultat incert pendent #1176 |
| sif/src/Service/IncidentLifecycleService.php | 9bcf9cc80d69498eb783e1c2af82e01535473d5e | JA CONSOLIDAT parcial; replay/tancament #920/#1176 |
| sif/src/Repository/IncidentRepository.php | 83812c081f6a68509af86a91faa70a171a2ce19f | JA CONSOLIDAT parcial; no substituir #1176 |
| sif/src/Repository/IncidentActionRepository.php | 285e01c16ac21b2cdb6be0cccb8007c9e4598203 | JA CONSOLIDAT parcial; claus i closure v2 #920/#1176 |
| sif/src/Service/IncidentOperationRecovery.php | ABSENT; candidata fdf6d52fd28617f0f111f24333b599469b7fa634 | PENDENT PROMOCIÓ #1176 |
| intranet/scripts/sync-sif-incidents.php | 1ede80af779ace2d61caa717c1886e19bce904a0 | SUBSTITUÏT/DESACTIVAT, #819 |
| codi-drive/intranet-actual/sif-verifactu.php | a9c685846f6400be26d351dd24b15c20ff431ca6 | FONT HISTÒRICA, no promocionar URL PROD |
| codi-drive/intranet-actual/js/sif-verifactu.js | 026de8c82f1aa47f87d9173263fa40a86d524877 | FONT HISTÒRICA, no promocionar |
| codi-drive/intranet-actual/SifInternalIncidentClient.php | 36e0a8a1fd40394de981ed776982c4a3dcd2fdde | FONT HISTÒRICA, client canònic adaptat |
| codi-drive/intranet-actual/SifPanelLaunchToken.php | 7222d0b8da795d1fe6608b024327f084c74d0889 | FONT HISTÒRICA, token canònic adaptat |
| original/intranet/sif-verifactu.php | ABSENT | PENDENT DE DETERMINAR l'origen operatiu real; no equival al hosting |
| documentacio/04-casos-us/UC-008/README.md | 9f80f915b3278de62318ff56a2b6ae06d603f45d | DOSSIER DATAT; actualització propietat #1176 |
| Dossiers UC-008 14–19 | ABSENTS A MAIN | CANDIDATS #1176, promoció no acreditada |

Que el codi actual sigui diferent de codi-drive és en diversos punts **la correcció prevista**, no un defecte. Les fonts històriques originals, el registre de decisions i l'històric SUPERADA PER es conserven íntegres.

## 4. Codi afegit en aquest lot i proves

S'ha creat el runner independent i read-only **sif/tests/run-uc008-main-boundary-audit.cjs**. Executar-lo amb Node 22 des d'un checkout complet, sense dades ni credencials. Comandes:

    node --check sif/tests/run-uc008-main-boundary-audit.cjs
    node sif/tests/run-uc008-main-boundary-audit.cjs --self-test
    node sif/tests/run-uc008-main-boundary-audit.cjs

El runner comprova set barreres de seguretat existents, cinc senyals funcionals candidats propietat de #1176 i quatre SHA blob Git dels fitxers de contrast. Distingix STATIC_MATCH, PENDING_IN_MAIN i STATIC_FAIL; un pendent propietat de #1176 **no** es confon amb PASS ni amb un FAIL inesperat. Un exit 0 només acredita que no ha trobat regressions als marcadors de les barreres integrades. El JSON declara explícitament runtime_tests_executed=false, deployment_authorized=false, uc_complete=false. Cap escriptura en fitxer, BD ni xarxa.

**Aquesta passada ha executat realment** Node 22.16 amb --check (PASS) i el --self-test (5 PASS/0 FAIL); s'ha contrastat el SHA de Git blob del fitxer publicat amb el del fitxer local. Inspecció estructural remota de main i candidata, sobre blobs exactes: **10 STATIC PASS / 5 MAIN GAP / 0 FAIL inesperats**. Els cinc gaps de main s'han comprovat presents a la candidata #1176, però la inspecció no és una execució nativa de la candidata. **NO EXECUTAT:** runner complet contra el checkout Git, suite PHP, MySQL/concurrència, navegador, HTTP/HMAC/CSRF, rols reals, SMTP, Redsys/PDF/AEAT, dades o PRE, E2E, ni els tests ajornats d'altres fronts. CI amb steps buits no acredita execució.

## 5. Defectes propietaris i validació pendent

- **P1, sessió:** doble unserialize no restringida als dos AJAX d'Intranet. Fitxers sifIncidents.php i sifPanelLaunch.php; prova estàtica compara amb $sessionUser validat del bootstrap; **correcció només a #1176**. No duplicar.
- **P1, recuperació de resultat incert:** actions.php, app.js i nou IncidentOperationRecovery.php; necessaris receptor recover, comparació byte-exacta i marcador pre-POST. **Candidat #1176**; manca estratègia durable entre dispositius i proves de desconnexió/commit tardà.
- **P1, replay i lifecycle:** repositoris + IncidentLifecycleService i callers AEAT; criteri closure versionat, col·lacions MySQL case-insensitive, locks, journaling i no regressió de les hashes antigues. **#920/#1176**; cal executar proves MySQL i confirmar que main més recent no altera aquests fitxers.
- **P1, PRE:** bridge/menu/actor/rols, revisió runtime i frescor, evidències sense secrets. **#1159/#1023/#1176**; un preflight DEV no acredita PRE.
- **P1, notificacions:** dues categories reals SIF_INCIDENCIA i SIF_INCIDENT i claus numèriques/UUID, possibles carreres amb writers antics. **#819/#1193**; no activar ni migrar sense reconciliació de dades i tall autoritzat.
- **P2, #733:** l'històric de #236 conserva deltes necessaris, però les afirmacions que #315 encara és oberta i no hi ha overlay a main han quedat **SUPERADES PARCIALMENT per #758**; no tancar l'issue fins decidir deltes residuals.

**Configuració/dades després, amb autorització separada:** validar rutes PHP i assets del DocumentRoot real, variables d'entorn i hosts sense fallback, configuració de sessions/rols/menú, HMAC i TTL, exactitud de claus i esquema de errors_verifactu/sif_incident_action en MySQL8, tests de dos processos concurrents, historial OPEN, ASSIGN/ADD_EVIDENCE/RESOLVE/REOPEN, investigació de dades preexistents i PRE amb evidència verificable. Sense proves reals no generar un JSON ok=true ni aprovar GO.

## 6. Conclusió

**Promoció de codi funcional en aquesta branca: cap**, perquè els deltes necessaris localitzats tenen PR propietàries obertes. **Promoció d'instrumentació, proves i documentació: sí**, en quatre fitxers nous sense solapament amb #1176. Els treballs més importants són reconciliar #1176 sobre main i executar proves conjuntes i d'entorn un cop hi hagi autorització. La UC-008 **NO es declara acabada**. No s'ha fet merge, desplegament, FTP, DDL/DML ni activació de flags.


## 7. Continuació 21/10: proves natives negatives i CI sense cutover

En aquesta mateixa branca s'han afegit dos fitxers més, sense tocar el nucli PHP/JS del producte ni competir amb #1176:

- **sif/tests/test-uc008-main-boundary-audit.cjs**: proves natives Node 22 de l'auditor sobre un arbre sintètic temporal. Verifica autoprova, detecció d'una barrera abans de sessió retirada, allowlist de lectura alterada, cinc absències de main com a PENDING (mai PASS) i cinc marcadors candidats sense declarar finalitzat el cas. Les quatre fonts codi-drive es verifiquen només si són presents al checkout complet; en una execució aïllada hi ha un SKIP justificat.
- **.github/workflows/uc008-main-audit.yml**: disparadors PR/dispatch, permisos només de lectura, Node 22, PHP 8.4, sintaxi, autoproves, comprovacions negatives, diagnòstic del checkout complet i sis runners PHP offline preexistents sobre journal, AEAT, URL, privadesa i frontera Intranet. El workflow no és evidència de CI executada ni prova MySQL.

### Evidència nova exacta, sense dades ni xarxa

| Prova executada localment | Resultat | Límit |
| --- | --- | --- |
| Node --check del runner | PASS | Sintaxi del blob publicat |
| Node runner --self-test | 5/5 PASS | Funcions pures sense aplicació |
| Node --check del test de regressió | PASS | Sintaxi del blob publicat |
| Node --test sobre els dos blobs publicats | **5 PASS / 0 FAIL / 1 SKIP** | Escenaris sintètics; SKIP de referències sense checkout |
| PHP -l sobre IncidentIntranetUrl.php de main | PASS | Classe real extreta byte a byte |
| 15 comprovacions dirigides PHP 8.4 amb la classe exacta | **15 PASS / 0 FAIL** | Entorns, hosts, esquemes, port, query; runner temporal no versionat |

SHA Git dels fitxers idèntics als executats: auditor Node **018da4674985d764d3bc9d58cd23d3ac9277ee3d**, test Node **8ddd107b2a76a042eea63f24fd63156a222d6757**, classe PHP main **e1ad160aedb86c4c1137916c9d28f69238d3b704**. Versions: Node 22.16.0 i PHP 8.4.24. Els 15 PASS de classe no equivalen a haver executat totes les proves de la UC-008 ni els runners PHP versionats.

**NO EXECUTAT:** workflow GitHub Actions de la nova revisió amb passos verificats, runners PHP conjunts del checkout integral, MySQL/concurrència, sessió/CSRF/rols/HTTP, recuperació entre dispositius, PRE/menú/bridge, sincronització i notificacions, SMTP, AEAT, Redsys, PDF i E2E. No es modifica cap ajornament preexistent.

La integradora **#1176** ha avançat en paral·lel: incorpora el preflight de notificacions després del lock, sense activar el sync ni resoldre la reconciliació amb escriptors antics. No duplicar #1176 ni les fonts #920/#864/#1159/#1023/#1193. Aquesta PR #1204 és un lot complementari de verificació, NO la integració funcional de UC-008. Cap merge, DDL, flag, FTP ni deploy.


### Resultat del primer CI publicat

Run de GitHub Actions **39573856810** (UC-008 main audit regression, 21/10/2026), job **119134396124** (offline-audit): **completed/failure** amb **steps=null**. No hi ha cap pas de checkout, sintaxi, test Node o PHP acreditat; els logs del job no s'han pogut recuperar mitjançant el connector. **NO EXECUTAT / infraestructura pendent de diagnosi**, sense deduir regressió del codi. Aquest estat és posterior als PASS locals dels blobs exactes i no els invalida, però tampoc els amplia a la suite de CI.


### Comprovació addicional sobre codi funcional candidat #1176, sense tocar-lo

PHP **8.4.24** amb PDO de memòria simulat, sobre els bytes exactes del fitxer **sif/src/Service/IncidentOperationRecovery.php** recuperat de #1176 (blob Git **fdf6d52fd28617f0f111f24333b599469b7fa634**): lint PASS, **8 proves dirigides PASS / 0 FAIL**. Cobreixen justificant de journal per clau i actor exactes, cerca SQL que simula equivalència case-insensitive però clau diferent (ha de quedar REVIEW_REQUIRED), actor/acció que no coincideixen, absència de fila, rol insuficient (403), identitat de petició invàlida (422) i UUID d'acció buit. El runner emprat és temporal/local; **no és el runner PHP versionat de #1176 ni una prova MySQL**, i no s'ha escrit cap dada real. Les garanties de pre-submit durable interdispositiu i concurrència entre dues connexions segueixen pendents. Aquesta verificació no modifica el HEAD propietari #1176.
