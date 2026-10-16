# UC-106/11 · Reauditoria de main i aïllament estricte del llistat de cursos (16/10/2026)

**SHA d'auditoria original:** `main@1253b53091fbee6b62f107f80cffe83199d0d39b` (#1008). **Revalidació concurrent:** `main@d86dbe48e24dc3156296b071f99cc0354ad4f418` (#1011). Aquest nou HEAD ja inclou la correcció de confirmacions #1007 i comprovants AEAD V2; la PR d'aquest annex es reconstrueix sobre aquest HEAD, sense importar el codi d'un altre front. Aquest annex és una proposta de codi acotada **en branca, no integrada a main**. No autoritza merge, desplegament, canvis de BD, FTP, configuració ni flags. Les proves d'entorn i UC-107-FIN-01..17 estan ajornades expressament fins al final del desenvolupament.

## Regla funcional ratificada

- **DEC-UC106-2026-10-16-01** a `main`: inscripció acadèmica persistent amb ID/IDPAG original encara que el pagament no es faci o caduqui una intenció Redsys. Cap nova matrícula en recuperar pagament, cap venciment acadèmic automàtic, cap promesa de plaça; **UC-115 PAUSADA**.
- **RAT-UC106-TRES-VIES-2026-10-16-01** ja és al registre de decisions de `main` (integració selectiva #1008): còpia de correu amb enllaç; secretaria des de la intranet; cursos del portal. El text que diu «en branca» dins de l'entrada antiga és històric i **SUPERAT PARCIALMENT PER #1008**; el runtime de les tres vies encara no està completament activable.
- **DEC-UC107-DUPLICAT-LEGACY**: DNI+CURS+ANY+MES i `INSC CURS IN ('0','1')` inclou matrícules impagades. `IDPAG` no és clau única acadèmica per PACK/GRUP.

## Codi real i recuperació, fixats al SHA

1. **Alta WEB**: `web/ajax/enviarInscripcio{,Afiliat,Taller}.php` i fronts PACK/GRUP mantenen el lock acadèmic `Uc107EnrollmentWriteScope`, reintents amb `Uc107EnrollmentReceipt`, IDPAG durable i `Uc106EnrollmentAttemptJournal` (`STARTED → ID_RESERVED → PERSISTED` o `REVIEW_REQUIRED`). Els tres primers writers, els helpers, els dos DDL WEB preparats, la CLI read-only i l'endpoint de precheck 410 són **a main** per la PR **#1008**, encara que #990 es mostri «open». Els seus blobs crítics coincideixen amb #990 head `948475e2c53193938b207dc54d0fa2a4dfeb2087`. La manca de taules físiques InnoDB és un bloqueig operatiu, no prova d'alta funcional.
2. **Enllaç del correu**: conserva la matrícula i IDPAG; l'estat d'SMTP incert conserva revisió, sense tornar a donar d'alta. Prova d'enviament/lliurament real: **NO EXECUTADA**.
3. **Secretaria**: `intranet/enllac-pagament-curs.php` → `LegacyInvoiceReadContext::open('/alumnes/mostrar-alumne/')` → `ExistingCoursePaymentAccess::secretaryLink` (lectura WEB) → token HMAC CURS de curta durada sobre la matrícula vigent. No crea intenció, factura, cobrament, mail ni una segona alta.
4. **Portal**: `intranet-alumne/pagaments-cursos.php` → sessió Moodle amb `CampusPaymentSession` → `ExistingCoursePaymentAccess::courses` → botó `js/course-payment.js` → `ajax/cursos/obtenirUrlPagament.php` amb `idPag` → SELECT + titular actual → `CourseCheckoutToken` de 30 minuts, URL privada `/pagament/#v1…`. La caducitat d'aquest token **no** caduca la matrícula.
5. **PAY/SIF**: selector `web/ajax/mostrar_pagina_pagament_automatic.php` actual encara consumeix `LegacyPaymentToken`; el suport `CourseCheckoutToken` v1, USOC i regeneració estan **en branca #1004**, no en el blob canònic. PAY ha de revalidar inscripció, titularitat, import, saldo i autorització; el token d'accés no autoritza un CHARGE. `RedsysCoursePaymentStatusService`/UC-063 i retirada d'intent UC-112 ja incorporen estat `REVIEW` i comprovació bancària abans de renovació, independent de la vigència acadèmica. Sense E2E de Redsys, factura, callbacks, notificació o AEAT acreditada.
6. **Punts d'entrada HTML**: `intranet-alumne/meus-cursos.php` i `intranet/alumnes-mostrar-alumne.php` no es troben sota els canals canònics d'aquest SHA. Només hi ha els deltes `integration/uc106-meus-cursos.patch` i `intranet/integration/uc106-consulta-alumne.patch`; els adaptadors són a main però no connectats al layout històric. No copiar pàgines/monòlits `original/` o `codi-drive/` sense revisar CSRF, scripts i dependències del canal.

## Defecte independent corregit en aquesta proposta

`ExistingCoursePaymentAccess::COURSES_SQL` compara `USUARI = ?`. MySQL pot emprar una intercalació `*_ci` i tornar files de dos usuaris Moodle literalment diferents (p. ex. `student.one` i `STUDENT.ONE`). Abans d'aquest canvi, `courses()` retornava el resultat SQL directament i `pagaments-cursos.php` podia mostrar nom de curs, edició, ID, estat i saldo de la segona fila. `link()` ja comprova la identitat amb `===`; **el defecte és de llistat, no s'ha provat una emissió de token aliè**.

Es manté intacta la consulta SQL/index, però `courses()` descarta després de la lectura qualsevol fila amb `USUARI` no literalment idèntic a l'usuari de la sessió. No hi ha fallback DNI, correu ni normalització de majúscules. Davant dades inconsistents es prefereix no mostrar la fila i derivar a revisió. La fixture mysqli incorpora el mode de comparació insensible simulada i la prova d'UC-106 cobreix la llista i el rebuig del token aliè. Cap escriptura, nou secret o servei fiscal.

### Inventari de procedència i classificació

| Peça | Origen / estat verificat | Classificació |
| --- | --- | --- |
| Writers CURS/USOC/TALLER, scope/journal/receipt, #990/#1008 | Codi selectivament reconciliat a main; diferent de legacy expressament | **JA CONSOLIDAT**, no duplicat |
| `web/inc/ExistingCoursePaymentAccess.php` | Nou lector read-only integrat per #998; filtratge de col·lació afegit en aquesta branca | **ADAPTAT** |
| `intranet-alumne/pagaments-cursos.php`, AJAX, JS; `intranet/enllac-pagament-curs.php` | Adaptació selectiva des de les tres vies històriques documentades a UC-106/05 i /07 | **JA CONSOLIDAT** com a mòduls parcials; no un portal complet |
| `intranet-alumne/meus-cursos.php`, `intranet/alumnes-mostrar-alumne.php` | A `original/` i `codi-drive/` amb variacions legítimes; només patches de script preparats | **PENDENT DE PROMOCIÓ SELECTIVA** de layout, no copiar-los en bloc |
| Selector PAY `web/ajax/mostrar_pagina_pagament_automatic.php`, token USOC | `main` manté decoder antic; nova via v1 en #1004 | **PENDENT DE PROMOCIÓ** en front propietari, sense competidor |
| Guard AP documental WEB/SIF | #996 propietària; denegació USOC amb oferta AP reclassificada requereix prova immutable | **PENDENT DE CORRECCIÓ EN FRONT PROPIETARI** |
| Confirmacions CURS/TALLER | #1011 integrada a main: reparació mysqli, comprovant AEAD V2 amb fragment privat i denegació V1 als dos lectors; #1007 superada per aquesta integració | **JA CONSOLIDAT EN CODI**, recuperació operativa V1 i proves d'entorn pendents |
| Fitxa i UML a `documentacio-pendent-validacio/` | Model històric de reserva de plaça amb TTL, incompatible amb DEC-UC106 i UC-115 pausada | **SUBSTITUÏT FUNCIONALMENT** pels dossiers canònics; conservar històric |
| Crons de hosting, triggers, esquema/índexs reals, sessió i URLs desplegades | No hi ha evidència d'inspecció de l'entorn en aquest lot | **PENDENT DE DETERMINAR** |

## Increment de coherència del llistat, 16/10/2026 (mateixa branca #1012)

`ExistingCoursePaymentAccess::courses()` mostra també matrícules que, per identitat ID/IDPAG malformada o `IDPAG` compartit, **no poden obtenir el token** a `link()`. La taula donava un botó de pagament que sempre acabava en 409. Afegeix `IDPAG_UNIQUE` calculat per `EXISTS` SELECT-only sobre **tots** els estats i propietaris i passa explícitament aquesta columna només a la consulta de llista; preserva les dues consultes SELECT de `link` i `secretaryLink`. `assertPayable()` exigeix ID, IDPAG canònics i, per a llistats, unicitat verificada. El curs i el saldo orientatiu romanen visibles, però la pantalla mostra «Consulta el pagament amb secretaria» si el codi no és inequívoc. No tracta aquest indicador com a certificat de cobrament; PAY/SIF revalida abans de qualsevol intenció. No modifica les decisions de gratuïtat, pagament diferit, matrícula impagada persistent ni cap configuració.

La fixture mysqli reflecteix el mateix SELECT amb duplicats fins i tot inactius/alumnes diferents. Les regressions PHP i SQLite s'amplien per a `IDPAG_UNIQUE=0/1`, tipus i identificadors. Proves MySQL de rendiment/index, collation real i E2E continuen pendents; no s'afegeix cap DDL.

## Proves i dependències

- **Reproducció sintètica SQL executada**: SQLite `COLLATE NOCASE`, dues files `student.one`/`STUDENT.ONE`; consulta `USUARI = ?` retorna **2/2** (una aliena). No prova la col·lació efectiva de MySQL.
- **Regressió afegida al test PHP existent**: fixture mysqli de comparació insensible, assert de llista exacta i denegació d'accés aliè. Els resultats d'execució s'han d'atribuir al SHA i a l'entorn on realment s'executin; no reutilitzar PASS d'un altre commit.
- **PASS de PHP sintètic limitat**: `php -n -l` del banc de proves i 6/6 asserts sobre una còpia literal del mètode `courses()` del blob nou `fa9c822efbc86fbaf947a03714dead2afa10c9b0`, dins d'una classe doble i un `mysqli` simulat amb comparació `strcasecmp`; inclou comptes que només difereixen en majúscules, absència de titular i valor NULL. No és el runner complet ni autentica Moodle/MySQL.
- **Revisió estàtica**: les altres vies de recuperació no es modifiquen i els components dels fronts #1004/#996/#1000 no es toquen. Les confirmacions de #1011 ja integrades no es dupliquen. Comprovar CI del HEAD, sense atribuir un status GitHub failure sense steps a una regressió.
- **CI del SHA de codi/documentació `74832945e7cb7e1e3fca83f7526a76d420694824`**: quatre workflows `failure` (PAY domain boundary `38910963919`, Staged web and intranet route checks `38910964271`, UC-111 integration verification `38910963981`, Developed channels checks `38910963903`). Els quatre jobs d'aquestes execucions retornen `steps=[]`: **CI_BLOCKED / no hi ha evidència de proves executades ni d'una regressió PHP**, i tampoc es declara CI verd. [Evidència estructurada](../../05-proves-i-evidencies/UC-106/2026-10-16-aillament-titular-no-db.json).
- **NO EXECUTAT / ajornat**: PHP full checkout si no és disponible al banc de proves d'aquesta revisió, MySQL 8 real amb col·lació efectiva, dues sessions, navegació/campus, HTTP/CSP/cookies, SMTP, Redsys/callback, SIF/AEAT, diagnòstic de dades/crons i E2E WEB→PAY→SIF. Seguir els casos `UC-107-FIN` i la matriu UC-106/01, sense executar-los ara.

**Estat**: implementació de protecció addicional **EN BRANCA** sobre main #1011, restants dependències encara no integrades/configurades. **UC-106 PARCIAL / NO-GO funcional i operatiu**; cap merge ni desplegament. Aquest annex **SUPERA PARCIALMENT** els estats de #990/#998 només en branca dels dossiers 02–09; conserva els seus SHA, proves i històric.
