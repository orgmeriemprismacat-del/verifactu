# Migració per navegador i cron sense arguments

**Preparació inactiva.** La integració a GitHub no instal·la res. Sense configuració privada, pla, previsualització i autorització no es poden aplicar lots. Mantenir el mode transitori. [Retorn i punts de decisió](../../../../documentacio/07-operacio-i-desplegaments/PRODUCCIO-RETORN-2026-12-30.md).

## Distribució per FTP

Fer una instal·lació independent per PAY DEV i una altra per PAY productiu. Confirmar que el DocumentRoot físic és htdocs/public, que htdocs/private no és accessible per HTTP i que no hi ha àlies públics. Si no es compleix, aturar la instal·lació. PHP 8.3, PDO MySQL, sessions i escriptura de fitxers privats amb flock i rename al mateix sistema de fitxers. No hi ha dependència d'una consola SSH.

A FileZilla obrir `sif/` local i `htdocs/` remot **dins del mateix domini PAY**. Transferir en binari els elements següents conservant les rutes relatives. No crear una altra carpeta sif al servidor. WEB i INTRA no intervenen en aquesta transferència.

| GitHub | PAY DEV o PAY productiu |
|---|---|
| `sif/private/migration/` | `htdocs/private/migration/` |
| `sif/public/migracio.php` | `htdocs/public/migracio.php` |
| `sif/public/.htaccess` | `htdocs/public/.htaccess` |

Pujar primer la carpeta privada. Conservar les plantilles PHP i els mapes JSON. Incloure el fitxer ocult .htaccess per evitar que el controlador web de PAY absorbeixi la ruta. Si hi ha regles locals, comparar-les i integrar els canvis abans de reemplaçar-lo. Una còpia neta de Git no conté secrets. No sincronitzar amb esborrat ni sobreescriure local.php, rebuts o dades existents. No pujar dades DEV a producció. Els tests, documentació, Python i SQL són auxiliars i es poden excloure de l'FTP. Cap script SQL s'executa en pujar-lo.

En cada PAY crear privadament `htdocs/private/migration-data/` i la subcarpeta `state/` amb permisos 0700. Per a DEV, el pla i els justificants van a `migration-data/plan.jsonl` i `migration-data/evidencies/`. Per a PROD, la carpeta privada conté els rebuts i justificants productius. Tot queda dins del domini i fora de public. Si el PHP no hi té accés, aturar-se. Les rutes es calculen des de la carpeta de PAY. No cal introduir cap ruta comuna als dominis.

Duplicar `lots/local.example.php` com a `lots/local.php` només a la còpia privada de cada entorn. Sense aquest fitxer la ruta pública retorna 404. Mantenir permit nul i deixar el cron sense programar fins a autorització. No reprendre lots pendents d'una versió anterior sense conciliar-ne els rebuts. Retirar l'entrada pública en acabar.

- Configurar environment development a pay-dev.prisma.cat o production a pay.prisma.cat. El carregador de PAY ha de resoldre el mateix SIF_ENV. La ruta absoluta sif_root és la carpeta física htdocs. No canviar flags per desbloquejar.
- Usuari exclusiu i password_hash PHP generat localment amb una contrasenya aleatòria de 20 caràcters o més. No compartir-la, incloure-la a l'URL ni utilitzar generadors públics. Cal que PHP rebi l'autenticació HTTP Basic per HTTPS. Si l'allotjament no la passa, corregir la configuració abans de continuar.
- La plantilla del panell selecciona automàticament els valors inicials del motor [DEV](../incremental-dev/panell/local.example.php) o [PROD](../produccio/config.example.php). Completar les connexions i empremtes de `$engine` a local.php sense editar les plantilles. No incloure cap entrada CLI. Mantenir apply_digest i authorization nuls. El controlador assigna rangs i rebuts internament. Cada run té un nom únic per tall i fase. Cap ruta de fitxer, consulta SQL, origen, destí o identificador de negoci s'accepta del navegador.
- La preparació prèvia es manté. DEV requereix el pla JSONL privat, empremta i evidències del [planificador local](../incremental-dev/README.md). PROD requereix els [justificants productius](../produccio/README.md), aprovació de còpies i congelació vigent abans de previsualitzar o aplicar. Els registres SQL de control requereixen provisionament autoritzat separat. FTP no concedeix permisos de BD. No s'ha automatitzat cap DDL.

