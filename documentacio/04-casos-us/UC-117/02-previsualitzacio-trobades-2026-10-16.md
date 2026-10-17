# UC-117 — Correcció de previsualització temporal `trobades` (16/10/2026)

**Baseline:** `main ec5b776ce2a7c9146a2577744c2adc0c705aa092`. **Estat:** implementació local de codi en branca; no fusionada ni desplegada. Subrecorregut UC-117 amb frontera UC-020c; no equival a tancament de UC-117.

## Regla existent i recorregut

- Consumidor: `web/js1619773569/mostrarInscripcions.min.js`, funció `mostraCodiPromo()`, GET a `web/ajax/obtenirCodisPromo.php?codi=<curs>`, espera llista delimitada per comes de `codi|percentatge|edició`.
- Font: `web.trobades` (`CODI_DESCOMPTE`, `CURS_DESCOMPTE`, `DATA_INICI`, `ESTAT`).
- La consulta anterior feia `CURS_DESCOMPTE LIKE <codi>|%`: els comodins del curs es podien interpretar com a patrons SQL. També afegia separadors abans de comprovar si una fila superava vigència. En la implementació actual, el separador del servidor **ja és una coma**, igual que el parser JS; la discrepància amb `$` pertany a una observació històrica i queda **SUPERADA PER** el `main` inspeccionat.
- El filtre nou exigeix curs amb patró literal vàlid i usa `SUBSTRING_INDEX(CURS_DESCOMPTE, '|', 1) = ?`, no `LIKE`. `MeetingPromotionPreview::fromRow` descarta codis, percentatges, edicions, durades i dates invàlides, futurs o caducats. S'afegeix `,` només entre entrades vàlides.
- **No s'ha modificat** la regla de preu del checkout ni l'estat `promocions.USED`; el servidor de preus de `CourseRegistrationPromotionGuard` continua essent l'autoritat. Aquesta superfície és una previsualització, no emissió, reserva ni consum.
- Retorn per dades invàlides: HTTP 400 amb cos buit; error intern: HTTP 500 amb cos buit i log de classe d'error, sense dades personals. No hi ha escriptures SIF, factures, AEAT, outbox o notificacions noves.

## Fitxers i procedència

- `web/ajax/obtenirCodisPromo.php` **ADAPTAT**, blob inicial `ef1bca7bc4c567a5c64de909a6338e138545d83d`; origen `codi-drive/web-actual/ajax/obtenirCodisPromo.php` blob `89a7788773248f5b717df682ee159339ef5ad26a`. No restaurar l'origen.
- `web/inc/MeetingPromotionPreview.php` **NOU**; lògica sense connexió BD.
- `web/tests/uc117_meeting_promotion_preview_test.php` **NOU**; prova pura del contracte, no és E2E.
- `web/js1619773569/mostrarInscripcions.min.js` **JA CONSOLIDAT/NO MODIFICAT**; contracte CSV antic conservat.
- `web/ajax/obtenirDadesPromo.php` **PENDENT EN MAIN**: encara retorna DNI; la PR #957 conté una correcció en branca sense merge; no es modifica aquí perquè canviar la resposta sense adaptar el JS seria regressiu. Cal coordinar la correcció pública i la validació server-side, amb una prova de no exposició.
- Dossier previ `PR #943` és una revalidació parcial sobre `e786a4c`, no substitut d'aquest canvi; consultar decisions a `00-control/01-governanca/registre-decisions.md` i `AGENTS.md`.

## Proves, dependències i no-go

