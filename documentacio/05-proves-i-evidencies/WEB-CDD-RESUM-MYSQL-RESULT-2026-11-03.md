# WEB-DEV · CDD · Resultat MySQL del resum i diagnòstic AJAX (03/11/2026)

## Incidència

A `/competencia-digital`, «Mostra’n un tastet» activa el botó i mostra «No s’ha pogut carregar el resum. Pots obrir la fitxa del curs.», sense codi HTTP. La maquetació CDD i el clic es mostren correctament; el problema és posterior, en la petició AJAX, el PHP o la validació de l'HTML del modal.

**Limitació de la sessió:** `web-dev.prisma.cat` no resol des d'aquest entorn. No es disposa del codi HTTP de l'endpoint ni de les dades de MySQL del curs afectat. No es pot certificar si la causa de la captura és PHP/MySQL, HTML inesperat, error de xarxa o una versió JS cachejada.

## Defecte PHP confirmat per lectura de font

A `PublicPrismaSummary::readCourse()`, la consulta agregada `SELECT MIN(c.HORES), MAX(c.HORES), MIN(c.CDD), MAX(c.CDD)` feia un `fetch()` **sense** `store_result()` i, dins del mateix bloc, `self::optionalName(... acredit_cdd ...)` preparava/executava una segona consulta a la mateixa connexió abans de tancar la primera. En mysqli, aquesta seqüència amb resultats no llegits/buferitzats pot provocar l'error `Commands out of sync`. La consulta de l'etiqueta només s'executa quan el curs té un ID CDD coherent, fet que explica per què els cursos no CDD poden funcionar.

**Correcció:** es fa `store_result()`, es captura l'ID CDD, es tanca el `mysqli_stmt` en `finally` i **després** es consulta opcionalment `acredit_cdd.NOM_CURT`. Es preserven els camps i el contingut del modal, les consultes només de lectura, els filtres de cursos públics i el flux general de packs.

Fonts de comportament mysqli: https://www.php.net/manual/en/mysqli-stmt.store-result.php i https://bugs.php.net/bug.php?id=70786

## Diagnòstic web millorat

`prisma-resum.js` ja mostrava el codi HTTP en cas de 404/503. No mostrava el motiu de la resta d'errors, inclosa la **resposta 200 amb HTML invàlid**, el conflicte de modal i el rebuig de `fetch`. Ara classifica aquests casos, només amb missatges tipats i sense incloure la resposta crua ni excepcions del servidor.

Quan hi ha error HTTP, s'aprofita la capçalera existent `X-Prisma-Summary-Diagnostic` de WEB-DEV, acceptant únicament codis del patró `WEB_SUMMARY_...`. Les dades fiscals o SQL no es reflecteixen.

El HTML de CDD passa a carregar `prisma-resum.js?ver=4`, per invalidar els recursos cachejats. Es mantenen el CSS de CDD, l'enllaç de seguretat a la fitxa, l'overlay original i el mateix endpoint `/ajax/mostrar_tastet.php`.

## Validació

- Parsing del JavaScript compartit: correcte.
- Simulació Node del botó i de la imatge CDD: PASS.
- Simulacions d'HTTP 503 amb capçalera tipada, HTML 200 inesperat i error de xarxa: PASS, amb missatges diferenciats.
- Simulació del camí correcte HTTP 200 amb modal HTML vàlid: PASS; obre el modal, elimina l'avís de càrrega, tanca amb Escape i restaura el focus a l'element inicial.
- Proves de contracte del resum i del catàleg CDD: actualitzades (resultat MySQL alliberat abans de la consulta opcional i versió JS nova).
- **Pendent:** `php -l` i PHP amb MySQLi real, proves HTTP/browser de WEB-DEV i confirmació de la resposta del curs exacte. La sessió local no té el mòdul PHP `mysqli` ni DOM i no pot consultar el servidor; cap prova real de base de dades s'ha executat.

## FTP després d'integrar

| Origen GitHub | Destí sota `htdocs/` |
|---|---|
| `web/app/inc/PublicPrismaSummary.php` | `app/inc/PublicPrismaSummary.php` |
| `web/public/js1619773569/prisma-resum.js` | `public/js1619773569/prisma-resum.js` |
| `web/app/inc/PublicCatalogReadOnlyPage.php` | `app/inc/PublicCatalogReadOnlyPage.php` |

No cal canviar el CSS, la capçalera, l'URL del modal ni la base de dades. Després de publicar, fer `Ctrl+F5`, clicar el tastet, i observar si apareix el modal. Si torna a fallar, recopilar el text exacte del missatge (ara conté categoria i, quan existeix, el codi de diagnòstic), l'estat HTTP a Network i la capçalera `X-Prisma-Summary-Diagnostic`. Aquestes proves han de precedir qualsevol altra modificació.
