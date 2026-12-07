# DEC-WEB-RESUM-LATERAL-ORIGINAL-2026-11-17-02

**Data i autorització:** 17/11/2026. La responsable mostra dues captures (modal actual de «Diversitat Lingüística a l’Aula i Adquisició del Català i del Castellà» i modal original de «Alteracions Greus de la Conducta en Entorns Educatius») i ordena explícitament «restaura» el lateral del resum.

**Estat de la decisió:** ACORDADA.
**Abast:** només el component públic de resum a WEB-DEV, compartit per CURS/PACK/CDD/perfils/tastets. No s'aproven migracions, factures, cobraments, emails ni cap activació addicional de PRE/PROD.
**Completa i supera parcialment:** [DEC-WEB-RESUM-HTML-ORIGINAL-2026-11-17-01](DEC-WEB-RESUM-HTML-ORIGINAL-2026-11-17-01.md). La restauració anterior de DOM i CSS no restaurava el **contingut funcional ni les files** de la columna dreta. També precisa la limitació de preus i CTA de [DEC-WEB-RESUM-COMPARTIT-2026-11-02-01](DEC-WEB-RESUM-COMPARTIT-2026-11-02-01.md): a partir d'aquesta confirmació es permeten **enllaços de navegació** a WEB i un **preu orientatiu** estrictament llegit de les taules públiques, però no el càlcul ni l'activació del checkout directament des del resum.

## Font original i diferències demostrades

Font immutable: `original/web/Curs.php::crearTastet()` + `filaTaulaCursAmbPerfil()`, `original/web/css1619773569/estructura.min.css`. La columna original conté, en aquest ordre:

1. `Inscripció` (botó vermell quan existeixen edicions publicades admissibles).
2. `Regala aquest curs` (botó blau pàl·lid, excepte cursos subvencionats).
3. `Durada` (`40 hores`).
4. `Nivell` / `Nivells` (valors apilats, no separats per `|`).
5. `Preu` (tarifa d'alumne PrisMa–tarifa base, si és lícita i vigent; `Subvencionat` per al curs tipus S).
6. `Edicions amb perfil` i `+ info`, amb l'enllaç públic `/perfils-professionals/<slug>`; **mai** la fila sintètica `Perfils: Immersió` dins del lateral de CURS.

El canvi CSS anterior només contenia `Durada`, `Nivells` i `Perfils`, no reproduïa el contracte del lateral.

## Implementació aprovada

- **Lector read-only:** `PublicPrismaSummary::readCourse()` recupera `informacio.TIPUS_CURS` per decidir si és subvencionat. `readNextPublicEdition()` comprova una edició futura, pública i `ESTAT='1'` abans d'oferir navegació a inscripció/regal; no envia mai una sol·licitud de matrícula.
- **Preu informatiu:** `readIndicativePrice()` consulta la tarifa base activa de `preu` per al `curs.ID_PREU` de la pròxima edició i, quan n'hi ha **una única** de tipus Alumne PrisMa (`descomptes.TIPUS=1`, curs/hores/mes vigents), mostra un rang indicatiu. Imports validats amb cèntims enters i límits explícits. Dades inexistents, múltiples o inválides no es converteixen en un preu: es mostra `Consulta preus`. El tipus `S` mostra `Subvencionat`. **Ni el rang ni l'etiqueta acrediten dret personal al descompte; `CourseRegistrationPriceGuard` recalcula l'import definitiu en el checkout.**
- **Enllaços de navegació:** només es construeixen a partir de l'URL local `/cursos/<slug>` prèviament validada; es transformen en `/inscripcions/<slug>`, `/regal/<slug>` i `/perfils-professionals/<slug>`. Sense `onclick`, credencials, sessió, token de pagament ni alta. Les pantalles de destí continuen aplicant les seves validacions.
- **Perfils:** `readProfiles()` conserva l'evidència de perfils confirmats; `hasPendingProfile()` només comprova existència d'ID pendent real amb `perfils_list`, sense presentar-lo com a reconegut. Amb confirmat o pendent, es mostra **una única** fila `Edicions amb perfil` amb `+ info`.
- **Presentació:** mateixa graella 8/4 i ordre de la captura; estils de `.summary-enroll`, `.summary-gift`, `.summary-level-values`, `.summary-profile-link` en CSS compartit i reserva crítica AJAX. Les imatges, títols i vídeo deferit de #1900 no es modifiquen.
- **Compatibilitat:** PACK manté el seu bloc de cursos inclosos i NO hereta inscripció, regal, preu o perfils pròpiament de CURS. Les pantalles que consumeixen l'únic resum utilitzen CSS `?ver=7`; marcador `data-summary-build="20261117-original-sidebar"` per identificar el PHP al servidor.

## Alternatives descartades i casos límit

- **Reactivar directament el mètode legacy `crearTastet()`:** descartat, ja que consulta dades financeres antigues i incorpora navegació en JS sense els controls actuals.
- **Inventar `80–90 €` a partir de la captura:** descartat. Les captures són la referència del **disseny**, no una tarifa per a tots els cursos.
- **Mostrar personalment una promoció/bonificació sense validar:** descartat. El rang és orientatiu i es confirma al checkout; si falta evidència, `Consulta preus`.
- **Activar inscripció sobre una edició caducada o sense estat públic verificat:** descartat. Sense propera edició pública no es mostra el CTA; la pàgina de destí és l'autoritat final.
- **Tractar un perfil pendent com a confirmat:** descartat. El «+ info» informa sobre les edicions, no reconeix cap acreditació.
- **Restaurar botons de CURS als PACK:** descartat, perquè el contracte comercial és diferent.

## Traçabilitat i qualitat

Fitxers: `web/app/inc/PublicPrismaSummary.php`, `web/public/css1619773569/prisma-resum.css`, pàgines consumidores, tests PHP/Node/Playwright, runbook.
Tests: `web/tests/public_prisma_summary_test.php`, `web/tests/public_prisma_summary_contract_test.cjs`, `web/tests/public_cdd_prisma_release_test.cjs`, `web/tests/public_prisma_summary_browser_layout_test.cjs`. Els tests PHP cobreixen navegació, curs subvencionat, curs tancat, import invàlid, perfil, PACK i prohibició d'elements executables. El test del navegador comprova files, botons, ordre i destí.
Runbook: [WEB-DEV-RESUM-LATERAL-ORIGINAL-2026-11-17.md](../../documentacio/07-operacio-i-desplegaments/WEB-DEV-RESUM-LATERAL-ORIGINAL-2026-11-17.md).

**Estats separats:** DOCUMENTAT: sí; IMPLEMENTAT: a branca; PROVAT: comprovacions sintàctiques i estàtiques possibles; verificació PHP/MySQL/Chromium contra el repositori i HTTP/FTP del WEB-DEV encara no acreditada. No confondre merge GitHub amb publicació.