## Ordre i volum

| scope | Entrada privada | Unitat i comprovació |
|---|---|---|
| DEV | config.plan i sha256 | El cens llegeix i comprova el fitxer complet. Una feina agrupada pot tenir diverses files. No es parteix per IDPAG. |
| WEB | tables amb noms en ordre de dependència o ['*'] | Recompte de gestio, metadades i 62 rutes possibles. Paginació per clau, incloses modificacions antigues. |
| CHECK | Mateixes tables que WEB, en un altre run | Només lectura per pàgines amb rollback, comparació de dades, comptadors i traça. Confirmar també les taules buides i els camps específics del destí. |
| DOCUMENTS | manifests amb SHA-256 ordenats | Entrades de preus, històric SIF, ponts i moviments subdividides per tipus i ordre. Cap factura nova ni crida al banc. |

Fer WEB, CHECK i després DOCUMENTS per dependències. Separar fases que exigeixin confirmació prèvia i verificar la cobertura SIF, saldos i notificacions de manera independent. No activar alhora dos controladors, altres aplicadors o treballadors sobre el mateix circuit. Inventari i comprovació no acrediten la completesa dels manifests.

1. Obrir /migracio.php al domini PAY corresponent. Una visita només mostra estat. «Calcula el volum sense migrar» genera un cens privat. WEB consulta recompte i estructura, DEV i DOCUMENTS llegeixen fitxers privats. En censos grans limitar les taules o manifests per fase. S'ha de poder verificar el fitxer complet dins el temps d'una petició.
2. Amb permit nul, comprovar un lot i utilitzar el mostreig manual, seguit al navegador o per cron. El mostreig torna a començar al lot actual amb un cursor independent i no avança l'aplicació. Si falten dependències, aturar i separar fases. En producció no es pot previsualitzar una transformació dependent de files que encara no existeixen. CHECK només comprova.
3. Per a una futura aplicació autoritzada, verificar el pla mostrat, congelació i retorn. Només aleshores, per FTP, l'operador podria preparar permit amb environment exacte, plan de 64 hex mostrat i expires Unix futur a un màxim de 24 hores. Cal també teclejar la confirmació exacta del panell i triar navegador o cron. Aquesta aprovació cobreix la seqüència delimitada pel pla. Cada lot genera i valida el seu propi rebut, màxim 30 minuts. Retirar permit en acabar. No modificar la mida, tall, codi ni configuració del motor durant el procés.
4. Cada pas fa una comprovació o una aplicació. El navegador permet un sol pas o peticions successives amb la pestanya oberta. Actualitzar la pàgina no envia cap ordre. Aturar la seqüència del navegador només frena les peticions següents. Fer pausa al panell per desautoritzar. El cron no pot aplicar una autorització exclusiva del navegador.
5. Conservar l'estat i els rebuts. El bloqueig evita concurrència, el número de revisió rebutja formularis antics. Una interrupció d'escriptura queda marcada com a resultat incert. Aturar cron, preservar el tall, contrastar registres i destins amb les unitats confirmades i preparar un nou run només després de conciliar. No esborrar l'estat ni repetir una operació a cegues. En tall de lectura, revisar l'error i tornar a comprovar. Una confirmació de lot no substitueix la conciliació final.

## Diagnòstic de desplegament PAY-DEV (només lectura)

Si el GET del panell retorna 404, comprovar els tres destins FTP de la taula anterior, especialment el fitxer ocult `.htaccess` i el `local.php` propi de l'entorn (no la plantilla). No sobreescriure credencials ni regles locals.

