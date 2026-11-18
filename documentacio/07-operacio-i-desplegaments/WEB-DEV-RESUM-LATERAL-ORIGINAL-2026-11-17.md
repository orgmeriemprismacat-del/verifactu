# WEB-DEV · Restauració del lateral de «Mostrar un resum» (17/11/2026)

**Decisió:** [DEC-WEB-RESUM-LATERAL-ORIGINAL-2026-11-17-02](../../00-control/01-governanca/DEC-WEB-RESUM-LATERAL-ORIGINAL-2026-11-17-02.md).
**Captures de referència:** modal nou «Diversitat Lingüística a l’Aula...» vs. modal original «Alteracions Greus de la Conducta...», aportades per la responsable. L'element que s'havia perdut no era únicament CSS: faltaven botons, Preu, Nivells i el «+ info» de perfils.

## Selecció FTP (WEB-DEV)

- `web/app/inc/PublicPrismaSummary.php` → `htdocs/app/inc/PublicPrismaSummary.php`.
- `web/public/css1619773569/prisma-resum.css` → `htdocs/public/css1619773569/prisma-resum.css`.
- `web/public/index.php`, `pagina_cursos.php`, `pagina_packs.php`, `pagina_curs.php`, `pagina_pack.php`, `pagina_taller.php` → `htdocs/public/`.
- `web/app/inc/PublicCatalogReadOnlyPage.php`, `PublicTastetsOriginalLayout.php`, `PublicProfilesOriginalLayout.php` → `htdocs/app/inc/`.
- `web/public/js1619773569/cdd-tastet.js` → `htdocs/public/js1619773569/cdd-tastet.js`.

L'endpoint `web/public/ajax/mostrar_tastet.php` i el controlador `prisma-resum.js?ver=6` ja existeixen i no es canvien. No desplegar `original/`, tests o documentació a l'arrel pública. No hi ha canvis de BBDD, esquema, secrets, factures, inscripcions, emails o pagaments.

## Proves executables (abans de promocionar)

```sh
php -l web/app/inc/PublicPrismaSummary.php
php web/tests/public_prisma_summary_test.php
node web/tests/public_prisma_summary_contract_test.cjs
node web/tests/public_cdd_prisma_release_test.cjs
node web/tests/public_prisma_summary_browser_layout_test.cjs
```

La prova browser és sintètica i necessita PHP CLI + Chromium/Playwright. No és una prova contra MySQL/WEB-DEV.

## Comprovació funcional i visual a WEB-DEV

1. Obre «Mostra'n un resum» des de cursos, inici, fitxa de curs, CDD, perfils i tastets. A Network: `GET /ajax/mostrar_tastet.php` HTTP 200 amb `X-Prisma-Summary-Dispatch: shared`, `data-summary-build="20261117-original-sidebar"` i CSS `prisma-resum.css?ver=7`. Si apareix `20261117-original-dom` o CSS v6, encara estàs executant la versió antiga.
2. Compara el curs «Diversitat Lingüística a l’Aula i Adquisició del Català i del Castellà» a la mateixa mida de pantalla de la captura: visualització del vídeo i text a l'esquerra; a la dreta **Inscripció** (vermell), **Regala aquest curs** (blau pàl·lid, si no és subvencionat), **Durada**, **Nivell(s)** apilats, **Preu**, **Edicions amb perfil** i `+ info`. Els noms de perfil (`Immersió`, etc.) no substitueixen el «+ info».
3. Clica `+ info`; ha d'anar a l'URL local `/perfils-professionals/<slug>` sense saltar de WEB-DEV a WWW. L'enllaç d'inscripció anirà a `/inscripcions/<slug>`; el de regal a `/regal/<slug>`. Només navegació, sense cap cobrament ni emissió de factura automàtica.
4. Comprova curs amb 1 nivell, amb més d'un nivell, sense nivell disponible, subvencionat, sense futures edicions públiques i amb perfil només pendent. Les dades absents no han de crear preus inventats ni controls actius.
5. En la fila `Preu`, comprova que el rang mostrat provingui de `preu` actiu i, si es mostra un descompte, que existeixi exactament una fila de descompte Alumne PrisMa vigent del curs/hores/mes. El preu definitiu es recalcula a la confirmació de matrícula; el modal no selecciona descompte ni reserva cap operació.
6. En un PACK, comprova que «Cursos inclosos» continua igual i no apareixen botons, preus ni perfils de CURS no homologats. A mòbil, la columna s'apila; vídeo i focus/ESC continuen correctes.

Si falta CTA: comprovar si hi ha edició `PUBLIC=1`, `ESTAT=1` i `DATAI >= CURRENT_DATE`; si no, no s'ha d'inventar inscripció oberta. Si falta un preu, comprovar `ID_PREU`, vigència `preu.DATAI/DATAF` i possibles duplicats; no posar `80–90 €` manualment.

## Estat

Codi preparat al repositori; no declarar que WEB-DEV ja està actualitzat fins que s'acrediti FTP + HTTP + comparació visual. PRE/PROD romanen sense canvis.
