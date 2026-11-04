# WEB-DEV · CDD · Tastet/resum i separació del primer acordió (03/11/2026)

## Símptomes comunicats

- El botó «Mostra’n un tastet» del catàleg CDD continua sense obrir el resum, malgrat les integracions prèvies. Les altres pantalles fan servir el resum genèric.
- Falta marge abans del primer acordió de preguntes freqüents.

## Diagnòstic del codi (main abans de la correcció)

- `prisma-resum.js` ja enviava la **mateixa petició** que els llistats de cursos: `GET /ajax/mostrar_tastet.php?codi=...&tipus=0&scope=catalog`. Per això no es repeteix la correcció de `scope`.
- Quan la petició fallava, `createFeedback` inseria un tercer fill dins de `.curs-cdd-container`. Aquest element és un flex de dues columnes (8/4) amb `overflow:hidden`; l'avís podia quedar tallat o invisible, cosa que feia semblar que no passava res.
- El disparador era un `<button>` sense alternativa si `prisma-resum.js` estava desactualitzat o no es carregava.
- L'esquema MySQL de `informacio` inclou índex, però no `UNIQUE` sobre `CODI_CURS`; el reader del resum exigia exactament una fila entre les dues primeres i retornava 404 si hi havia dues files actives. Aquest cas és un **risc de migració confirmat en l'esquema**, però **no s'ha demostrat** que afecti una fila concreta a la BD real.

## Correcció

1. `web/public/js1619773569/prisma-resum.js`: ara els avisos de càrrega i els errors HTTP del tastet de CDD s'insereixen **després** de la targeta i són visibles. En obrir el modal s'eliminen els avisos. Només apareix el codi HTTP, mai el cos dels errors PHP ni la SQL.
2. `web/app/inc/PublicCatalogReadOnlyPage.php`: el disparador ara és un enllaç semàntic amb `aria-haspopup="dialog"`; el JavaScript compartit obre el modal i, si no es carrega, el clic porta a la fitxa pública del curs. `prisma-resum.js?ver=3` evita el JavaScript cachejat. `cdd.min.css?ver=7.2-web-dev-8` invalida estils anteriors.
3. `web/app/inc/PublicPrismaSummary.php`: per als registres **públics i actius** es selecciona `ORDER BY i.ID DESC LIMIT 1` a la consulta de `informacio` per fer la lectura determinista si hi ha duplicats actius. Es mantenen les condicions de visibilitat, les consultes només de lectura i l'únic HTML genèric. Els errors incorporen un header `X-Prisma-Summary-Diagnostic` amb **codis tipats segurs**, disponible només a WEB-DEV.
4. `web/public/css1619773569/cdd.min.css`: espai abans de `#accord` / `#catalog-faq-slot` de 1,75 rem en escriptori i 1,25 rem en mòbil, sense alterar la resta del CMS ni els altres acordions. S'actualitza el format de l'enllaç que obre el tastet.
5. Tests de contracte per al disparador, versió d'assets i espaiat, i test JavaScript amb DOM simulat que comprova petició comuna, resposta 503 visible fora del flex i bloqueig a PROD.

## Estat de la verificació

- Parsing JavaScript: correcte.
- Test de clics CDD i fallback HTTP 503 amb DOM simulat: **PASS**.
- Contracte Node CDD del repositori: **PASS**.
- PHP/MySQL real, codi HTTP de WEB-DEV i comprovació visual al hosting: **pendents**. El servidor de WEB-DEV no ha pogut resoldre's des de la sessió. No s'ha fet FTP ni s'afirma que l'error concret de la BD hagi desaparegut.

## FTP després de la integració

| Font GitHub | Destí sota `htdocs/` |
|---|---|
| `web/app/inc/PublicCatalogReadOnlyPage.php` | `app/inc/PublicCatalogReadOnlyPage.php` |
| `web/app/inc/PublicPrismaSummary.php` | `app/inc/PublicPrismaSummary.php` |
| `web/public/js1619773569/prisma-resum.js` | `public/js1619773569/prisma-resum.js` |
| `web/public/css1619773569/cdd.min.css` | `public/css1619773569/cdd.min.css` |

**Validació al navegador:** recarregar /competencia-digital amb Ctrl+F5, clicar la imatge i «Mostra’n un tastet» amb les dues edicions, comprovar que s'obre `.prisma-summary-modal`. Si falla, l'avís apareixerà a sota la fitxa amb el codi HTTP; a Network es pot consultar la capçalera de diagnòstic. L'enllaç al curs continua accessible si el JavaScript no arriba. Verificar el marge abans del primer acordió i també un curs en un llistat general per detectar regressions.
