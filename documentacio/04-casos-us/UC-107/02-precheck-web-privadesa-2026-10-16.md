# UC-107 · Revalidació del precheck WEB i defensa conservadora (16/10/2026)

> **RECTIFICACIÓ FUNCIONAL 16/10 — SUPERADA PER** [DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01](../../../00-control/01-governanca/DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01.md): el criteri de duplicat **ja existia al codi original** i és **DNI + CURS + ANY + MES amb `INSC CURS` 0/1** (pagament pendent inclòs). Les mencions antigues «decisió de clau/estats pendent» descriuen un tall obsolet, **no** la situació funcional vigent. Queden pendents el control transaccional dins dels escriptors, la recuperació i la privacitat. **Proves d'entorn, concurrència i E2E: [PENDENTS AL FINAL DE TOT EL DESENVOLUPAMENT](../../05-proves-i-evidencies/UC-107/PROVES-DIFERIDES-FINAL-DESENVOLUPAMENT.md), sense executar ara**. Els PASS locals citats són històrics i NO acrediten el nou HEAD.


> **REVALIDACIÓ POSTERIOR — SUPERADA PARCIALMENT PER [03](03-precheck-bescanvi-revalidacio-2026-10-16.md).** Aquest dossier conserva l'històric de 66 assercions PHP. El tall següent afegeix sis casos de validació d'entrada (72 PHP), un test V8 de 65 comprovacions del BES CANVIA, la dependència #957 (la #956 ja no modifica el JS principal) i el contracte de resposta estricta. No s'ha integrat el mutex als writers.


**Estat: CORRECCIÓ RUNTIME EN BRANCA · GUARDA TRANSACCIONAL NO INTEGRADA · NO-GO.** Aquest document actualitza parcialment el dossier `01-implementacio-mutex-2026-10-16.md` i conserva la traça inicial del dossier 00. No és un GO del procediment d'inscripció, pagament ni facturació.

## Baseline, font i solapaments

- `main` comparat: `16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`, 10 commits per davant del `e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7` inicial de la PR #937, sense cap canvi al precheck o als fitxers nous d'UC-107.
- Fonts de jerarquia: `AGENTS.md`, `README.md`, `web/README.md`, `documentacio/README.md`, protocol i registre de decisions, fitxa i UML històrics UC-107, decisions IDPAG, dossier UC-106.
- Codi d'origen del precheck: `web/ajax/inscripcioDuplicada.php` a `main` = blob `b023109f45ee7306273371e72f4312716e768fbd`, igual a `codi-drive/web-actual/ajax/inscripcioDuplicada.php`. Aquest fitxer **s'ha adaptat de manera selectiva a la branca**; ja no és idèntic a l'origen, i això no significa incorrecte.
- #900 té `web/ajax/enviarInscripcio.php` i `enviarInscripcioAfiliat.php`; #950 i #956 toquen `mostrarInscripcions.min.js`. No hi ha cap canvi competidor als seus fitxers dins #937; s'han inspeccionat els diffs dels writers de #900. #933 té el control d'IDPAG ambigu en PAY/SIF **només en branca**.

## Defecte corregit de l'endpoint de consulta

