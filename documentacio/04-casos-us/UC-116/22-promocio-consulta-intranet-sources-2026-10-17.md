# Consulta / Modifica alumne · promoció física del codi original al canal Intranet

**Data:** 17/10/2026. **Base immutable:** `main@f76463b7fedddbd566518c9fcb2b9967f3ba12f6`. **Estat:** promoció de **font a la branca canònica**; NO és integració funcional, verificació d'entorn o permís per fusionar/desplegar. Pertany al front Intranet, no al criteri d'implementació UC-116. Issue: [#1120](https://github.com/orgmeriemprismacat-del/verifactu/issues/1120).

## Destinació correcta (sense dependència operativa de codi-drive)

| Origen immutable de comparació | Destinació a la branca | Blob Git revalidat | Acció |
| --- | --- | --- | --- |
| `codi-drive/intranet-actual/js/general_v5.js` | `intranet/js/general_v5.js` | `2313ec0507b3ee8af8bccc2c789d84c7454ef666` | Fitxer físicament promocionat, idèntic; **NO-GO runtime** |
| `codi-drive/intranet-actual/js/alumnes-mostrar-alumne.js` | `intranet/js/alumnes-mostrar-alumne.js` | `e2c11a4db8b19b3783ac859a46fabe1ea91dec95` | Fitxer físicament promocionat, idèntic; **NO-GO runtime** |
| `original/intranet/ajax/alumnes/mostraModalConsultaInformacio.php` i mateixa font a `codi-drive` | `intranet/ajax/alumnes/mostraModalConsultaInformacio.php` | `f2c9e213689aba99902645f8913919efde038d28` | Fitxer físicament promocionat, idèntic; **NO-GO runtime** |

Aquests són **fitxers de font ara dins de l'arbre de codi del seu canal a la PR**, encara no un paquet de release. No hi ha nous desenvolupaments a `original/` o `codi-drive/`, ni tampoc un `intranet/` alternatiu.

## Per què no es pot fer merge directe del codi sense adaptar-lo

La font del cercador **ja conté** els filtres de nom, cognoms, DNI, correu, telèfon, edició, curs i estat. **No s'ha de reescriure ni optimitzar** dins la UC-116. El problema comprovat és la xarxa de serveis cridats, avui absent del canal canònic.

- `general_v5.js`: els set endpoints de menú/sidebar/permisos següents no són a `intranet/ajax/`: `mostrarSideBar.php`, `mostrarSideBarUser.php`, `actualitzarDesplegableMenu.php`, `mostrarSideBarMenu_v5.php`, `consultaMenuLateralDesplegat.php`, `consultaRolsEdicio.php`, `consultaRolsUsuari.php`. No inventar una font de rols del navegador.
- `alumnes-mostrar-alumne.js`: falta `ajax/mostrarMain_v5.php` i, a `ajax/alumnes/`, almenys `mostrarTaulaUsuaris.php`, `mostrarInformacioUsuari.php`, `mostrarModalInfoPag.php`, `guardarDadesPersonals_ConsultaInformacio.php`, els endpoints de canvi/baixa, certificats i observacions. També hi ha els endpoints **dinàmics** `searchUserBy*.php` que requereixen inventari de productors i semàntica abans de migrar-los; no assumir equivalència amb els lectors de factura.
- `mostraModalConsultaInformacio.php` usa `unserialize()` dels objectes de sessió i `Intranet::modalConsultaInformacio_resultatCerca`, però `intranet/Intranet.php` canònic és un fitxer buit. No hi ha renderitzador funcional ni contracte HTTP segur acreditat.
- El JS antic fa `GET` a `guardarDadesPagament_ConsultaInformacio.php` i `guardarEnviarDadesPagament_ConsultaInformacio.php`. A `intranet/` aquestes rutes són **410**, per decisió de tall UC-002. També existeixen altres escriptures llegades per GET (dades personals, observacions, fitxers) que no s'han de restaurar sense el seu contracte d'autorització, CSRF i SIF.

**Prohibició d'activació:** fins a adaptar aquests punts i totes les dependències directes, **NO fusionar aquests tres fitxers font exactes a `main` ni publicar-los al DocumentRoot**. La pàgina PHP de `main` els referencia perquè el tall del canal és parcial; la seva mera presència al destí activaria crides de codi original no revisades.

## Propietats compartides i feina sense duplicació

**UC-116:** el lector, cercador documental acotat, la fitxa read-only i la revisió manual ja són a `main` via #1117/#1118/#1119/#1122, separats de la recerca i edició general.

**UC-001 / Intranet:** són propietaris de cerca/taules, sessió, menú, autorització de la pàgina i integracions de factura. **UC-002:** propietària de migració de les operacions `save` i `save-send` i notificacions, issue #751. **UC-042/106/111 i canvi/baixa:** propietaris de panells específics, preservar hooks i guardes vigents. No fer un nou cercador UC-116, ni restaurar escriptures fiscals antigues.

## Evidència

- **PASS de comparació de blobs:** els tres destins de la branca coincideixen exactament, per SHA Git, amb les fonts de contrast.
- **PASS d'inspecció estàtica:** rutes existents/absents del canal, controlador antic, font dels permisos i consumidors GET retirats, identificats.
- **NO EXECUTAT per ajornament exprés:** sintaxi JS/PHP, suites, navegació, MySQL, sessió/roles reals, HTTP/CSRF, Redsys, SMTP, E2E DEV/PRE/PROD. L'auditor estàtic de cutover que s'incorpori és un control de **NO-GO**, no un certicat de desplegament.
- **Cap deploy, migració, FTP, flags, grants reals, secrets ni mutació de dades.**

**Conclusió:** el codi source ha començat la promoció a la carpeta correcta de la branca, però l'activació/release està bloquejada per integracions transversals verificables. No afirmar «funcionalitat absent» del cercador original; no confondre «fitxer al destí» amb «canal complet».


## Reconciliació de la dependència Consulta alumne amb main — 20/10/2026

**main actual:** `2e896a69ed75921cf65d157b1264f8590341eec5`, **HEAD anterior:** `ac3a29fb98f00e9e8f40bcce2f8537093068c76d`, arxivat a `archive/intranet-1130-before-main-reconciliation-20261020`. Els 5 paths d'aquesta PR estan absents a main i no tenen conflicte d'arbre amb el merge-base `f76463b7fedddbd566518c9fcb2b9967f3ba12f6`. Es traslladen sobre el nou arbre **sense modificar els bytes dels PHP/JS i test**, afegint únicament aquesta traça documental. **SUPERADA PARCIALMENT** la divergència d'ascendència; no la validació funcional ni els blockers de promoció.

**Dependència UC-002 explícita:** `intranet/js/alumnes-mostrar-alumne.js` és la font de consulta que segueix contenint gestors legacy GET; la protecció capture save/save-send és només a **PR #1167**, ja reconciliada amb main però no integrada. **No** activar, fusionar ni desplegar aquesta branca sense integrar la protecció i comprovar la ruta real del modal. #903 conserva 503 a la pantalla i el cobrament; #1185 només corregeix l'inspector de presència del JS. Proves de navegador/DOM+jQuery, sessions, AJAX, MySQL, notes, SMTP i E2E **NO EXECUTADES** en aquest rebase. La PR continua DRAFT / NO-GO, amb cap DDL, flag, FTP, merge a main o desplegament.
