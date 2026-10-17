# UC-111 — Reauditoria i consolidació selectiva (18/10/2026)

**Fotografia fixada:** main 6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6 (arbre 12d4ac73647e21b230ab4ae82378598b09144f55). Primera consulta main: 3c5a869d487c6e66fc980ccf50a9700239af5a7f. Main avançava concurrentment. Estat del hosting: NO VERIFICAT. Aquest lot no fa merge, desplegament, SMTP, BD ni flags.

## Governança, decisions i contracte

Revisats AGENTS.md, README del repo/sif/documentació, registre-decisions.md, PROTOCOL-DECISIONS-2026-10-11.md, la fitxa, matriu i UML canònics d'UC-111, l'informe del merge #900 i les PR candidates.

La decisió DEC-USOC-JASOM-SALDOS-2026-10-15-01 és ACORDADA i integrada a main: la validació de Secretaria no concedeix saldo; aquest neix exclusivament després del JASOM completament facturat, cobrat i conciliat, nominatiu, una vegada per titular, parcialment consumible i amb caducitat. El codi de correu és opcional per a la reserva per titular verificat. És descompte promocional, no diners disponibles, i mai un càrrec bancari. Aquesta PR no modifica política comercial, imports, decisions de Secretaria ni regles fiscals.

## Recorregut i punts de recuperació

| Acció | Productor, consumidor i dades a main | Estat / recuperació / propietat |
| --- | --- | --- |
| A111-01 Alta JASOM | WEB ajax/enviarInscripcio.php escriu inscripcions i recent_titulat; NovicePromotionEnrollmentStager prepara commercial_operation i discount_validation al SIF. | No acreditar els INSERT com una unitat atòmica ni la connexió WEB→PAY activa. PR #1109 prepara atomicitat+outbox; #1018 prepara staging/recovery HMAC. OPEN/DRAFT. |
| A111-02 Evidència | WEB ajax/enviarImatgeSocRecentTitulat.php encara fa move_uploaded_file a resguards/ amb extensió del client, difon /ajax/carnets/ per correu; NovicePromotionEvidenceService existeix al SIF amb discount_evidence privat però no és el consumidor real de la ruta. | NO-GO públic. #878 quarantena 503; #965 custòdia immutable/MIME; #1044 receptor WEB→PAY/portal verificat. Totes candidates, no main. |
| A111-03 Secretaria | INTRA ajax/alumnes/sendMsgValidatProfessorNovell.php retorna 503 abans de carregar dependències. LegacyNoviceDecisionWriter faria CAS VALIDAT 0→1/2 sense SMTP; SIF manage.php rep HMAC i projector/journal. | #915 té preclaim, journal/outbox i reintents; #878 guards. No suprimir 503 fins al cutover complet, sessions/rol/CSRF, dos MySQL, falles entre commits i SMTP. Issues #311/#755 obertes. |
| A111-04 Pagament / concessió | JasomNovicePaymentGate impedeix preparar pagament amb validació pendent; InvoiceLinkService i GrantService validen fact_rels, factures F1/F2 PAID, caixa neta confirmada, titular, validació i unicitat de grant. | Grant idempotent i cap dret abans del cobrament íntegre. Reconciliador i CLI de proves existents; CLI operatiu segur encara candidat OFF a #1046. No inferir un grant de Redsys sol. |
| A111-05 Codi / avisos | CodePreparationService xifra token i prepara outbox després de grant; DeliveryAttemptService claim/revalida; PrivateMailWorker transporta mateix token. | Sense SMTP ni destinatari verificat d'entorn. Timeout incert exigeix reconciliació. Provider accepted no implica entrega ni exactly-once. El codi no és requisit del saldo nominatiu. |
| A111-06 Reserva / aplicació | NovicePromotionRedemptionService reserva sota lock, confirma amb preu/factura final i allibera segons estats; commercial_entitlement_event i novice_promotion_application. | Nucli main, però consumidors WEB/PAY finals i E2E no verificats. Coordinar UC-020d. |
| A111-07…12 | Serveis de transferència, saldo derivat, lineage, refund/recovery al SIF. | Presència de classes NO acredita connexió real a baixes/canvi de curs ni decisions fiscals/rectificatives. Revisió específica i proves pendents. |
| Consulta saldo | NovicePromotionStudentSummaryService al SIF, read-only. | UI Intranet #970, saldo del titular Moodle #1061, JS compartit #1130 estan en branca; no autoritzar saldo per UUID/token exposat ni per identitat aportada pel navegador. |

Persistència principal: WEB inscripcions + recent_titulat; SIF commercial_operation, commercial_operation_party, discount_validation, discount_evidence, novice_promotion_grant, commercial_entitlement, commercial_entitlement_event, novice_promotion_application, novice_promotion_code_outbox, factura, fact_rels, payment_transaction i payment_allocation. Rols/sessió INTRA, HMAC WEB→PAY, fitxers privats i transport mail són dependències separades. Taules i migracions efectives NO verificades.

## Contrastos original / codi-drive / main

