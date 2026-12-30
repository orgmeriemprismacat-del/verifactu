# Migració per navegador i cron sense arguments

**Preparació inactiva.** La integració a GitHub no instal·la res. Sense configuració privada, pla, previsualització i autorització no es poden aplicar lots. Mantenir el mode transitori. [Retorn i punts de decisió](../../../documentacio/07-operacio-i-desplegaments/PRODUCCIO-RETORN-2026-12-30.md).

## Distribució per FTP

Fer una instal·lació independent per PAY DEV i una altra per PAY productiu. Confirmar que el DocumentRoot físic és htdocs/public, que htdocs/private no és accessible per HTTP i que no hi ha àlies públics. Si no es compleix, aturar la instal·lació. PHP 8.3, PDO MySQL, sessions i escriptura de fitxers privats amb flock i rename al mateix sistema de fitxers. No hi ha dependència d'una consola SSH.

| Fitxers de GitHub dins scripts/migration | Destí a cada PAY |
|---|---|
| lots/migracio.php | htdocs/public/migracio.php, única entrada pública |
| lots/adapters.php, bootstrap.php, control.php, cron.php, model.php, view.php | htdocs/private/migration/lots/ |
| incremental-dev/panell amb base.php, canvi.php, preus.php, rang.php, runner.php, sif.php, IncrementalHistoricalImport.php i mapa.json | htdocs/private/migration/incremental-dev/panell/ |
| produccio/core.php, jobs.php i engine.php, només a PROD | htdocs/private/migration/produccio/ |
| lots/local.example.php adaptat com a local.php | htdocs/private/migration/lots/local.php, privat i fora de Git |

Transferència binària per preservar les empremtes. No pujar tests, altres entrades, local.php d'altres entorns, informes ni bases DEV a PROD. No posar fitxers de configuració a public. El directori state ha de ser absolut, 0700, únic i estable per entorn. El compte PHP necessita escriure-hi i, en DEV, al directori privat panell per als rebuts. Revisar que web i cron comparteixen permisos, configuració SIF i rellotge. Excloure migracio.php de memòria cau. Limitar l'accés per IP i intents al servidor. En acabar retirar el fitxer públic i el cron i revocar els accessos temporals.

- Configurar environment development a pay-dev.prisma.cat o production a pay.prisma.cat. El carregador de PAY ha de resoldre el mateix SIF_ENV. La ruta absoluta sif_root és la carpeta física htdocs. No canviar flags per desbloquejar.
- Usuari exclusiu i password_hash PHP generat localment amb una contrasenya aleatòria de 20 caràcters o més. No compartir-la, incloure-la a l'URL ni utilitzar generadors públics. Cal que PHP rebi l'autenticació HTTP Basic per HTTPS. Si l'allotjament no la passa, corregir la configuració abans de continuar.
- A config copiar només els valors de la plantilla del motor [DEV](../incremental-dev/panell/local.example.php) o [PROD](../produccio/config.example.php). No incloure el fitxer CLI directament. Mantenir apply_digest i authorization nuls. El controlador assigna rangs i rebuts internament. Cada run té un nom únic per tall i fase. Cap ruta de fitxer, consulta SQL, origen, destí o identificador de negoci s'accepta del navegador.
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

## Cron i temps

El cron opcional executa el fitxer privat htdocs/private/migration/lots/cron.php amb PHP sense arguments. També s'admet una crida HTTPS POST buida a /migracio.php amb HTTP Basic exclusiu cron-migracio i secret independent de 20 caràcters o més verificat amb cron_hash. No es permet GET per executar, ni credencials a la URL. Si el proveïdor només permet GET anònim, fer servir el navegador. Cap cron queda creat ni programat. Sense ordre explícita el cron roman inactiu.

Ajustar size entre 1 i 500 segons el temps màxim del servidor. interval és la cadència en segons entre inicis del cron, o 0 per a navegador seguit. El panell calcula lots, crides pendents, mínim d'espera del cron, mitjanes per classe i fase, reserva i finalització estimada a Madrid. La pausa automàtica del navegador és de 0,3 s. Cal afegir latència, còpies, preparació, validació externa, canvi i retorn a reserve_minutes. Les mitjanes mesurades substitueixen les mostres externes per classe. samples pot contenir per exemple la clau WEB.cursos amb preview i apply en segons reals per lot d'assaig equivalent. No reutilitzar temps DEV com a prova de rendiment PROD. Sense mesures d'escriptura o reserva no es dona una durada completa.

Per al 31/12 de 00:00 a 23:59 de Madrid hi ha 1.439 minuts. Un cron cada minut permet com a màxim 1.440 inicis comptant els extrems, sense marge per acabar l'últim. Cada lot d'aplicació requereix normalment dues crides, més les comprovacions finals. Sumar només les fases necessàries, amb marge i retorn, sense duplicar reserves. Si la previsió no hi cap, mantenir el servei anterior.

## Convivència durant el canvi

Prioritat WEB i SIF. Es proposa mantenir gestio com a base productiva històrica durant la transició i reservar gestio_dev per a desenvolupament. No duplicar gestio_prod fins que hi hagi una necessitat i un tall específic. L'aplicació nova d'intranet pot tenir una publicació productiva separada amb intranet_prisma si l'esquema i els permisos són compatibles. Durant els dos dies de marge bloquejar o posposar operacions administratives que encara escriurien a la base antiga. Si són imprescindibles, ajornar el tall.

Per consultar durant un mes la intranet anterior, preparar un host restringit i una fotografia de consulta del tall amb credencials SELECT, dades protegides, sessions separades i sense workers, TPV, API d'escriptura, correu, Moodle ni escriptura de fitxers. Verificar les rutes antigues incloses les GET amb efectes. Mostrar la data de la fotografia i revocar l'accés un mes després de l'obertura. Si no es pot aïllar, publicar només les consultes verificades. Aquesta proposta no crea cap host, BD ni permís.
