# UC-008 · Auditoria i consolidació acotada del panell — 14/10/2026

## 1. Resultat i autoritat del tall

**Codi corrector i documentació en aquesta branca. Sense merge ni desplegament. UC-008 continua oberta.** No és una certificació del recorregut complet en un entorn real.

Encàrrec: auditoria nova d'UC-008 i consolidació dels deltes independents, sense duplicar fronts oberts. No s'ha creat una decisió funcional nova, ni s'ha interpretat una proposta en branca com una aprovació. S'han consultat `AGENTS.md`, el registre i el protocol de decisions vigents, els README de repositori/documentació/SIF/intranet, `sif/config/ENVIRONMENTS.md`, el README i la traçabilitat d'UC-008 i l'auditoria de consolidació de #315. Aquesta lectura no revalida totes les decisions històriques ni tots els dossiers 02–13.

| Referència | SHA exacte i tractament |
| --- | --- |
| Main revisat i tornat a comprovar abans de publicar | `78e6878c15b86092f80fc294c69df74a97a77d6c` |
| Arbre base | `b67889ed369c932ac3bc1830112b423cca759050` |
| JS original de main | `b3c1c87c317e6d3a63860cbb9c54abd465aee198` |
| JS corregit i provat | `b4abb93a7ff8689c7d5535248e7b0df11d6e0f2c` |
| Regressions noves provades | `6d3f6d2a17f478a251dc12021ef5610f8a69373d` |
| #236, font no integrada íntegrament | head `9ea52829f4b98d676e47fc973f17d45d3e8fd385`; JS font `ee249a2619b11eaf5a6ab9816ecc57785b9a8c8b` |
| #315, font de l'overlay intranet | head `5f3442f642335eb18ca090f581cbd4cb00a30987`; no equival a merge |
| #758, overlay intranet integrat | head `a894ca9cfe86a4b82d360e030a3b0cc41f33b10a`; merge `a8ba02899e9001de33640d4f7cffb906793beca5` |
| #663, journal dels productors integrat | head `e1da4748f79990b78dc5771d4646d6ffbcd87bb4`; merge `ed7cdfc9887aaea425e3a21a1916008e9647045f` |

Les metadades de les PR es distingeixen de la lectura del codi actual. La font #236 es reaprofita selectivament: no es restaura el seu conjunt divergent de fitxers. #725, citada en antecedents de #733, és una PR documental d'un altre àmbit; no prova la integració dels validadors PRE d'UC-008.

## 2. Recorregut llegit i límits

### Lectura i accés des de la intranet

`intranet/sif-verifactu.php` invoca `SifIncidentPanelRuntimeGate` abans de carregar sessió. Sense autorització tècnica retorna 503 `UC008_PANEL_NOT_ENABLED`. El gate exigeix flag exacta `SIF_INTRANET_INCIDENT_PANEL_ENABLED=1`, `SIF_ENV` dev/development i bootstrap de sessió llegible; TEST/PRE/PROD queden bloquejats fins i tot amb aquesta flag. Això no és una autorització per activar DEV.

La pàgina usa `intranet/js/sif-verifactu.js`; el consumidor de lectura és `intranet/ajax/sif/sifIncidents.php`. Aquest AJAX rep POST, comprova sessió i CSRF i només admet summary/list/view. L'actor i els rols provenen de sessió, no del payload del navegador. `SifInternalIncidentClient` signa la petició a `/api/incidents/manage.php`; valida host/path per entorn i no segueix redireccions en cURL ni en streams. Els errors remots es converteixen en respostes controlades al navegador.

L'accés de gestió segueix `intranet/ajax/sif/sifPanelLaunch.php` i `SifPanelLaunchToken`, amb destí incidents i configuració servidor. La recepció del launch, la sessió SIF i la navegació real continuen com a dependències per provar conjuntament: no s'ha executat el handshake. El botó versions no s'ha auditat com un segon cas d'ús.

`intranet/inc/comprovarSessio.php` ja és canònic. S'ha llegit el bootstrap: dependències ConnexioWeb/ConnexioIntranet/Usuari/Text, deserialització restringida, consulta de credencial actual i renovació dels rols des de BD, tancament fail-closed. El mateix fitxer documenta limitacions del contenidor criptogràfic legacy; la seva presència no acredita tot el login ni resol la revisió de seguretat pendent. No s'ha connectat a aquestes BDs.

### Panell SIF i persistència

