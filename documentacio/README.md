# Documentació vigent del projecte VERI*FACTU / SIF

**Actualització posterior al build C51 (06/11):** [acord explícit de la responsable](../00-control/01-governanca/DEC-MIGRACIO-SIF-DEV-SUBSTITUCIONS-ACOTADES-2026-11-06-01.md) per substituir únicament els cinc triggers i dos CHECK de la via DEV delimitada. L’excepció general està aprovada; cada destí encara exigeix revisió actual del servidor/pla i permís extern vinculat. Cap SQL real executat, activació, desplegament o merge.

La font executable qualificada continua essent el commit `1ab5b6493a00a7bcecf24f4ee03998f1e399c534`, ZIP SHA-256 `76ecf74acb8bfee812ec9eea6135d30aeeac8c91bd34850776f0c465d21b3cde` i perfil `current91-c51` SHA-256 `e6d5d88bfcd755f2b673a4020c4f80a1db27bee4f09a5f7bf5ab5eaeee5d6302`. Un HEAD documental posterior no substitueix aquests bytes.

**Text històric qualificat al build:** es conserva íntegrament a continuació. La seva pendència d’aprovació queda SUPERADA només per l’excepció finita d’aquests set objectes; el permís del pla físic concret i la resta de límits continuen vigents.

**C51 — via d’aplicació preparada (06/11):** [guia d’aplicació controlada de les quatre BD](07-operacio-i-desplegaments/GUIA-MIGRACIO-4BD-C51-APLICACIO-2026-11-06.md). Mateix MigrationRunner i ledger, sense seeds; substitucions limitades a cinc triggers i dos CHECKs amb permís explícit vinculat al destí. Preparació i assaig separats de l’aprovació pendent de l’excepció a DEV; cap SQL real ni activació. C50 es conserva com a reproducció anterior.

**Continuació C50 (05/11; preparació qualificada en branca):** [guia ordenada de migració de les quatre BD](07-operacio-i-desplegaments/GUIA-MIGRACIO-4BD-C50-2026-11-05.md). La preparació C50 està qualificada amb la font i el perfil finals R7: 171 proves de font/comparador, prepare, verify i comparació offline completats amb sortida 0. Els vuit productors natius, en els contextos reals C46/R3/R4/R5, acrediten 374 documents SIF (335+39), 368 vincles WEB, nou anotacions de duplicats i tres de llinatge; el lector global acredita 64.351 identitats exactes. El postflight final de les quatre BD ha acabat en REVIEW vàlid (sortida 2), amb els complements de preservació i rols coneguts acotats a la guia; el report genèric i els seus recomptes desconeguts es conserven. Les 121 SL continuen només a GESTIO, sis vincles WEB resten ajornats i els 31 casos administratius coneguts continuen protegits. Els segells de transport i extracció són externs al ZIP. DEV, CI remota, hosting i el guard no lliscant del prefix superior a 14 requereixen els controls posteriors revisats. Aquesta qualificació no recertifica tot el material fiscal antic ni implica que totes les taules estiguin poblades.

Les entrades C46–C49 següents conserven el seu tall històric; els «39 en revisió» d’aquell tall ja no descriuen l’estat de preparació actual.

**Continuació C46–C49 (05/11):** [guia vigent de reproducció i traspàs](07-operacio-i-desplegaments/GUIA-REPRODUCCIO-MIGRACIO-4BD-C46-2026-11-05.md). Mateix MigrationRunner, importador UC011 i pont documental; cinc cohorts separades de 72+10+243+2+8 casos qualificades en laboratori. Dels 495 buits d’identitat: 335 preparats i provats localment, 39 en revisió i 121 SL conservats només a GESTIO. Preparació reproduïda i 19 passos offline locals superats; això no acredita aplicació DEV, totes les dades migrades ni CI remota. Les entrades anteriors conserven el seu tall històric.

**Continuació C45 (05/11):** [pont documental històric i revisions](07-operacio-i-desplegaments/MIGRACIO-PONT-HISTORIC-I-REVISIONS-C45-2026-11-05.md). Mode acotat dins del writer/outbox existent per als 72 casos, perfil pur de deu R addicionals i integració de dos commits de main. La qualificació de material deixa 292 revisions; els reports C43/C44 es conserven. Preparació i proves locals separades de l’aplicació real, CI i hosting.

[Kit de reproducció C44](07-operacio-i-desplegaments/MIGRACIO-KIT-REPRODUCCIO-C44-2026-11-04.md): inputs privats complets, eines canòniques i distinció entre reproducció offline i traspàs real. [Encàrrec i límits](../00-control/01-governanca/EXEC-MIGRACIO-EMPAQUETAT-REPRODUCCIO-OFFLINE-2026-11-04-44.md).

