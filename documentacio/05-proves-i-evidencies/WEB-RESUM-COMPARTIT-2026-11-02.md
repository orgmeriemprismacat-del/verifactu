# WEB-DEV · Resum compartit de cursos, CDD i packs (02/11/2026)

**Decisió:** DEC-WEB-RESUM-COMPARTIT-2026-11-02-01.  
**Estat:** font implementada en branca; proves d'entorn pendents. No implica desplegament.

## Fonts i errors verificats

- Original: `original/web/ajax/mostrar_tastet.php` → `Curs::crearTastet()` o `Pack::crearTastet()`.
- Repeticions JS: `mostrarHomePostLoad`, `mostrarCursosPostLoad`, `mostrarPacksPostLoad`, `mostrarCursPostLoad`, `mostrarPackPostLoad`, `mostrarTallerPostLoad`. Tots definien `mostrarTaset` amb diferències d'append, vídeo, pausa i cache.
- #1453 havia introduït un endpoint/modal exclusiu de CDD, amb títol, resum pla i vídeo, sense estructura d'hores, nivells, perfils, cursos inclosos ni garantia del format editorial.
- El codi legacy `Curs/Pack::crearTastet()` intercalava lectura de dades, presentació, preus/descomptes i botons de compra; els antics scripts feien suposicions sobre l'existència d'iframe i la reproducció.
- `Pack::crearTastet()` referenciava `$etiquetaNou` sense valor previ. Al constructor de cursos l'estat d'edicions/preus és complex; no s'infereix que tots siguin aplicables a WEB-DEV.

## Contracte nou

- **Un proveïdor de dades, un render HTML:** `web/app/inc/PublicPrismaSummary.php` amb context `course`/`pack` i `scope=cdd` quan cal. Exigeix codi i informació pública vigent. El mateix modal de classes `veure-tastet`, `modal-titol-curs` i `modal-descripcio-curta` s'empra a totes les pantalles.
- **Un endpoint HTML:** `web/public/ajax/mostrar_tastet.php` manté GET i paràmetres originals `codi`, `tipus=0|1`, `dispositiu`; admet `scope=cdd` nou. A WEB-DEV hi entra al proveïdor compartit; en altres hosts conserva `Curs::crearTastet` i `Pack::crearTastet` legacy fins a la migració integral autoritzada.
- **Un controlador JS:** `web/public/js1619773569/prisma-resum.js` obre el modal, manté focus, cache i reproducció; `web/public/css1619773569/prisma-resum.css` centralitza estètica.
- **Compatibilitat CDD:** `mostrar_tastet_cdd.php` només exposa JSON via el mateix proveïdor i `cdd-tastet.js` només carrega el JS/CSS comuns per a pàgines antigues en cache. La pàgina CDD nova ja no els fa servir.
- **Consumidors WEB-DEV:** inici, cursos, packs, curs, pack, taller i CDD utilitzen els mateixos assets. A les sis pantalles legacy la injecció d'assets està condicionada a host, entorn i flag; la funció original `mostrarTaset` fa delegació només si el controlador nou és disponible.
- **Seguretat:** GET, `SIF_ENV=development`, host `web-dev.prisma.cat`, `WEB_CATALOG_READ_ONLY_ENABLED=1`; només cursos/packs públics. Descripció HTML sanitària amb allowlist. Enllaços i imatges només locals. Vídeos amb ID validat i `youtube-nocookie` només en prémer reproduir; iframe retirat en tancar.
- **Informació recuperada:** títol, format editorial de la descripció, imatge gran, vídeo si existeix, hores reals, nivells i perfils quan les taules estiguin migrades; packs amb llista dels cursos inclosos. No s'inventen preus ni botons de compra.

## Arxius de WEB-DEV afectats (font GitHub → destí FTP sota htdocs)

| Acció | Font GitHub | Destí |
|---|---|---|
| Nou | web/app/inc/PublicPrismaSummary.php | app/inc/PublicPrismaSummary.php |
| Nou | web/public/js1619773569/prisma-resum.js | public/js1619773569/prisma-resum.js |
| Nou | web/public/css1619773569/prisma-resum.css | public/css1619773569/prisma-resum.css |
| Actualitza | web/public/ajax/mostrar_tastet.php | public/ajax/mostrar_tastet.php |
| Actualitza | web/public/ajax/mostrar_tastet_cdd.php | public/ajax/mostrar_tastet_cdd.php |
| Actualitza | web/public/js1619773569/cdd-tastet.js | public/js1619773569/cdd-tastet.js |
| Actualitza | web/app/inc/PublicCatalogReadOnlyPage.php | app/inc/PublicCatalogReadOnlyPage.php |
| Actualitza | web/public/css1619773569/cdd.min.css | public/css1619773569/cdd.min.css |
| Actualitza | web/public/index.php | public/index.php |
| Actualitza | web/public/pagina_cursos.php | public/pagina_cursos.php |
| Actualitza | web/public/pagina_packs.php | public/pagina_packs.php |
| Actualitza | web/public/pagina_curs.php | public/pagina_curs.php |
| Actualitza | web/public/pagina_pack.php | public/pagina_pack.php |
| Actualitza | web/public/pagina_taller.php | public/pagina_taller.php |
| Actualitza | web/public/js1619773569/mostrarHomePostLoad.min.js | public/js1619773569/mostrarHomePostLoad.min.js |
| Actualitza | web/public/js1619773569/mostrarCursosPostLoad.min.js | public/js1619773569/mostrarCursosPostLoad.min.js |
| Actualitza | web/public/js1619773569/mostrarPacksPostLoad.min.js | public/js1619773569/mostrarPacksPostLoad.min.js |
| Actualitza | web/public/js1619773569/mostrarCursPostLoad.min.js | public/js1619773569/mostrarCursPostLoad.min.js |
| Actualitza | web/public/js1619773569/mostrarPackPostLoad.min.js | public/js1619773569/mostrarPackPostLoad.min.js |
| Actualitza | web/public/js1619773569/mostrarTallerPostLoad.min.js | public/js1619773569/mostrarTallerPostLoad.min.js |

Manifest `sif/config/pay-domain-deployment.json`, registre de decisions, documentació i tests es queden al repositori; no es publiquen com a fitxers executables.

## Proves suggerides al servidor i en local amb PHP/DOM i MySQL

```
php -l web/app/inc/PublicPrismaSummary.php
php -l web/public/ajax/mostrar_tastet.php
php -l web/public/ajax/mostrar_tastet_cdd.php
php web/tests/public_prisma_summary_test.php
node web/tests/public_prisma_summary_contract_test.cjs
node web/tests/public_cdd_prisma_release_test.cjs
php web/tests/public_cdd_prisma_layout_test.php
```

Al navegador, provar el mateix resum des de CDD, inici, llistat de cursos, llistat de packs, fitxa de curs, fitxa de pack i taller. Confirmar 200 HTTP, format del text, imatges, durada, nivells, courses packs, video absent/present, modal/tancament/teclat i cap activació de checkout, PAY ni SMTP. Verificar també el retorn visual fora de WEB-DEV, on s'ha conservat l'antic.

**Pendent real:** php -l/execució PHP amb entorn complet, MySQL de web_dev, preflight de dependències, proves HTTP/Chromium i FTP. No declarar-ho VERIFICAT o DESPLEGAT sense evidències.
