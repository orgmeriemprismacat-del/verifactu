# DEC-WEB-RESUM-PARITAT-VISUAL-2026-11-16-01

**Data:** 16/11/2026
**Estat posterior (17/11):** SUPERADA PARCIALMENT per [DEC-WEB-RESUM-HTML-ORIGINAL-2026-11-17-01](DEC-WEB-RESUM-HTML-ORIGINAL-2026-11-17-01.md), que substitueix la recuperació CSS incompleta per paritat real de DOM, imatges locals, 16:9 i prova de geometria; es conserva l'històric.
**Estat de la decisió:** ACORDADA expressament en la conversa del 16/11/2026, amb captura de referència del modal original del curs «Trastorn de l'Espectre Autista: Intervenció Educativa».
**Abast:** WEB-DEV, «Mostrar un resum» de curs, pack, CDD, perfils professionals i tastets, un sol component compartit.
**Complementa:** [DEC-WEB-RESUM-COMPARTIT-2026-11-02-01](DEC-WEB-RESUM-COMPARTIT-2026-11-02-01.md) i la restauració parcial de la [PR #1583](https://github.com/orgmeriemprismacat-del/verifactu/pull/1583). No els supera.

## Problema observat i fonts

La responsable constata que el resum de curs actual és molt diferent de l'original i aporta una captura de l'aspecte esperat. El contracte estètic es compara amb `original/web/Curs.php::crearTastet()`, `original/web/Video.php::mostrarVideoTastet()` i `original/web/css1619773569/estructura.min.css`, sense modificar aquestes fonts immutables.

El generador `PublicPrismaSummary::renderHtml()` ja introdueix les classes històriques, però la paritat visual continua depenent de CSS global i de versions coherents de recursos. El CSS crític inclòs dins del fragment AJAX només assegurava mida i columnes, sense estabilitzar el tancament fosc, el títol, el separador lateral ni el footer blau pàl·lid. S'ha observat un desajust de versions al consumidor de perfils professionals: `prisma-resum.css?ver=1` i `prisma-resum.js?ver=4`, quan la resta ja servia CSS v4 i JS v6. Sense inspecció HTTP/FTP no es pot afirmar quina d'aquestes causes es manifesta al servidor.

## Regla de presentació aprovada

1. **Una sola modal original:** amplada màxima de 750 px, caràtula o vídeo de presentació ocupant tota la part superior, botó de YouTube al centre i tancament fosc amb X blanca a dalt a la dreta. Cap segona plantilla tipus «card».
2. **Cos editorial original:** títol i descripció a l'esquerra, dades acadèmiques (durada, nivells, perfils disponibles) a la dreta, distribució 8/4 en escriptori. La descripció HTML segura manté els paràgrafs/llistes; en mòbil s'apila sense tallar dades.
3. **Footer original:** franja completa de fons blau pàl·lid «Més informació». No substituir-la per un CTA blau lateral.
4. **CSS de seguretat:** el mateix estil crucial es manté a `prisma-resum.css` i a `PublicPrismaSummary::criticalLayoutCss()`; l'últim acompanya el fragment AJAX quan la publicació FTP o la memòria cau són parcials.
5. **Portada real:** `videos.CARATULA` s'usa si l'arxiu existeix al WEB de l'entorn; en cas contrari es manté la portada principal del curs, mai una imatge trencada per haver acceptat una ruta en BD no desplegada. El vídeo continua sota demanda (`youtube-nocookie`) i es retira en tancar.
6. **Identificació de desplegament:** el fragment incorpora `data-summary-build="20261116-parity"`; totes les pantalles consumidores carreguen CSS `?ver=5` i JS `?ver=6` quan correspon.

## Alternatives descartades i límits

- **Crear una modal per curs, pack, CDD o perfil:** descartat; la font canònica és compartida.
- **Activar directament `Curs::crearTastet()` de producció:** descartat; incorpora càlcul de preus/inscripcions/regals històrics no homologats amb WEB–PAY.
- **Donar per reparada l'errada només per haver fusionat #1583:** descartat; el merge de codi no demostra el desplegament ni la paritat visual.
- No es creen/importen preus, descomptes ni botons `Inscripció`/`Regala`. Els altres hosts mantenen el fallback original; no es modifiquen PAY, SIF, AEAT, bases de dades ni fluxos de matrícula.

## Codi, proves i traçabilitat

- `web/app/inc/PublicPrismaSummary.php`: fallback inline, marca de revisió i arxiu real de caràtula.
- `web/public/css1619773569/prisma-resum.css`: regles de presentació històrica.
- Entrades WEB-DEV: sis pàgines públiques de curs/pack/taller/inici/llistats; `PublicCatalogReadOnlyPage`, `PublicTastetsOriginalLayout`, `PublicProfilesOriginalLayout`, `cdd-tastet.js`.
- Regressions: `web/tests/public_prisma_summary_test.php`, `web/tests/public_prisma_summary_contract_test.cjs` i `web/tests/public_cdd_prisma_release_test.cjs`.
- [Runbook de desplegament, diagnòstic i acceptació](../../documentacio/07-operacio-i-desplegaments/WEB-DEV-RESUM-VISUAL-ORIGINAL-2026-11-16.md).

**Estats independents (16/11/2026):** DOCUMENTAT: sí; IMPLEMENTAT: en branca; PROVAT: només asserts de font revisats, execució PHP/Node nativa pendent; VERIFICAT: navegació real, portada 200 i comparació de captures pendents; DESPLEGAT: no acreditat. Cap GO a PRE/PROD.