**Continuació 43 vigent (04/11):** [traspàs ordenat i límits](07-operacio-i-desplegaments/MIGRACIO-TRASPAS-CONTROLAT-C43-2026-11-04.md). Paquet privat verificat, DDL149 i bloqueig concurrent qualificats; assaig real de65 factures acotades i7 R per la via ordinària, amb replay i preservació. [Contracte documental WEB/UC011](05-bases-de-dades/MIGRACIO-CONTRACTE-PONT-DOCUMENTAL-HISTORIC-UC011-2026-11-04.md) preparat; writer històric,302 revisions materials i tall definitiu continuen oberts. Cap aplicació DEV o validació del hosting.

**Antecedent C41 (preparació, 04/11):** [cobertura històrica i assaig complet](05-bases-de-dades/MIGRACIO-COBERTURA-HISTORICA-I-ASSAIG-COMPLET-2026-11-04.md). Mateixa preparació UC011 ampliada als 495 buits d'identitat; exclusió expressa de les 121 SL de 2015, només a GESTIO-DEV. El lot C40 és parcial. Assaig complet EN CURS; dades, revisions materials i validació del hosting continuen separades.

**Antecedent C40 (04/11):** [permisos coneguts i preparació de les factures originals](05-bases-de-dades/MIGRACIO-ROLS-CONEGUTS-I-REVISIO-65-FACTURES-2026-11-04.md). 737 candidats de permisos amb READ de navegació i quarantena; opció explícita `--prepare-invoice-migration` per a 65 còpies administratives només absents i 64 JSON PROCESS del migrador històric UC011 existent. Una R continua amb classificació pendent; cap refund executat, aplicació DEV o merge a main. [Guia ordenada](05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md). [Proves C40](05-proves-i-evidencies/MIGRACIO-ROLS-I-FACTURES-PROVES-2026-11-04.md).

