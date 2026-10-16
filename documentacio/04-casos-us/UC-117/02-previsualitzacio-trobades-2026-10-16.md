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
