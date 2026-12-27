# DEC-CUR010-CONNEXIO-CENTRAL-2026-12-27-01 — Una sola configuració privada per a Estat dels cursos

**ACORDADA expressament per Meriem el 27/12/2026:** «revisa si podem reutilitzar el mecanisme centralitzat de connexions sense duplicar credencials i implementa-ho. integra-ho amb el main, mantenint el mode transitori i sense activar cap flag.»

> **SUPERADA PARCIALMENT PER [DEC-CUR010-COMPTE-COMPARTIT-2026-12-27-01](DEC-CUR010-COMPTE-COMPARTIT-2026-12-27-01.md)**: a DEV els comptes dedicats i la configuració CUR010 específica deixen de ser exigits; el procediment d'aquest document es conserva com a antecedent. La resta de gates, ACL i composició co-localitzada es mantenen.

## Problema, decisió i alternatives

El bloqueig de desament de CUR010 depenia, fins ara, d'un PHP privat específic `private/config/course-status-runtime.php` i el pin manual `INTRA_COURSE_STATUS_FACTORY_SHA256`, duplicant la provisió de configuració del canal. **SUPERADA PER aquesta decisió** exclusivament la provisió del PHP específic i pin del dossier anterior. Es manté DEC-INTRA-CONNEXIONS-RUNTIME-2026-12-25-01, la separació de comptes, el model de coordinador co-localitzat, ACL, CSRF, fences, propietaris natius, el mode transitori i totes les condicions existents.

La composició és ara codi versionat fix `CourseStatusCentralConnection`, usa `IntranetRuntimeEnvironment` i el fitxer privat d'INTRA **htdocs/private/config/runtime-secrets.ini**. No hi ha carregador executable de configuració per apartat; l'antic PHP no s'executa, el pin antic és una clau admesa per compatibilitat de lectura d'INI però no és consumida. No es llegeixen els secrets del runtime PAY ni es copien credencials SIF globals. El DSN WEB existent `SIF_LEGACY_DB_DSN` determina host, port i esquema WEB, però **mai** les credencials del lector. Cada propietari CUR010 SIF i WEB conserva la seva identitat i grants dedicats: no es reutilitza el writer UC006 ni s'amplien permisos del lector.

## Configuració privada (exclusivament DEV)

No executar aquest fragment ni copiar marcadors. Afegir només les claus encara absents amb valors reals provisionats i qualificats. Conservar les existents, inclòs `INTRA_COURSE_STATUS_EXECUTION_DEV` sense modificar.

```ini
; ruta canònica absoluta del desplegament SIF (conté src/autoload.php i public/)
INTRA_COURSE_STATUS_SIF_ROOT="<root-SIF-co-localitzat>"
INTRA_COURSE_STATUS_SIF_DSN="mysql:host=<host-sif-dev>;dbname=sif_dev;charset=utf8mb4"
INTRA_COURSE_STATUS_SIF_USER="<compte-específic-CUR010-SIF>"
INTRA_COURSE_STATUS_SIF_PASSWORD="<secret-específic>"
INTRA_COURSE_STATUS_WEB_USER="<compte-específic-CUR010-WEB>"
INTRA_COURSE_STATUS_WEB_PASSWORD="<secret-específic>"
; Existents: SIF_LEGACY_DB_DSN, SIF_LEGACY_DB_USER/PASSWORD
; SIF_DB_USER: nom de comparació del compte global PAY (NO password)
```

El nom de comparació global SIF i les credencials de lector WEB existents han d'estar configurats per excloure col·lisions conegudes. Si els dos hosts són aïllats o no hi ha el propietari co-localitzat autoritzat, **no configurar una ruta inventada ni copiar el compte global**; el circuit requereix un port privat autenticat de PAY alternatiu. No es declara existent cap compte ni es provisionen grants.

El loader manté grups DSN/USER/PASSWORD sense barreja de procés i INI, inclòs el parell WEB dedicat. No s'incorporen claus del compte SIF global ni s'amplia l'allowlist de flags. Validació sense connectar durant el render: entorn DEV, DSN MySQL de l'esquema exacte, secrets no compartits, source fora dels DocumentRoots coneguts, camí local canònic de l'autoload SIF. Només després de l'ACL i CSRF del POST, sessions PDO no persistents i comprovació física del schema. La factory nativa i el lease mantenen les seves validacions. El codi d'autorització, DDL, triggers, fiscalitat, comunicats i operativa de negoci no canvien. Els grants, les identitats físiques i la qualificació transversal continuen sent prerequisits, no s'acrediten per la configuració.

## Evidència/estat

DOCUMENTAT i IMPLEMENTAT: aquesta PR, inventari CUR-010, plantilla central comentada i dossier. PROVAT: PHP WASM lint; prova real del carregador i bridge amb fitxer INI sintètic, OFF, PRE/PROD, condicions de fence, DSN incorrecte, proveïdor/compte compartit, override incomplet, absència del PHP antic i pin, source fora de webroot i no inclòs durant render; allowlist comentada PASS. VERIFICAT / DESPLEGAT: NO. No MySQL8/hosting/FAC044/SMTP/HTTP ni operacions reals. Canvi del loader inclòs en el digest existent de connexions d'identitat PRE/PROD: conservar pins i requalificar segons procediment, no recalcular ni activar automàticament. Cap flag ni secret efectiu modificat. NO GO operatiu.
