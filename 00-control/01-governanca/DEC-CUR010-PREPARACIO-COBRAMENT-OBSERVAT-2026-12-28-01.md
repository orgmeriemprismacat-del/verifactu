# DEC-CUR010-PREPARACIO-COBRAMENT-OBSERVAT-2026-12-28-01 · Preparació UC006 i acreditació dels rebuts

- **Data:** 28/12/2026.
- **Aprovació i abast:** instrucció de Meriem de corregir fins al final el circuit CUR010 i integrar a main, mode transitori, cap flag. UC006/FAC044/Avisos. Sense canvi dels criteris fiscals o de devolució.
- **Evidència real comunicada:** DEV, `OWNER_STEP · CUR010_UC006_PAYMENT_UNVERIFIED · OWNER_PREPARE_CANONICAL_HANDOFF · IntranetCancellationCommand.php:816`, ref. a33f8ae48968b646. El catch inclou transport, resposta, revisió de mètodes i canvi de la fila. No permet determinar el motiu HTTP/SQL concret sense el log corresponent.

## Decisió i límits

El lot original ja té l'admissió, el cens i el traspàs d'UC006 acreditats per l'arrel persistent (PR #2679). El cercador d'AL012 és informatiu; un cobrament WEB positiu encara no reconciliat pot impedir que s'arribi a l'aprovació PAY que ha de conciliar-lo.

- Un import WEB positiu vàlid, rellegit exactament sota la protecció original, permet preparar només l'intent REVIEW amb el mateix import; no acredita el cobrament, mètode o propietari ni l'aprovació. Es mantenen la traça de font, validació del cas, fons i factura, reconciliació històrica, rectificació, reserves, ACK i bloqueig acadèmic fins a decisió econòmica acreditada. No es modifica el circuit de baixa individual.
- Un import zero continua requerint absència de mètodes acreditada explícitament i les validacions de zero/no factura o de rectificativa de F1 no cobrada ja existents. No es tracta el timeout, error o revisió com a absència de diners.
- El lector de zero i els avisos utilitzen una acció de lectura `ordinary_payment_methods` de l'endpoint HMAC CUR010 existent. Actor ACL, arrel immutable, fill ordinari, lease, marcador i binding rere comprovació. No hi ha una nova API pública, cap nou rol, ni relaxació de l'ACL d'AL012. Lectura de zero només sense transacció WEB, sense lock de FLOW de PAY; font WEB revalidada. Lector històric GESTIO existent obert de manera lazy. 
- Per als avisos d'una baixa pagada ja completada amb reserva íntegra, PAY pot projectar els mètodes a partir de la traça durable UC006, hash exacte dels lots, llinatge físic, factura atribuïda i CHARGE confirmat. No s'infereix el mètode de la factura, principal o IDPAG. Si manquen evidències per aquest camí, usar el cercador canònic de mètodes; sense prova l'avís continua pendent, no es crea una etiqueta de mètode ni s'envia correu inventat.
- Diagnòstics `CUR010_ZERO_PAYMENT_METHOD_UNAVAILABLE` i `CUR010_ZERO_PAYMENT_EVIDENCE_CONFLICT` separats; correlació segura, sense SQL ni dades personals al log.

**Alternatives descartades:** exigir la classificació AL012 abans de persistir un REVIEW positiu, tractar un error de consulta com a zero, acceptar un import WEB com a cobrament confirmat o activar flags. Cap modificació DDL, triggers, SQL rutinari, cron o secrets.

## Proves i desplegament

IMPLEMENTAT i PROVAT localment (PHP WASM): 16 contractes nous sobre observació, mètode negatiu, manca de prova, lots i binding; lint 10 PHP; 8 suites PHP CUR010 existents i Node workspace PASS. Proves de contracte sense BD/HTTP; sense execució real o simulació d'anul·lació DEV. MySQL/HTTP/SMTP real i FTP NV.
Pujar primer els dos fitxers PAY (`sif/src/Service/Cur010HmacEconomics.php`, `sif/public/api/courses/course-status.php`), després els sis fitxers INTRA (`intranet/app/IntranetCancellationCommand.php`, `Cur010IntranetBatchOwner.php`, `CourseCancellationBatchExecutor.php`, `CourseStatusExecutionBridge.php`, `Cur010CommandDiagnostics.php`, `SifInternalApiClient.php`). No modificacions a WEB; mantenir les versions anteriors compatibles. Recuperar LOGO 01/2027 amb b9d3ae7f38c3b72f84b67bac139e87a6, mai crear una segona arrel. Verificar recepció de la decisió, baixa, estat d'edició, expedients i avisos reals. PRE/PROD no qualificats.