| Ruta | original blob | codi-drive blob | main blob | Classificació |
| --- | --- | --- | --- | --- |
| web/ajax/enviarInscripcio.php | 2c730d91 | 8bbb14c7 | 1268f890 | ADAPTAT, conservar millores main; atomicitat JASOM de #1109 pendent de promoció, no copiar original. |
| web/ajax/enviarImatgeSocRecentTitulat.php | 7be648bf | 5719ff2b | 5719ff2b | PENDENT DE SUBSTITUIR: codi-drive igual a main NO vol dir segur. #878/#1044/#965 tenen franges pròpies. |
| intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php | 6a1697ea | 98c90c8f | b65a832d | ADAPTAT fail-closed a main; cutover en #915/#878 pendent. |
| intranet/js/alumnes-mostrar-alumne-uc111.js | font històrica | 787605d9 | ABSENT | PENDENT de promoció revalidada, a #970 i dependència #1130; no copiar-lo aquí. |
| sif/src/Service/NovicePromotionGrantService.php | no port directe | no és font canònica | 370dc6fc | JA CONSOLIDAT en SIF, no duplicar. |
| sif/scripts/preflight-novice-promotion.php | n/a | n/a | 458019bc | ADAPTAT en aquesta PR per redacció diagnòstica. |
| Documents UC-111 antics / 48 UML històrics | font anterior | font històrica | dossier parcial vigent | NO PROMOCIONAR sense rellegir codi per cada acció i consumidor. |

#900 és MERGED a main i DEC-USOC-JASOM-SALDOS ja està integrada; també #762 (503) i #825 (guards preparatoris) fusionades, no activar-los. #878, #965, #970, #915, #1109, #1018, #1044, #1046 i #1061 segueixen OPEN/DRAFT en el tall; NO donar la seva funcionalitat per integrada.

**SUPERADA PER aquesta fotografia**, exclusivament, l'etiqueta d'estat main/branques a les notes antigues del README UC111 de 09/10. Els contractes, antecedents i UML històrics es conserven sense reescriure'ls. No s'inventa cap decisió nova.

## Canvi executable propi (fora dels altres fronts)

A main, sif/scripts/preflight-novice-promotion.php copiava directament el getMessage() de les excepcions de connexió SIF i WEB a errors.sif_database / errors.legacy_database del JSON. El driver pot exposar host, DSN, SQL o detalls interns sensibles. El canvi substitueix els missatges crus per NovicePromotionPreflightError::publicCode(), amb UC111_SIF_DATABASE_PREFLIGHT_FAILED i UC111_LEGACY_DATABASE_PREFLIGHT_FAILED i fallback genèric. Es conserven els checks booleans, failed i la identificació del canal afectat; sense nou SQL ni mutacions.

Fitxers d'aquest lot: sif/scripts/preflight-novice-promotion.php, sif/src/Service/NovicePromotionPreflightError.php, sif/tests/run-uc111-preflight-error-pure.php i aquest dossier. Les altres PR esmentades no han estat modificades.

## Proves i veredicte independent

**Revisió estàtica:** main, PR i blobs Git llegits. Entrada secretaria 503 i upload insegur reproduïts per lectura de codi, no per HTTP.

**PHP local 8.4.24:** lint del nou helper i runner: PASS. Nou runner: 9 PASS / 0 FAIL en còpia local fidel del helper/test publicats, però amb fixture reduïda del wiring del preflight. Els quatre casos de política i no exposició de secret sintètic executen PHP real; els cinc controls de wiring corresponen a la fixture. El wiring del fitxer complet publicat s'ha inspeccionat separadament via GitHub. **No presentar les nou proves com una execució integral de la font real.** Reproducció sobre checkout íntegre: php sif/tests/run-uc111-preflight-error-pure.php.

**NO EXECUTAT:** sif/tests/run-uc111-tests.php perquè TestDatabase::fresh() reinicialitza la BD TEST; tampoc MySQL aïllat/2 sessions, HTTP HMAC/CSRF/rols, navegador, filesystem real, antivirus, SMTP, Redsys, AEAT, E2E, ni CI d'aquest HEAD amb passos observables. Proves PASS històriques d'altres PR no es traslladen a aquest SHA.

**NO-GO funcional conegut:** secretaria 503 és expressament intencional i l'upload de main encara és legacy. Les alternatives estan en PR coordinades; no són defectes solucionats per aquest lot.

**Preparació d'entorn posterior:** verificar WEB web_dev ↔ PAY sif_dev i INTRA intra_dev amb credencials separades; SIF_ENV, SIF_INTERNAL_NOVICE_PROMOTION_SIGNED_PATH i HMAC/rols; clau de xifrat/versió fora de Git; arrel documental real fora DocumentRoot; esquemes i índexs sense aplicar res ara; matrícula JASOM, document titular, decisió 0/1/2, cobrament parcial 50+70, callback repetit, grant únic, reserva/consum parcial, fallades entre commits, reconciliació i permisos. Els tests d'entorn expressament ajornats continuen ajornats.

**Estat de lliurament:** DOCUMENTAT aquest lot; IMPLEMENTAT correcció de preflight EN BRANCA; PROVAT política pura local limitada; VERIFICAT E2E = NO; DESPLEGAT = NO. **UC-111 completa = NO.** Cap merge, desplegament, FTP, DDL, migració ni flag autoritzat o executat.
