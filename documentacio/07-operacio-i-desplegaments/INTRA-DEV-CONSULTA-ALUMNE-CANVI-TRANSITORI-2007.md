# #2007 · Consulta alumne · canvi de curs transitori — NO GO

## Abast d'aquest increment

Base: PR #1956 (commit efbf7eab4f03fcc0a5690fc8c7e9725d142995b5). El lector privat IntranetTransitionalCourseChangeReader recupera la matrícula per ID i DNI, la projecció WEB d'import i pagament, descompte, estat, tipus, presència/compartició IDPAG i relació de regal. Permet contrastar una edició de destí única al catàleg CURS; rebutja la mateixa edició i no selecciona grup, preu ni disponibilitat. No és una autorització de canvi. No hi ha ruta pública ni cap canvi de flags, base de dades o fitxers compartits de #1956.

## Inventari de reutilització

| Original / existent | Adaptació pendent |
| --- | --- |
| codi-drive/intranet-actual/js/alumnes-mostrar-alumne.js, mostrarModalCanviCurs, buscarAnys/Mesos/Cursos, buscarPreuAPagar, calcularDespesGestio | Recuperar botó i modal originals amb selectors any/mes/curs, número de canvi, motiu, observacions, opció de correu i confirmació explícita. Substituir GET i HTML concatenat; no activar els listeners antics. |
| ajax/alumnes/mostrarModalCanviCurs.php i buscar* / calcularDespesesGestio_modalCanviCurs.php | Inventariar mètodes Intranet i regles de tarifa, disponibilitat, despeses i grup; reutilitzar els verificats, no replicar el motor de preu. El lector només aporta les dades contrastades. |
| ajax/alumnes/realitzarCanviCurs_CanviCurs.php | No reobrir l'executor antic: acceptava dades d'imports i descompte de la UI; inventariar projecció acadèmica, Moodle, revocació PAY, notificacions i coherència PAGAMENT/A_PAGAR/IDPAG. |
| SifInternalApiClient::previewCourseChange, CourseChangePreviewService, CourseChangeCommandService, #194, #52, #596 | Reutilitzar l'evidència canònica de factures, assignacions i fons. No duplicar el classificador ni l'orquestrador complet. Revisar la regla actual de comparació del servei respecte a #1988, que exigeix més que un codi o nom. |
| #1956 IntranetStudentConsultationAccess | READ+WRITE, POST amb CSRF i mateix origen abans de cridar el lector; mantenir els bloqueigs existents fins acceptació. No crear un altre sistema d'ACL. |

## Matriu de revisió (no és una política d'execució)

Combinar tots els eixos, no deduir una autorització a partir d'una sola cel·la.

| Dimensió | Casos que cal distingir | Evidència o decisió requerida |
| --- | --- | --- |
| Servei | Mateixa edició / mateix codi altra edició / curs diferent | Mateixa edició rebutjada pel flux original; altra edició no implica equivalència fiscal. Confirmar servei, dates, receptor i tractament. |
| Import | Inferior / igual / superior | Tarifa i despeses validades al servidor, sense acceptar imports del navegador. |
| Cobrament | Zero / parcial / total / excés / desconegut | SIF i històric conciliat; PAGAMENT WEB només projecció. |
| Facturació | Sense factura confirmat / prèvia / rectificada / múltiples / incerta | Aplicar criteris #1988 amb procediment manual controlat quan pertoqui; mai modificar factura original. |
| Titularitat | Alumne / tercer / desconeguda | Receptor fiscal i titular econòmic verificats independentment. |
| Compra | Individual / PACK / GRUP / REGAL / USOC / IDPAG ambigu | No traspassar fons compartits ni drets sense relacions verificades. Coordinar #2030/#2031 i fase 2. |
| Destí | Disponible / absent / ambigu / altra edició / jornada | El lector comprova només una fila CURS; no certifica disponibilitat, capacitat ni grup. JORNADA queda pendent de contrast amb l'original. |

Per a tots els casos: NOT_AUTHORIZED fins a validar política transitòria, procediment fiscal manual, revocació d'accessos PAY, conciliació, concurrència, idempotència i traça. La regla de #1988 preserva factures només quan continuen sent correctes; no s'interpreta l'absència d'enviament AEAT com a absència d'obligació fiscal.

## Procediment manual proposat, pendent d'acord

Aturar el canvi abans de qualsevol escriptura si manca evidència. Revisar origen, destí, titular, factures originals/rectificatives, pagaments i assignacions. Gestió valida la regularització fiscal que pertoqui amb numeració i relacions SIF/legacy acordades; Secretaria valida canvi acadèmic, condicions i notificació. No executar moviments directes a WEB, emetre segona factura, crear CHARGE fictici ni reutilitzar un enllaç de pagament obsolet. Registrar referència del cas i conciliar el resultat abans de reprendre. Això no autoritza operacions ni estableix una nova política.

## Següent increment i validació final

- Verificar implementació real dels mètodes originals d'Intranet (la lectura del fitxer gran no ha retornat contingut); validar catàleg, número de canvi i preu.
- Integrar el lector a l'adaptador POST compartit i recuperar botó/modal quan es coordinin els canvis concurrents sobre #1956.
- Connectar l'evidència SIF de lectura sense duplicar #2003/#1988/#1986/#1990; acordar les operacions mínimes segures i el procediment manual.
- Preparar l'executor acotat i les garanties d'idempotència, concurrència, recuperació i notificacions; els casos insegurs continuen bloquejats.
- Proves al final (no executades en aquest increment): PHP, contracte POST/ACL/CSRF, MySQL real, paritat visual i funcional, totes les combinacions de la matriu, reintents, PAY, Moodle, històric, conciliació i DEV/PRE. Sense desplegament ni GO.


## Increment 11/12/2026 — accés preparatori (DRAFT / NO GO)

