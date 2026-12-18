# Recuperació de converses novembre-desembre 2026

Recuperació parcial de converses anteriors el 18/12. Els resultats reportats per assistents no són verificació directa GitHub. Contrastar registre canònic, PR, SHA i proves abans d'implementar.

| Data | Àmbit | Informació recuperada | Naturalesa |
|---|---|---|---|
| 05/11 | UC015 PACK #1571 | PACK íntegre, confirmació fiscal dos passos, IDPAG únic RID/RH1, respostaPagamentPack.php, CONFIRMED contrastat amb factura/assignacions, idempotència; compra real pendent aleshores | Regles reportades |
| 05/11 | #1577 DEC-EVID-SIF-2026-11-05-01 | Convenció evidències E01–E14/T01–T11/F01–F14, 106 tipus; RH1 inscripció no és hash fiscal | Decisió reportada |
| 10/11 | #1682 | AEAT PENDING, PDF/QR absent i correu sense factura: resolució conjunta reportada integrada; workers i proves reals no acreditats | Històric |
| 11/11 | #1684 | SMTP WEB.params/autentificacioPagament, outbox ant duplicats; mantenir oberta fins validar | Decisió reportada |
| 11/11 | #1677 | Motius/documentació descomptes 5–8 als correus, fora assumpte, còpia genèrica i adjunts; desplegament pendent aleshores | Històric |
| 15/11 | UC116/UC020b #1814 | apartats.ROLS_VISUALITZAR consulta, ROLS_EDITAR aprovació/denegació; sense administrador documental ni permisos addicionals | Regla reportada |
| 15/11 | UC020b/UC107 #1803 | UC020B_ENROLLMENT_ALREADY_EXISTS, alerta original de duplicat, diferenciar altres HTTP409; ALREADY_ENROLLED, cache busting JS; merge reportat 12a3c319f2babd4062fc42967395d4f1a3c418d9 | Aprovació usuària recuperada; implementació reportada |
| 26/11 | #1982 | Apartat propi, múltiples inscripcions/alumnes, receptor fiscal, dades alternatives, factura abans de pagar i validació fiscal ajornats segons conversa 09/12 | Decisió reportada; abast exacte a verificar |
| 28/11 | #2081 REGAL | NO-GO històric, 17 fitxers; no assumir vigència | Històric |
| 07/12 | UC087 #2133/#2134 | Revisar consumidors NIFC/DNI i esquemes abans de migrar; reutilitzar Uc087LegacyStudentAccount.php, preservar claus històriques, no canviar UC107 unilateralment; separar comprador, pagador, receptor fiscal i bescanviador | Petició usuària i regles reportades |
| 07/12 | #2131 REGALA/BESCANVIA | Hash immutable, outbox, bundles històrics, assumpte abans claim SMTP, miralls WEB/PAY i manifest, reintents SENT/SENDING, rollback, fingerprints i privacitat | Històric reportat |
| 07/12 | #883 | Distingir càrrega WEB.fact_rels, conciliació i writer noves operacions | Regla reportada |
| 07/12 | #1914 | DEC-GIT-PREPROD-PROD-2026-11-17-01, promoció entre entorns | Decisió reportada |
| 08/12 | #2145 | Reconciliar #2108/#2110/#2145 sense perdre correccions; REGAL/USAT CONSUMED, transacció finalitzada, matrícula/UUIDs coincidents i moviment fons; draft fins proves | Aprovació reconciliació recuperada; criteris reportats |
| 09/12 | UC087 #2067/#2077 | Tancar #2067 substituïda per #2077 fusionada, preservar validacions documental/postal i UC107; Uc087EnrollmentDocumentInput, HTTP422, TIPUS_DOCUMENT/PAIS_EMISSOR_DOCUMENT/PAIS_DOMICILI, reintents històrics i WEB/PAY | Instrucció usuària recuperada; execució reportada |
| 09/12 | #1134 #812 #835 | Ajornament prova documental reportat; merges #812/#835 no acrediten proves integrals | Històric |

## Migracions UC087 a contrastar
- 2026_10_24_uc087_student_document_type.sql
- 2026_11_28_uc017_gift_buyer_document.sql
- 2026_10_26_000002_uc087_academic_participant_capacity.sql

No executar ALTER TABLE sense verificar esquemes WEB-DEV/SIF-DEV i autorització.

## Proves i evidències
La conversa 07/12 reporta 54 captures, 50 escenaris i cobertura de 143 UC per #1577/#1571. Adaptar evidències al període transitori sense QR ni enviament AEAT quan correspongui; no confondre catàleg amb proves executades. Verificar xifres al dossier original.

## Propostes no aprovades
La conversa 13/12 sobre UC028 proposava acreditació per Gestió amb justificant, només avisos interns i conciliació de pagaments històrics sense cobrament fictici. No tractar aquestes propostes com aprovacions; contrastar decisions posteriors.

## Seguiment
La responsable va exigir el 07/12 targetes petites amb etiquetes per tota feina, incidència i millora. Les xifres de targetes reportades en converses no acrediten l'estat actual de Trello.
