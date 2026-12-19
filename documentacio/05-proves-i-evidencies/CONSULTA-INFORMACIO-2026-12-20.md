# Consulta informació — increment DEV 20/12/2026

Branca #2208. No merge, flags, DDL executat, SMTP real ni desplegament.

## Codi recuperat
- Curs #2022: ruta canònica de consulta d'edició/aula, READ i sessió, enllaç same-origin. El detall de curs és read-only, no restaura el gestor d'edicions ni els escriptors antics. Els quatre accessos Moodle mantenen les rutes originals; els dos personals exigeixen usuari i curs exactes i una relació d'inscripció o qualificació històrica.
- Edició general/modal: auditoria xifrada persistent, intenció UNKNOWN abans del CAS (WEB pot ser MyISAM), resultats APPLIED/CONFLICT. Camp OBSERVACIONS_HUMANES separat amb flag, cap moviment automàtic de textos històrics ni marcadors PACK/REGAL. Correcció CERTIFICAT només no generat, sense OBS CERT històric, amb l'autoritat acadèmica Moodle existent i auditoria abans del CAS. Baixa, reactivació, dates, generació i mailing no es poden reescriure arbitràriament.
- GENERAT: 0 No generat; 1 Generat; 2 Estat especial. Original/intranet/Intranet.php 6504–6506 i 6626–6631 acrediten restriccions de canvi/baixa; no acrediten una denominació funcional més concreta.
- Pagament: previsualització i confirmació dels imports/fraccionament, recordatori i Desa i envia amb resguard; SMTP DEV via worker i destinatari QA explícit, només ACK exacte passa a SENT. La modificació del text d'acord administratiu requereix desar-la abans de la previsualització econòmica.
- Gestor pagador V2: mateixa resolució de capacitats i confirmació, transport natiu DEV exclusiu, generador canònic sota locks, revalidació del gate d'escriptura. Sense proveïdor d'enllaços arbitrari que pugui evitar la verificació canònica.
- #2198: servei privat issueEnrollmentInvitation amb gates DEV/PRE, coincidència de destinatari autoritzat, ús de cp2 vigent quan escaigui; CURS /pagament/, PACK i GRUP /pagaments/. El resguard CURS empra l'email acreditat pel compositor privat, revalida versió abans de SMTP i manté locks DEV OTP/CURS durant el lliurament. El renderer MIME només admet cp2 al host DEV. Recuperació històrica refusa un IDPAG revocat o versió antiga. L'operació acadèmica ACTIU encara ha d'invocar el servei des del seu propietari d'esdeveniments i imports: no publiquem l'API candidata sense aquesta garantia.

## Prerequisits abans de QA
- Aplicar les migracions `2026_12_19_intra_student_edit_audit.sql` i `2026_12_19_intra_student_human_notes.sql` de WEB DEV. Configurar secret d'auditoria privat de >=32 bytes i libsodium; concedir permisos mínims INSERT/UPDATE/SELECT d'auditoria al writer corresponent. No compartir el secret ni desxifrar via HTTP.
- Configurar els gates/dev providers segons els contractes existents (curs, notes humanes, course terms, pagador i OTP). Els proveïdors d'acreditació econòmica i PAY requereixen composició privada real. No activar-los automàticament.
- Executar les suites PHP afegides/modificades, MySQL 8 amb els motors reals, navegador Moodle i SMTP QA (casos reintents, revocació, pagador substituït, permisos i simultaneïtat).
- #2023: DNI i CORREU continuen read-only. Falta decisió d'abast de la correcció d'identitat i integració amb relacions, USUARI, contactes OTP, SIF i historial. Sense UPDATE massiu ni mutació fiscal d'originals.
- #2024: falta política específica de correcció de certificats emesos i metadades de baixa; el circuit existent no es pot eludir. Falta acord per a camps amb significat/efectes externs (PERENNE, INSC_MAILING, DATA_INSC).

## Evidència
Node v24.24: `node --check` dels tres JS modificats; test-consulta-pagament-v3.cjs 11 PASS; test-course-detail-deep-link.cjs 5 PASS. Aquest entorn no disposa d'intèrpret PHP ni credencials de DEV: proves PHP preparades, no executades. Cap afirmació de QA complet ni enviament real.