- Prova pura disponible: `php web/tests/uc117_meeting_promotion_preview_test.php` (10 comprovacions: vàlid, curs diferent, %, futura, expirada, data invàlida, durada, delimitador, inclusió inici/final).
- Revisió estàtica: consulta exacta i separadors validats per inspecció de fonts. Prova PHP: **PASS 10/10** amb PHP 8.4.24 sobre blobs exactes de GitHub del helper (`341fb01574170b2dfed72e61010948508168ccde`) i del test (`b5a375bbc18cfa182fb4fd785f5899e9275ce9ce`). `php -l` de helper, test i endpoint (`c368bf203cb1010e42bfb2b25737bca24477fd34`) també **PASS**. Proves MySQL/HTTP/browser del circuit `trobades`: **NO EXECUTAT**.
- Prova d'entorn posterior: consultar dues files vigents més una expirada, percentatges per curs/edició, HTTP amb `%` i `_`, confirmació del preu amb autoritat WEB i bridge SIF; no activar flags ni aplicar migracions.
- Dependències externes: UC-014 (#874/#885), UC-111 (#878); no se n'han editat fitxers en aquest lot.
- Decisions generals del cicle de drets (TTL, reversió, transferibilitat, acumulació i multiús): **PENDENT DE DECISIÓ**, no inventades aquí.

**Conclusió:** només queda corregit en branca el contracte de previsualització temporal. UC-117 continua parcial; no merge, deploy, FTP ni operacions BD.


## SUPERADA PARCIALMENT PER — preview amb hora Madrid i errors SQL complets (17/10/2026)

**Tall auditat:** `main@489c2bcff4a1dae1b95c369c171e817f199a1142`; implementació selectiva **EN BRANCA** #1052, sense merge ni desplegament. L'anterior comprovació temporal a `obtenirCodisPromo.php` es considera **SUPERADA PER aquest canvi només pel filtre horari**, no per canvis de vigència comercial ni d'autoritat fiscal.

**Defecte concret:** `trobades.DATA_INICI` és `DATETIME` sense fus. La consulta filtrava `DATA_INICI <= CURRENT_TIMESTAMP` (rellotge de sessió MySQL, potencialment UTC) però `MeetingPromotionPreview::fromRow()` el tractava com a calendari `Europe/Madrid`. Durant l'inici de dia a Madrid, un codi ja vigent podia no sortir de SQL si MySQL encara era al dia anterior. Ni un rellotge de PHP ni un de MySQL per separat prova aquest recorregut: el contracte ha d'utilitzar **el mateix instant** a les dues fases.

**Correcció executable:** `web/ajax/obtenirCodisPromo.php` llegeix `$nowMadrid` un sol cop, prepara el literal SQL `Y-m-d H:i:s`, el passa com a paràmetre vinculat abans del curs (`ss`), i reutilitza el mateix `DateTimeImmutable` al validador pur. Conserva `SUBSTRING_INDEX(...)=?`, `ESTAT=1`, l'edició, la finestra de dies i el CSV antic; no canvia el checkout, `USED`, el preu, cap instant fiscal o l'algorisme d'arrodoniment. El resultat és `no-store/private`, `text/plain` i `nosniff` perquè els codis temporals no es quedin a cachés.

**Fallada segura:** errors de preparar, vincular, executar, obtenir columnes o llegir files retornen 500 amb cos buit i log sense contingut del codi. Una lectura parcial **no** és una llista completa de promocions; no es publica la llista acumulada si `fetch()` retorna error. El navegador pot tornar a consultar; només el validador de matrícula pot autoritzar el descompte.

**Proves executades offline amb fitxers idèntics als blobs Git:**

- `web/tests/uc020d_meeting_madrid_clock_pure_test.php@4b814307487fbc3c96003dac468cb7d511198db6` i `MeetingPromotionPreview.php@341fb01574170b2dfed72e61010948508168ccde`: **12/12 PHP PASS** amb PHP 8.4.24 `-n`, horaris d'hivern/estiu, futura, caducada i canvi DST.
- `web/tests/uc020d_meeting_madrid_wiring_contract_test.cjs@587af04a2c19bb8a4a1538a9f22ccb9dd39ea29a`: **19/19 Node PASS estructurals** sobre endpoint/helper/test exactes de GitHub; no executa MySQL.
- `web/tests/uc020d_meeting_endpoint_offline_mock_test.php@7dd8477bc76c2081243d612c595500a897a84dbb`: **52/52 PHP PASS**. Executa una còpia byte-a-byte de l'endpoint i helper en un directori temporal amb classe de BD simulada, incloent HTTP 400/500 en CLI, fallada de `prepare/bind/execute/bind_result/fetch`, i sortida CSV filtrada. **No és HTTP de servidor, ni BD MySQL real**, ni llegeix credencials de WEB. Arxius temporals eliminats en `finally`.
- Sintaxi PHP de l'endpoint, helper, test horari i test d'endpoint i sintaxi Node del contracte: PASS local acotat. SHA de l'endpoint `web/ajax/obtenirCodisPromo.php@4c737bfe22299899a0edbd4bea8a248310b1cfac`.

**NO EXECUTAT / no autoritzat:** consulta en MySQL 8 real, fus efectiu del hosting, multiusuari, navegadors, SMTP, PAY/Redsys, factura/PDF, SIF/AEAT, flags, DDL, FTP o desplegament. Aquest lot no acredita el checkout de UC-020d ni el tancament global de UC-117. Les decisions comercials i fiscals pendents continuen pendents; sense nova decisió tàcita.


## SUPERADA PARCIALMENT PER — validació abans d'includes i neteja de recursos (17/10/2026)

**Tall:** `main@489c2bcff4a1dae1b95c369c171e817f199a1142`, propietària **#1052** (DRAFT, EN BRANCA, no merge). L'apartat anterior de 52 proves mock i 19 invariants Node queda **SUPERAT PARCIALMENT** per aquest increment; es conserva com a història del mateix subrecorregut, no com a PASS del HEAD final.

**Defecte i correcció:** `web/ajax/obtenirCodisPromo.php` incloïa els arxius de connexió abans de validar `codi`. Ara rebutja dades públiques malformades (400, buit) abans de carregar el driver WEB o cap altre include, i encapsula les dependències al `try` controlat. En una lectura vàlida tanca expressament statement i connexió **abans** de publicar el CSV; en una fallada de `prepare/bind/execute/bind_result/fetch` els tanca al `finally`. Excepcions de neteja es registren només per classe, sense codi ni PII; la ruta manté 500 neutre i mai presenta una llista parcial d'un cursor fallit. **Sense canvis de descompte, vigència, dret, facturació, dades ni flags**.

**Evidència nova executada nativament sense entorn:**

- Endpoint original `web/ajax/obtenirCodisPromo.php@ba7e2623c9902dd76aa278206a1a19b9f6e44c21`, còpia local amb **git hash-object idèntic** a la branca, `php -n -l` **PASS**.
- `web/tests/uc020d_meeting_endpoint_offline_mock_test.php@c7021c4da43a67a1277b004739ce00a6cf6da1fa`: **101/101 PHP PASS** (13 escenaris, inclosos fallada de `close` i `desconectarBD`; verifica inclusió tardana i tancament exacte en cada resposta). Còpia byte-idèntica del runtime, dependències PHP/BD simulades i esborrades dins `finally`. No executa PHP-FPM, MySQL, HTTP real ni SMTP.
- `web/tests/uc020d_meeting_madrid_wiring_contract_test.cjs@a43fa9f3b0651b807a9d40a7f2b8dd284f80315e`: **23/23 Node PASS estructurals**, inclou comprovació d'ordre de validació, doble via de tancament i publicació posterior a neteja. `node --check` PASS.
- Sense canvis, `uc020d_meeting_madrid_clock_pure_test.php@4b814307487fbc3c96003dac468cb7d511198db6` manté **12/12 PASS** independent.

**Runner** ara declara **379 assertions esperades** (330 anteriors +49 del mock), **NO EXECUTADES conjuntament** en checkout autenticat. No confondre 101/101 (endpoint simulat) amb tests d'entorn o acceptació funcional; les conclusions de CI sense `steps` continuen NO VERIFICABLES. **No s'ha fet merge, desplegament, DDL, SQL, FTP, flags ni migració.**