Pujar opcionalment `sif/private/diagnostic-pay-dev.php` a `htdocs/private/diagnostic-pay-dev.php` i executar-lo una sola vegada per cron PHP sense arguments. Retirar aquesta programació després de la comprovació. Descarregar `htdocs/private/diagnostic-pay-dev.json` per FTP. El diagnòstic comprova la ubicació de fitxers, la regla de ruta, l'entorn i les tres connexions configurades amb la fàbrica existent i consultes mínimes de lectura. No carrega el local.php, no invoca el migrador, no modifica dades ni flags i no publica secrets ni grants. `OPEN_POLICY_REJECTED` significa que s'ha obert la connexió WEB però ha fallat una barrera: no és una autorització per migrar ni una verificació del panell. Si apareix un fitxer local sota public, retirar-lo i revisar possibles secrets exposats. Eliminar els fitxers de diagnòstic quan s'hagi acabat.

### Connexions des del mateix panell autenticat

Continuació de DEC-MIG-INCREMENTAL-DEV-2026-12-30-01, DEC-MIG-FTP-SIF-2026-12-30-01 i DEC-MIG-LOTS-FTP-2026-12-30-01. Informe real del 30/12 a les 19:01 Madrid: fitxers i ruta OK, SIF i GESTIO_DEV OK, WEB encara `CONNECTION_OR_POLICY_FAILED`; l'informe no porta `version: 2` ni `db_details`. L'HTTP 401 posterior acredita el repte Basic però no encara l'accés autenticat. El diagnòstic CLI anterior invoca la fàbrica de lector WEB de PAY, que no és la sessió que el motor incremental utilitza per llegir els destins.

Per evitar un altre cicle de cron, pujar conservant rutes `lots/connection-check.php` i `lots/view.php` i obrir el panell autenticat de DEV quan no hi ha cap run creat ni permís privat. La secció de connexions consulta les tres credencials existents, valida el DSN contra el nom DEV exacte i, per WEB/GESTIO, la igualtat amb la configuració runtime. Les sessions observadores són separades, només lectura verificada, no persistents i no es retornen al motor. Es consulta únicament una constant en la taula canònica. L'observació WEB del control PAY continua fent servir ConnectionFactory i la frontera existent. `LECTURA_OK` significa exclusivament que la sessió de lectura ha funcionat; `CONTROL_OK` significa que la fàbrica runtime no ha rebutjat la sessió, no certifica grants d'escriptura. Els codis de la barrera, de configuració i de MySQL es mostren sense missatge brut, noms d'usuari, host, contrasenyes o dades personals. Si el control rebutja, cal mantenir-lo: aquesta lectura no habilita l'aplicació, no canvia cap flag, cap grant ni cap connexió de l'aplicació. No hi ha canvis a PROD ni a INTRANET o WEB. El `local.php` privat es conserva intacte.

Provat amb PHP 8.3 WASM: sintaxi, credencial divergent, DSN incorrecta, lectura de sessió simulada, errors censurats, protecció d'entorn i HTTP sintètic 404/401/200 DEV/PROD. MySQL real i login al hosting pendents. No és una migració ni resolució acreditada del rebuig de WEB. El pla, pins i permisos continuen sent prerequisits independents.

### Si el navegador torna a demanar la contrasenya

El panell utilitza HTTP Basic sobre HTTPS. En alguns desplegaments PHP-FPM rep la capçalera Authorization en lloc dels camps natius PHP_AUTH_USER/PW. La regla Apache específica de `migracio.php` conserva la capçalera Basic únicament per aquesta ruta física, en PAY DEV o PAY productiu i mètodes GET/POST HTTPS; el controlador la normalitza abans de llegir el `local.php` privat. Es rebutja una capçalera malformada o unes credencials contradictòries. No s'accepta cap credencial per URL, paràmetre o capçalera alternativa. Es conserva el mateix usuari, hash, longitud mínima, host, TLS, CSRF, permís privat i restriccions del cron. No es canvien flags, secrets, permisos o sessions de base de dades.

