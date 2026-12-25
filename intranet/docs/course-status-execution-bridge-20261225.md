# CUR-010 — Connexió preparada de desament i comunicats · 25/12/2026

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
