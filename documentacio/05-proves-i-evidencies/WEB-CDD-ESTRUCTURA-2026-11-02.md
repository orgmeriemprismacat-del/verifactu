# WEB-DEV · Auditoria i revisió estructural de /competencia-digital

**Data:** 02/11/2026 · **Estat:** implementat en branca, QA PHP/HTTP/hosting pendent · **Abast:** CDD informativa WEB-DEV.

## Fonts contrastades

Fonts originals: original/web/pagina_cdd.php, mostrarCDD.min.js, mostrar_pagina_cdd.php, mostrar_tots_cdd.php, mostrar_preguntes_frequents_cdd.php i CursActualSubvencio::mostrarCursCDD(). Fonts vigents: web/app/inc/PublicCatalogReadOnlyPage.php, web/public/ajax/mostrar_header_2.php i mostrar_footer_2.php.

No ha estat possible consultar la pàgina publicada des d'aquesta sessió per limitacions d'accés HTTP extern. És una auditoria de codi i preparació de correccions; no una certificació visual del hosting.

## Defectes confirmats a la font

1. El sanititzador CMS genèric només permetia classes/ids amb el patró de lletres, dígits, espais i guió baix; eliminava classes com prisma-main-title, col-12 i cursos-cdd. Els URLs absoluts originals d'imatges i enllaços també quedaven eliminats.
2. buildCddPage afegia h1, .container i noves seccions encara que el CMS ja tingués els seus propis contenidors.
3. placeCmsSections reubicava seccions al navegador després de DOMContentLoaded, amb risc de disposició inestable, espais buits o duplicacions.
4. Les targetes no mostraven les hores i perdien la columna d'imatge si aquesta no passava el patró restrictiu.
5. La shell no carregava explícitament Roboto/Nunito i no inicialitzava adequadament les classes responsive, panells mòbils i labels dels inputs.
6. Si l'AJAX del peu fallava, el fallback anterior no tenia formulari del butlletí ni la maquetació habitual.

## Correcció en la branca

- Helper privat PublicCddCmsLayout.php: sanitització DOM específica de CDD que preserva classes/ids amb guions, imatges/enllaços locals i estils simples segurs; continua eliminant scripts, formularis, iframes, atributs executables i imatges externes. No relaxa la política de cap altra pàgina.
- Inserció server-side del catàleg a #cdd i les FAQ a #accord quan aquests IDs són únics; seccions fallback quan no existeixen. No duplica h1 del CMS ni encapsula l'HTML original en una segona .container.
- Hores reals MIN/MAX(c.HORES) per curs/any escolar; maquetació 8/4 i alternativa visual en cas d'imatge no disponible.
- Enllaços CSS a les fonts originals i CSP restringida; Font Awesome compartit. Sense scripts de PROD, GTM ni autorització de JavaScript inline.
- Shell JS amb estats responsive, panells de peu, navegació, cookies i POST de newsletter només activat per acció explícita. No mou els continguts del CMS.
- Fallback visual del header i footer quan l'AJAX falla, sense inventar activitats d'agenda.
- Manifest de release: només s'hi afegeix la dependència privada nova; no es modifiquen .htaccess, dades, flags, facturació ni PAY.

## Proves i operació

Proves preparades, sense afirmar execució real de PHP/MySQL/HTTP en aquesta sessió:

- php web/tests/public_cdd_cms_structural_test.php
- php web/tests/public_cdd_prisma_layout_test.php
- php web/tests/public_catalog_page_test.php
- node web/tests/public_cdd_prisma_release_test.cjs
- node web/tests/public_catalog_gate_test.cjs

Preflight opcional de només lectura en web_dev: web/database/diagnostics/WEB_CDD_CMS_LAYOUT_DEV_READ_ONLY.sql.

Validació al hosting pendent: desktop/mòbil, Network/CSP, continguts CMS, imatges, FAQ, fonts, menú i butlletí en canal de proves.

## Fitxers WEB per transferir quan hi hagi fusió i autorització

| Font GitHub | Destí WEB-DEV |
| --- | --- |
| web/app/inc/PublicCatalogReadOnlyPage.php | htdocs/app/inc/PublicCatalogReadOnlyPage.php |
| web/app/inc/PublicCddCmsLayout.php | htdocs/app/inc/PublicCddCmsLayout.php |
| web/public/css1619773569/cdd.min.css | htdocs/public/css1619773569/cdd.min.css |
| web/public/js1619773569/public-prisma-cdd-shell.js | htdocs/public/js1619773569/public-prisma-cdd-shell.js |

Manifest, SQL i tests són només codi/referències del repositori, fora del FTP de WEB.

## Límits

No s'acredita encara paritat completa dels nivells CDD (taula acredit_cdd), etiquetes comercials NOU/COMPLET, períodes configurables ni modal tastet: requereixen contrast amb dades migrades i fonts revisades. No s'inventen nivells ni etiquetes. L'activació segueix exigint SIF_ENV=development, host WEB-DEV i WEB_CATALOG_READ_ONLY_ENABLED=1. El detall CDD conserva el seu gate independent. /contacte, altres pàgines i PAY no es modifiquen. La PR no autoritza per si sola merge ni desplegament.
