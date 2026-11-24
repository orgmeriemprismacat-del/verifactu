# Intranet PrisMa — auditoria de cobertura funcional de gestió (24/11/2026)

**Estat:** AUDITAT A NIVELL D'INVENTARI I CODI FONT / NO-GO D'ACTIVACIÓ GENERAL.  
**Base revisada:** `main` vigent el 24/11/2026, i referència històrica `codi-drive/intranet-actual/`.  
**Implementació d'aquest paquet:** només dos gateways de seguretat, un test de passarel·les i diagnòstics; sense canviar regles funcionals ni habilitar funcions.  
**Entorns:** INTRANET-DEV a l'arrel de `intranet-dev.prisma.cat/`; la BD del menú i els flags reals encara no s'han llegit amb credencials d'operador. PRE/PROD no modificats.

## 1. Què es pot acreditar i què no

Aquest inventari és una **auditoria de cobertura estructural**, no una certificació completa de l'aplicació. S'han comparat les famílies de l'export de referència, les passarel·les actuals, els controladors de pàgina i les PR obertes. La comparació per nom de fitxer **no equival** a una comparació semàntica de la funcionalitat: una ruta antiga pot haver-se reimplementat amb un altre nom, pot ser una còpia històrica, o pot pertànyer a un circuit deliberadament deshabilitat.