El consumidor modificat és `sif/public/sif/incidencies/app.js`, carregat pel panell d'incidències. Les consultes summary/list/view i les mutacions assign/evidence/resolve/dismiss/reopen van per POST same-origin a `./actions.php`, amb CSRF. S'ha llegit el controlador PHP: valida mètode, sessió, actor, CSRF i payload abans d'invocar `IncidentLifecycleService`. No es crea una nova ruta de mutació intranet ni es crida l'API interna HMAC directament des del navegador.

L'entrada interna `sif/public/api/incidents/manage.php` autentica cos, mètode i path amb `InternalApiAuthenticator` i el registre de peticions. Aplica rols de lectura/gestió/obertura. Exposa també open i sync_page; aquesta última valida cursor/límit i afegeix l'entorn origen.

La revisió estàtica del lifecycle mostra transacció, bloqueig de la incidència, append d'acció i actualització de capçalera condicionada al resultat d'idempotència. `IncidentRepository` persisteix `errors_verifactu`; `IncidentActionRepository` escriu `sif_incident_action`. Els repositoris conserven recuperació de clau duplicada amb lectura actual `FOR UPDATE` i comprovació de hash. `openDetailedWithJournal` crea OPEN per a una nova incidència dins la transacció pròpia o participa en la del caller; no inventa un OPEN retrospectiu quan reutilitza una incidència. La sortida pública del servei oculta claus d'idempotència i hashes interns.

Aquestes garanties s'han llegit, no s'han verificat amb MySQL en aquesta sessió. La política de replay d'una acció després d'una reobertura continua pendent; veure apartat 6.

### Productors, documents i casos correctors

#663 integra l'obertura amb journal per als fronts Redsys, documents i AEAT. S'ha comprovat el mecanisme comú actual del repositori i l'abast publicat d'aquella PR, no totes les branques de cadascun dels workers. Es preserven el fencing i els resultats terminals dels productors actuals. La #839 manté un front obert sobre `RedsysCallbackWorker.php` i conciliació; aquest canvi no els modifica.

La incidència pot referenciar factura, pagament o recurs. Els enllaços de reparació del JS porten a la factura SIF o al registre AEAT a la intranet configurada per al mateix entorn. No es genera ni es regenera cap PDF en aquest lot. Aportar una referència d'evidència i tancar un expedient no acredita la reparació fiscal, el reintent correcte del worker, la custòdia documental ni l'acceptació AEAT. Cal executar i comprovar el cas corrector corresponent.

### Notificacions i recuperació

La projecció canònica llegida és `SifIncidentSyncApplication` → `SifIncidentSyncRunner` → `SifIncidentNotificationBridge`. El bootstrap exigeix configuració explícita, destinació intra_dev, origen SIF DEV, HTTPS/host/path, actor/rols i audiència. Usa `SifInternalApiClient::incidentSyncPage`, no el client específic del panell. La #852 toca aquest client compartit; no es crea una implementació paral·lela.

El runner fa un escaneig complet paginat des de zero, valida entorn, ordre, cursor i forma abans de projectar cada pàgina, i utilitza un lock de connexió. Només declara complete quan acaba el recorregut; el cap de pàgines o un error interrompen la passada. Les notificacions i destinataris són una projecció intranet, no una escriptura fiscal ni una prova de lliurament SMTP.

L'alternativa `intranet/scripts/sync-sif-incidents.php` continua amb barrera incondicional abans de dependències/DB/HMAC, vinculada a #819. La seva prova existent s'ha executat sense activar-la. La #841 és el front de correu UC-019: no s'ha donat per integrada ni per provada la seva funcionalitat.

## 3. Procedència i classificació de fitxers necessaris

Classificació acotada als fitxers inspeccionats i dependències directes identificades, no inventari exhaustiu de tot el legacy. Els SHA d'aquesta taula són blobs del tall de main llevat d'indicació contrària.