1. El precheck antic cridava `$stmt->num_rows()`, però `ConnexioBBDDSTMT::prepare()` retorna un `mysqli_stmt` natiu: `num_rows` és una **propietat**, no aquest mètode. El camí amb resultat podia fallar amb error de PHP.
2. Seleccionava `inscripcions.ID` i retornava aquest identificador intern a qui coneixia DNI/curs/edició. A les tres superfícies consumidores comprovades —`mostrarInscripcions.min.js`, `mostrarInscripcionsAfiliats.min.js`, `mostrarBescanvia.min.js`— només s'utilitza **cadena buida o no buida**.
3. El codi en branca fa `SELECT 1 ... LIMIT 1` i retorna `DUPLICATE` o cadena buida; consulta preparada, tipus `ssds` com abans, criteri `DNI,CURS,ANY,MES,INSC CURS 0/1` preservat. `GET` i `POST` continuen acceptats. Afegeix `Cache-Control: no-store, private`, `Content-Type: text/plain`, `nosniff`, validació de paràmetres i errors 400/405/503 sense PII.
4. **Límit de privacitat encara obert:** un GET no autenticat amb DNI permet inferir existència de matrícula i pot exposar el DNI a logs. El marcador no revela `ID_INSC`, però no resol aquesta filtració booleana. Cal coordinar prova de titularitat/sessió i pas a POST amb #950/#956, sense canviar els seus JS dins #937. No usar aquest endpoint com a decisió de pagament ni autorització acadèmica.
5. **Recuperació UI BES CANVIA:** `web/js1619773569/mostrarBescanvia.min.js` no gestionava errors del precheck. S'afegeix exclusivament la branca `error` de l'Ajax: amaga els modals i informa de consulta no disponible, sense reenviar `enviarInscripcioBescanvia.php`, sense mostrar dades personals ni donar per acreditat un duplicat. Aquest JS **no** figura entre els fitxers solapats a #900/#950/#956. Es preserven la ruta de bescanvi, el POST, els imports i la confirmació. GET/privacitat pendents dels altres dos consumidors.

## Guarda de concurrència — aclariment tècnic

`Uc107EnrollmentMutex::normalize()` ara **rebutja bytes no ASCII** en el DNI/codi/any/edició mentre la política d'identitat i la collation WEB no estiguin aprovades. La relació d'equivalència de `strtoupper()` de PHP i la de MySQL `utf8mb4_unicode_ci` poden divergir amb accents; deixar-les entrar podria assignar **dos noms de lock diferents** a valors que SQL considera iguals. Aquest rebuig conservador **no és una decisió funcional definitiva** sobre passaports, identitats internacionals o reingrés i encara no afecta cap formulari perquè el mutex no està connectat.

El mutex continua exigint que **tots** els writers pertinents utilitzin el mateix lock/BD WEB i mantinguin el lock fins a SMTP pre-`INSERT`, `INSERT` i `COMMIT`. Una capa aïllada no resol per si sola la TOCTOU de l'alta pública. No aplicar `UNIQUE(IDPAG)` ni reciclar el lock d'allocator. No activar UC-115, que continua pausada.

## Fitxers i classificació

| Fitxer | Estat a #937 | Observacions |
|---|---|---|
| `web/ajax/inscripcioDuplicada.php` | **Adaptat**, provat offline | Únic endpoint d'UC-107 modificat; mateixa contractació buida/no buida |
| `web/js1619773569/mostrarBescanvia.min.js` | **Adaptat**, verificació estàtica/V8 | Només recuperació d'error 400/503; no segona alta ni emissió |
| `web/inc/Uc107DuplicateCandidateClassifier.php` | Creat en branca, aïllat | Detector de candidats sense autorització |
| `web/inc/Uc107EnrollmentMutex.php` | Creat i endurit en branca, aïllat | Lock per clau acadèmica + refús bytes amb collation ambigua |
| `web/inc/Uc107MysqliEnrollmentMutexStore.php` | Creat en branca, no connectat | `GET_LOCK`, `FOR UPDATE`, `RELEASE_LOCK`; no SQL de mutació |
| `web/tests/uc107_duplicate_candidate_classifier_test.php` | Provat offline | 9 assercions |
| `web/tests/uc107_duplicate_precheck_http_offline_test.php` | Provat offline | 10 assercions, inclou endpoint real amb doble mysqli |
| `web/tests/uc107_enrollment_mutex_offline_test.php` | Provat offline | 26 assercions, inclou 2 refusos UTF-8 |
| `web/tests/uc107_mutex_interleaving_offline_test.php` | Provat offline | 11 assercions, PHP Fibers simulen peticions simultànies |
| `web/tests/uc107_mysqli_adapter_offline_test.php` | Provat offline | 10 assercions, API mysqli simulada |
| `web/database/diagnostics/UC107_POSSIBLE_DUPLICATE_ENROLLMENTS_READ_ONLY.sql` | Pendent execució | Només SELECT, no aplica migracions |
| `enviarInscripcio.php`, `enviarInscripcioAfiliat.php` | **Pendent del front #900** | Connectar el guard sense esborrar USOC/novell; no s'han modificat |
| `mostrarInscripcions.min.js` | **Pendent #950/#956** | Canviar GET i privacitat sense esborrar les correccions concurrents |
| `original/` i `codi-drive/` | Preservats | No modificats |

