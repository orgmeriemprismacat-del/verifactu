# CUR-010 — Connexió preparada de desament i comunicats · 25/12/2026

> **Actualització 27/12/2026:** SUPERADA la provisió del PHP privat específic i el pin `INTRA_COURSE_STATUS_FACTORY_SHA256`. Ara el codi versionat consumeix el runtime-secrets.ini d'INTRA amb els comptes dedicats i DSN WEB existents. Vegeu [DEC-CUR010-CONNEXIO-CENTRAL-2026-12-27-01](../../00-control/01-governanca/DEC-CUR010-CONNEXIO-CENTRAL-2026-12-27-01.md) per la configuració vigent. La resta del dossier conserva l'històric i els requisits de qualificació.

## Què queda connectat

El POST original desarCanvisEstatEnviarMsg.php distribueix exclusivament preview_cancellation a CourseStatusPreviewBridge (READ ONLY) i confirm/resume_cancellation a CourseStatusExecutionBridge. IntranetCourseStateCommand valida origen, sessió, ACL exacta READ+WRITE i CSRF. CourseStatusRuntime::dispatch torna a usar el mateix actor de sessió i no executa la factory abans de l'autorització; allibera la sessió abans de la feina llarga. El runtime valida PDO independents no persistents i els esquemes exactes sif_dev/web_dev abans de gestió.

mostrarMain passa al render el resultat de la mateixa política WRITE i de la configuració privada. Sense readiness, la simulació local de #2252 continua amb desament bloquejat. El client ofereix selecció i confirmació explícita únicament quan el servidor ho anuncia; les ordres no acreditades continuen en revisió, no es reintenten a cegues. Es conserva la recuperació amb referència original, la vista d'impacte opcional i els resultats acadèmic/econòmic/comunicacions separats.

## Frontera privada i configuració

- INTRA_COURSE_STATUS_EXECUTION_DEV: absent o 0 (per defecte OFF).
- INTRA_COURSE_STATUS_FACTORY_SHA256: absent fins a la qualificació del fitxer privat.
- SIF_ENV=development, SIF_AEAT_ENABLED=0, SIF_FISCAL_QR_ENABLED=0 i SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=1 són precondicions del futur gate. Aquesta PR no modifica cap d'aquests valors, ni cap runtime-secrets efectiu.
- Fitxer fix private/config/course-status-runtime.php (fora de DocumentRoot, no symlink), absent al repositori i al desplegament no acreditat. Ha de retornar Closure(Usuari):CourseStatusRuntime i construir-lo amb les sessions PDO dedicades, operador, context Intranet i client HMAC, lease transversal real i transport autoritzat. No s'inclou en comprovar la UI, ni es confia en una ruta o actor del client; el hash es verifica de nou abans del handoff. No posar un fitxer PHP que retorni un runtime de demostració ni una closure de lease que retorni true. El hash només fixa el fitxer revisat: no és una acreditació de l'entorn.
- DEV només QA amb transport compartit i flags previs; cap SMTP natural. No es modifica el circuit públic legacy (503).

## Bloquejos encara reals

El codi del gestor ACTIU/PENDENT, reactivació acadèmica, anul·lació durable, confirmació UC006, handoff FAC044, staging i QA d'avisos ja existeix. No s'ha lliurat ni qualificat aquí una composició co-localitzada real amb sessions WEB/SIF i prova de totes les vies d'escriptura. CourseCancellationPayFacts només admet la matrícula individual ordinària acreditada: PACK/GRUP/USOC/REGAL, rebuts tardans i els altres propietaris exigeixen les seves connexions exactes. No es pot declarar l'anul·lació completa només per una factory configurada, ni canviar la política de terminal natural per un ACK QA. No s'inventa un escriptor, lease, credencial, ACK o import.

## Evidència