| Fitxer o parella de procedència | Classificació i evidència |
| --- | --- |
| `sif/public/sif/incidencies/app.js` | **Adaptat en aquesta branca.** Es preserva main i s'adapta el helper de #236, corregint també l'esborrat posterior de l'èxit. Blobs a l'apartat 1. |
| `sif/tests/run-uc008-panel-mutations.cjs` | **Nou suport de prova canònic**, executa el JS real sense reescriure'n les funcions. No substitueix la suite PHP/MySQL. |
| `sif/public/sif/incidencies/actions.php` | **Ja consolidat**, `a3b3d80685a3ce9562b38441fe6f266640d201f7`; llegit, sense canvis. |
| `sif/public/api/incidents/manage.php` | **Ja consolidat**, `f7bb29912f3cad2cb9ca713d53b0f300df42741b`; llegit, sense canvis. |
| `sif/src/Service/IncidentLifecycleService.php` | **Ja consolidat amb pendents**, `9bcf9cc80d69498eb783e1c2af82e01535473d5e`; no es reemplaça per la versió antiga. |
| `sif/src/Repository/IncidentRepository.php` | **Ja consolidat**, `83812c081f6a68509af86a91faa70a171a2ce19f`; llegides obertura, journal i recuperació de duplicats. |
| `sif/src/Repository/IncidentActionRepository.php` | **Ja consolidat**, `285e01c16ac21b2cdb6be0cccb8007c9e4598203`; preservats hash i lectura actual. |
| `codi-drive/intranet-actual/sif-verifactu.php` → `intranet/sif-verifactu.php` | **Adaptat i ja integrat.** Font `a9c685846f6400be26d351dd24b15c20ff431ca6`, canònic `0f66a1b015c9189459e80ef3677038339ccf4f2a`. La font apunta a PROD; el canònic conserva rutes relatives i gate. Diferent no vol dir incorrecte. |
| `codi-drive/intranet-actual/SifInternalIncidentClient.php` → `intranet/SifInternalIncidentClient.php` | **Adaptat i ja integrat.** Font `36e0a8a1fd40394de981ed776982c4a3dcd2fdde`, canònic `4d5142da474e0d2cd839e19439d3197b49c740cb`. Es preserven no-redirect en streams i frontera host/path/entorn. |
| `intranet/SifIncidentPanelRuntimeGate.php` | **Ja consolidat**, `f80cd6e3d36231613b0afdd021ba0f588cc6428b`; no activat. |
| `intranet/ajax/sif/sifIncidents.php` | **Ja consolidat amb gate**, `f9d09ae67f3551374b9cebe0dc442b7c7d04b56a`; llegit. |
| `intranet/ajax/sif/sifPanelLaunch.php` | **Ja consolidat amb gate**, `cb0408b3bfdc539adaa8c8582eecd283e6ce84c4`; llegit; handshake no executat. |
| `intranet/SifPanelLaunchToken.php`, `intranet/js/sif-verifactu.js`, `intranet/css/sif-verifactu.css` | **Ja consolidats des de #315/#758**, blobs `69d9de368ee0aaa576abc360c503b7568e43c259`, `17fc401500ad96c636547168d5e2f430f7127276`, `538e4fe27aed5a407a17c4617ecd376c452636af`. Presència i procedència contrastades; no nova certificació del seu runtime complet. |
| `intranet/inc/comprovarSessio.php` i connexions/Usuari/Text | **Bootstrap canònic existent**, `d5a14eb918583ba487a547574c0c5df4635c324a`; dependències identificades, cadena real pendent. No restaurar original. |
| `codi-drive/intranet-actual/js/general_v5.js` → `intranet/js/general_v5.js` | **Pendent de promoció/adaptació del conjunt de navegació**, no copiar a cegues. El destí és absent al tall; la font llegida invoca AJAX laterals/rols i un POST de MENU_EXT sense CSRF al caller. |
| `intranet/css/general_v5.min.css` | **Pendent de determinar/promocionar amb el lot de navegació.** Referenciada per la pàgina i absent a l'arbre canònic; no s'ha revalidat el contingut complet de la font CSS. |
| AJAX del menú lateral i rols | **Dependències absents del canònic**: `ajax/mostrarSideBar.php`, `mostrarSideBarUser.php`, `mostrarSideBarMenu_v5.php`, `actualitzarDesplegableMenu.php`, `consultaMenuLateralDesplegat.php`, `consultaRolsEdicio.php`, `consultaRolsUsuari.php`. No s'han auditat totes les seves fonts; cal adaptar ACL/CSRF i consumidors abans de promoció. |
| `intranet/SifIncidentSyncApplication.php`, `SifIncidentSyncRunner.php` | **Ja consolidats, subjectes a gate/configuració**, blobs `40f3f0ad5fb09c1089dab7bd27c7ceaa9db2ac10`, `b80d4ad18f8731e78ecd6c8f8fd80935b01fe875`. Sense execució amb BD. |
| `intranet/scripts/sync-sif-incidents.php` | **Via substituïda/en quarantena**, `1ede80af779ace2d61caa717c1886e19bce904a0`; el bloqueig continua. No usar-la com a segon writer. |
| README anterior d'UC-008 | **Històric preservat íntegrament** com `README-historic-2026-10-09.md`, mateix blob `9f80f915b3278de62318ff56a2b6ae06d603f45d`. Les conclusions d'integració revalidades queden SUPERADES PER aquest dossier. |