Per corregir aquest transport a PAY-DEV, pujar `sif/public/.htaccess`, `sif/public/migracio.php` i `sif/private/migration/lots/bootstrap.php` conservant les seves rutes. Revisar diferències locals de .htaccess abans de reemplaçar-lo. No sobreescriure el `local.php`. Tancar la finestra emergent anterior i provar en una finestra privada amb l'usuari i la clau ja configurats. Si es repeteix el 401, cercar **MIGRATION_PANEL_AUTH_REJECTED code=...** al log PHP de PAY, sense compartir la clau. Els codis fixos distingeixen BASIC_MISSING (no rebuda), BASIC_MALFORMED, BASIC_CONFLICT, USER_REJECTED, PASSWORD_TOO_SHORT, PASSWORD_OR_HASH_REJECTED i ORIGIN_REJECTED; no revelen valors de credencials al log ni al client. Si el runtime conté SIF_MIGRATION_PANEL_PASSWORD_HASH, el local.php preparat per DEV prioritza aquest hash sobre la clau literal. No modificar-lo a cegues.

Continuació tècnica de DEC-MIG-LOTS-FTP-2026-12-30-01. Evidència: PHP 8.3 WASM, transport natiu i HTTP_AUTHORIZATION/REDIRECT_HTTP_AUTHORIZATION amb plantilla privada DEV sintètica, HTTP 200 autenticat i 401 amb clau incorrecta, casos d'origen/format/contradicció i autenticació de cron separada. No s'ha reproduït el transport real Apache/PHP-FPM del hosting: l'arrel concreta del bucle continua pendent de validar després de l'FTP. No és una autorització de migració o canvi d'accés; sense impacte funcional WEB/INTRANET.

### BASIC_MISSING després de la correcció PHP-FPM

