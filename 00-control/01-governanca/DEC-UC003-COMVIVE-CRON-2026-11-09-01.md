# DEC-UC003-COMVIVE-CRON-2026-11-09-01 · Execució fiable de la cua Redsys a PAY-DEV

**Data:** 09/11/2026. **Estat:** ACORDADA per a integració de codi a main, per indicació expressa de la responsable «integra el codi en el main i després?». **Activació operativa:** pendent de preflight, conciliació i comprovació de Comvive.

## Problema
En el pagament sandbox DS_ORDER 373172386332 (IDPAG 2000021, import 80,00 EUR), Redsys havia enviat una notificació signada VALIDATED/0000, però la cua continuava QUEUED/0 i no constava payment_transaction ni factura associada als registres comprovats. Es confirma un desfasament de 60 minuts entre NOW() i UTC_TIMESTAMP() a MySQL; no es disposa d'evidència que PHP CLI i el cron s'executin.

## Acord i límits
- Es manté la decisió asíncrona de 19/06/2026: el callback de Redsys valida i custodia evidència, però NO emet fiscalment des d'HTTP. Cap reimplementació dels serveis fiscals ni canvi d'idempotència.
- El worker existent process-redsys-callback-queue.php continua sent l'únic executor autoritzat per a la cua: QUEUED i RETRY vençuts, recuperació protegida de PROCESSING obsolets i terminal PROCESSED o INCIDENT segons les comprovacions vigents.
- S'introdueix un rellotge compatible amb DATETIME de la mateixa connexió MySQL SIF, evitant comparar valors generats per MySQL i PHP amb zones horàries diferents. No s'aplica una migració global a UTC ni una reescriptura d'històrics.
- Per al panell Comvive, que permet seleccionar un fitxer PHP sense arguments CLI visibles, es proporciona un llançador PHP privat a htdocs/scripts/comvive-redsys-queue-cron.php. No és una URL HTTP ni es publica a htdocs/public.
- El llançador és exclusiu de SIF_ENV=development; per defecte PREFLIGHT només lectura. RUN exigeix simultàniament SIF_REDSYS_CRON_DEV_MODE=RUN i SIF_REDSYS_CRON_DEV_ENABLED=1 a configuració privada.
- Un cron normal (cada minut) és suficient per a noves feines i RETRY; INCIDENT exigeix revisió/conciliació i no s'ha de reencuar automàticament. No s'aprova l'eventual replay manual d'incidències de l'issue #1139.
- **Integració del codi a main NO activa cap cron, ni fa FTP, ni modifica la BD, ni autoritza executar pagaments o factures.** Abans de RUN es comprovaran el tipus PHP del panell, el preflight, les connexions SIF i WEB, els registres preexistents i les notificacions bancàries pendents.
- **Operació anterior no esborrable:** quan s'activi RUN es processaran també les feines QUEUED antigues, inclosa 373172386332. La responsable no en volia executar la liquidació en aquest moment. Cal decidir el tractament amb conciliació sense manipular SQL i abans de RUN.

## Alternatives rebutjades
- Facturació directa en el callback: substitució contrària a la decisió de 19/06/2026 i sense garantia independent davant caigudes/timeout.
- Cron específic per DS_ORDER: solució manual i no permanent; el consumidor ha d'atendre tota la cua.
- Forçar ESTAT/AVAILABLE_AT o crear factures per SQL: ignora idempotència fiscal i evidència signada.

## Implementació, proves i control
- PR #1658: sif/src/Service/RedsysCallbackQueueClock.php, sif/scripts/process-redsys-callback-queue.php, sif/scripts/comvive-redsys-queue-cron.php, inspectors UC-052, manifest PAY, proves offline, i dossier UC-003/24.
- Sintaxi del llançador validada amb PHP CLI local; 7/7 casos sintètics locals PASS (PREFLIGHT, RUN activat/desactivat, mode invàlid, TEST/PROD bloquejats, error de configuració sanititzat). No prova MySQL real ni el tipus d'execució del panell de Comvive.
- Proves de regressió de la classe de rellotge i suites UC-003/052 versionades; manca executar complet en repositori i amb MySQL de dues connexions. GitHub Actions continua fallant abans d'executar passos: no és evidència de fallada funcional.
- Estats separats: DOCUMENTAT / IMPLEMENTAT en branca i fusionable; prova offline parcial / VERIFICAT EN HOSTING no / DESPLEGAT no.

## Addenda acordada: resultat del preflight accessible per FTP (09/11/2026)

Per instrucció expressa de la responsable («doncs fem-ho»), el llançador privat de Comvive conserva l'últim resultat del preflight en `htdocs/private/logs/redsys-preflight-last.json` per consultar-lo per FTP, sense SSH, sense URL pública i sense secrets. L'escriptura és atòmica (fitxer temporal i canvi de nom), amb permisos `0600` i dades explícitament filtrades. El resultat es desa també quan el preflight retorna `ok=false` o acaba amb `exit(1)`; els errors previs a carregar el llançador o la configuració no es poden confondre amb un preflight executat. `RUN` no genera ni modifica aquest fitxer. No canvia activació fiscal, cua, pagaments, AEAT ni el callback.

## Addenda aprovada: telemetria de RUN (09/11/2026)

La responsable comunica que, tot i tenir el cron en RUN, el job Redsys continua `QUEUED` amb `ATTEMPTS=0` i no hi ha factura. El fitxer `redsys-worker-last.json` no existia en el codi anterior; s'acorda afegir-lo per observar l'arrencada i el resultat del worker privat, sense modificar el callback, les liquidacions, els reintents ni el mode fiscal. Es desa a `htdocs/private/logs/` amb permisos `0600` i substitució atòmica; conté només hora d'inici/finalització, estat i comptadors o `stage` d'error. Un registre inicial `STARTED` permet distingir interrupcions abruptes. La sortida original CLI i els codis d'eixida es mantenen; si no es pot escriure el marcador inicial, RUN falla tancat i no intenta liquidar. Aquesta millora és codi: no acredita FTP/cron ni autoritza cap SQL o canvi fiscal.


## Addenda tècnica · error de càrrega GRUP i paritat PHP (10/11/2026)

La responsable aporta un error del cron en `WORKER_SETUP_HANDLERS`, `RedsysGroupInvoiceService.php:502`, amb categoria `PHP_ERROR` i captura de la sentència catch. El fragment és sintàcticament correcte a PHP 8, però l'etiqueta genèrica engloba també `ParseError`. Es registra un diagnòstic acotat de subtipus (`PARSE_ERROR`/`COMPILE_ERROR`), versió numèrica PHP CLI i empremta SHA-1 de tipus Git blob del fitxer real que ha originat l'error. El fitxer i la línia segueixen restringits a l'arbre propi; no es desa ni transmet cap codi, excepció crua, credencial, DS_ORDER ni dada financera.

L'objectiu és identificar amb evidència si hi ha un error real de sintaxi o una discrepància entre GitHub i la còpia del hosting. Sense canviar handlers, factures, pagaments, cua, Redsys ni reintents; activació real i desplegament independents.


El desplegament i RUN requereixen una revisió pròpia del paquet PAY-DEV, cron, cron logs i evidència de processament. Mai inferir GO d'un merge.