No s'ha modificat `codi-drive/` ni `original/`. No ha calgut recuperar codi d'`original/` per al defecte del JS; no es declara una comparació completa d'aquell arbre. No s'han promocionat documents pendents de validació com si fossin decisions vigents.

## 4. Defectes reproduïts i correcció

En main, els quatre handlers de formulari de gestió deixen escapar els errors asíncrons. A més, el missatge d'èxit es mostra abans de `refreshAll()`, que l'esborra. El formulari d'evidència accedeix a `event.currentTarget.reset()` després d'un await; el test simula explícitament la desaparició de currentTarget després de l'enviament síncron de l'esdeveniment. La resposta tampoc exigia `ok === true`.

La nova funció `runMutation` captura errors de les cinc accions, també el falliment del generador segur abans d'HTTP. Captura el formulari abans d'esperar, el buida només després de resposta vàlida i mostra l'èxit després del refresc. Exigeix resposta HTTP correcta i JSON amb `ok === true`. Si l'acció és acceptada però falla la consulta posterior, informa separadament que s'ha registrat i que cal refrescar abans de repetir-la. No fa reintents automàtics.

Es mantenen CSRF, POST same-origin, criptografia, exigència d'evidència per resoldre, absència de handlers de mutació per a l'actor només lector i enllaços a la intranet de l'entorn configurat. Cap canvi en la política fiscal, l'API, els hashes persistits, els estats del worker ni els flags.

Un tall de xarxa sense resposta continua sent un resultat que cal verificar amb una consulta; el missatge d'error no prova que el servidor no hagi escrit. Aquest lot no resol el doble clic, la persistència de la clau de replay entre intents ni les carreres entre selecció i refresc. No presentar-lo com una solució completa d'idempotència de punta a punta.

## 5. Proves executades i reproducció

Execució local sobre fitxers extrets del repositori i comprovats per Git blob, no sobre un checkout complet. El clon directe no estava disponible; per això no s'ha executat una suite de tot el repositori amb dependències incompletes. No hi ha navegador, HTTP real, base de dades ni servei extern en aquestes regressions.

| Prova | Resultat real |
| --- | --- |
| Runner nou contra JS de main, Node 22.16.0 | **FAIL reproduït**: 4 PASS / 37 FAIL / 41; exit 1. És el control negatiu, no 37 defectes independents. |
| Mateix runner contra JS corregit, Node 22.16.0 | **PASS**: 41 PASS / 0 FAIL / 41; exit 0. |
| `node --check` sobre JS corregit i runner | **PASS**, dos fitxers. |
| `php -l` sobre writer alternatiu intacte i prova existent | **PASS**, dos fitxers, PHP 8.4.24. |
| `intranet/tests/test-alternate-incident-sync-disabled.php` | **PASS**, exit 0. El subprocess acaba amb exit 2 i missatge exacte abans de configuració/dependències/DB/HMAC. |
| Suite completa PHP/Unit/Integration, MySQL i concurrència real | **NO EXECUTAT**. |
| Navegador, sessió/ACL/CSRF real, launch, transport 302 real | **NO EXECUTAT**. |
| Custòdia PDF, Redsys, SMTP, AEAT i proves PRE | **NO EXECUTAT**; verificacions d'entorn ajornades, no substituïdes per mocks. |

Les 41 regressions cobreixen cinc accions amb 403/409/422/500, èxit persistent, refresc fallit després d'acceptació, falliment de xarxa, JSON invàlid/mancat/nul/array/ok no booleà, selecció, evidència, lector, criptografia i enllaços d'entorn. L'ús d'un domini PRE en un doble de prova no implica cap connexió o activació PRE.

```sh
node --check sif/public/sif/incidencies/app.js
node --check sif/tests/run-uc008-panel-mutations.cjs
node sif/tests/run-uc008-panel-mutations.cjs
php -l intranet/scripts/sync-sif-incidents.php
php -l intranet/tests/test-alternate-incident-sync-disabled.php
php intranet/tests/test-alternate-incident-sync-disabled.php
```

Control negatiu en un checkout complet: extreure amb `git show 78e6878c15b86092f80fc294c69df74a97a77d6c:sif/public/sif/incidencies/app.js` a un fitxer temporal i passar-ne el path com a primer argument del runner. L'exit 1 és l'esperat sobre aquesta font antiga. No executar SQL ni workers actius per reproduir aquest lot.