Registre real de PAY-DEV 30/12/2026 19:49–19:51 CET: `MIGRATION_PANEL_AUTH_REJECTED code=BASIC_MISSING`. Aquests intents no tenen cap parella de credencials disponible a PHP; un GET anònim també genera aquest codi. Juntament amb el bucle reportat per l'operadora, cal verificar el transport del servidor, no canviar la contrasenya. S'afegeix `CGIPassAuth On` únicament dins `<Files "migracio.php">` del DocumentRoot PAY. La documentació [oficial d'Apache](https://httpd.apache.org/docs/2.4/mod/core.html#cgipassauth) documenta la seva aplicació a mod_proxy_fcgi; no habilita l'accés sense password_verify. Es mantenen la resta de rutes, normalització i gates existents. No es canvien fitxers privats, grants, flags ni dades.

**Precaució FTP:** guardar una còpia del .htaccess actual fora del DocumentRoot, pujar només el nou a PAY-DEV i confirmar que la pàgina encara retorna el repte Basic i que el domini no retorna HTTP 500. La directiva requereix Apache 2.4.13+ i override AuthConfig (o AllowOverrideList autoritzat pel proveïdor). Si el hosting no la permet i retorna 500, restaurar immediatament el fitxer anterior. En aquest cas demanar a Comvive que habiliti CGIPassAuth al fitxer físic migracio.php en el virtual host PAY-DEV. No habilitar-la globalment ni rebaixar l'autenticació. Si continua BASIC_MISSING després de presentar credencials, cal comprovar amb el proveïdor si la capçalera és eliminada abans d'Apache. No enviar claus ni valors de Authorization en logs o consultes de suport.

Proves estàtiques de l'abast de la directiva i suites prèvies PHP WASM. Pendent validar l'override, transport real del hosting i accés autenticat. Continuació tècnica de DEC-MIG-LOTS-FTP-2026-12-30-01. No s'inicia cap migració.

### Alternativa DEV amb formulari HTTPS només lectura

El 30/12/2026 a les 19:57 CET Meriem confirma el mateix bucle i `BASIC_MISSING` després de #2927. Sense insistir en la configuració Apache, el panell permet una entrada separada **només diagnòstica DEV**. Reutilitza l'operador i la clau privada existents, sense contrasenyes al repositori i sense autoritzar cap operació de lots. El controlador selecciona la ruta de formulari només si el local.php privat declara la modalitat només lectura; valida DEV, host HTTPS exacte, cap query string, scope DEV, permit estrictament nul i cron buit, i surt abans del codi d'aplicació. POST únicament autenticar/tancar sessió amb Origin exacte i CSRF. Cookie de sessió Secure/HttpOnly/SameSite Strict, regeneració d'identificador després d'autenticar i tancar, caducitat absoluta de 15 minuts i vinculació a l'operador i clau actuals; no desa contrasenyes. Pausa per sessió després de cinc rebuigs (no és un limitador global). GET autenticat només consulta la funció diagnòstica existent, que verifica els mateixos tres destins i el control WEB independent. No invoca lotControl ni lotEngine. No s'afegeix cap flux de POST operatiu a local.php ni cap canvi a PROD/cron/WEB/INTRANET.

**FTP exclusivament PAY-DEV, en ordre:**

1. Pujar `private/migration/lots/form-readonly.php` i `private/migration/lots/connection-check.php`.
2. Pujar `public/migracio.php`.
3. Fer còpia privada de l'actual `private/migration/lots/local.php` fora del DocumentRoot. Descarregar `private/migration/lots/local.dev-readonly.example.php` i copiar-lo com a `private/migration/lots/local.php`; conservar exactament el valor privat anterior de `$clauDelPanell` si el runtime no té hash d'operador. Si té hash, aquest continua tenint prioritat. No copiar cap clau al GitHub o al xat.
4. Obrir /migracio.php per HTTPS en incògnit. S'ha de mostrar el formulari d'accés (HTTP 200, no repte Basic); autenticar amb l'usuari configurat i la mateixa clau. Copiar les tres files de connexions. Si cal tornar enrere, restaurar el local.php anterior; el controlador conserva la via Basic original.

La pàgina serveix per resoldre el bloqueig de WEB, no per previsualitzar, preparar o aplicar lots. El pla, pins i autorització continuen pendents; la modalitat no elimina les barreres i no activa flags de negoci. No és necessari modificar de nou .htaccess. Continuació tècnica de DEC-MIG-LOTS-FTP-2026-12-30-01. Evidència PHP 8.3 WASM: formulari anònim, intent incorrecte 401 sense repte Basic, login correcte 303/GET 200, rotació de sessió, logout 303, rebuig d'inventari 405, comprovacions pures de caducitat/clau/origen/CSRF/no permisos i regressió del Basic anterior. MySQL, sessions PHP-FPM i accés real de hosting pendents. No es declara resolució de WEB_DEV ni GO operatiu.

## Cron i temps

El cron opcional executa el fitxer privat htdocs/private/migration/lots/cron.php amb PHP sense arguments. També s'admet una crida HTTPS POST buida a /migracio.php amb HTTP Basic exclusiu cron-migracio i secret independent de 20 caràcters o més verificat amb cron_hash. No es permet GET per executar, ni credencials a la URL. Si el proveïdor només permet GET anònim, fer servir el navegador. Cap cron queda creat ni programat. Sense ordre explícita el cron roman inactiu.

Ajustar size entre 1 i 500 segons el temps màxim del servidor. interval és la cadència en segons entre inicis del cron, o 0 per a navegador seguit. El panell calcula lots, crides pendents, mínim d'espera del cron, mitjanes per classe i fase, reserva i finalització estimada a Madrid. La pausa automàtica del navegador és de 0,3 s. Cal afegir latència, còpies, preparació, validació externa, canvi i retorn a reserve_minutes. Les mitjanes mesurades substitueixen les mostres externes per classe. samples pot contenir per exemple la clau WEB.cursos amb preview i apply en segons reals per lot d'assaig equivalent. No reutilitzar temps DEV com a prova de rendiment PROD. Sense mesures d'escriptura o reserva no es dona una durada completa.

Per al 31/12 de 00:00 a 23:59 de Madrid hi ha 1.439 minuts. Un cron cada minut permet com a màxim 1.440 inicis comptant els extrems, sense marge per acabar l'últim. Cada lot d'aplicació requereix normalment dues crides, més les comprovacions finals. Sumar només les fases necessàries, amb marge i retorn, sense duplicar reserves. Si la previsió no hi cap, mantenir el servei anterior.

## Convivència durant el canvi

Prioritat WEB i SIF. Es proposa mantenir gestio com a base productiva històrica durant la transició i reservar gestio_dev per a desenvolupament. No duplicar gestio_prod fins que hi hagi una necessitat i un tall específic. L'aplicació nova d'intranet pot tenir una publicació productiva separada amb intranet_prisma si l'esquema i els permisos són compatibles. Durant els dos dies de marge bloquejar o posposar operacions administratives que encara escriurien a la base antiga. Si són imprescindibles, ajornar el tall.

Per consultar durant un mes la intranet anterior, preparar un host restringit i una fotografia de consulta del tall amb credencials SELECT, dades protegides, sessions separades i sense workers, TPV, API d'escriptura, correu, Moodle ni escriptura de fitxers. Verificar les rutes antigues incloses les GET amb efectes. Mostrar la data de la fotografia i revocar l'accés un mes després de l'obertura. Si no es pot aïllar, publicar només les consultes verificades. Aquesta proposta no crea cap host, BD ni permís.

## Eines de la separació inicial

El copiador CLI d'octubre, el seu manifest JSON, dos diagnòstics SQL i la prova estàtica es conserven al nivell superior de [migration](../). El panell i el cron no els invoquen. No executar el copiador inicial per reprendre una migració incremental. La prova estàtica es pot verificar localment des de l'arrel del repositori amb `node sif/private/migration/tests/web_gestio_split_safety_test.cjs`. Aquestes eines auxiliars no són necessàries al servidor.

### Diagnòstic independent quan el servidor encara presenta el repte Basic

Després de #2929, un GET anònim al PAY-DEV públic encara ha retornat HTTP 401 amb `WWW-Authenticate: Basic realm="Migracio privada"`. El controlador de formulari amb el `local.php` correcte retorna HTTP 200 al GET anònim; no s'ha d'atribuir aquest resultat a una clau incorrecta ni repetir canvis d'autenticació a cegues. Pot haver-hi una versió antiga al servidor, una configuració local anterior, una altra ruta efectiva o memòria cau PHP-FPM.

1. Pujar únicament `sif/private/migration-deploy-check-20261230.php` a `htdocs/private/migration-deploy-check-20261230.php` de PAY-DEV. No sobreescriure el panell ni el local.php.
2. Executar una vegada com a cron PHP privat sense arguments. El fitxer no admet accés HTTP.
3. Recollir per FTP `htdocs/private/migration-deploy-check-20261230.json` amb `build=MIG-DEPLOY-20261230-01` i data UTC actual. No confondre'l amb informes anteriors. No cal compartir claus, DSN, contingut de fitxers privats ni dades d'alumnes.

L'informe contrasta les empremtes de tres fitxers públic/privats de #2929, normalitzant finals de línia; comprova estàticament la plantilla local sense executar-la ni revelar la clau i indica si s'ha desat amb el nom de plantilla. El marcador de formulari personalitzat és una observació estàtica, no certifica que el codi s'executi. Si tots els fitxers coincideixen però el GET públic continua retornant Basic, cal verificar la ruta efectiva del virtual host o la memòria cau PHP-FPM amb el proveïdor. Un cron CLI no certifica la configuració efectiva de PHP-FPM.

El mateix cron verifica la configuració DEV existent, les tres connexions només lectura i el control de permisos WEB independent. Només sessions de lectura amb verificació de l'esquema exacte; sense dades de negoci a l'informe. El control de permisos conserva la política del runtime, sense excepcions ni grants nous. No executa local.php, motors de migració o workers, no programa crons ni activa flags, no fa DML/DDL ni accedeix a producció. Escriu només l'informe privat atòmic. Evidència local PHP 8.3 WASM: sintaxi, correspondència de les tres empremtes, plantilla buida i amb clau sintètica, marcador personalitzat, configuració antiga i error sintàctic, supressió de secrets i rebuig d'esquema incorrecte. Pendents execució real del cron i resultats de les connexions i PHP-FPM. Continuació tècnica de DEC-MIG-LOTS-FTP-2026-12-30-01; sense GO operatiu.

### Evidència real del panell i separació de la barrera WEB (30/12/2026)

Meriem confirma l'accés autenticat al formulari i els tres resultats `LECTURA_OK` (sif_dev, web_dev, gestio_dev), amb `WEB_GRANT_BOUNDARY` exclusivament a Control WEB de PAY. Un GET anònim independent a PAY-DEV també retorna HTTP 200 amb el formulari privat, sense repte Basic. Això acredita l'accés al panell de diagnòstic i la lectura de les tres bases de dades, **no** el permís d'aplicació, la configuració operativa dels lots ni l'admissió del compte com a lector general de PAY. No s'ha rebut el contingut del JSON privat del cron; no s'infereixen empremtes, permisos, dades o temps que no consten al resultat.

El motor incremental obre la seva connexió WEB explícita a partir de la configuració privada DEV (runner.php); el seu diagnòstic de lectura separada ja funciona. La fàbrica general `ConnectionFactory::makeLegacy` aplica una altra frontera, el perfil lector de `TransitionalWebGrantBoundary`, i protegeix els altres canals. No es pot declarar error de connectivitat ni retirar aquesta frontera per fer aparèixer CONTROL_OK. Si la frontera no és sol·licitada, el nou estat és CONTROL_NO_APLICAT, no una qualificació fictícia.

El mateix GET autenticat ara distingeix, quan es rebutja la fàbrica PAY, les causes observables amb SHOW GRANTS FOR CURRENT_USER() i SELECT @@GLOBAL.partial_revokes en la sessió WEB prèviament verificada només lectura. S'utilitza l'avaluador de grants canònic i només es retornen codis tancats, no els grants, identitats, secrets o missatges MySQL. Un resultat conforme en aquesta sessió **no** qualifica una sessió PAY rebutjada. Una fallada de la inspecció no converteix la lectura acreditada en fallada ni el control en OK.

| Detall | Acció, sense alterar el compte actual a cegues |
|---|---|
| PRIVILEGIS_NO_ADMESOS_PEL_PERFIL_SELECT | Revisar el perfil real del compte PAY; si és d'escriptura compartida, separar un lector SELECT per al control general o decidir explícitament una arquitectura acotada. No revocar drets que necessitin els propietaris actuals. |
| ESQUEMA_AMBIGU_O_MULTIBD / PERMIS_FORA_WEB_DEV | Revisar amb el proveïdor l'assignació exacta a web_dev i la semàntica de noms d'esquema, no afegir privilegis. |
| ROL_O_GRANT_NO_ADMES / FALTA_SELECT_GLOBAL_WEB_DEV | Revisar els grants efectius del lector i el perfil estricte sense GRANT OPTION ni rols no verificats. |
| PARTIAL_REVOKES_NO_DISPONIBLE / PARTIAL_REVOKES_NO_VERIFICAT | Revisar compatibilitat de la comprovació o permisos de metadades; no assumir semàntica segura ni canviar globalment el validador. |
| GRANTS_CONFORMES_EN_SESSIO_LECTURA · REBUIG_PAY_PENDENT | Revisar la sessió de la fàbrica PAY i la seva qualificació; no donar per conforme per la lectura independent. |
| GRANTS_NO_VERIFICATS | La inspecció no s'ha pogut acreditar. Mantenir el rebuig. |

**FTP:** conservar el local.php, formulari, controlador i .htaccess actuals. Només cal substituir `htdocs/private/migration/lots/connection-check.php` i actualitzar la pàgina ja autenticada per veure el detall; no repetir el cron. L'informe anterior MIG-DEPLOY-20261230-01 contrasta explícitament el snapshot #2929, de manera que una diferència d'empremta en aquest fitxer és esperada després de la nova versió.

Continuació tècnica de DEC-MIG-LOTS-FTP-2026-12-30-01; es mantenen DEC-SIF-ESCRIPTORS-DEDICATS-2026-12-25-01 i DEC-SIF-ESCRIPTORS-LEGACY-GRANTS-PRE-PROD-2026-12-25-01. No canvi de grants, secrets, connexions operatives, flags, mode fiscal, mecanisme d'autenticació, motors o dades. Sense impacte funcional INTRANET/WEB. No hi ha autorització per executar lots. PHP 8.3 WASM: lint, 11 escenaris de grants amb avaluador canònic i sense BD, proves originals de DSN, sessió només lectura i guards, flux HTTP sintètic GET 200, login rebutjat 401, acció de migració rebutjada 405, login 303 i GET autenticat 200, logout 303. El nou detall a MySQL real i la resolució del perfil general de PAY resten pendents de verificació/provisionament, no GO operatiu.