- Codi original recuperat a `original/intranet/Intranet.php`: línies 7707–8512, selectors originals amb ANY/MES/CURS i ESTAT != 0, tipus de canvi, observacions, motiu i opció de no enviar correu. El preu original inclou promocions històriques, Carnet Jove, exalumne, descomptes validats i tarifes; les despeses es basen en hores d'origen. Detectada traça de PII i SQL a l'executor antic: no es reutilitza directament.
- Accés de fila `prisma-course-change-context`, només editors, preservant botons originals no disponibles; no es reactiva la classe/mutació `canvi-curs`. Reutilitza el modal acadèmic, sessió i ACL/CSRF de #1956, amb POST `course_change_context` i `course_change_target`. Sense identificadors al query string.
- Catàleg CURS d'any actual o futur amb ESTAT != 0; màxim 1000 files, destí únic i diferent de l'origen, selectors dependents i relectura de destí. No assigna cap grup. Jornades i historial original del número de canvis pendents; no es modifica el circuit original en producció.
- Mostra origen/destí any/mes/curs, títol de destí, dates, hores, A_PAGAR/PAGAMENT com a projecció WEB; motiu, observacions, tipus i correu són esborrany local no desat. Respostes obsoletes descartades en canviar alumne, modal o selecció. Tot continua NOT_AUTHORIZED i la confirmació deshabilitada.
- #2175/#2176 ja desenvolupen preview i participants privats PACK. No s'ha reproduït el repartiment proporcional, executor familiar ni nova política fiscal. Cal reconciliar el connector amb el preview existent, #2113 (baixa, comparteix fitxers) i #1956, que ha avançat. No s'ha incorporat cap canvi aliè a la branca.
- Pendents: preu i despeses individuals amb els resolutors vigents, historial/condicions i 25% segons política aprovada, contrast fiscal/monetari SIF, disponibilitat, titularitat i circuit executor amb revocació/drenatge PAY, idempotència, concurrència, Moodle i avisos. Proves conjuntes al final, cap prova executada en aquesta intervenció. No merge, flags o desplegament.

## Increment 11/12/2026 — tarifes individuals i despeses (DRAFT / NO GO)

- Fonts contrastades: `original/intranet/Intranet.php` i `codi-drive/intranet-actual/Intranet.php` (buscarPreuAPagar_modalCanviCurs / calcularDespesesGestio_modalCanviCurs), i el JS original (despeses només en tipus 4). Adaptació selectiva dels SELECT originals, no invocació del writer legacy ni de cap motor fiscal.
- El lector recupera DATA_INSC i marca Carnet Jove sense exposar observacions ni DNI addicional. La tarifa individual orientativa conserva prioritat de promoció històrica coincident, descompte documental validat, Carnet Jove/exalumne i tarifa ordinària. Tarifes no úniques, imports invàlids, promocions no resoltes, compres vinculades i descomptes pendents queden REVIEW. No es reinterpreta una tarifa absent com a zero. Si manca tarifa de despeses, no es presenta un pendent amb despeses inventades. La consulta és independent i no bloqueja files.
- Import de destí, diferència de preu i diferència sobre PAGAMENT WEB en cèntims; despeses segons HORES de l'origen i params vigents. El modal aplica l'estimació amb despeses només si es tria tipus 4. No afirma disponibilitat, saldo, devolució, obligació fiscal ni preu final; confirmació deshabilitada. Sense POST mutador ni canvi de flags.
- Acord #2177 / #2007: fase 1 recupera circuit individual; conservar l'excés real al destí amb traça, origen C/0, sense credit_balance ni REFUND fictici; R/F1 necessàries via circuit controlat, no automatització definitiva. PENDENT VALIDACIÓ FISCAL en mateix preu amb concepte modificat i històric. Devolució real #2178 i traspassos #2006. No executar des d'aquest lector.
- Inventari AL-011: PARCIAL, només consulta comercial; ACL/CSRF del POST existent, no GO. La branca apilada i la base #1956 encara no contenen l'inventari viu de main; actualitzar la fila AL-011 en reconciliar, sense copiar l'inventari sencer sobre la branca antiga. QA/DEV/PRE/PROD no verificats.
- Pendent: contrast resolutors actuals (incloent promocions/descomptes no coberts), proves de paritat sobre dades reals, condicions, evidència canònica SIF, execució acadèmica/Moodle, PAY, correus i conciliació. Sense proves ni Actions, merge o desplegament.

## Increment 11/12/2026 — context original i decisió d'excés (DRAFT / NO GO)

- Recuperats camps originals d'inscripció, observacions, motiu baixa, dies des de l'inici o fins baixa, alerta de morositat segons cnsExMoros i presència de certificat (no exposar ruta/fitxer). Històric segons buscarCanvisUser del codi-drive/intranet-actual, amb DNI i codi exactes, relació no buida/no zero, límit 100, ambigüitat REVIEW, i regla anterior a 2015. L'històric mostra explícitament import i data de pagament, que el HTML original barrejava a la columna PAGAT. No prova nombre de canvis consumits, titularitat ni cobertura SIF; no és una nova política d'elegibilitat.
- Modal amb context de només lectura i tipus de canvi originals (No compta, Primer canvi, Darrer canvi, Extraordinari, Despeses). Totes les notes i alertes s'insereixen com a text, no HTML heretat. Mateixos POST ACL/CSRF i verificació ID+DNI. No s'ha recuperat l'edició directa del pagat original perquè és una projecció protegida.
- Addenda #2007/#2178: si l'estimació en cèntims indica excés, es mostra conservar per defecte amb acord, sol·licitar retorn total/parcial (import validat localment per a esborrany) o decidir més endavant explícitament. L'esborrany es reinicia amb canvi de destí/tipus; cap reserva, expedient, retorn ni pagament real. El futur comandament revalidarà amb #1986/#2178 i no usarà el valor del navegador com a autoritat. No crear una cua paral·lela. Confirmació encara deshabilitada.
- Pendent: evidència SIF de titularitat/cobertura i fons, regles de condicions aplicables i disponibilitat real, adaptació de l'executor acadèmic, PAY, correus i connexió comuna #2178. Inventari AL-011 continua PARCIAL, actualitzar en reconciliar base; no bloqueja aquest desenvolupament. No proves executades ni Actions ni merge ni desplegament.