**Antecedent39 (04/11):** [integració de main a #1410 i postflight complet](05-bases-de-dades/MIGRACIO-INTEGRACIO-MAIN-I-POSTFLIGHT-COMPLET-2026-11-04.md). Operació WEB UC118 dins el mateix runner, preservació SIF/WEB i pendents ACL/factures explícits. Preparació i proves locals, sense dades DEV aplicades ni merge a main.

**Antecedent38 (04/11):** [consolidació de branques i tancament tècnic](05-bases-de-dades/MIGRACIO-CONSOLIDACIO-I-TANCAMENT-PENDENTS-2026-11-04.md). Historials preservats, cinc resolucions revisades i14 polítiques ja acreditades reflectides al catàleg:146 destins coneguts/155 revisions. Sense aprovació material, dades DEV aplicades o merge a main.

**Antecedent37 (03/11):** [actualitzar les còpies no fiscals amb els originals aportats](05-bases-de-dades/MIGRACIO-ACTUALITZACIO-NOFISCAL-DES-DELS-ARXIUS-2026-11-03.md). Autoritat expressa C37; abans/després privat, mateix runner i guards, PK/IDPAG preservats i tercer estat en revisió. UPDATE separat dels INSERT; factures, configuració i permisos protegits. Preparació per a aplicació posterior.

**Antecedent36 (03/11):** [revisió final i perfil global vinculat al servidor](05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md). El runner exigeix també UUID al perfil global; la intranet GESTIO retirada queda preservada/exclosa segons EXEC04. Guia amb fases INTRA i diagnòstic ACL complet. Quatre proves amb dos MySQL8.0.40 reals, només laboratoris sintètics; cap aplicació DEV.

**Antecedent35 (03/11):** [contracte UC011 consolidat i paquet requalificat](05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md). Tres fitxers exactes de #1410 actualitzen el contracte de nou fonts afcda, separat del perfil de factures126b/32 pins. Suite propietària existent:146/146 proves natives amb fixtures sintètics. Mateix preparador, MigrationRunner i ledger; dades i aplicació real pendents.

**Antecedent34 (01/11):** [plans vinculats al servidor i transport del paquet preparat](05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md). Quatre executors existents incorporen BD/UUID al pla revisat i rebutgen un altre servidor abans del lock. Plans antics regenerats i postflight additiu complet obligatori; SQL canònics i política de dades conservats. Preparació i transport privats, sense aplicació real.

**Antecedent33 (01/11):** [preparació, materials i verificació del paquet complet](05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md). El mateix preparador verifica un paquet generat o transferit amb SHA extern, pins i tots els artefactes; sense connexió ni aplicació. Plantilla documental sense secrets i funcions de destins aclarides. L’encàrrec actual és preparar; dades i aplicació real continuen separades.

**Antecedent32 (31/10):** [inventari de tots els destins i instruccions completes](05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md). El mateix planificador enumera 301 taules previstes; la cobertura de 95 fonts no acredita totes les dades de destí. El mateix runner de lots admet servidors diferents amb perfils complets per esquema i UUID esperat. Polítiques de població i revisions materials pendents explícites; cap migració real o activació.

**Antecedent31 (31/10):** [procediment únic, preparació tancada i gates](05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md). Contracte WEB de35 operacions i diagnòstic GESTIO de 13 actives/opcionals qualificats.95 fonts/903 camps,31 polítiques i20 regles amb mecanisme o exclusió explícita; revisions materials i aplicació separades. SIF>14 continua LAB-ONLY; cap SQL real a DEV/producció o merge.

**Antecedent30 (31/10):** [postflight offline unificat](05-bases-de-dades/MIGRACIO-POSTFLIGHT-OFFLINE-UNIFICAT-2026-10-31.md). El preparador compon còpies, referències, factures administratives i RBAC estricte sobre quatre exports explícitament pinats. Report vàlid en REVIEW, sense autoritat d’aplicació; permisos postcòpia i dades materials pendents. Mateixos 148 SQL, MigrationRunner i ledger; cap SQL real, activació o merge.

**Antecedent29 (30/10; comparació temporal conservada per C30):** [equivalència temporal en la conciliació](05-bases-de-dades/MIGRACIO-CONCILIACIO-EQUIVALENCIA-TEMPORAL-2026-10-30.md). Els generadors i el dossier reutilitzen el comparador del runner també per a files preexistents. Preparació offline completa revalidada; 976 divergències reals continuen en revisió. Mateixos 148 SQL, MigrationRunner i ledger; cap SQL real, activació o merge.

**Antecedent28 (30/10; integritat conservada per C29):** [integritat del paquet preparat](05-bases-de-dades/MIGRACIO-INTEGRITAT-PAQUET-PREPARAT-2026-10-30.md). El preparador vincula els productes de cada etapa i revalida el conjunt abans/després de publicar el report. Dos guards UC010 consolidats selectivament; mateix MigrationRunner, ledger i 148 SQL. Proves locals i dades en revisió; cap SQL real, activació o merge.

**Antecedent27 (30/10; cobertura dels productes completada per C28):** [preflight compartit i integritat del report](05-bases-de-dades/MIGRACIO-PREFLIGHT-COMPARTIT-I-INTEGRITAT-REPORT-2026-10-30.md). La CLI qualifica fonts, estructura i contractes abans de generar dades, i revalida el seu marcador final després de publicar-lo. Commits externs del guard preservats; mateix MigrationRunner, ledger i 148 SQL. Les revisions de dades continuen obertes; cap SQL real, activació o merge.

**Antecedent26 (30/10; preflight només de hashes superat parcialment per C27):** [preparació unificada del handoff UC011](05-bases-de-dades/MIGRACIO-PREPARACIO-UNIFICADA-I-HANDOFF-UC011-2026-10-30.md). El preparador general reutilitza el productor dels cinc CSV dins scope=all, amb pins i comprovació del paquet final. Es conserven els quatre CSV d’identitat, material i perfil seleccionat. Dades en revisió; cap importació habilitada, SQL real, canvi de ledger, activació o merge.

**Antecedent25 (30/10; orquestració separada superada parcialment per C26):** [transport UC011 i revisió d’identitats](05-bases-de-dades/MIGRACIO-TRANSPORT-I-REVISIO-IDENTITAT-UC011-2026-10-30.md). El preparador emet els cinc CSV i el manifest compatibles amb el lector existent, amb tots els literals conservats. Les 81 identitats no qualificades continuen en revisió; cap importació habilitada. Mateix MigrationRunner, ledger i 148 SQL. Cap SQL real, activació o merge.

**Antecedent24 (30/10; criteri de manifest superat parcialment per C25):** [contractes històrics UC011, postflight temporal INTRA i inventari de transformacions](05-bases-de-dades/MIGRACIO-CONTRACTES-HISTORICS-I-POSTFLIGHT-INTRA-2026-10-30.md). Cinc exports privats per al reconciliador existent, amb REVIEW sense manifest acceptat als casos no qualificats; ETL INTRA reutilitzat i permisos sense falsos recomptes d’origen. Els 148 SQL i el ledger es conserven. Cap SQL real, importació fiscal, activació o merge.

**Antecedent23 (30/10):** [lectures qualificades, represa ordinària dashboard i revisió de responsabilitats](05-bases-de-dades/MIGRACIO-LECTURES-QUALIFICADES-I-REPRESA-DASHBOARD-2026-10-30.md). Mateix MigrationRunner/ledger,148 SQL i plans88/89/90 conservats. Validació DDL/INSERT abans dels filtres, errors de lectura bloquejats i progrés físic qualificat abans del registre. Cap SQL a DEV, seeds, importació fiscal, activació o merge.

**Antecedent22 (30/10):** [guard de capacitat UC090 al runner ordinari, diagnòstic PACK i postflight WEB](05-bases-de-dades/MIGRACIO-GUARD-ORDINARI-I-POSTFLIGHT-PACK-2026-10-30.md).148 SQL i plans88/89/90 conservats; mateix runner/ledger. La revisió de components PACK no modifica preus, marcadors o IDs. Només laboratori i fitxers privats; cap SQL real, seeds o activació.

**Antecedent21 (30/10):** [auditoria del baseline, reconciliació additiva i estat de dades](05-bases-de-dades/MIGRACIO-SIF-BASELINE-ESTRUCTURA-I-DADES-2026-10-30.md).148 fonts/58 inicials/90 pendents; mateix MigrationRunner i ledger. Els52 CHECKs absents del baseline es reconcilien amb una migració nova; els146 SQL originals es conserven. Només proves locals, cap SQL a DEV, seeds o activació. Les continuacions anteriors mantenen el seu abast històric.

**Migracions, antecedent20 (30/10):** [matriu operativa i ordre](05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md), [SIF1–89, CHECK, UC090 i proves](05-bases-de-dades/MIGRACIO-SIF-TRANSICIONS-CHECK-I-COMPLECIO-ESTRUCTURA-2026-10-30.md) i [matriu actual de89 fonts](05-bases-de-dades/MIGRACIO-SIF-EFECTES-89-PENDENTS-2026-10-30.md). Preparació en branca, mateix runner/ledger; per sobre14 només laboratori. No és migració real, resolució automàtica de divergències o certificació global.
Antecedent19:  [onze CREATE comercials, matriu27–56, ERD i represa eficient](05-bases-de-dades/MIGRACIO-SIF-CREACIONS-COMERCIALS-LAB-2026-10-29.md); límit38 del tall19 i [proposta CHECK original](05-bases-de-dades/MIGRACIO-SIF-PROPOSTA-TRANSICIONS-CHECK-2026-10-29.md), amb defectes UC090 acreditats. Sense aplicació real.
Continuació18: [traces, journal UC111, perfils dashboard i índex d’auditoria](05-bases-de-dades/MIGRACIO-SIF-ADDITIUS-I-DASHBOARD-LAB-2026-10-29.md); binding estable del perfil, conservació de dades, límit27. Les continuacions anteriors conserven l’abast històric de cada tall.
Continuació17: [transicions15–20, excepció limitada a cinc triggers i laboratori](05-bases-de-dades/MIGRACIO-SIF-TRANSICIONS-LAB-IMPLEMENTACIO-2026-10-29.md), sense seeds/UPDATE20 i amb absència després de DROP en revisió.
Continuació16: [prefix14 i recuperació de governança/outbox](05-bases-de-dades/MIGRACIO-SIF-RECUPERACIO-GOVERNANCA-I-OUTBOX-2026-10-29.md), sense DROP o UPDATE de declaracions; límit15 pendent de resolució.
Continuació15: [prefix canònic SIF sense seeds](05-bases-de-dades/MIGRACIO-SIF-PREFIX-CANONIC-RECUPERACIO-2026-10-29.md), [recuperació inicial](05-bases-de-dades/MIGRACIO-SIF-RECUPERACIO-PRIMER-BLOC-2026-10-29.md) i [consumidors administratius GESTIO](05-bases-de-dades/MIGRACIO-CONSUMIDORS-ADMIN-GESTIO-2026-10-29.md).
Continuació14: [guard de triggers dins el copiador](05-bases-de-dades/MIGRACIO-LOTS-GUARD-TRIGGERS-2026-10-29.md) i [guard dels tres fitxers canònics d'outbox](05-proves-i-evidencies/MIGRACIO-SIF-OUTBOX-PREFLIGHT-PRELUDE-2026-10-29.md), amb inspectors i ledger existents.

**Antecedents, fora de la via d'aplicació actual:** [quatre SQL autònoms](05-bases-de-dades/MIGRACIO-NOMES-ESTRUCTURA-SQL-2026-10-29.md) i [paquets d'estructura per BD](05-bases-de-dades/MIGRACIO-ESTRUCTURA-PER-BD-2026-10-29.md). Es conserva l'històric; no aplicar el DDL SIF autònom ni reparar-lo modificant el ledger.

**UC-007 · DESENVOLUPAMENT COMPLET A MAIN (28/10/2026):** [certificació del recorregut intern F01–F07/AL16–AL18 DEV/TEST, SHA i límits](04-casos-us/UC-007/2026-10-28-integracio-main.md). #1395 fusionada a `94a80d08f6ea42491c2eeb2452df22e2c1f03a6f`; 19/119/8 comprovacions de blobs/dependències i 69 paths d'integració verificats estàticament. **SUPERADES PARCIALMENT PER aquest tancament** les notes UC007 de candidata/main pendent següents, conservades com a antecedent. Proves prèvies vinculades als seus blobs, sense nova execució; entorn i #444/#1376/#696 ajornats, sense desplegament ni activació.

**UC-007 · implementació completada en candidata (28/10/2026):** [recorregut F01–F07/AL16–AL18, defectes resolts, procedència, proves i límits](04-casos-us/UC-007/2026-10-28-desenvolupament-complet.md). 208 casos nous PASS; consolidació amb els fronts #945/#1363 a #1395. Main continua pendent d'integració autoritzada; proves documentals/entorn ajornades. **SUPERADA PARCIALMENT PER aquesta compleció** la fotografia de pendents de codi de la nota següent, conservada com a antecedent; no implica integració, activació o desplegament.

**UC-007 · auditoria nova i consolidació (28/10/2026):** [recorregut actual, correccions independents, preflight, proves i dependències](04-casos-us/UC-007/2026-10-28-auditoria-consolidacio.md). Base ebc252d5; consulta/documentació integrada diferenciada de fonts obertes. UC oberta pels pendents compartits; proves ajornades #444/#1376/#696 preservades, sense merge ni desplegament.

**UC-006 · desenvolupament ordinari completat localment (27/10/2026):** [pantalla i backend canònics, recuperació econòmica/acadèmica i proves](04-casos-us/UC-006/16-complecio-implementacio-2026-10-27.md). 184/184 selectius MySQL/SIF, 23/23 HTTP i 5/5 Chromium; hosting, desplegament i gates de variants separats.
**UC-029 · auditoria i correccions locals (27/10/2026):** [dossier, proves i pendents](04-casos-us/UC-029/README.md). Circuit d’alta amb titularitat comptable aprovada, consentiment, pantalla/API/CLI, recuperació i revisió manual. Desenvolupament provat localment; hosting i activació pendents.

**UC-029a · auditoria i correccions 27/10/2026:** [contracte, UML, backend i pendents](04-casos-us/UC-029a/README.md). Circuit Intranet–SIF, revisió, idempotència i recuperació implementats; proves PHP/MySQL/HTTP, concurrència i Chromium locals. Hosting i desplegament pendents.
**UC-088 · implementació local completada (27/10/2026):** [circuit complet, proves i límits de release](04-casos-us/UC-088/21-completitud-implementacio-2026-10-27.md). Checkout PACK/GRUP amb selecció i receptor, intents independents, callback i liquidació atòmica, recuperació, documents i notificacions. Verificació del hosting, fusió i desplegament separats.
**UC-081 · implementació local completada (27/10/2026):** [lifecycle compartit amb UC008, versió obligatòria al panell, replays i concurrència MySQL](04-casos-us/UC-081/02-implementacio-control-versio-2026-10-27.md). 169 MySQL + 24 atòmiques + 19 HTTP + 10 recovery HTTP correctes; panell 59/59. Assertion AEAT desfasada corregida segons el contracte UC077 integrat. Canvi en branca, sense desplegament.

**UC-082 · implementació local completada (27/10/2026):** [comparació SIF/llegat, panell, resolució verificada, recuperació de comandaments i proves](04-casos-us/UC-082/README.md). Hosting i desplegament pendents.

**UC-086 · desenvolupament completat localment:** [tancament, inventari i evidència](04-casos-us/UC-086/08-tancament-desenvolupament-2026-10-26.md). Cobertura dels canals PAY revisats, consultes/exportacions, parelles exactes i cobrament amb factura atòmic amb el terminal. Hosting i desplegament pendents.

**Tall anterior UC-086, cancel·lacions USOC:** [auditoria del procés i devolucions per pagador, 224 proves dirigides correctes](04-casos-us/UC-086/07-cancellacions-usoc-2026-10-26.md). Commits fiscals preservats, recuperació idempotent i gates econòmics sense activar. Sense desplegament.

**UC-086 · auditoria i reconciliació de pagaments (26/10/2026):** [contracte, cobertura, CLI i proves locals MySQL/HTTP](04-casos-us/UC-086/README.md). Parelles exactes REQUESTED–terminal, incidències idempotents i adopció en callback canònic, TPV, consulta econòmica i CLI manual/reclamació. [Canals USOC](04-casos-us/UC-086/04-canals-usoc-2026-10-26.md), [validacions HTTP](04-casos-us/UC-086/05-validacions-http-2026-10-26.md) i [execució econòmica composta de canvi/baixa: 188 proves dirigides correctes](04-casos-us/UC-086/06-executors-compostos-2026-10-26.md). Tall històric ampliat pel dossier08; hosting pendent, sense desplegament. [Controls UC-002/023 revalidats: 22/22 correctes](04-casos-us/UC-086/03-resolucio-controls-composicio-2026-10-26.md).

**UC-044 · fusió autoritzada 26/10/2026:** [reconciliació amb main 688bbd705, 138 PASS focals repetits i comparació global al tall cf062bcf0](04-casos-us/UC-044/11-autoritzacio-fusio-main-2026-10-26.md). UC077 preservada; comparació global 3.053/383 davant 3.050/383 sense fallades noves. Integració autoritzada a #1329; estat/SHA efectius a la PR. Hosting i desplegament pendents.

> **Classificació documental en quatre àmbits (17/10/2026):** [producte, compliment fiscal, desenvolupament i control](00-governanca-documental/README.md). Índex preparatori; cap promoció d'UML pendents, signatura, desplegament o revisió final abans de la validació funcional inicial WEB → PAY/SIF → compra.



**UC-014 — documentació funcional i UML revisats (17/10/2026):** [fitxa funcional canònica](04-casos-us/UC-014/01-fitxa-funcional-vigent-2026-10-17.md), [UML de casos/classes/seqüències/activitats/estats](04-casos-us/UC-014/18-uml-vigent-2026-10-17.md), [activitats UML per pantalla](04-casos-us/UC-014/20-activitats-per-pagina-2026-10-17.md), [matriu de proves i pendents](04-casos-us/UC-014/19-matriu-documental-i-proves-2026-10-17.md). Estat de desenvolupament ordinari reconsultat a main; sense proves d'entorn, migracions aplicades ni GO acreditats. Les fitxes anteriors de 02/10 i 09/10 són històriques.

**UC-116 · Justificants sensibles de descompte (revisió 17/10/2026):** [fitxa funcional postmerge](06-fitxes-funcionals/uc-116.md) · [UML vigent](07-uml-integrat/uc-116-custodiar-evidencies-descompte.md) · [activitats per pantalla](07-uml-integrat/uc-116-activitats-pagines-justificants-actual-final.md) · [dossier, decisions i evidències](04-casos-us/UC-116/README.md). Històric preservat a `documentacio-pendent-validacio/`; nucli de codi a main, consulta general Intranet parcial, proves i activació pendents.

**UML UC-020c actualitzat després de la integració a main:** [fitxa funcional vigent](04-casos-us/UC-020/uc-020c-fitxa-funcional-vigent-2026-10-17.md) i [UML complet de casos d'ús, activitats, seqüències, classes, estats, dades i components](04-casos-us/UC-020/uc-020c-uml-integrat-main-2026-10-17.md). Els diagrames d'UC-020 centrats en Alumne PrisMa i els d'UC-020c a `documentacio-pendent-validacio` són fonts històriques. **Codi integrat / verificació conjunta d'entorns pendent / no desplegat.**

**Implementació PACK/GRUP del 14/10/2026 (branca, no GO):** [traça d'accés, pagador declarat diferent de destinatari fiscal, confirmació, intenció, callback, fraccions, cobertura, tests i bloqueig multireceptor](04-casos-us/UC-015/11-web-pay-sif-pack-grup-fraccions-2026-10-14.md). No altera la decisió comercial ni substitueix proves de MySQL/Redsys.

**Primera prioritat WEB–PAY–SIF (14/10/2026):** [matriu canònica per variant, codi executable, dependències, persistència, acceptació i deutes separats](../00-control/05-qualitat-i-cobertura/matriu-canonica-p1-web-pay-sif-2026-10-14.md). Preserva antecedents amb «SUPERADA PER» i reflecteix la migració informada com a feta de WEB.fact_rels, sense declarar GO ni certificació de dades.

> **Nota 12/10/2026:** l'avís següent recupera una revalidació històrica de #656. #655 ja consta fusionada; consultar els estats actuals abans de reutilitzar els pendents del tall antic. No acredita E2E ni desplegament.

> **Control de vigència de dossiers (11/10/2026):** Els dossiers UC han estat revisats en baselines diferents, que poden haver quedat superades per canvis a `main`. Abans de reutilitzar un estat «NO IMPLEMENTAT» o «només PR», consultar [índex i protocol de revalidació](../00-control/04-auditories/revalidacio-baselines-dossiers-2026-10-11.md). Exemple confirmat: [UC-006, executor econòmic ja incorporat a main](04-casos-us/UC-006/07-revalidacio-baseline-main-2026-10-11.md). Revisió documental ≠ verificació de HEAD, execució de proves ni desplegament.

**Separació WWW/PAY:** [arquitectura, rutes i proves](01-arquitectura-i-context/SEPARACIO-WWW-PAY-2026-10-11.md)
i [procediment de desplegament PAY-DEV](07-operacio-i-desplegaments/DESPLEGAMENT-PAY-DEV-2026-10-11.md).
Implementació local a `web/` i `sif/`; validació al hosting i desplegament pendents.

**INTRA DEV: auditoria de `motiu_canvi`, taules necessàries, permisos d'apartat, claus i 10 índexs**: [resultats i migració additiva](05-bases-de-dades/AUDITORIA-INTRA-DEV-MOTIU-PERMISOS-INDEXOS-2026-10-10.md).


**Promoció WEB acordada:** `web_pre` → `web` **només estructura validada**, seguida d'un trasllat separat de les dades productives necessàries de `gestio`; no copiar registres de preproducció. [Pla detallat](05-bases-de-dades/TRANSICIO-WEB-PRODUCCIO-web-2026-10-10.md).


**Nova WEB PROD planificada:** `web` (futura), mantenint `gestio` actual; traspassos de dades i futura còpia de PRE requeriran ordre i destí explícits. [Runbook de transició](05-bases-de-dades/TRANSICIO-WEB-PRODUCCIO-web-2026-10-10.md).

**Web/Intranet de nova generació:** [esquemes moderns per a les quatre BD buides, fonts legacy, integracions SIF i pla de migració a producció](05-bases-de-dades/ARQUITECTURA-OBJECTIU-WEB-INTRANET-2026-10-10.md). La creació real de taules i les proves E2E continuen pendents.


**Bootstrap dels quatre esquemes WEB/INTRANET buits:** [DDL real (80 WEB, 14 INTRANET), imports DEV/PRE i preflight](05-bases-de-dades/BOOTSTRAP-WEB-INTRANET-DEV-PRE-2026-10-10.md). Cap import executat al hosting.


**Decisions sobre esquemes duplicats:** [canvi de curs (UUID_EVENT) i conciliació TPV (baseline setembre)](05-bases-de-dades/CONTRACTES-CANONICS-CANVI-CURS-I-CONCILIACIO-2026-10-10.md).


**Bases de dades (inspecció real pendent):** [procediment phpMyAdmin per als deu esquemes](05-bases-de-dades/PROCEDIMENT-INVENTARI-FISIC-I-MIGRACIONS-2026-10-10.md). Aquestes consultes no substitueixen proves d'integració ni validació de deploy.



> **Bases de dades (confirmació 10/10/2026):** [Catàleg de bases de dades i entorns reals](05-bases-de-dades/CATALEG-DEV-TEST-PRE-2026-10-10.md). PAY = `sif_dev`/`sif_test`/`sif_pre`/`factures`; WEB = `web_dev`/`web_pre`/`gestio`; INTRANET = `intra_dev`/`intra_pre`/`intranet_prisma`. WEB i INTRANET **no tenen un esquema TEST independent confirmat**. Aquesta informació és de nomenclatura, no acredita el desplegament ni la configuració efectiva.

**Estat de l'espai:** estructura en ús i dossiers de diverses UC ja incorporats a `04-casos-us/`. El contingut es valida individualment; l'existència d'un dossier no acredita proves, integració completa ni desplegament. Aquest README no certifica com a vigent cap fitxa o diagrama històric.

La documentació històrica es conserva a [documentacio-pendent-validacio](../documentacio-pendent-validacio/README.md), que és la ruta acordada i ja existent a `main`. No fer un segon reanomenament; cal revisar-ne les referències, els enllaços i els workflows abans de retirar cap compatibilitat. No copiar ni reclassificar en bloc les fitxes antigues.

## Quatre perspectives obligatòries

| Perspectiva | Evidència exigida |
|---|---|
| ORIGINAL | Fitxer/ruta sota original/, commit i SHA de contingut; referència històrica, no necessàriament producció |
| ACTUAL PRODUCCIÓ | Versió i hash realment desplegats i comprovats en l'entorn corresponent |
| DESENVOLUPAT | Codi existent sota sif/ o canals, branca, commit, PR, estat de proves |
| FINAL | Objectiu acordat i justificat, sense atribuir-li desplegament |

Per cada afirmació distingim: **documentat**, **implementat**, **provat**, **evidenciat** i **desplegat**. Cap categoria implica automàticament les altres. Una prova de CI en estat failure o sense evidències no és prova superada. main no és sinònim de PROD.

## Organització objectiu

| Àmbit | Ruta de destinació (materialització progressiva) |
|---|---|
| Política documental i fonts | 00-governanca-documental/ |
| Arquitectura, fluxos i sistemes | 01-arquitectura-i-context/ |
| Bases de dades i migracions | 02-model-de-dades/ |
| HTTP, callbacks i integracions | 03-contractes-i-integracions/ |
| Fitxes, UML i traçabilitat | 04-casos-us/UC-XXX/ |
| Proves i evidències | 05-proves-i-evidencies/ |
| Compliment i versions AEAT | 06-compliment-aeat/ |
| Procediments operatius i versions desplegades | 07-operacio-i-desplegaments/ |

Les carpetes objectiu només s'han de materialitzar quan hi hagi contingut revisat i traçable, no amb fitxes inventades ni documents històrics copiats.

## Procediment transversal per a les UC

[Reconciliació del catàleg, decisions i treball integrat del 12/10/2026](../00-control/03-inventaris/reconciliacio-uc-2026-10-12/README.md): 142 identificadors amb fitxa, dos casos CSV sense ID i famílies funcionals pendents. Fotografia històrica; no certifica el tancament de les UC. Veure la [nota de vigència del 13/10](../00-control/04-auditories/2026-10-13-consolidacio-inventari-auditoria-768-773.md) per a les integracions posteriors.

Cada UC s'audita i s'executa al seu xat, amb el [protocol canònic de revisió i reorganització](../00-control/04-auditories/protocol-auditoria-i-reorganitzacio-per-uc-2026-10-09.md). Aquest protocol exigeix recuperar auditoria/PR existents, comparar ORIGINAL/ACTUAL PRODUCCIÓ/DESENVOLUPAT/FINAL, revisar les dependències i completar els UML i les proves per pàgina i apartat; el xat de reorganització només coordina els canvis transversals.

La [instrucció reutilitzable per als xats](../00-control/04-auditories/instruccio-xat-uc-2026-10-09.md) evita crear indicacions divergents entre UC. Cap resultat parcial o codi fusionat es converteix automàticament en UC acabada o producció desplegada.

## Contracte mínim d'una UC

Fitxa funcional; mapa de pàgines/apartats; PHP i JS amb rutes, mètodes, línies i commit; bases de dades, taules, escriptures, migracions i permisos; classes ACTUAL/FINAL, seqüència ACTUAL/FINAL, activitats ACTUAL/FINAL **per pàgina o apartat**; matriu de traçabilitat; proves executades; evidència reproduïble; GAPs, criteris d'acceptació i decisió de tancament.

No confondre els UML del codi ORIGINAL amb el comportament ACTUAL PRODUCCIÓ sense comprovació del desplegament. La vista DESENVOLUPAT es fixa per SHA; la vista FINAL descriu el futur.

## Auditories parcials amb fonts contrastades

- [UC-002 · frontera de cobrament, estat ORIGINAL / main / PR #242 i pendents de PROD](04-casos-us/UC-002/00-auditoria-baseline-cobrament-2026-10-09.md). **Auditoria estàtica parcial:** no equival a fitxa funcional/UML final ni a funcionalitat provada o desplegada.

## Fonts de control i inici de l'auditoria

- [Auditoria inicial verificada de l'estructura i migració](../00-control/03-inventaris/auditoria-baseline-main-bf4ab5e-2026-10-08.md)
- [Governança i decisions](../00-control/README.md)
- [Nucli executable del SIF](../sif/README.md)
- [Còpies de contrast](../codi-drive/README.md)

**Restriccions vigents:** no editar original/, no moure/reconstruir sif/, no eliminar evidències, no moure codi executable sense mapa de dependències, no modificar directament main ni desplegar en aquesta reorganització.
## Migracions WEB / GESTIO / INTRA / SIF

[Estat real, exclusió de la intranet antiga i límits d'UC011](05-bases-de-dades/MIGRACIO-ESTAT-I-LIMITS-2026-10-29.md).

[Classificació de 95 taules i 903 camps](05-bases-de-dades/MIGRACIO-MATRIU-TAULES-CAMPS-2026-10-29.md)
· [Procediment actual i scripts de transformació](05-bases-de-dades/MIGRACIO-CLASSIFICACIO-I-PROCEDIMENT-2026-10-29.md).

[Auditoria dels sis dumps, SQL/ETL, recomptes i dependències UC011/UC090](05-bases-de-dades/MIGRACIO-AUDITORIA-SIS-DUMPS-2026-10-29.md)
· [Procediment executable](05-bases-de-dades/MIGRACIO-PREPARACIO-EXECUTABLE-2026-10-29.md)
· [Mermaid ERD](05-bases-de-dades/MIGRACIO-MODELS-ERD-2026-10-29.md).
Preparació provada localment; sense aplicació a DEV ni desplegament.


**Complement d’execució C51 per al selector PHP (06/11):** [guia de panell/CLI i ús de phpMyAdmin](07-operacio-i-desplegaments/GUIA-MIGRACIO-C51-PANELL-2026-11-06.md), [proves específiques i límits](05-proves-i-evidencies/MIGRACIO-C51-PANELL-PROVES-2026-11-06.md) i [decisió](../00-control/01-governanca/DEC-MIGRACIO-C51-EXECUCIO-PANELL-2026-11-06-01.md). Complementa el transport complet sense reconstruir el runtime immutable ni els materials; no acredita migració real.