Els dos fitxers PHP utilitzats en aquesta prova no formen part del canvi. La prova PHP històrica de 44 casos indicada a l'auditoria de #758 és una evidència anterior; no s'afegeix al recompte d'aquesta sessió. La creació de la PR no equival a un PASS de GitHub Actions.

## 6. Pendents separats i fronts no duplicats

| Pendent | Fitxer/prova/dependència |
| --- | --- |
| Replay d'una resolució després d'una reobertura | `IncidentLifecycleService.php` + `IncidentActionRepository.php`, seguiment #733. Revisió estàtica: una acció reutilitzada pot retornar l'estat objectiu antic sense actualitzar la capçalera actual. Cal prova amb mateixa clau RESOLVE, REOPEN amb clau nova i replay de la primera; verificar resposta i estat viu. **No reproduït amb BD ni corregit en aquest lot.** |
| Cobertura del payload d'idempotència de tancament | El hash d'acció no inclou `closure_criteria`; cal contrastar la semàntica de replay i compatibilitat dels hashes existents abans de canviar-los. Prova pendent: mateixa clau amb criteri diferent. No es migra ni reinterpreta el journal aquí. |
| Journal històric OPEN absent | Conservar el diagnòstic `sif/database/diagnostics/2026_10_12_uc008_missing_open_journal_readonly.sql`. No executat ni backfill; no inventar data/actor. L'obertura nova integrada no saneja automàticament l'històric. |
| Fencing i recuperació Redsys | PR #839, head revisat `4ceea0efa037399eeabf02729420502fedf8e857`; `RedsysCallbackWorker.php` i conciliació. Sense implementació competidora. |
| Correus | PR #841, head revisat `44a1080dcbdb0238cd1023fb88e239b68007f40c`; `PrivatePaymentNotificationWorker.php` i transports. No acreditar lliurament per tancament d'incidència. |
| Client intern compartit | PR #852, head revisat `14a38ecf90262b98bfeb741b242d854d535b1302`; `intranet/SifInternalApiClient.php`. Es deixa intacte. |
| Menú, recursos i sessió real | Fitxers absents de l'apartat 3; cal un lot de navegació amb totes les dependències, ACL/CSRF i proves de navegador. No s'ha atribuït aquest codi a una PR que només canviï documentació. |
| Projecció alternativa | #819 continua pendent; barrera comprovada i conservada. No activar dos writers. |
| Deltes restants de #236, preflight i acceptació | #733 continua oberta. L'adaptació del helper JS no importa els preflights, validadors de tancament, TTL ni evidències reals de la branca font. |

S'han revisat els paths publicats de #839/#841/#852: no inclouen el JS modificat ni el runner nou. No es toquen AGENTS, el README global d'intranet ni índexs globals en altres fronts. La cerca d'UC-008 en PR obertes, feta abans de publicar, no retornava una altra candidata específica; això no permet donar per publicada feina d'altres xats.

## 7. Configuració, dades i proves posteriors

Abans de qualsevol activació autoritzada cal completar el conjunt de fitxers de navegació, contrastar la cadena real de sessió i rols, definir els endpoints i secrets HMAC per entorn, les claus/TTL del launch i sessió SIF, les audiències de notificació i els paths de documents/casos correctors. No es guarda cap valor real aquí.

Les BDs físiques, permisos runtime, taules `errors_verifactu`, `sif_incident_action`, registre de peticions internes, notificacions i destinataris s'han de contrastar al destí autoritzat. No s'ha consultat l'estat de dades ni s'ha conclòs que la migració històrica continuï pendent a partir de notes antigues de dumps buits.

Queden per a l'etapa expressament autoritzada: proves MySQL de concurrència/rollback/replay, HTTP amb rols i CSRF, launch vàlid/expirat/reutilitzat, comprovació de no-redirect, càrrega de menú/assets, execució del cas corrector i comprovació de journal/projector després de tancar/reobrir. Les evidències PRE de la font #236 i els seus validadors encara requereixen reconciliació amb main i producció de resultats reals. No se'n fabriquen JSON d'acceptació.

El gate actual bloqueja PRE: qualsevol canvi d'aquesta política necessita autorització explícita prèvia, no només omplir configuració. No s'han fet merge, deploy, FTP, migracions ni activació de flags. El lliurament és un lot corrector provat localment, amb una auditoria estàtica delimitada; **no és el tancament funcional ni operatiu d'UC-008**.