## Increment 12/12/2026 · #2007, #2177 i #2178 · DRAFT / NO GO

Base d'inspecció d63c964. Referència codi-drive/intranet-actual/Intranet.php (realitzarCanviCurs_modalCanviCurs) i js/alumnes-mostrar-alumne.js. A intranet/ els dos POST de preparació consulten UC042 via SifInternalApiClient::viewStudentEconomics després de comprovar ID i DNI a WEB. Requereix la configuració interna signada existent i projecció FULL. El SIF registra la consulta auditada. Cap comandament econòmic.

- IntranetCourseChangeEconomicEvidence projecta només documents visibles amb línia o fact_rels d'aquesta matrícula i veïns immediats visibles de rectificació. No travessa la cadena completa. Mostra històriques, emissió abans del cobrament i IMPORT_ASSIGNAT per document de transaccions CONFIRMED. No usa el total del rebut, el resum de persona ni el saldo per deduir diners disponibles. Una factura pot ser compartida. Sense evidència o amb resposta restringida, revisió sense assumir zero. Límits de presentació de 100 documents i 300 assignacions, sense truncament silenciós.
- Avisos originals segons tipus i pagament WEB o gratuïtat, motiu obligatori a l'esborrany, import amb despeses i variació respecte a origen. FRACCIONAT, FRACCIO, IDPAG compartit i PERENNE són indicadors WEB. M/1 requereixen revisar l'aula del curs, X/C/0 no preveuen la mateixa baixa. Revisar aula oberta separadament. Sense consultar ni modificar altes Moodle. No determinar automàticament el nombre de canvis admesos.
- Pendent de validació fiscal segons #2177 per mateix preu amb canvi de nom i diners conservats. Pendent acreditar cobertura neta i titularitat, fraccions, fons i reserves comunes abans d'emetre, traspassar o retornar. No modifica UC071/072, PAY, correus, flags, AEAT ni QR. Confirmació desactivada.
- Sintaxi JS revisada amb node --check. Prova PHP preparada a intranet/tests/course-change-economic-evidence-no-db.php, pendent d'execució amb PHP 8.5. Pendent HTTP/BD, permisos, indisponibilitat, dues matrícules del mateix DNI, revisions fiscals, paritat visual i E2E. Sense Actions ni desplegament.

## 12/12/2026 · Execució privada a preu igual · #2007 / #2177

Base 12ddf22. Referència codi-drive/intranet-actual/Intranet.php, realitzarCanviCurs_modalCanviCurs, insertRegInscCanvi, updInscCanviCurs i baixa manual de Moodle. No s'invoca el GET ni el finalitzador antic que busca OBS i INSCRIT. Prioritat de migració individual. Implementat en branca, NO GO.

El POST existent de consulta del destí incorpora la previsualització signada de canvi i de bloqueig PAY. PAY_OPEN indica únicament absència del bloqueig de la font. Ni equivalència fiscal ni autorització. No s'envien identificadors de pagament, tokens, credencials o dades de Moodle al navegador.

IntranetEqualPriceCourseChange::execute encara no està registrat com a acció HTTP. Requereix POST, permisos de consulta i edició, CSRF, permís independent de revocació i un control intern de l’abast de compra i exclusió concurrent SIF mantingut fins al commit. Aquest últim control encara no té proveïdor connectat. No passar una funció que retorni sempre cert. La previsualització no és un bloqueig transaccional. Verificar l'ordre de bloquejos amb PAY i cobraments manuals abans de connectar. Sense activació de flags, SMTP, QR, AEAT o motor definitiu.

Primer subconjunt tècnic restringit per a validació, sense canviar la política comercial. CURS individual 0/1, tarifa positiva coincident i descompte coherent, sense despeses, cap import cobrat, sense factura ni fons, IDPAG positiu propi, cap baixa o duplicat. Casos pagats, facturats, gratuïts, fraccionats, promocions ambigües, tercers, certificats, deute, PACK i GRUP en revisió. No deduir que el canvi de nom manté necessàriament el tractament fiscal. PENDENT VALIDACIÓ FISCAL.

### Seqüència i recuperació

Migració proposada a intranet/database/migrations/2026_12_12_002007_course_change_web_dev.sql, exclusivament web_dev. Sense aplicar. Verificar índexs, InnoDB, idpag_sequence, columnes, valors per defecte i SQL estricte. No és una cua monetària. Clau única per origen, actor i empremta de petició verificats en reprendre. Repetir les mateixes dades amb el mateix actor. Un altre destí o una empremta diferent requereixen conciliació.

1. PAY_PENDING conserva el nou IDPAG reservat i el pla Moodle. Comprovar el bloqueig original amb el mateix actor i motiu COURSE_CHANGE si es perd la resposta. Si PAY ja ha bloquejat i WEB falla, el bloqueig persisteix. No reobrir automàticament ni donar un nou enllaç. Conciliar abans de reprendre si ha canviat l'estat.
2. Alta WEB en estat 0, origen C, baixa i destinació vinculades al registre dins la mateixa transacció. No s'inventa cap cobrament. MOODLE_PENDING reprèn només la baixa de curs i aula oberta identificades abans del canvi. Verificar la configuració privada INTRA_MOODLE_CURRENT_DEV_DATABASE i INTRA_MOODLE_OLD_DEV_DATABASE contra les BD DEV aïllades. Baixa manual limitada a una matrícula i un rol student de context curs. No esborra l'usuari. Revisar efectes en memòria cau i esdeveniments Moodle abans d'activar. L'alta de destí segueix pendent del circuit habitual de matrícula.
3. COMPLETE retorna l'ID de destí i, si hi ha pendent, navegació de Secretaria per UC106. La pàgina autenticada valida i genera l'accés sota demanda. No enviar aquesta URL interna a l'alumne. Pendent validar OTP i denegació de l'accés anterior, fins i tot amb sessions obertes. Sense correu automàtic.

Comprovat node --check i exercici SQL parcial amb SQLite sintètic de les dues escriptures WEB, commit i rollback. Prova intranet/tests/course-change-equal-price-no-db.php preparada. Pendent PHP 8.5, MySQL real, ACL, CSRF, doble clic, intent Redsys concurrent, errors després de cada commit, nou i antic Moodle, aula oberta, rols múltiples, paritat, conciliació amb #2179 i prova de punta a punta. Sense Actions manuals, merge o desplegament.