## Evidència real de prova (blobs exactes)

**Execució PHP CLI 8.4.24, codi local igual als blobs publicats a GitHub**:

- `php -l`: **9/9 fitxers PHP PASS**, inclòs l'endpoint i els runners.
- Proves aïllades: **66/66 assercions PASS** = 9 + 10 + 26 + 11 + 10.
- SHA de l'endpoint corregit: `06a14aeeed46569b5d5fd1d5a3a3166685249dac`, test HTTP offline `48f7610a374cb6db0f2b924eff657652ff339bbd`.
- SHA del mutex endurit `4cfb9c66ae76b850262cc75b6ca64978c41ff85d`, test `9bfa90c9117817d9938f310673659d4dc205bfc0` i Fiber `4f125b0aa827b700c1f7b67265570934a973b856`.
- Test de l'endpoint: inclou el fitxer real dins un procés PHP CLI amb classe/statement MySQL simulats; confirma 200/buit, 200/DUPLICATE, POST, 400, 405, 503, i que no torna l'ID. **No és HTTP Apache ni consulta SQL real**.
- Prova Fiber: intercalació determinista de dos callbacks amb un lock de memòria compartit; comprova espera/conflicte i lectura postcommit, **no és concurrència MySQL**.
- **JS exactament publicat:** `mostrarBescanvia.min.js` blob `37fd19caa19b0062fcd687230ca2174856c52d8e`, origen `main` blob `f68991700c9a99eb46a1490a8c2d091c3ffbf331`. Compilació de tot el JS amb V8: **PASS en ambdues versions**; comprovació estàtica que la branca d'error és al mateix Ajax del precheck i manté el POST: **PASS**. **PASS 4/4 assercions V8 de la funció d'error extreta del blob exacte**: sintaxi, ocultació dels dos modals i missatge genèric sense DNI/IDPAG/ID_INSC. **NO EXECUTAT:** navegació o DOM/jQuery real.

**NO EXECUTAT:** SQL real, verificació índex/collation, 2 connexions MySQL 8, HTTP Apache, sessió/privacitat, curs WEB–PAY–SIF, SMTP, Redsys, AEAT, notificacions/outbox, CI amb passos confirmats, migracions, DEV/PRE i E2E. Respectar l'ajornament de proves d'entorn.

**GitHub Actions observat sobre head `ad4e71e3bfd12003aaf0634c8e76a17adb3e64d3`:** quatre workflows (`PAY domain boundary`, `Developed channels checks`, `Staged web and intranet route checks`, `UC-111 integration verification`) en estat **failure**. Les quatre jobs consultades retornen **0 passos** a l'API; per tant **CI=FAIL, però execució de tests no acreditada i causa no atribuïble al canvi UC-107**. No s'han reexecutat workflows. Les proves locals PASS continuen diferenciades.

## Per completar la UC (sense inventar política)

- **PENDENT DECISIÓ:** DNI vs identificador acadèmic verificat, documents internacionals, reingrés després de baixa, canvi de curs, estats 0/1/D/M i importació d'històrics.
- **PENDENT CODI AL FRONT #900:** connectar lock abans d'IDPAG i SMTP pre-`INSERT`, incloure COMMIT, recuperació d'errors, resposta 409 segura i prova amb dues connexions.
- **PENDENT ALTRES CANALS:** PACK, GRUP, TALLER, BES CANVIA, INTRANET i imports dins l'abast comercial acordat.
- **PENDENT PRIVACITAT:** evitar consulta pública d'existència sense titularitat provada i GET amb DNI; reconciliar JS sota #950/#956.
- **PENDENT PROVES ENTORN:** MySQL 8, cursa DU-107-07, idempotència de reintents i una única matrícula/pagament/factura quan pertoqui.

**GO/NO-GO:** NO-GO. No s'ha fusionat ni desplegat codi, ni aplicat DDL, FTP, dades, flags o canvis fiscals. La correcció del precheck és executable només quan s'integri/publicqui la PR amb autorització; la resta de la UC continua bloquejada.
