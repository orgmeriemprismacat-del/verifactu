# DEC-CUR010-PREPARACIO-EDICIO-DIAGNOSTIC-2026-12-28-01

Data: 28/12/2026. Abast: CUR-010 / AL-012, preparació canònica de la baixa per anul·lació de l'edició. Petició de Meriem: corregir els bloquejos i integrar a main en mode transitori, sense activar cap flag. No és una nova regla fiscal ni una autorització per eludir controls econòmics.

## Evidència DEV i límit del diagnòstic

- Error real: OWNER_STEP · PREVIEW_UNAVAILABLE_OR_EXECUTION_BLOCKED · OWNER_PREPARE_CANONICAL_HANDOFF · IntranetCancellationCommand.php:35 (referència a311d5e55d593e5c). La línia era l'ensure compartit, no la condició fallida.
- Consulta WEB DEV facilitada per Meriem: els sis fills de LOGO 01/2027 tenen estat 0, DATA_BAIXA NULL, grup A, ID_CURS 2027LOGO01, DATAI 2027-01-11, una coincidència amb la lectura antiga curs/aula i phase NULL. Queda descartada l'absència d'aula per a aquest cas. No hi ha evidència d'una baixa o journal WEB creat en aquests sis fills. No es pot inferir l'estat economic PAY a partir d'aquesta lectura.
- No es pot acreditar la causa exacta de l'error genèric anterior amb aquestes dades. No generar una nova arrel; recuperar l'original.

## Implementació

- Estendre la correcció de perfil opcional de #2689 sense revertir-la. L'avís individual conserva l'autor personal obligatori; quan un fill CUR010 té l'avís individual explícitament suprimit i el nom falta, registrar només l'actor autenticat real al snapshot privat, mai una signatura pública fictícia. La signatura i els destinataris dels avisos del lot continuen sent del propietari central.
- El snapshot privat del lot verifica l'edició canònica original (any/mes/curs i cardinalitat 1), DATAI i títol. No depèn del grup individual; la baixa individual continua amb el seu lector original. Conservar exactament l'ordre TITOL/DATAI, digest i referència desats.
- Ampliar #2690: diagnòstic de la condició concreta, fill i pas als logs i només a Developer, amb codis fixos/no dades personals. Quan es recupera una arrel amb cobrament i gate existent de pagament desactivat, identificar-lo explícitament abans del snapshot, sense canviar-lo. Mantenir ACL, identitat, fence, classificació, concurrència, proves de cobrament, revisió/execució PAY, idempotència, FAC044, Moodle, avisos i finalització.
- Alternativa descartada: relaxar la validació global, saltar PAY o canviar la referència original. No es retira cap control de diners ni s'aplica cap DDL/cron/flag.

## Evidència i estat

IMPLEMENTAT: tres PHP i JS del circuit INTRANET; dues proves modificada/nova. PROVAT LOCAL: 12 suites PHP (incloses regressions de #2689/#2690), una Node i quatre lint PHP, sense connexions ni operacions reals. Evidència de la consulta WEB és de DEV abans del canvi, no acceptació de la release. MySQL/HTTP/SMTP, FTP i finalització del cas original a DEV: NV. PRE/PROD NV. Següent pas: transferència selectiva dels quatre fitxers runtime i recuperació del lot original amb Developer, sense modificar flags ni SQL. 