## Aclariment #2007 · 12/12/2026

Meriem confirma que el projecte no comprova ni reserva places automàticament. Es corregeix aquest requisit introduït per error a 3d3eab6. Es mantenen la comprovació de la convocatòria, els permisos, la detecció de duplicats i els controls econòmics del SIF. Sense canvi d’activació.

## 13/12/2026 · DEC-INTRA-CANVI-V9-20261213 · #2007 · PR #2112

Acord de Meriem per a INTRA DEV. Aplicar la v9 a Consulta alumne mantenint el mode transitori de #2177, les funcionalitats anteriors i la classe Template. Motiu operatiu: distingir origen, destí, imports, factures i correus en una revisió breu. Es descarten un carregador HTML paral·lel, refer el motor de saldos, duplicar la baixa o el circuit de devolucions i comprovar places automàticament. Referències de lectura: codi-drive/intranet-actual/Intranet.php, Template.php i la branca 73d265f2. Prioritat P1. Cap canvi a codi-drive ni a SIF.

### Implementació a intranet/

- Consulta alumne conserva botó, cicle de vida, consulta anterior de reserva, lectura de matrícula i avisos. Nous recursos public/js/alumnes-canvi-curs.js i public/css/alumnes-canvi-curs.css. Només public/ és DocumentRoot.
- course_change_preview comparteix POST JSON, edició, sessió i CSRF. El servidor rellegeix matrícula i convocatòria, tarifa, import anterior, pagaments i despeses. Rebutja imports incoherents i ajustos sense motiu. Els imports i la tria de devolució són un esborrany sense persistència. WEB és projecció. SIF és l’única autoritat. Desglossament orientatiu només per a factura individual inequívoca conciliada en import. Històriques, múltiples, adjacents i imports insuficients requereixen revisió. El PDF reutilitza el controlador autenticat UC042 amb el seu flag, només per a documents visibles i directes. No es fabrica cap document.
- Template.php carrega set fitxers privats a templates/secretaria/canvi-curs/. CanviCursMail separa confirmació i avís a tutoria d’origen per estats M/1 fins a 15 dies després del final. Correu de mostra en iframe aïllat, sense URL operativa. Els esborranys no es poden encuar. No es reenvia la via antiga si gestiona el canvi el SIF.
- Revisió concurrent a #2113 e0d4b458 (baixa i signatura), #2179 ac140761 (fraccionament) i #2181 007ee044 (Gestió). Reconciliar a la integració els punts comuns de consulta.php, pàgina i JS, Template.php i registre. Cap còpia dels seus escriptors ni dels altres modals.
- DRAFT / NO GO. Es conserva el bloqueig NOT_AUTHORIZED i l’executor privat anterior. No hi ha guard de compra/concurrència SIF connectat ni confirmació pública. Pendents els efectes reals d’alta/baixa i Moodle, IDPAG i URL verificada per al correu, emissió R/F1 i projecció, consentiment i fraccions, petició de devolució autoritzada i avisos postcommit deduplicats. No es canvien flags, migracions, AEAT, QR ni saldos. PENDENT VALIDACIÓ FISCAL. Sense Actions, merge ni desplegament.

### Evidència

PASS local node --check dels tres JS i execució a Qt WebEngine del mòdul amb tests/course-change-v9-dom.js en document sintètic sense xarxa. Cobreix canvi de destí fora d’ordre, text escapat, 30 € pagats, 15 € de despeses, 65 € pendents, acord, ajust i revisió breu. No acredita integració HTTP.

Pendents PHP 8.5 (lint, tests/canvi-curs-plantilles.php, course-change-v9-no-db.php, course-change-economic-evidence-no-db.php i course-change-equal-price-no-db.php), MySQL, tutories reals, navegador amb sessió, ACL/CSRF, PAY, Moodle, prova PDF i comprovació amb els altres modals. No hi ha PHP CLI a l’entorn de treball.

## 13/12/2026 · #2007 · Conciliació amb #2179 i #2181

El modal consumeix IntranetEnrollmentRefundSummary::read de #2179 (ac140761), que delega a PendingRefundInbox de #2181 (e6b5db39). Dependència opcional pendent d’integració conjunta. No copiar els lectors ni obrir permisos. Si falten les classes, la sessió, els flags o l’autorització, no es pressuposa una llista buida. La previsió d’excés queda marcada com a no verificada i la confirmació segueix bloquejada.

Només es mostren referència, estat i imports atribuïts a la matrícula exacta. Els expedients oberts, els imports reservats, els retorns confirmats i les atribucions compartides demanen conciliació abans de generar noves previsions. Cap alta ni escriptura de devolucions. La revisió comprova de nou la versió de les dades WEB, SIF i devolucions. El resum SHA-256 detecta canvis, però no substitueix ni el bloqueig transaccional ni l’autorització de compra.

PASS node --check i DOM sintètic Qt WebEngine amb canvi ràpid de destí, fraccionament, ajust, correu aïllat i expedient obert. Pendent PHP 8.5 (course-change-refunds-no-db.php), sessió real i prova de les tres branques integrades. Continua DRAFT / NO GO segons #2177.

## 14/12/2026 · #2007 · Reentrada a un canvi ja iniciat

La consulta llegeix la fase existent de web_dev.intra_course_change_2007 amb identificació de la matrícula i comprovació interna del DNI i IDPAG. No retorna identificadors de pagament, actor ni dades de Moodle. Si falta la migració, es mostra l’avís de consulta limitada. PAY_PENDING no acredita per si sol un bloqueig efectiu. MOODLE_PENDING indica que WEB ja ha confirmat el trasllat i impedeix començar un altre canvi tant a origen com a destí. COMPLETE es mostra a origen. La matrícula nova torna a ser consultable normalment. Les discrepàncies queden en revisió.

