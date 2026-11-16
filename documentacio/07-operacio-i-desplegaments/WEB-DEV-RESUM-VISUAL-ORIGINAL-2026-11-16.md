# WEB-DEV · Recuperar visualment el resum original (16/11/2026)

**Decisió:** [DEC-WEB-RESUM-PARITAT-VISUAL-2026-11-16-01](../../00-control/01-governanca/DEC-WEB-RESUM-PARITAT-VISUAL-2026-11-16-01.md).
**Referència visual:** captura aportada de «Trastorn de l'Espectre Autista: Intervenció Educativa». Manté l'original amb vídeo al capdamunt, títol/descripció a l'esquerra, fets del curs a la dreta i franja inferior «Més informació».

## Punt de partida

La PR #1583 està fusionada, però la comprovació de paritat visual al hosting no va quedar acreditada. L'original es construeix a `original/web/Curs.php::crearTastet()`; WEB-DEV utilitza l'únic `web/app/inc/PublicPrismaSummary.php`, servit des de `public/ajax/mostrar_tastet.php`. No tornar als components CDD independents ni desplegar `original/`.

## Arxius d'aquesta correcció (GitHub → FTP, DocumentRoot `htdocs/public`)

| Font GitHub | Destí FTP |
| --- | --- |
| `web/app/inc/PublicPrismaSummary.php` | `htdocs/app/inc/PublicPrismaSummary.php` |
| `web/public/css1619773569/prisma-resum.css` | `htdocs/public/css1619773569/prisma-resum.css` |
| `web/public/js1619773569/cdd-tastet.js` | `htdocs/public/js1619773569/cdd-tastet.js` |
| `web/public/index.php` | `htdocs/public/index.php` |
| `web/public/pagina_cursos.php`, `pagina_packs.php`, `pagina_curs.php`, `pagina_pack.php`, `pagina_taller.php` | `htdocs/public/` respectivament |
| `web/app/inc/PublicCatalogReadOnlyPage.php`, `PublicTastetsOriginalLayout.php`, `PublicProfilesOriginalLayout.php` | `htdocs/app/inc/` respectivament |

No hi ha canvis de BD, jobs, secrets ni entorns. Els tests i documents **no** es publiquen a `public/`. `web/public/js1619773569/prisma-resum.js` no canvia; és la versió `?ver=6` ja existent i necessària.

## Proves locals, abans del FTP

```sh
php -l web/app/inc/PublicPrismaSummary.php
php web/tests/public_prisma_summary_test.php
node web/tests/public_prisma_summary_contract_test.cjs
node web/tests/public_cdd_prisma_release_test.cjs
```

Les proves de codi validen la presència d'estils i la seguretat del model; no substitueixen la comparativa visual real.

## Diagnòstic al navegador de WEB-DEV

1. Obre «Mostra'n un resum» des de la portada, llistat de cursos, fitxa de curs, packs, CDD, perfils i tastets. No activar el mateix codi en PRE/PROD per inspeccionar DEV.
2. A Network, comprova `GET /ajax/mostrar_tastet.php` HTTP 200, header `X-Prisma-Summary-Dispatch: shared`, resposta amb `data-summary-layout="original"` i **`data-summary-build="20261116-parity"`**. Si no hi ha aquest marcador, el PHP actualitzat no és el que executa l'FTP o la memòria cau és obsoleta.
3. A la pàgina verifica `/css1619773569/prisma-resum.css?ver=5` amb HTTP 200 i contingut que inclogui `Visual contract: original PrisMa`. En perfils comprova que `prisma-resum.js?ver=6` substitueixi `?ver=4`.
4. Si hi ha vídeo, la caràtula `summary-poster` ha de tenir HTTP 200 al mateix host i cobrir la capçalera. Sense caràtula pròpia, ha de fer servir la portada del curs disponible. Abans del clic no hi ha d'haver cap iframe YouTube; després del clic es mostra i en tancar o reobrir el resum es torna a la caràtula.
5. Compara a escriptori amb la captura: modal ~750 px, imatge/vídeo complet (no miniatura de 230/300 px ni retall `cover`), X fosca superior, columna esquerra 2/3, dreta 1/3, títol i descripció amb la jerarquia original, footer blau clar i enllaç «Més informació». A mòbil, dues columnes apilades, text complet i scroll dins la finestra.
6. Verifica també un curs sense vídeo, un amb diversos perfils/nivells, un pack amb contingut i Escape, focus i enllaç informatiu. No apareixen ni preus inventats ni botons d'inscripció/regal.

Si les versions de CSS són correctes però el disseny encara difereix, comprova l'ordre de `estructura.min.css`, variables i la cascada CSS en les eines de desenvolupament abans de crear més CSS. Si la portada dona 404, revisa el desplegament de l'arxiu `/img/` o `/img_cursos/` d'aquest mateix WEB, no forcis un URL de producció.

## Estat

Preparat a GitHub en branca de revisió; **PHP/Node reals, MySQL, FTP, HTTP i captura visual comparada no acreditats en aquesta sessió**. Només declarar VERIFICAT i DESPLEGAT amb evidència concreta de WEB-DEV. No publicar a PRE/PROD sense validació separada.
