# Consulta informació de l’alumne (AL-002) — contrast 22/12/2026

**Abast exclusiu:** modal d'una matrícula seleccionada, no cercador, llista, fitxa general, baixa, canvi de curs, gestió de diners, pagador ni PAY.
Base revisada: `main` `88f586b04f262d1b089a5c28937a864c8fb9f01a` (#2226). La #2208 és draft oberta, head `8d3d91e2aa780517e50194065d06de1787e2e4e3`, base original `10a4802b6bc063ffb198e9cda31eddd5d6757362`, 47 fitxers, 11 commits i 289 commits de main no incorporats. No fusionar-la en bloc: toca SIF, PAY, pagador, editors, rutes i altres apartats ja evolucionats a main.
La maqueta lliurada `Info-alumne-dev-v3.html` és una simulació (dades fictícies); apartats Curs, Dades personals, Inscripció i Pagament. No prova equivalències ni autoritza saldos disponibles.

## Fonts i límits

- Original immutable: `original/intranet/Intranet.php` 300–343 (SELECTs), 6500–6700 (estats i accions), 6917–7450 (lectura/render), 7459–7515 (desament), 9875–10265 (certificació), 1042–1044 (UPDATE canvi/baixa; línies inicials del fitxer).
- Original AJAX `mostraModalConsultaInformacio.php`, `guardarDadesPersonals_ConsultaInformacio.php`, `guardarDadesPagament_ConsultaInformacio.php`, `guardarEnviarDadesPagament_ConsultaInformacio.php`; JS `original/intranet/js/alumnes-mostrar-alumne.js` (1042–1052 enllaços, 1111–1290 validacions, 2518 validInsc).
- DDL versionat `web/database/bootstrap/web_dev_2026-10-10.sql`, taules inscripcions (749–800, MyISAM), curs (281–309), aula (99–), jornades (849–), honoraris, rel_cuho, personal, perfils i perfils_list. No és inspecció de BD real. Migracions candidates UC087 (2026_10_24_uc087_student_document_type.sql), #2063 (2026_11_28_uc017_uc018_postal_address.sql) no acrediten execució.
- Main: `intranet/app/IntranetEnrollmentAcademicReader.php`, `IntranetEnrollmentPaymentReader.php`, `IntranetStudentPersonalEditor.php`, `IntranetAcademicIdentityProjection.php`, `IntranetStudentIdentityEditor.php`, `IntranetEnrollmentCourseNavigation.php`, `app/ajax/alumnes/consulta.php`, `public/js/alumnes-mostrar-alumne.js`, `CourseDetailReader.php`, `app/pages/curs-mostrar-curs.php`.
- Decisions: DEC-INTRA-2023-IDENTITAT-ACADEMICA-HISTORICA-2026-12-20-01; DEC-INTRA-CONSULTA-2206-INTEGRACIO-2026-12-20-01; DEC-INTRA-2008-20261213; DEC-INTRA-BAIXES-INTEGRACIO-2211-2026-12-21-01; DEC-INTRA-INVENTARI-2026-11-27-01. No s'incorporen equivalències ni mandats nous.
- Autorització expressa de la responsable 22/12: «Sí, autoritzo únicament aquesta connexió mínima del modal» al lector compartit amb previsualització de baixa. No autoritza reescriure altres accions.

## Inventari camp a camp

Llegenda: **M** main preservat; **C** correcció en aquesta branca; **D** dependència pendent (no reactivar escriptura antiga); **N** no consta font original fiable. Tots els valors són de la matrícula seleccionada; no del perfil més recent. Les dades numèriques d'identificació/quantitat no són enumeracions.

| Apartat / etiqueta original o maqueta | Columna/font i tipus del bootstrap | Original | Main 88f586b / candidata |
|---|---|---|---|
| ID (ocult original) | inscripcions.ID int | ID del modal i desament | M scope ID + DNI; C SQL comparació exacta i relectura; no és IDPAG |
| Codi curs | ANY int, CURS varchar(10), MES varchar(2), Grup varchar(1) | ANY+CURS+MES+Grup | M composició, C aula explícita; no canviar ordre ni completar grup |
| Nom curs (títol) | curs.NOM_CURS, jornades.TITOL | buscarInfoCursHono; jornada activa fallback | C edició per ID i 3 claus; sense tutor no desapareix; no triar fila arbitrària |
| Hores | curs.HORES int / jornades.HORES smallint | durada | M valor font; no inventar 30 |
| Dates inici/fi | curs.DATAI/DATAF date / jornades | dates format local | M dates separades visualment amb guió; no substituir DATA_INSC |
| Estat temporal | DATAI/DATAF, DATEDIFF | dies fins/des de inici/fi | M timing; no confondre amb ESTAT WEB |
| Estat edició (maqueta) | curs.ESTAT varchar(1), comentari DDL | no camp explícit al modal original | C estat real: 0 Anul·lat, 1 Actiu, T Tancat, P Pendent, I Intensiu; jornada sense equivalència |
| GTAF | aula.GTAF_AULA, curs.CURS_ESCOLAR, perfils_list.NCURT via codi/curs_escolar/codi_gtaf; jornades.GTAF | acrònim, curs escolar, perfils concatenats | M; C aula exacta, no substituir GTAF_AULA per GTAF global; si manca no suposar |
| Tutor/a | curs.ID_AULA→aula.ID_CUHO→rel_cuho→honoraris.DNI_TUTOR→personal.NOM/COGNOMS, h.PERFIL=tutor | primer resultat legacy | C noms vinculats diferenciats; sense tutor no inventar |
| Inscripcions | COUNT inscripcions ANY/MES/CURS/Grup, INSC CURS 0 o 1 | recompte que inclou no inscrits | M; no convertir a places, no comptar X/C/D/M; no és total de pagaments |
| Tipus inscripció (maqueta) | TIPUS_INSC varchar(1) | SELECT, distingit a la llista; controla enllaç | C I individual/R regal/P pack/G grup [codi]; no és classificació fiscal ni titularitat |
| Nom | NOM varchar(50) | visible, editable | M lectura/editor limitat |
| Cognoms | COGNOMS varchar(50) | visible, editable | M |
| DNI/document | DNI varchar(10) bootstrap, UC087 amplia | visible, editable GET original | M referència històrica; correcció acadèmica separada #2023; no substituir ID/DNI del scope |
| Tipus de document (maqueta) | TIPUS_DOCUMENT varchar(24) nullable UC087 | no original | C només columna existent; cap inferència pel patró DNI |
| País emissor (maqueta) | PAIS_EMISSOR_DOCUMENT char(2) nullable UC087 | no original | C codi literal si consta; no equivalència domicili |
| Correu | CORREU varchar(80) | visible, editable GET | M referència WEB i correcció acadèmica #2023 separada; no reassignar OTP |
| Telèfon | TELEFON int | visible, editable | M valor registrat; no reconstruir prefix ni zeros perduts |
| Adreça | ADRECA varchar(100) nullable | visible, editable | M |
| Codi postal | Codi_Postal varchar(8), candidata #2063 varchar(50) | visible, editable | M literal, editor encara límit legacy 8; D responsable #2023 per extensió validació |
| Població | Poblacio varchar(50), candidata #2063 varchar(150) | visible, editable | M literal, D límit editor compartit |
| Província (maqueta) | no columna directa inscripcions al DDL contrastat | absent | N; no deduir de CP/població ni del país, cal font oficial/relació inequívoca |
| País (domicili, maqueta) | PAIS_DOMICILI char(2) nullable #2063 | absent | C només columna existent; no posar ES per defecte |
| Treballa a | PERFIL varchar(255) | visible, editable | M literal; no confondre amb perfils acreditats del curs |
| Titulació | Titulacio varchar(255) | visible, editable | M literal |
| Data inscripció | DATA_INSC datetime NOT NULL | visible, editable GET | M lectura amb hora; D no reescriure data d'origen que ordena fitxa i traça |
| Inscripció | INSC CURS varchar(1), default 0 | modal codi; llistat textual | C 0 No inscrit / 1 Inscrit / X Baixa / C Canvi / D Duplicat / M Morós, codi preservat |
| Aula oberta | PERENNE varchar(1), default X | codi, procés pujada 0→1 només INSC CURS=1 | C 0 pendent pujada, 1 pujat, X estat inicial o canvi/baixa; no acredita accés efectiu Moodle |
| Inscripció mailing | INSC_MAILING varchar(1), default 0 | codi; 1 activa text casella marcada | C 1 casella marcada, 0 no consta marcat; altres codis no interpretats; D no modificar consentiment |
| Certificat | CERTIFICAT varchar(50) nullable | codi/text original; opcions PUJAT, NO TROBAT, DIGITAL, ESTUDIANT, DEMANAT, ALTA, GTAF; històric no aprovat, PAPER, buit/NULL | M literal sense equivalència inventada; D canvi per autoritat acadèmica propietària i sense alterar certificats emesos |
| Generat | GENERAT int default 0 | codi 0/1/2 i validació numèrica | C text i codi; veure apartat específic; no setter |
| Observacions certificat | OBS CERT varchar(150) nullable | notes i marques de tipus/data PDF | M literal, editor append-only de notes; D correcció d'emissió pròpia; no substituir historial |
| Observacions | OBSERVACIONS longtext | seguiment, també tècnic | M literal, editor CAS protegeix marcadors coneguts; D separació notes humanes/auditoria durable proposta #2208 pendent propietari |
| Comentaris | COMENTARIS longtext | visible, editable | M literal, CAS; D auditar semàntica de marcadors amb propietari |
| Data baixa | DATA_BAIXA datetime nullable | visible, editable GET | M lectura data/hora; no confondre data de canvi C amb nova baixa |
| Motiu baixa | MOTIU_BAIXA longtext | visible, editable GET | M lectura exacta; D correcció auditada sense reexecutar baixa |
| Qui baixa | QUI_BAIXA text | visible, editable GET | M lectura exacta; D identitat actor preservada, no editor arbitrari |
| Usuari Moodle (intern) | usuari int | cerca username, no visible com dada personal | C BINARY username/shortname, deleted=0 i relació real curs/usuari o qualificació històrica |
| A pagar | A_PAGAR DECIMAL(10,2) | visible, editable | M lector pagament WEB i condicions gated; D propietari terms/SIF, no saldo |
| Pagament | PAGAMENT DECIMAL(10,2) | import WEB | M projecció WEB, no prova cobrament ni saldo |
| Data pagament | DATA PAG datetime nullable | visible | M literal WEB; no escriure des d'aquest modal |
| IDPAG | IDPAG int default 0 | visible i usat en enllaç | M referència immutable; no IDPAG nou |
| Observacions pagament | pag_observacions longtext | visible, editable, enviable | M editor metadades i gates terms |
| Fraccionat | FRACCIONAT tinyint(1) default 0 | codi | M traducció acreditada en lector pagament; no canviar des d'editor acadèmic |
| Com ha fraccionat | FRACCIO varchar(150) | text | M històric WEB, no calendari/compromís econòmic inferit |
| Factura | FACTURA_RELACIONADA int nullable | referència legacy | M referència WEB, accés a visor SIF subjecte ACL; no inferir factura emesa |
| Data reclamat | data_reclamacio datetime nullable | data/hora | M lector/editor metadades |
| Reclamat | reclamat text | visible/edició | M lector/editor metadades |
| Forma pagament (SELECT intern) | forma_pagament text | recuperada però no impresa al modal | M evidència atribuïda SIF/històric verificat; no deduir-la del text antic |
| Entitat (SELECT intern) | ENTITAT varchar(50) | recuperada però no impresa al modal | D font comercial, no camp nou automàtic ni equivalència amb pagador/propietari |

## Inventari d'accions

| Apartat | Original / maqueta | Main / branca |
|---|---|---|
| Obertura / tancament | modalConsultaInformacio_resultatCerca, ×, clic fora | M endpoint POST enrollment_academic, ACL READ, CSRF, ID/DNI, modal i tancament; sense GET legacy; C relectura si canvi concurrent |
| Pestanyes | original tres blocs; maqueta quatre pestanyes | M quatre pestanyes Curs/Personals/Inscripció/Pagament; contracte DOM intacte |
| Inscrits Moodle | /user/index.php?id= | M ruta original, C curs únic exacte |
| Qualificacions | /course/user.php?mode=grade&id=&user= | C requereix usuari i relació amb aquest curs |
| Participacions | /report/outline/user.php?id=&course=&mode=complete | C mateix criteri; no suposar usuari per DNI |
| Curs Moodle | /course/view.php?id= | M ruta original, C curs únic exacte |
| Dades del curs intranet | original ruta hash amb codi/aula; maqueta pendent | C ruta existent CUR-002 same-origin amb ANY,MES,CURS; obre edició i aules, subjecte READ propi; no inventar deep-link d'aula. No usar ruta de producció |
| Editar personal | icona editar, salvar/cancel·lar | M editor allowlist/POST/CAS; contacte i identitat #2023 propietaris compartits |
| Editar inscripció | mateix editor original; maqueta camps de certificat, estats, dates | M observacions/comentaris/nota certificat; D resta exigeix circuits propietaris; no recuperar UPDATE massiu GET |
| Guardar / cancel·lar | save-result, cancel·lació | M relectura, CAS, guard navegació; C DOM preservat |
| Edició pagament | editar-apartat, guardar, guardar i enviar | M metadades i condicions preview/confirm gated; D prova SMTP/terms real, preservar Template.php; no recuperar GET ni enllaç AES antic |
| Recordatori | recordatoriPagament-insc i icona send-result | M recordatori gated per fraccionament i terms; prova externa pendent |
| Enllaç pagament | antic URL si A_PAGAR-PAGAMENT>0 | M entrada PAY/pagador canònica si autoritzada; no recrear URL xifrada original, ni assumir deute |
| Gestió de diners i factures | accions afegides a maqueta i visor adjacent | M circuits propietaris; no implementar saldos ni tocar V5 |
| Canvi de curs, baixa, certificat/preview/PDF | accions de la fila, no dins el modal original | M circuits separats #2007/#2008/AL-007; no duplicar ni desbloquejar. D E2E conjunt |
| Canvis sense desar | maqueta guardar/descartar/continuar | M bloqueig de navegació de l'editor; verificar en navegador real |

## GENERAT — evidència, no equivalències inventades

DDL int default 0 sense comentari; original 3253–3263 `actualitzaCertificatInscripcions` grava CERTIFICAT i GENERAT=1 mitjançant updCertInscr (1065). 538 i 675 consideren 1 per trobar un curs realitzat. 6504–6631 bloquegen canvi/baixa si 1 o 2, i amb X afegeixen tractament de l'històric; **no** proven que 2 signifiqui certificat expedit, exempt, convalidat, duplicat ni aprovació. 10225–10265, descàrrega document, afegeix marca a OBS CERT (D/P/A/I) i després renderitza PDF; és un altre camp, i tampoc un resguard extern d'emissió. 0 és el flag per defecte no generat; 1 indica registre de certificació generat/actualitzat, no necessàriament PDF; 2 té bloqueig verificat i denominació funcional pendent. Cerca GitHub de GENERAT=2 sense resultats; no equival a absència en totes les fonts o BD. NULL/buit i altres valors no són zero. Mantenir codis visibles; no mutar BD.

## Consistència canvi i baixa

- Original updInscBaixaCanvi / updInscBaixaCurs (1042–1044): origen C/X, PERENNE X, data/motiu/actor; main `UsocCourseChangeAcademicService.php` i `EnrollmentCancellationAcademicService.php` preserven aquest traçat i tracten Moodle/serveis externs per separat. No reinterpretar C com X ni confondre la matrícula nova amb origen.
- Main crea una matrícula de destí separada (vegeu INSERT/SELECT a UsocCourseChangeAcademicService; revisar altres variants del propietari #2007 en QA). El modal nou valida ID+DNI original exactes, resol l'edició d'aquella fila, i torna a llegir la fila després de les altres fonts. Si s'ha modificat durant la lectura, 409; no reutilitza altres matrícules o el darrer perfil. Això no constitueix una transacció cross-DB ni prova l'efecte Moodle.
- En baixa, WEB X i PERENNE X no acrediten baixa Moodle, bloqueig PAY, devolució ni conciliació de deute. Es mostren els camps amb data/motiu/actor reals sense activar cap operació.
- QA necessari: origen C destí 0/1; origen X amb motiu/actor; matrícula M; baixa parcial amb V5; duplicada D; curs sense tutor, grup antic absent, aula sense GTAF; jornada; més d'un tutor; identitat acadèmica corregida vs fiscal històrica; baixa/canvi mentre es carrega modal; Moodle sense usuari, usuari duplicat, curs diferent, històric de notes; permís de lectura propi del curs denegat; dates impossibles/zero/null; esquemes amb i sense UC087/#2063.

## Dependències i owner handoff

| Fitxer / propietari | Necessitat | Tractament |
|---|---|---|
| IntranetEnrollmentAcademicReader.php (modal i previsualització baixa) | connexió del lector i presentació específics | autoritzada expressament; no toca renderCancellationContext, const ENROLLMENT_SQL ni readCancellationContext |
| app/ajax/alumnes/consulta.php i public/js/alumnes-mostrar-alumne.js (#2206 Consulta alumne) | compartits cerca/notes/modal/baixa/canvi/identitat | intactes; mateixa signatura/DOM. Cal coordinar si es vol editor acotat d'estats o posar identitat acadèmica corregida al camp principal |
| IntranetStudentPersonalEditor.php, IntranetAcademicIdentityProjection.php (#2023) | observacions humanes separades amb auditoria, límits longitud país/CP/població, correcció certificació i dates | no sobreescriure main amb #2208; separar policy i prova abans d'ampliar escriptura |
| CourseOutcomeReader/Writer, IntranetAcademicCertificateService (AL-007/#2024) | correcció CERTIFICAT segons Moodle i emissió; conservar OBS CERT | propietari separat; proposta de #2208 no integrada; no setter genèric GENERAT |
| CUR-002 / CourseDetailReader | visualització exacta d'edició i aules | ruta main reutilitzada; ACL al destí; no recuperar reader paral·lel de #2208 |
| IntranetEnrollmentPaymentReader, consulta-pagament-v3.js, SIF/PAY/pagador (#2006/#2198/#2214) | condicions, correu QA, OTP, pagador i invitacions | conservats de main, no incorporar els canvis SIF de #2208 |
| #2007 / #2008 | mutacions canvi/baixa i traçabilitat | no es modifiquen, fer proves conjuntes |

## Proves i estat

- Executat: `node --test intranet/tests/consulta-informacio-scope-contract.test.cjs` 6/6 PASS (contracte estàtic, no execució PHP); `node --check intranet/public/js/alumnes-mostrar-alumne.js`; `git diff --check`.
- Preparat: `php intranet/tests/consulta-informacio-fields-no-db.php` (matriu d'estats, opcions esquema, mateixa matrícula, canvi/baixa, ruta edició, escapament HTML, relació Moodle). PHP no disponible localment; NO EXECUTAT. També reexecutar test-enrollment-academic-read.php i test-enrollment-course-navigation.php.
- Real: MySQL/HTTP/Moodle/Dompdf/SMTP/navegador DEV no disponibles. Cap DDL, flag, enviament, dades reals, merge a main o desplegament; Actions ignorades. **DOCUMENTAT + IMPLEMENTAT PARCIAL en branca; PROVAT estàtic; NO-GO operatiu i no tancament global #2208**.

## Continuació de la PR #2229 — seguiment i edició acotada

- Seguiment acadèmic: l'original llegeix `suspesos.seguiment` per `codicurs` i `usuari` (Intranet.php 875–876 i 25318). Es recupera per codi complet d'edició i grup + usuari WEB, amb existència a `cursos` i sense atribuir-lo si hi ha un altre DNI per la mateixa combinació. Històric ordenat per `ids`; més de 100 registres o lectura no disponible s'indiquen explícitament. No equival al seguiment individual de la fitxa general, ni a qualificacions Moodle.
- Observacions humanes: projecció opcional de `OBSERVACIONS_HUMANES` separada de les observacions originals. No es migren ni es transformen automàticament els bytes de `OBSERVACIONS` o `COMENTARIS`. Amb esquema anterior no s'inventa cap valor.
- Candidata d'edició exclusiva `IntranetConsultaInformacioEdit.php`: reutilitza la validació personal i l'annex de nota de certificat existents; protegeix observacions originals i marcadors tècnics; CAS sobre ID/DNI exactes, edició, grup, estat, certificat i usuari. Intenció durable UNKNOWN abans de l'UPDATE MyISAM; resultat APPLIED/CONFLICT, payload xifrat, sense reintentar automàticament. DDL additiu candidat exclusiu del modal, no executat. Gate DEV `INTRA_CONSULTA_INFO_EDIT_DEV` i secret independent `INTRA_CONSULTA_INFO_EDIT_AUDIT_SECRET`; no habilitats. Lector i render autoritzats; **el servei d'escriptura queda sense connexió HTTP/JS fins a autorització explícita**. No representa una funcionalitat usuària disponible.
- Correcció de certificació: el writer CUR-019 de main verifica qualificació i estat actiu però la seva sentència UPDATE no comprova GENERAT ni OBS CERT. No es replica ni se salta el seu ACL, i no s'exposa com a acció pròpia del modal. Cal acordar amb el propietari una operació acotada de correcció que no alteri certificats emesos. No es pot inferir el significat de GENERAT=2.
- Proves: 8/8 contractes Node PASS; prova PHP del planificador i xifrat preparada però no executada (no intèrpret PHP). No hi ha prova BD, Moodle, HTTP o UI real. No canvis al controlador general, JS compartit, PAY, pagador, canvi, baixa o SIF. No merge a main.

## Tancament de la connexió del modal — continuació #2229
**SUPERADA PARCIALMENT** la limitació de connexió del servei de l'apartat anterior: la responsable ha confirmat expressament «Sí, autoritzo aquestes connexions exclusives del modal» (22/12/2026), a la pregunta que especificava només `scope=enrollment` de `consulta.php` i `alumnes-mostrar-alumne.js`. DEC-INTRA-CONSULTA-INFORMACIO-EDICIO-2026-12-22-02. El gate desactivat conserva el contracte previ; en activar-lo només a DEV, `personal_fields` / `personal_save` seleccionen el servei auditat i exigeixen el token. Mateix ACL, CSRF, POST, ID/DNI i guard de navegació; ni scope general ni payment reben el token o els camps nous. No es relaxen les autoritzacions de cap altre circuit.

- Edició personal: validació de main, compare-and-set dels valors antics; observació humana independent editable amb historial xifrat. OBSERVACIONS originals protegides quan el gate és actiu; COMENTARIS amb marcadors protegits; OBS CERT conserva l'operació d'annexar nota. No es reclassifiquen notes antigues. Sense columnes/taula/secret no hi ha escriptura auditada; la consulta indica que la columna de notes no és disponible, sense fabricar un valor.
- Certificació: acció diferenciada, no setter de CERTIFICAT ni GENERAT. Reutilitza el criteri existent CUR-019 (qualificació acreditada, llindar, ACL WRITE del propietari i gate/credencial de writer independents). Només resultat no emès: matrícula activa, GENERAT=0, OBS CERT NULL/buit, correu de curs superat no enviat i estat anterior exactament NULL/buit o literal `no aprovat`. Úniques correccions: NULL/buit → `no aprovat` si la qualificació acredita no superat, o literal `no aprovat` → buit si acredita superat. Cap altra cadena històrica es transforma. El buit no acredita superació o emissió: visualització explícita. Revalida grup, curs, usuari Moodle no eliminat, DNIs en conflicte, tipus regal per la guarda canònica, estat WEB, BD writer/reader/auditoria al mateix web_dev (UUID), i resultat al desar. CAS atòmic a WEB; no hi ha transacció cross-DB amb Moodle. No executa PDF, SMTP, baixes, canvis, ni modifica GENERAT, OBS CERT, PERENNE, IDPAG o imports. El writer CUR-019 preexistent queda intacte; es notifica la dependència del seu propi CAS a #2024.
- DATA_INSC no es reescriu manualment: afecta selecció d'històric, identitat i dates de registre. INSC CURS i baixa continuen als circuits #2007/#2008; PERENNE i INSC_MAILING són marcadors lligats als processos propietaris d'aula oberta i notificació; GENERAT continua protegit (2: semàntica nominal no acreditada). No són funcionalitats retirades: són consultables amb el valor original i es preserva l'operació propietària. No s'inventa un setter que eludeixi el circuit.
- Auditoria: exclusió mútua pròpia del modal amb GET_LOCK per ID i CAS contra operacions alienes. UNKNOWN durable bloqueja nous intents per la mateixa matrícula; revisar l'evidència privada, no tornar a executar l'UPDATE ni afirmar rollback MyISAM. Operador DEV ha de conciliar l'intent amb l'estat WEB i el registre xifrat, amb autorització i evidència independent abans de resoldre manualment; no exposar dades ni secrets en logs. No hi ha autorització per resoldre UNKNOWN en entorn real en aquesta PR.
- Configuració candidata: `INTRA_CONSULTA_INFO_EDIT_DEV=1` i `INTRA_CONSULTA_INFO_EDIT_AUDIT_SECRET` (mínim 32 bytes, generat aleatòriament) només com variables del procés privat DEV; no afegir-les al parser INI compartit, que no les té a l'allowlist. Per correcció del resultat també cal `INTRA_COURSE_OUTCOME_WRITE_ENABLED` i credencials dedicades existents. No es canvien flags, secrets, configuració efectiva o DDL. QA: DDL additiu de les dues migracions de 22/12, proves PHP de transicions/auditoria, HTTP/CSRF/ACL, MySQL MyISAM+InnoDB, Moodle actual/antic i navegador; proves 0/1/2, emissió/notes/mailing, canvi/baixa simultanis, UNKNOWN, denegació a scope general/payment. Requereix operació separada de validació i desplegament.
- Evidència local d'aquesta continuació: 12/12 contractes Node del modal PASS, `node --check` del JS compartit PASS i `git diff --check` PASS. En la regressió compartida 5 suites PASS (async-race, economic-history, economic-race, identity-payer-scope, identity-race); 9 bloquejades per dependències absents del checkout sparse, la recuperació dels blobs va rebre HTTP 503. No són errors funcionals demostrats, ni prova de regressió completa. PHP/BD/UI no executats: intèrpret PHP absent. Manté PR candidata sense validació DEV real.

## Reauditoria final del modal: contracte postal i recuperació d'auditoria
- #2063 / DEC-WEB-DOMICILI-POSTAL-2026-11-28-01: quan l'esquema de la matrícula acredita la migració, el modal accepta CP textual fins a 50, població Unicode fins a 150 i país de domicili declarat. L'espai compartit de Consulta alumne manté l'editor antic. El servei exclusiu avalua el conjunt CP/població/país, conserva bytes originals dels germans no editats, CAS sobre els tres valors i token vinculat a l'estat i esquema. Dades històriques sense país no s'infereixen; per corregir el domicili ampliat cal declarar-lo. Amb esquema antic el circuit original es conserva. Província apareix com a no acreditada, no s'omple a partir de CP ni de dades fiscals.
- La política postal és una còpia del validador canònic WEB #2063 amb nom de classe propi del canal, comparable byte per byte després d'ajustar el nom; evita una dependència oculta al filesystem de WEB al hosting. La prova de paritat obliga reconciliar canvis futurs. No és validació fiscal ni alteració de catàlegs postals.
- El payload xifrat d'auditoria incorpora efectes reals normalitzats (abans/després) per columnes editades. Compatible amb envelopes v1 previs; inspecció retorna LEGACY_ENVELOPE_NO_EFFECTS si no hi ha efectes explícits. Eina CLI exclusiva `php intranet/bin/consulta-informacio-audit-review.php REQUEST_KEY` amb gate i secret DEV: autentica el payload, comprova la fila exacta ID/DNI i retorna només request, outcome i comparació MATCHES_BEFORE/AFTER/BOTH, MIXED_OR_CHANGED o absència. No retorna DNI, valors, secrets o actor, ni escriu en cap taula. Coincidència de valors no acredita causalitat: UNKNOWN conserva bloqueig fins a resolució independent autoritzada; no hi ha reexecució ni resolució automàtica.
- Recuperades les dependències de regressions amb GitHub i verificades per SHA. 14/14 contractes propis Node PASS, 11/14 suites compartides PASS. Les dues fallades baseline (identitat positiva línia 22, versió obsoleta JS UC002) també fallen fent servir els tres fitxers originals de main a66b53b: no s'han introduït per aquest modal. La tercera, seguretat compartida línia 91, exigeix literalment la consulta Moodle antiga sense BINARY i dins el lector en lloc de la classe exclusiva; el nou contracte comprova la font més restrictiva i membership. Es comunica la dependència a #2206 i no es relaxa la seguretat. PHP no disponible; no s'han executat BD, Moodle, HTTP ni navegador real.

## Regressió i reforç del tancament — comprovació d’identitat i dates

- Amb la mateixa matrícula i edició/grup, el lector del modal descarta un altre DNI (inclòs NULL) amb el mateix USUARI abans de recuperar els accessos personals Moodle. Torna a verificar la combinació després de les lectures externes. Si la font és ambigua o no disponible, no exposa URL personal de notes/participació ni el seguiment; els accessos generals al curs es mantenen si el curs ha estat verificat. No es considera DNI diferents com a persones equivalents: una correcció d'identitat acadèmica separada requereix la traçabilitat canònica. La guarda no altera Moodle, WEB, ni el lector de baixa.
- L'editor del modal encara reutilitza les regles de validació del servei compartit, però llegeix independentment els seus camps amb ID i DNI binaris, comprova que els camps editables de la resposta coincideixen amb els bytes acreditats, rebutja repetits/omissos, i rellegeix dades personals, estat i domicili després de les lectures auxiliars. El token autenticat inclou ara el conjunt personal, no només estat i domicili. El CAS dels camps editats conserva la protecció d'escriptura. Sense afirmar snapshot transaccional cross-DB. Un token de versió anterior obliga reobrir l'editor, no permet reexecutar una operació.
- Dates del modal: diferència explícita NULL, buit, data zero i data/hora impossible (conservada com a literal no vàlid); data vàlida conserva hora. No es corregeixen dates a BD ni es modifica el formatejador compartit de baixa.
- DEC-INTRA-CONSULTA-INFORMACIO-PROVES-2026-12-22-03: autorització expressa «Sí, només les assercions específiques del modal». Actualitzades només les assercions del lector i transport/contracte de l'editor del modal; els controls generals existents no es relaxen. `node intranet/tests/consulta-alumne-dev-seguretat.test.cjs`: **94 PASS / 0 FAIL**. Contractes propis `node --test intranet/tests/consulta-informacio-scope-contract.test.cjs`: **17/17 PASS**. Regressió 12/14 suites PASS; restants exactament les dues fallades baseline de main descrites a l'apartat anterior (identitat positiva línia 22, JS obsolete UC002), sense modificar-los. `node --check intranet/public/js/alumnes-mostrar-alumne.js` i `git diff --check` PASS.
- Proves PHP sintètiques ampliades amb comptes Moodle ambigus, dates impossibles i snapshots incoherents. Intèrpret PHP, MySQL, Moodle i navegador real continuen no disponibles. Cerca local confirmada al codi original Intranet.php 3259–3260 i 6506–6631, JS 1115–1291: GENERAT=2 només té efecte de bloqueig/històric acreditat; el JS exigia un número, no un catàleg. Sense denominació inventada. Mantenir mode transitori, cap DDL/flag/merge/desplegament; Actions ignorades.

## Autorització d'integració a main

DEC-INTRA-CONSULTA-INFORMACIO-INTEGRACIO-2026-12-22-04: la responsable autoritza explícitament integrar #2229 a main («integra en el main doncs.»), coneixent els límits de verificació. Només aquesta restricció queda superada. El head funcional cb4c709 està 5 commits davant main a66b53b, 0 darrere, sense conflictes reportats. Evidència de proves i límits de l'apartat anterior vigents. No es fusiona #2208 en bloc. No s'activen flags, ni s'executen migracions, ni es desplega. La confirmació de fusió s'acredita amb l'estat i SHA de GitHub #2229; no és validació real.