PHP 8.5.13 WASM: lint de classes/endpoint/carregador, inclòs Intranet.php; test-course-status-execution-bridge-no-db.php (OFF, pin, entorn, fiscalitat, fence, docroot, fitxer absent/modificat, factory no executada); test-course-status-ui-no-db.php, test-course-status-no-db.php, test-course-status-preview-bridge-no-db.php, test-course-status-integrated-contract-no-db.php i intra-course-state-contract-no-db.php (64 PASS). Node: node --check del JS PASS. No MySQL, HTTP autenticat, PAY/WEB real, Moodle, SMTP ni despliegament. No GO operatiu. No s'han activat flags.

## Continuació · propietari privat concret (25/12)

CourseStatusPrivateFactory::build compon el gestor real amb l'operador ja autoritzat, el client HMAC original, les sessions efímeres del propietari i el transport QA existent. CourseStatusEditionLease agafa el mateix GET_LOCK de EditionCancellationManifestRepository, sense un segon namespace, ni un lock WEB fill retingut a través de crides signades. Comprova les identitats físiques (esquema, CONNECTION_ID, CURRENT_USER, server UUID), la petició, l'actor, el fence comú complet i la propietat del lock abans i durant l'operació. No adopta un lock aliè, no espera un altre lot, i descarta la sessió després de perdre l'evidència. Una fallada de neteja no converteix un resultat confirmat en una ordre de reintent.

El gestor ordinari revalida el fence després de fer staging i abans de commit; el productor postcommit el revalida abans de llegir, resoldre i enviar, i abans de cada ACK. Si perd el fence, els avisos queden en revisió i no es repeteixen a cegues. No s'introdueix journal per a la transició ordinària (acord 16/12), ni ACK natural en DEV. El gate de render exigeix també els prerequisits del fence comú existent: SIF_MANUAL_LINKED_DEV_RELEASE_ENABLED, SIF_REDSYS_COURSE_CUTOVER_ENABLED i SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED. No s'han modificat els seus valors ni creat un flag nou.

### Provisió (NO executar en aquesta PR)

1. Qualificar el propietari de hosting co-localitzat i tots els escriptors (incloses les vies d'altes, preparació de destí, Moodle i directes legacy, així com totes les entrades de cobrament). Un mutex a SIF només protegeix els ingressos participants.
2. Provisionar dos comptes dedicats amb grants mínims, sessions no persistents i els esquemes exactes sif_dev/web_dev; no concedir credencials SIF a la Intranet pública. Verificar SHOW GRANTS i la cobertura real de totes les taules del gestor i del lot abans d'instal·lar. No reutilitzar el compte global SIF/WEB. Si PAY i INTRA no tenen un propietari co-localitzat autoritzat, no instal·lar el fitxer: cal un transport privat autoritzat.
3. La plantilla versionada `intranet/config/course-status-runtime.example.php` es copia només pel propietari privat a `intranet/private/config/course-status-runtime.php` fora del DocumentRoot, amb els valors privats i el camí absolut al SIF autoload desplegat. No pujar la plantilla buida com a runtime. Revisar i fixar el hash del fitxer, no incloure secrets a Git. La factory no rep cap ruta, ID d'actor, callback ni credencial del navegador.
4. Qualificar en DEV real les 6 transicions, l'edició amb zero alumnes, els casos UC006/FAC044, carreres d'ingrés i pagament, bloqueig d'un lot durant una caiguda, confirmació/recuperació del journal, i comunicats QA amb correus sintètics. El gate continua OFF fins decisió separada; no s'activa cap flag ni s'executen migracions.

**Evidència nova:** PHP 8.5.13 WASM: lint de 7 fitxers; 17 comprovacions del lease/fence amb PDO simulat (inclòs no PAY ni SMTP després de pèrdua de fence), 12 casos de composició ACTIU/PENDENT, contracte de frontera HTTP PASS. No MySQL real, no prova entre processos/servidors, no HTTP HMAC, Moodle ni enviament SMTP. La plantilla no s'ha provisionat ni es declara el fence transversal complet. PACK/GRUP/USOC/REGAL continuen requerint integració específica de l'owner econòmic/UC006 amb prova d'atribució, bloqueig PAY, ACK acadèmic/FAC044 i comunicacions; no es fan passar per individuals ordinaris. No GO operatiu.