| Indicador | Resultat de la inspecció |
| --- | ---: |
| Fitxers de la referència històrica `codi-drive/intranet-actual` | 714 |
| Entrades PHP/AJAX inventariades de la referència | 343 (114 PHP d'arrel, incloses classes/auxiliars; 229 AJAX PHP) |
| Entrades PHP públiques a `main` | 152 (61 PHP d'arrel, 91 AJAX PHP) |
| Implementacions `app/pages/` de `main` | 57 |
| Implementacions `app/ajax/` de `main` | 91 |
| Coincidències exactes de ruta pública, original versus `main` | 43 |
| Entrades originals sense homònim públic a `main` | 300; **no equival a 300 funcionalitats absents** |
| Gateways AJAX sense control públic unificat a `main` | 2, corregits en aquesta branca |
| Recursos JS literals absents de la pàgina Consulta alumne a `main` | 2 |

Inventaris exhaustius dels fitxers inspeccionats:
- [343 rutes PHP/AJAX de la referència històrica, amb família i homònim](INTRA-INVENTARI-LEGACY-RUTES-2026-11-24.csv).
- [152 entrades PHP públiques actuals i existència de backend privat](INTRA-INVENTARI-RUTES-CANONIQUES-2026-11-24.csv).

Els 152 endpoints públics tenen un backend privat físic corresponent al catàleg de `main` (inclosos els quatre punts especials, que no segueixen `app/pages/`). Això comprova **existència del fitxer**, no pas sessió, ACL, petició HTTP o accés efectiu.

## 2. Mapa de TOTES les famílies funcionals trobades

Llegenda d'estats: **MAIN/CANDIDATA** = hi ha una ruta o servei a `main` però cal validació funcional; **PR** = funcionalitat en branca no integrada; **SENSE PARITAT IDENTIFICADA** = no s'ha trobat una ruta pública homònima i cal buscar l'equivalent o reimplementar-la; **BLOQUEJAT** = guard 503/flag/cutover explícit. Cap d'aquests estats equival a desplegament comprovat.

| Àrea funcional | Abast del catàleg original i/o nou | Diagnòstic de la revisió | Prioritat |
| --- | --- | --- | --- |
| **Accés i sessió** | Login, logout, perfil, rols, sessions | MAIN/CANDIDATA. `IntranetDevAccess` i comprovacions privades. Manifest V2, DocumentRoot i HTTP real no acreditats | P0 plataforma |
| **Menú i apartats** | Menú lateral, funcions de la home, ordre, agrupacions, permisos READ/EDIT/ENVIAR | MAIN/CANDIDATA; dues lectures (`IntranetDevHome` i `app/ajax/menu.php`) amb representacions diferents. Cal export real de `apartats` i `funcionalitats` per demostrar tota la cobertura | P0 auditoria |
| **Permisos i SUPERADMIN** | Gestionar accessos i visibilitat de rols | MAIN condicionat a flags i ACL. No donar per habilitat per tenir gateway | P1 |
| **Perfil, fotos i dades pròpies** | Perfil usuari, imatge privada, modificacions pròpies | MAIN/CANDIDATA; avatar amb controlador propi, consulta/edició real pendent | P1 |
| **Calendaris, inici i tasques** | Calendari d'equip, Developer, màrqueting, mailing, xarxes; accions de home | Calendaris parcialment reconstruïts per `IntranetDevHome`. **18 endpoints `ajax/inici/*` històrics sense homònim**, inclosos lots/fitxers d'aules i canvis acadèmics; revisar cadascun abans d'activació | P1 |
| **Consulta d'alumnes** | Cerca simple/avançada, fitxa, matrícules i observacions | Pàgina MAIN referencia `/js/alumnes-mostrar-alumne.js` absent. PR #1956 recupera cercador, lectura i observacions de forma controlada; encara DRAFT | P0 |
| **Certificats acadèmics** | Previsualitzar, generar/descarregar, evidència acadèmica | PR #1956 (certificats i registre `OBS CERT`) amb proves de codi preparades, sense HTTP/MySQL/Dompdf reals | P1 |
| **Dades personals / contacte i inscripció** | Mostrar/editar identitat, emails, observacions i inscripcions | PR #1956 restringeix edició; els mutadors legacy no es poden reobrir sense POST/CSRF/ACL. És independent de la consulta econòmica | P1 |
| **Canvi de curs** | Cerca d'edició/preu, baixa/alta, despeses gestió, matrícula i SIF | `/js/alumnes-canvi-curs-sif.js` absent a MAIN; recuperació condicionada al propietari UC-071/026, USOC i SIF; mantenir deshabilitat | P0 econòmic |
| **Baixes acadèmiques** | Tramitar baixa, campus, economia, comunicacions | MAIN conté ruta SIF especialitzada i flags; no reactivar el mutador GET històric, comprovar circuit idempotent | P0 econòmic |
| **Cursos: catàleg i edicions** | 24 pàgines `cursos-*` històriques, crear/editar edicions, calendari, estat, duplicats i cursos oberts | **Cap homònim `cursos-*` a MAIN**, i 56 endpoints `ajax/cursos/*` a la referència sense homònim públic nou. Cal mapar CRUD de WEB/Moodle abans de donar-los per perduts o migrats | P0 funcional |
| **Cursos: inici i campus** | Pujar alumnes, comprovar emails/fotos, obrir aules, avisos d'inici, comunicats | SENSE PARITAT GENERAL IDENTIFICADA. No és una consulta de cobraments; és candidata a recuperar amb permisos originals i integració Moodle | P0 funcional |
| **Cursos: final i certificació** | Superat/no superat, fòrums, informes Educació/FISS, aules obertes, GTAF, bloquejar cursos | SENSE PARITAT IDENTIFICADA a les rutes històriques. Alguns casos són mutacions acadèmiques, no es poden convertir en simples GET sense verificar | P0 funcional |
| **Tutors i tutorització** | 3 pàgines `tutors-*`, 9 AJAX `ajax/tutors/*` per proposta, assignació, confirmació i avisos | Sense rutes homònimes a MAIN. No confondre amb el portal separat `intranet-tutor/`, que té abast propi | P0 funcional |
| **Comunicats acadèmics** | Avisos d'obertura, IA, punt de començar, servei d'atenció, tancament, certificats, tutors | 6 pàgines `comunicat-*` històriques i circuits AJAX diferents; SENSE PARITAT GLOBAL IDENTIFICADA. Conservar cos, destinataris, còpia i estats previs abans de SMTP | P1 |
| **Avís individual de cursos pendents** | Llistat `ESTAT=P` / matrícula `INSC CURS=0`, esborrany i correu | PR #1957 DRAFT. WEB-first, enviament real bloquejat; imports pendents en `HOLD_PAYMENT_LINK` fins a enllaç durador amb codi d'accés | P1 |
| **Avís general / tutors** | `correu_pendent_inici_gen`, tutors, enviaments massius | NO cobert per #1957; separat expressament. Requereix emissor i política propis | P1 |
| **Validar descomptes i carnets** | Dues vistes originals, historial, justificant, resolució i correspondència | MAIN amb controls separats READ/WRITE. PR #1831 corregeix ús de visor en una segona consulta; QA real/SMTP pendents | P1 |
| **Descomptes sensibles i docent novell** | Expedients, accés a justificants, propostes i validacions | MAIN amb portes SIF/rols; dos gateways de docent novell no seguien frontera pública canònica. Corregits només en aquesta branca; controladors ja tenien sessió/CSRF | P1 seguretat |
| **Finançament USOC** | Quotes, entitat finançadora, compensacions, baixa i canvi de curs | MAIN condicionat a flags/permís. Cas comercial especial; WEB ordinari no és prova fiscal suficient | P0 econòmic |
| **Consulta econòmica WEB-first** | Imports a pagar i pagats per matrícula per avisos/consultes rutinàries | Criteri aprovat: primer `A_PAGAR/PAGAMENT`. SIF en casos especials, inconsistència, pagaments reals i reclamació formal. No canviar writers | P1 |
| **Pagaments i TPV / Passar pagaments** | Anàlisi TPV, conciliació bancària, pagaments manuals, fraccions | **BLOQUEJAT a MAIN** per 503 incondicional a `app/pages/alumnes-pagaments.php`. No recuperar automàticament antics GET mutadors. UC-002/023 per separat | P0 econòmic |
| **Devolucions, saldos, compensacions i pagadors** | Registre de devolució, saldos, cobrament compartit, pagador escola, crèdits | MAIN conté rutes SIF especialitzades amb autoritzacions/flags. Candidat, però NO-GO sense MySQL/API/HTTP/idempotència | P0 econòmic |
| **Factures, consulta, PDFs, històrics, rectificacions** | Consulta fiscal, documents històrics, correu UC049, rectificació i relacions | MAIN amb guard UC001/UC007 i altres. No incloure les edicions de factures en la categoria «només consulta WEB» | P0 fiscal |
| **Factura abans del pagament** | Modal antic, factura prèvia i correu | **BLOQUEJAT** per 503 incondicional a `alumnes-genera-factura-abans-pagar.php`; contracte especialitzat pendent | P0 fiscal |
| **Factura manual independent / entitats** | Formació de factura, gestió entitats, F1 pagada/pendent, PDF/QR i email | PR #1954 (i origen #1812), DRAFT. Sense fusionar ni activar, no simular cobraments | P0 fiscal |
| **Reclamacions i morositat** | 6 pàgines `facturacio-*` històriques i 18 AJAX: recordatoris, primera/final reclamació, baixes segona setmana, control morosos | SENSE PARITAT GENERAL IDENTIFICADA. Les comunicacions comercials poden usar WEB-first; una reclamació formal o cobrament requereix conciliació SIF | P0 funcional |
| **Registres AEAT, VeriFactu i auditoria** | Panell, cua, històrics, incidències, remissió i auditor | MAIN té rutes/guards; la pàgina UC009 de registre queda 503 després de l'entrada de navegació condicionada. No afirmar AEAT operativa per existència de la ruta | P0 fiscal |
| **UC-090 casos familiars i repartiments** | Pagador, preu, descompte tardà, assignació, notes fiscals, devolució/saldo per família | Moltes pàgines MAIN amb flags i clients SIF. Cada mutació necessita elegibilitat, confirmació i recuperació pròpies | P0 fiscal |
| **Notificacions i alertes** | Campana, safata, incidents, cron, emails d'errors | MAIN parcialment condicionat a flags. Verificar dades de `intra_dev`, productor/consumidor, rol i host; no confondre SMTP QA amb email real | P1 |
| **Dades / estadístiques** | `dades-nombre-alumnes.php` i `ajax/dades/comprovarNombreAlumnes.php` | Sense homònim a MAIN; revisar font WEB, criteris de recompte i visibilitat | P2 |
| **Gestió de continguts WEB** | 9 pantalles `web-*`: cursos, imatges, sliders, trobades en línia; 2 AJAX històrics | Sense rutes homònimes a la nova intranet. Verificar si s'han traslladat al gestor de continguts WEB; no descartar-les | P1 |
| **Developer, màrqueting, xarxes** | Calendaris i 12 AJAX `ajax/developer/*` per publicacions, dades d'aula i funcions tècniques | Calendari parcial al shell, accions de publicació/edició sense paritat homònima; necessitat de ruta i permís actual | P2 |

## 3. Errors reals de codi identificats en aquesta auditoria

1. **Dos endpoints docents amb frontera pública antiga.** Les rutes `/ajax/alumnes/novicePaymentAccess.php` i `/ajax/alumnes/reviewNoviceQualification.php` delegaven directament al controlador privat, sense passar per `IntranetPublicBoundary::enforce(__FILE__)`. El controlador privat ja tenia sessió, rol i CSRF, de manera que **no s'ha demostrat un accés indegut**. Aquesta PR n'unifica la comprovació de host/HTTPS/DocumentRoot i la ruta canònica; no canvia la funció de negoci.
2. **Test estàtic desfasat.** `intranet/tests/test-direct-public-ajax-gateways.php` exigia 87 gateways mentre que MAIN conté 91. S'ha corregit a 91, i la prova accepta exclusivament la inclusió de la ruta literal fixa o el patró `$privateFile` assignat a aquesta mateixa ruta, verificat amb `is_file` i `is_link`. Aquest segon patró ja era utilitzat de forma segura per `discountValidationQueue.php` i `uc111NoviceQueue.php`: no es modifica el seu codi. La inspecció estàtica dels 91 gateways resulta coherent amb aquest contracte; **el test PHP natiu sobre tot el checkout continua pendent**.
3. **Consulta alumne referencia dos JS no presents**: el general de consulta, sempre, i el de canvi de curs, quan s'activa un flag. #1956 només prepara el primer amb els seus controladors; no habilitar el segon.
4. **Cobrament i factura prèvia deliberadament inaccessibles**: `app/pages/alumnes-pagaments.php` i `app/pages/alumnes-genera-factura-abans-pagar.php` tenen 503 incondicional; no és un error a «solucionar» traient el return.
5. **No es pot auditar la visibilitat real del menú només amb GitHub**: tant `apartats` com `funcionalitats` es carreguen de `intra_dev` i canvien segons rols. Sense la consulta SQL del catàleg complet no hi ha prova que una funcionalitat falti (o que es mostri correctament) per a cada usuari.

## 4. Traces i dependències de desenvolupament

- [PR #1956 — Consulta alumne i certificats](https://github.com/orgmeriemprismacat-del/verifactu/pull/1956): DRAFT i sense QA real; recuperació limitada de lectura, observacions i certificats.
- [PR #1957 — Avisos de cursos pendents](https://github.com/orgmeriemprismacat-del/verifactu/pull/1957): DRAFT, WEB-first i SMTP real bloquejat.
- [PR #1954 — Factura manual i UC069](https://github.com/orgmeriemprismacat-del/verifactu/pull/1954): DRAFT; no activar emissió ni correu sense SIF/QAs.
- [PR #1831 — Visor de carnets](https://github.com/orgmeriemprismacat-del/verifactu/pull/1831): DRAFT; READ no ha de dependre d'un preflight WRITE.
- [PR #1567 — Compatibilitat del menú legacy](https://github.com/orgmeriemprismacat-del/verifactu/pull/1567): DRAFT, conciliació pendents dels 8 endpoints; no restaurar-los en bloc.
- [Issue #1568 — JS i endpoints de consulta pendents](https://github.com/orgmeriemprismacat-del/verifactu/issues/1568): manté explícitament ajornat el JS de canvi de curs.
- [PR #1816 — Error 503 amb diagnòstic segur](https://github.com/orgmeriemprismacat-del/verifactu/pull/1816): DRAFT; no prova el problema concret de Comvive.
- [PR #1552 — Consolidació `public/app`](https://github.com/orgmeriemprismacat-del/verifactu/pull/1552): DRAFT històrica, no importació global autoritzada.

## 5. Priorització sense alterar decisions funcionals

**P0.** Sense canviar operacions fiscals: validar login, DocumentRoot, ACL reals; recuperar la **consulta d'alumne** segura; mapar cursos, inici, final, tutors i reclamacions originals; mantenir baixes, canvis, cobraments, factures i USOC bloquejats fins a QA de les seves UCs.

**P1.** Recuperar consultes comercials simples per WEB, comunicats no fiscals i avisos amb polítiques de destinataris, històric/descomptes, notificacions i administració WEB. No reutilitzar un enllaç temporal de pagament com a enllaç durador de correu.

**P2.** Estadístiques, eines developer/màrqueting i coherència d'estils i navegació un cop s'acrediti la paritat funcional.

## 6. Matriu de proves per donar GO a una funció

| Nivell de prova | Evidència necessària | Estat en aquesta auditoria |
| --- | --- | --- |
| Existència font/ruta | Arbre Git, comparació legacy, PR, nom de backend | INSPECCIONAT |
| Frontera pública i ACL en codi | Gateway host/DocumentRoot, sessió, READ/WRITE/SEND, CSRF, mètode HTTP | INSPECCIÓ ESTÀTICA, 2 correccions candidates |
| Sintaxi i regressions locals | `php -l` PHP 8.4, Node, `test-direct-public-ajax-gateways.php` i proves dels mòduls | PENDENT D'EXECUTAR CONTRA TOT L'ARBRE |
| DB real i menú | SQL de només lectura, `intra_dev.apartats`, `funcionalitats`, rols i dades WEB | PENDENT D'OBTENIR |
| HTTP i navegació real | Login, GET/POST/XHR, roles READ/WRITE/SEND, 403/405/503, navegador, rendiment i fitxers | PENDENT A COMVIVE |
| Integracions i efectes | WEB/Moodle/SIF/PAY, idempotència, emails QA, PDF i rollback | PENDENT PER UC |
| Activació i desplegament | Credencials, flags, DDL, còpia/manifest FTP i aprovació | NO AUTORITZAT / NO EXECUTAT |

**Consulta SQL de menú (només lectura):** [INTRA_ALL_FUNCTIONS_MENU_READ_ONLY_20261124.sql](../../intranet/database/diagnostics/INTRA_ALL_FUNCTIONS_MENU_READ_ONLY_20261124.sql). Abans d'executar-la verificar amb compte operador que la BD seleccionada és `intra_dev` i que les columnes existeixen tal com espera el codi. No enganxar dades personals als informes de QA.

**Límit:** aquesta auditoria no ha executat peticions HTTP autenticades, MySQL, SMTP, crons o cap desplegament. La font legacy pot divergir del FTP actual. `intranet-alumne/` i `intranet-tutor/` són portals separats: se n'ha identificat la dependència, però no estan auditats aquí com a aplicacions independents.

**CONCLUSIÓ: NO-GO d'activació global**. La branca d'auditoria no integra les PR #1956/#1957/#1954 ni toca MAIN/PRE/PROD.