L’executor privat comprova també el canvi predecessor, la fase i les identitats abans de reprendre Moodle o mostrar l’accés intern de Secretaria. Cap reintent automàtic de PAY. Cap canvi a #2113, #2179 ni #2181. Es mantenen els límits de #2177.

PASS local node --check i Qt WebEngine amb les cinc situacions de consulta. Pendent php intranet/tests/course-change-progress-no-db.php, MySQL i simulació real de pèrdua de resposta PAY/Moodle. No s’ha activat la confirmació ni desplegat.

### 14/12/2026 · Coordinació amb baixa #2113

El modal consulta el registre de baixes quan existeix a WEB. L’executor privat comparteix la clau GET_LOCK de #2113 (bf534a3a), manté el bloqueig entre commits i comprova també el destí abans de reprendre Moodle. Si hi ha baixa o contenció, no continua. La preconsulta i l’execució exclouen els models USOC, GENERAT 1/2, fraccions i antecedents de pagament del cas individual sense cobraments.

Pendent de prova conjunta a MySQL amb dues connexions i de lectura recíproca dels canvis pendents des de baixa després d’una interrupció. El bloqueig WEB no cobreix SIF. Es manté la confirmació desactivada. Cap migració de #2113 ni activació de serveis.

### 14/12/2026 · Cobraments directes i destinataris

Quan WEB indica zero pagat, es consulta readEnrollmentDirectChargeMethods per la inscripció seleccionada. Si hi ha cobrament directe, el modal atura el càlcul i el servidor rebutja la previsualització. Una resposta buida no certifica absència de fons. Sense resposta, només es mostren imports orientatius. La revisió inclou l’estat de la consulta i no exposa mètodes ni identificadors nous.

L’executor privat torna a consultar cobraments i devolucions abans de reservar IDPAG, abans de bloquejar PAY i després del bloqueig. Sense lectura de #2179 i #2181 no pot executar. La consulta d’estat PAY continua disponible independentment de l’activació de devolucions. Aquestes lectures no substitueixen el bloqueig transaccional SIF. No s’han activat permisos ni enviaments.

Corregida la inversió de la casella de correu de l’alumne en preparar Template.php. Validació local amb PHP 8.5.13 WASM, set scripts independents sense BD i DOM Qt WebEngine. Pendent validar transport signat, MySQL concurrent, SMTP i circuit integrat.

### 14/12/2026 · Atribució i historial de fraccionaments

Connexió opcional amb #2179 ac140761. Quan existeix el lector, es reutilitza methodEvidence per matrícula. Si hi ha atribució en revisió o un cobrament atribuït amb WEB a zero, s’atura la previsualització. Un error de transport deixa imports orientatius i impedeix l’execució privada. Amb permisos d’edició, atribució sense incidències, matrícula individual i INTRA_COURSE_TERMS_DEV actiu, es mostren fins a cinc gestions com a text. Sense els fitxers compartits es conserva el circuit anterior. No es copia cap classe de #2179.

Diverses factures exclusives cobrades i conciliades, sense rectificacions, històriques ni factura prèvia, es mostren agrupades i amb el detall per document. Amb diferència de preu es manté revisió de línies. El resum no autoritza emissió ni traspàs. Pendent validar latència de les consultes signades i concurrència. #2113 3c24e027 conserva el bloqueig de baixa, sense lectura recíproca de canvis interromputs. #2181 b1fdb86b i #2071 1dee0610 sense nova integració.

PASS PHP 8.5.13 WASM, vuit scripts sense BD, inclòs el format real de l’historial #2179. DOM amb Qt WebEngine, dues fraccions, desquadrament, atribució en revisió i text escapat. Sense prova HTTP/MySQL, activació o desplegament.


## 15/12/2026 — Origen X per anul·lació de curs, #2178/#2181/#2182

DRAFT / NO GO. Increment de lectura: Consulta alumne → Informació ofereix l'accés al mateix modal V9 encara que la icona original de canvi estigui deshabilitada. Un origen X amb un únic expedient individual obert, reserva positiva i sense retorn autoritzat/confirmat ni operació incompatible és només candidat a comparació de tarifes. Mateix catàleg i política de tarifes; mateix preu, més car o més barat. L'import de reserva no és disponibilitat, i no es calcula pendent/excés a partir de PAGAMENT ni de la reserva. El resum #2179 no acredita l'origen d'anul·lació massiva, l'autorització de canvi, la versió de l'expedient o els lots. La previsualització executiva POST per X retorna 409. No s'ha modificat el circuit acadèmic, PAY, Moodle, SIF ni els controls d'activació.

### Contracte conjunt pendent (no és una API implementada)

- #2181 ha d'acreditar en servidor l'expedient original, la matrícula i edició anul·lada, actor/permís de gestió, decisió explícita de canvi, versió, lots/arrels exactes, consentiment i exclusió de devolucions/altres disposicions. No usar el text de l'etiqueta ni el DNI com a prova de titularitat; no crear un segon expedient. Els estats conceptuals canvi pendent, canvi en tramitació, canvi conciliat i incidència s'han d'incorporar al model canònic de #2181, no a una taula paral·lela de #2112.
- Sota els mateixos locks i transacció SIF, #2181 ha de convertir la reserva pròpia en consum autoritzat exclusiu de l'operació de canvi, i #2182 ha de revalidar origen, protecció, import i procedència, i transferir amb EnrollmentFundTransferService i la projecció postcommit. No alliberar la reserva abans de la transacció ni usar el guard ordinari per saltar-la. Idempotència per expedient + operació + destí i manifest; replay del mateix resultat, conflicte per payload diferent.
- Reutilitzar l'alta acadèmica de destí del circuit de canvi: no reactivar origen X, no tornar-lo a donar de baixa ni reescriure DATA_BAIXA, QUI_BAIXA o MOTIU_BAIXA; conservar X com a antecedent i vincular la nova matrícula. Revisar PAY revocat i campus d'origen sense repetir efectes; alta de destí i avisos només quan correspongui. Cap CHARGE fictici. PAGAMENT d'origen només disminueix per import transferit/retornat confirmat amb projecció absoluta i CAS.
- Comparar preu original i nou per tarifa/descomptes existents, i separat d'això calcular diners efectivament aplicables, pendent de cobrament i excés a partir dels fons verificats. Mateix preu no implica pagament complet; més car, pendent només per diferència real; més barat, gestionar excés pel mateix expedient, amb acord vàlid, devolució o decisió pendent segons #2177. No consumir fons d'altres lots ni duplicar reserves. El tractament de l'excés depèn del consentiment i de la cobertura fiscal.
- #2177: sense factura no inventar R; mateix preu amb factura SIF, conservar la relació quan fiscalment validat (descripció incorrecta en revisió); facturació afectada i preu diferent, R sobre cobertura neta i F1 de destí pel circuit autoritzat, amb revisió de rectificatives existents, fraccions i històric. Fiscalitat independent. Sense motor de saldos, AEAT/QR ni emissor nou.
- Només tancar l'expedient quan el moviment econòmic i la projecció WEB estiguin conciliats, el destí vinculat i no quedi import pendent de decidir/retornar; si parcial, conservar el residual al mateix expedient. Fallada postcommit: recuperar el manifest/ACK, no repetir la transferència. Fallada abans del commit: reserva intacta. No tocar el controlador Estat dels cursos.

