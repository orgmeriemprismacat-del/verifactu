# WEB-DEV · Error 400 del resum i 404 del manifest (05/11/2026)

**Abast:** pantalla inicial WEB-DEV, «Mostrar un resum» dels cursos/packs i `/manifest.json`. No afecta PAY/SIF fiscal, inscripcions ni pagaments. Acord preexistent: DEC-WEB-RESUM-COMPARTIT-2026-11-02-01.

## Diagnòstic reproduïble en codi i captura

- Captura de consola (05/11): múltiples `GET /ajax/mostrar_tastet.php?...&_=179388524078x` amb **HTTP 400**, i `GET /manifest.json` amb **HTTP 404**.
- `public/js1619773569/mostrarHomePostLoad.min.js` té `cache: !1` en l'AJAX legacy. jQuery afegeix automàticament `_=` numèric a GET per esquivar la memòria cau.
- El proveïdor canònic `app/inc/PublicPrismaSummary.php` només permetia `codi`, `tipus`, `scope` i `dispositiu`: rebutjava el `_=` abans de validar visibilitat o consultar la BD. Això explica el **400 observat**, però no acredita encara la resposta 200 del hosting després del canvi.
- `public/index.php` ja anunciava un manifest local, però no existia `web/public/manifest.json` a `main` i l'URL del servidor responia 404.

## Correcció mínima

1. A `PublicPrismaSummary::request()`, permetre únicament `_=` de **1 a 20 dígits** com a paràmetre no semàntic. Rebutjar `_=` no numèrics, arrays o qualsevol clau imprevista amb 400. No modificar `codi/tipus/scope`, visibilitat, permisos, gates, SQL o `respondHtml`.
2. Crear `web/public/manifest.json`, local al domini WEB, amb iconografia ja existent a `img/pagines/prisma-icon.png`. El manifest usa `display: browser`: no activa instal·lació PWA ni introdueix service worker.
3. Afegir `manifest.json` a `webRuntimeFiles` del manifest de desplegament DEV, i proves de contracte PHP/Node.

## Pujada FTP, **després de revisar i fusionar la PR a main**

| Font del repositori | Destinació al servidor WEB-DEV |
| --- | --- |
| `web/app/inc/PublicPrismaSummary.php` | `htdocs/app/inc/PublicPrismaSummary.php` |
| `web/public/manifest.json` | `htdocs/public/manifest.json` |

`sif/config/pay-domain-deployment.json`, `web/tests/public_prisma_summary_test.php` i `web/tests/public_web_manifest_contract_test.cjs` només es versionen a GitHub, **no** van al DocumentRoot.

Assegurar que el servidor ja té `public/ajax/mostrar_tastet.php`, `public/js1619773569/prisma-resum.js` i `public/css1619773569/prisma-resum.css` de versions concordants amb main. Si no hi són, cal fer un desplegament coherent d'aquestes dependències, mai copiar `original/` en bloc.

## Evidències/validació

- **Local:** `php -l web/app/inc/PublicPrismaSummary.php`; `php web/tests/public_prisma_summary_test.php`; `node web/tests/public_web_manifest_contract_test.cjs`; `node web/tests/public_prisma_summary_contract_test.cjs`.
- **Navegador WEB-DEV:** Ctrl+F5 a `https://web-dev.prisma.cat/`, clic a «Mostrar un resum» (curs i pack). Network: `/ajax/mostrar_tastet.php?...` retorna **200 + HTML amb `.prisma-summary-modal`**; no ha d'aparèixer 400 amb `_=`. Comprovar càrrega i tancament de modal, Escape i mòbil. Si el PHP retorna 503 o 404, conservar status i `X-Prisma-Summary-Diagnostic`, sense compartir SQL/PII.
- **Manifest:** Network `GET /manifest.json` retorna **200**, `Content-Type` JSON, i el navegador pot llegir-lo; la icona local retorna 200.
- **Regressió:** provar «Mostra’n un tastet» a CDD, resum de perfils i resum del curs original dels tastets; el contracte unificat i la visibilitat per `scope` continuen inalterats.

**Estat:** correcció implementada en branca, sense executar MySQL ni proves HTTP al hosting; FTP i integració E2E pendents. No declarar RESOLT EN SERVIDOR fins a obtenir les evidències. Si persisteix el 400 després de pujar, revisar `X-Prisma-Summary-Diagnostic` i verificar el fitxer efectiu carregat.