Acceptació pendent: X originada en anul·lació massiva acreditada, casos de preu igual/superior/inferior, parcial i pagador tercer, múltiples lots i factures, doble clic/replay, concurrència amb devolució/traspàs, errors PAY/Moodle, rollback abans de commit i recuperació postcommit, conciliació i tancament parcial/total, ACL/CSRF i PHP 8.5/MySQL/HTTP. Prova sense BD ampliada; no executada en aquesta intervenció. Sense merge, desplegament, migracions, flags ni Actions manuals.


## 17/12/2026 — Consumidor privat de fons compartits (#2112)

- `TransitionalCourseChangeFunds::transferApproved` delega el traspàs ordinari a `TransitionalEnrollmentFundTransferGuard::transferBatchAndPrepareProjectionInTransaction` (#2182 @18e97896), amb els lots/arrels exactes, la clau idempotent i el baseline durable originals de l'operació aprovada. Reutilitza `PendingRefundCourseChange::split` (#2181 @b928d8e8). Cap COMMIT propi, cap escriptor fiscal, ni projecte PAGAMENT manual. El propietari ha de recuperar el journal del projector abans de donar el canvi per completat.
- Àmbit del primer adaptador: cobrament positiu, destí nou sense diners, traspàs complet no acotat fiscalment, sense despeses ni reserva d'excés. Si hi ha excés amb acord, es manté al destí segons #2177. Preu igual/superior/inferior no autoritza la fiscalitat: cal resolució independent i que no sigui necessari el writer acotat a factura. No s'ha modificat la política fiscal. El camí existent impagat es manté intacte.
- `massCancellationPlan` consumeix les reserves agregades FAC044, l'evidència #2182 i l'expedient/versió/lot propi aportats pel propietari FAC044; delega a `TransitionalMassCancellationFundPlan::resolution`. Retorna exclusivament REVIEW; no allibera ni consumeix la reserva, no crea expedient nou. Origen X no és prova d'anul·lació massiva.
- Següent connexió concreta amb #2181: mètode propietari que rellegeixi expedient canònic, versió, concessió, lots i consentiment sota FLOW, i consumeixi només la reserva pròpia seleccionada en la mateixa transacció que el traspàs i PREPARE; preservar reserves alienes i romanent pendent, validar la postcondició compartida #2182. No utilitzar transition/retain per alliberar abans del traspàs.
- Pendent: font independent #2179; event i aprovació durable del propietari; bloqueig transversal WEB/PAY/INTRA/SIF i CURS; connexió efectiva amb alta del destí, bloqueig PAY, escriptor acotat quan correspongui, reserva d'excés, recuperació postcommit i ACK, estat acadèmic/Moodle i notificacions. No exposar cap confirmació mentre faltin aquests gates. No duplicar aquests serveis.
- Commits 8ff7bccf i cc0052d7. PASS PHP CLI 8.4.24, 28/28 comprovacions de la frontera pura en runner aïllat: test íntegre contrastat Git hash-object 88c556b5; mètodes originals `approvedTransfer` (3442/1483348265 FNV-1a), `uuid` (166/2389874957) i FAC044 `split` (1263/3929109355) extrets exactes. Lint dels blocs i test PASS. No classe completa, escriptura de lots, reserva pròpia, projecció real, PHP8.5, MySQL8, HTTP, E2E o concurrència executats.
- **DRAFT / NO GO.** Les dependències són en branques separades. Sense activar flags, merge, migracions, Actions, desplegament, saldos comercials, CHARGE/REFUND ficticis, rectificatives automàtiques o AEAT.


### 17/12 · Recuperació del canvi econòmic amb resposta perduda

- 2139bf1d: `inspectCommittedTransfer` exigeix l'event aprovat original, els locks CURS/FLOW/WEB del propietari i l'anchor existent; reutilitza el replay del guard #2182, que contrasta el manifest/CONSUMES i PREPARE original. Sense anchor o journal: REVIEW, mai nou dèbit. No invoca reserveDirect, ni recrea el cas d'excés. Retorna només PROJECTION_PENDING o MONETARY_ACKNOWLEDGED, no finalització acadèmica ni conciliació de l'expedient.
- `recoverCommittedProjection` delega a recover #2182 en sessions dedicades noves, amb pla canònic verificat i fence transversal real del propietari; exigeix ACK. No nou projector, cua o escriptura de PAGAMENT. L'event durable i el propietari de les connexions encara no estan connectats; el caller haurà de reconciliar el cas FAC044 i finalitzar acadèmicament després d'ACK.
- ffe73117: PASS 9/9 comprovacions noves en PHP CLI 8.4.24 aïllat, fixture de partició 50/40/10 i blocs originals contrastats FNV-1a: assertRecoveryPlan 906/2042276548, plan/canonical/normalizeStored 4844/761587982, helpers 348/3303880627, bloc de regressions 1918/936683392. Lint dels blocs i runner PASS. No classe completa, suite global, replay real, SQL/MySQL8, PHP8.5, HTTP ni concurrència executats en aquest increment.
- #2181 @9bf65469 té settlement REFUND i reentrada UC028, no consum propi TRANSFER; #2182 @18e97896 manté writer acotat REVIEW; #2179 @0ea7b8dd necessita font independent. No implementar un consum alternatiu. Es manté DRAFT / NO GO, V9, flags OFF, sense merge, migració o desplegament.


### 17/12 · Autorització durable i destí de canvi ordinari

- a6666349: `TransitionalCourseChangeEventBinding::record` reutilitza `CourseChangeRepository`, `course_change_event`, `course_change_enrollment_lock` i `course_change_phase_event`; no nova taula, nou ledger, ni crida al planner definitiu. Desa digest canònic de l'aprovació privada, identitat, edicions i destí ja preparat, amb marca TRANSITIONAL_2007 i estat existent ECONOMIC_PENDING. No persisteix el payload privat de titularitat ni crea una factura o un moviment. Alta i vinculació del destí dins savepoint, reintent amb clau original. Els punts d'entrada definitius econòmic/fiscal/acadèmic rebutgen explícitament aquesta marca.
- d5408f90: rellegeix les dues fases CONFIRMATION/EVENT i rebutja moviments definitius; les tres entrades ordinàries de `TransitionalCourseChangeFunds` exigeixen l'event original, revaliden IDPAG, edicions, matrícula i preu de destí, i mateix DNI només com a identitat acadèmica, mai com a titularitat econòmica. A la recuperació la comprovació dels imports WEB correspon al projector #2182. No es pot substituir l'event o el destí per una previsualització.
- Àmbit acotat: només fiscal_action NONE acreditat independentment i sense writer acotat a factura; no és nova regla fiscal ni deducció per mateix preu. Els casos de R/F1, anul·lació massiva i titularitat ambigua no s'autoritzen aquí. L'origen X queda per al circuit específic FAC044. L'event continua ECONOMIC_PENDING fins a la futura finalització propietària després de l'ACK. No registrar l'event amb un payload HTTP.
- 399fbe1c: PHP CLI 8.4.24 PASS 38/38 asserts del contracte pur de digest i assertRow; fitxer de proves íntegre amb Git hash-object 4e1cb5657d13073b70df129b71e9943ccac1772a, blocs originals contrastats FNV-1a 753/31769446 i 3281/2589708472. Lint dels blocs i fitxer de prova PASS. No classe completa ni PDO real (CLI sense drivers), persistència, savepoints, bloquejos, PHP8.5, MySQL8 o HTTP E2E executats.
- Pendent: propietari servidor que proporcioni autorització independent i relectura durable, alta provisional del destí i bloqueig PAY/OTP/intents, alliberament legítim de l'obligació comercial, adopció de fonts #2179 @bac07282 (UC090 directe i consentiment independent), consum de reserva pròpia TRANSFER #2181 @9bf65469 i fence transversal #2182 @18e97896; després finalització econòmica/acadèmica/avisos. No assumir que l'autorització independent existeix només pel nou registre. Sense migració nova, merge, desplegament o flags; DRAFT / NO GO.


### 17/12 · Connexió PAY, Redsys i acreditació de titularitat independent

- 2f33234f: `TransitionalCourseChangePaymentGate` rellegeix el bloqueig CURS original amb motiu COURSE_CHANGE, matrícula, IDPAG i operador exactes; rebutja revocació aliena o ambigua. Reutilitza `RedsysPaymentIntentRepository::findUnnotifiedBySource/ByIdpag` amb bloqueig i exclusió només de retirades verificades, també per USOC_ALUMNE, i rebutja qualsevol intent preexistent al destí per un nou efecte. No considera un CANCELLED sense resultat bancari com un cobrament descartat. No modifica ni retira intents, no crea cap nou bloqueig persistent.
- da527582: els tres accessos ordinaris exigeixen `CourseTermsFundEvidence::ownershipProvider` de #2179 amb `ownership_receipt_approval`, consentiment de destí separat i protecció independent; sense fallback a perfil pagador, DNI, OTP o lector de titularitat no canònic. Construeixen el mateix `TransitionalEnrollmentCommercialEvidence` de #2182. Dependència #2179 @af537cb3 amb nou journal de certificats UC090; no s'importen classes en aquesta branca ni s'aprova cap titular automàticament.
- 5240c436: inspecció conserva el scope de l'aprovació; callback de recover #2182 rellegeix event i aprovació original sota transaccions, contrasta pla i torna a exigir el gate PAY abans de qualsevol projecció nova. Si ACK ja existeix, el projector pot retornar sense escriptura; no és autorització de finalització acadèmica. L'entrada de nou dèbit rebutja un anchor existent i deriva a inspecció/recuperació.
- ad1b9ec4: PASS real 45/45 comprovacions PHP CLI 8.4.24 aïllades, bloc de tres mètodes purs del gate (1881 bytes, FNV-1a 875315698) i digest UC071 (753 bytes, FNV-1a 31769446), fitxer de prova amb Git hash-object 4835ccc4f3d0affd4b40849ca26e1ed2f4d7bbc5 coincident amb blob GitHub. Lint dels blocs i test PASS. No classe completa ni PDO real, SQL, Redsys, OTP, PHP8.5, concurrència o HTTP executats.
- Límits: la prova privada transversal encara necessita productor real que acrediti exclusió de callbacks tardans, transferència/banc/manual i sessions OTP, i destí provisional no cobrable. El gate consumeix aquesta prova, no la fabrica. El bloqueig original existeix via PaymentLinkSourceBlockService però la nova orquestració no executa encara aquesta fase. L'alta provisional WEB de pagats no s'ha implementat: no publicar una matrícula activa abans de protegir-la de tots els canals. Pendent alliberament legítim de l'obligació comercial, autorització fiscal acotada i consum de reserva pròpia de #2181 @9bf65469 / #2182 @18e97896. No migracions, flags, merge ni desplegament; V9 i mode transitori, DRAFT / NO GO.


### 17/12 · Propietari transaccional del canvi econòmic ordinari

- cf7e4021: `TransitionalCourseChangeOwner::run` és el propietari privat de la fase econòmica amb destí prèviament preparat. Reutilitza `TransactionRunner`, UC071, el consumidor #2007, FAC044 i el projector #2182. En un NEW, el registre de l'event, el traspàs (amb reserva d'excés si correspon) i PREPARE comparteixen la mateixa transacció SIF. Només retorna PROJECTION_PENDING després del commit confirmat. WEB és de lectura bloquejada i es tanca amb rollback; cap escriptura de PAGAMENT ni fase acadèmica.
- NEW exigeix absència d'event i d'anchor, RECOVER exigeix tots dos. Qualsevol combinació parcial o clau ja usada per a un NEW és REVIEW. RECOVER inspecciona el batch i journal existents, sense autoritzar una nova disposició. La resposta perduda o qualsevol error de commit/neteja obliga a reconciliar la clau original i descartar les sessions, no a repetir l'escriptura. La clau no substitueix la relectura de l'autorització independent.
- Sessions DEV estrictes no persistents; ordena les matrícules i reutilitza els noms de bloqueig SIF.CURS, sif:uc014:course i intra-cancel-2008, adquisició sense espera i alliberament invers. Contrasta identitats de connexió i possessió dels locks abans d'efectes i abans de commit. Els locks no substitueixen el fence transversal de tots els canals. El lector original i els proveïdors són privats, no es poden construir a partir del navegador ni simular l'acreditació.
- Validació real local PHP CLI 8.4.24: lint dels dos fitxers complets PASS i 24/24 asserts sobre lockPlan i assertDisposition (matriu de NEW/RECOVER i identitats parcials/absents, ordre i àmbits). Blobs GitHub coincidents amb fitxers locals: c95414d4ff1063d6b153ba7a635f21f81844b3f9 i c2d1551a20859e388fe671d10497a56db8724d54. No s'ha executat run amb PDO/MySQL real o simulat, ni transaccions, rollback, resposta perduda real, HTTP o PHP8.5 en aquest increment.
- #2179 @09e5466f incorpora productor de certificat; resta pendent la font de consentiment i la composició privada real. #2181 @9bf65469 i #2182 @18e97896 continuen sense consum de reserva pròpia TRANSFER. Encara no es fa alta provisional WEB, bloqueig original efectiu des d'aquest coordinador, alliberament legítim de l'obligació comercial, ni finalització acadèmica: requereixen productor durable d'aprovació i fence transversal real que protegeixi el destí abans de publicar-lo i fins a ACK. No hi ha nou writer ni nova regla fiscal. DRAFT / NO GO, V9 i mode transitori, cap flag, migració, merge o desplegament.


### 17/12 · Preparació WEB del canvi pagat i revocació original

- 14c0e1cb: `IntranetPaidCourseChangePreparation` reutilitza `LegacyConnexioWeb::reserveIdPag()`, ACL/CSRF de Consulta alumne, mutex WEB intra-cancel-2008 i el journal existent `intra_course_change_2007`. Migració candidata WEB DEV additiva (PAID_PREPARED, PAID_PAY_BLOCKED i paid_preparation), **no aplicada**. Registra la intenció i reserva el nou IDPAG sense inserir matrícula, tocar PAGAMENT/estat acadèmic, publicar enllaç ni fer moviments. Relectura d'autorització privada independent, edicions, origen, preu, import i fotografia WEB bloquejada. El digest no emmagatzema DNI ni notes. Reintents conserven la reserva original; una seqüència gastada per rollback no es reutilitza.
- `blockPrepared` és el següent pas privat explícit. Delega a `SifPaymentLinkAdminService::blockOriginalCourseLink(..., COURSE_CHANGE)` i registra PAID_PAY_BLOCKED només després de resposta confirmada i revalidació WEB. No fa HTTP amb una transacció WEB de files oberta. Si es perd la resposta, conserva PAID_PREPARED i es pot reconciliar/reutilitzar la revocació original; mai reobre l'enllaç. Exigeix un propietari real de l'exclusió transversal que mantingui el fence durant la crida remota; no s'ha construït aquest proveïdor ni cridat PAY en viu. El proveïdor no pot mantenir en una altra sessió els mateixos locks que el servei de revocació necessita adquirir.
- 01266c79 / e3c2363f: la reserva IDPAG queda vinculada al hash del checkpoint i al JSON del journal, es comprova la possessió del mutex i una única invocació del callback de fence. El lector de progrés i la V9 mostren els dos estats amb text diferenciat, només consulta; els canvis impagats continuen en el recorregut original. No es canvien decisions de preu, places o fiscalitat.
- Validació local real PHP CLI 8.4.24: 35/35 asserts de preparació, sobre els blocs purs exactes (4433 bytes, FNV-1a 134949043), test íntegre blob becf2d086c9593116e1ce2b256b00819afb9d157; 26/26 comprovacions de progrés (8 noves i 18 regressions) sobre classe i test complets, blobs 9881d7bc0a59dfdfc6ef5279fae5c0932891db29 i 028dac970899176080a1003de97bff07dee7856c. Lint dels blocs i fitxers executats PASS. No classe de preparació completa, mysqli/MySQL8, migració, PHP8.5, JS navegador, revocació real ni proves E2E executades.
- Àmbit: CURS ordinari pagat amb fiscal_action NONE acreditat independentment. La preparació no acredita la titularitat, no allibera l'obligació comercial i no substitueix #2179/#2182. Pendent publicar destí amb una exclusió durable que cobreixi tots els canals fins a ACK, relectura de l'autorització final, i connexió recíproca amb #2113 (baixes han de rebutjar el journal de canvi pagat pendent sota el mutex compartit; actual branca #2113 no acredita aquesta comprovació). Consum propi TRANSFER encara pendent a #2181 @6b8fbf96 i #2182 @18e97896; #2179 @2a925034 manté productor de certificat, consentiment independent pendent de connexió. DRAFT / NO GO, sense activar funcionalitats ni flags, merge, migració o desplegament.
