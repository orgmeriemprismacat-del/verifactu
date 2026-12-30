# FAC-044 · Retest del circuit natiu a DEV — 30/12/2026

## Evidència física anterior al candidat
- Sessió d'INTRANET DEV i Gestió de devolucions accessibles. Quatre expedients antics QA només consulta; cerca, filtres, nom de curs, edició, imports, pestanyes de documents i historial, controls de formulari i peu visibles. Opcions no autoritzades inactives en els expedients només consulta. No s'han modificat ni creat expedients QA: Meriem prioritza el funcionament real, no el cens de 15.
- Factura original A2026/2947 visible en la pestanya relacionada; accés explícit a Facturació. El PDF contextual continua detectant pin de sessió divergent. El PDF a Facturació havia estat verificat en el retest anterior; no equival al PDF contextual.
- Baixa existent 125458, amb cobrament 180 EUR i factura A2026/2956: recuperació de revisió desada, accés a preparar la rectificativa i preselecció exacta de l'original al terminal fiscal correctes. En tornar a comprovar la mateixa baixa (mateixa referència, sense nova decisió) el botó es perdia.
- Rectificar imports: 503 INTRA, ref b23eabc4a661b628. Log aportat per Meriem: INTRA_MANUAL_RECTIFICATION_REJECTED action=grouped_members http=500 reason=PAY_REVIEW; INTRA_MANUAL_PAGE stage=AJAX_RECTIFICATION_WORKSPACE. No s'ha recuperat l'excepció interna PAY d'aquest error; no s'afirma que el 500 estigui resolt. No s'ha emès ni confirmat cap rectificativa, baixa, devolució ni traspàs.

## Correcció candidata
- Baixa: l'enllaç fiscal es conserva en tornar a verificar la revisió amb resposta OK, fase REVIEW, ticket i referència vàlids, aprovació habilitada i la resta de condicions prèvies preservades. Nova versió de cache JS.
- La línia del document rectificatiu canònic UC005 referencia la factura F1 original pel seu ID intern (SOURCE_TYPE RECTIFICATIVA), no la matrícula. El propietari PAY podia rebutjar aquesta rectificativa legítima per atribució de línia. Exclusivitat sota transacció i locks: arrel de matrícula exclusiva, document rectificatiu de línia única amb ID exacte, una única relació de diferències en ambdues direccions i cap assignació monetària a la rectificativa. La classificació i execució UC074/UC005 existents han de correspondre exactament al document. No modifiquem la projecció immutable ni habilitem titularitat, imports, reserves o moviments inferits; casos agrupats no s'amplien. INTRA només reconeix la forma de la relació en la revisió informativa.
- El terminal fiscal autenticat emet codis tancats de diagnòstic i una referència de PAY, log privat SIF_UC005_RECTIFICATION_FAIL amb tipus, SQLSTATE, errno i fitxer/línia (sense missatge cru). INTRA correlaciona la referència, mostra text català segur i manté el comportament de recuperació si el resultat d'una confirmació és incert.
- Mateixa ACL, gates, mode transitori, pins, imports, idempotència i autoritats fiscals. Cap nou flag, cron, migració o simulació.

## Proves locals
- 11 suites Node de contractes FAC044 i Gestió de devolucions PASS (sense DOM/HTTP/emissió); sintaxi JS PASS.
- PHP WASM lint dels sis PHP de runtime i de la prova PASS; prova pura fac044-linked-rectification-scope-no-db.php (12 comprovacions de forma i guardes) i fac044-ordinary-fiscal-scope-no-db.php (13) PASS. La prova DOM de baixa no s'ha pogut executar per absència de jsdom. No és acceptació de DEV ni de MySQL.
- Pendent: relectura, rectificació, baixa/ACK i expedient operatiu amb dades reals; anul·lació, devolucions totals/parcials, justificants, decisions i canvi de curs reals. Casos complexos ajornats segons DEC-FAC044-ESSENTIAL-DEMO-2026-12-29.

## FTP (PAY abans d'INTRA)
PAY:
- sif/public/api/factures/rectify.php
- sif/src/Service/EnrollmentCancellationExecutionService.php
- sif/src/Service/EnrollmentCancellationReservation.php

INTRA:
- intranet/app/IntranetCancellationCommand.php
- intranet/app/ajax/facturacio/facturaManual.php
- intranet/app/pages/alumnes-mostrar-alumne.php
- intranet/public/js/baixa-curs.js

No cal penjar proves ni documentació al servidor. No generar cap altre fitxer ni executar cron/SQL/activar flag. Reprendre la baixa original, no repetir l'emissió si existeix. En cas d'error de terminal, obtenir la línia privada PAY SIF_UC005_RECTIFICATION_FAIL amb la referència que ara indica INTRA. Cap secret.
Per al PDF contextual: no saltar el pin. Contrastar el fitxer desplegat i el pin de sessió configurat exactament amb les versions vigents de main (fitxers intranet/app/inc/comprovarSessio.php i intranet/app/SifInvoiceReadContext.php), FTP en mode binari; els identificadors de blob Git no són SHA-256 dels fitxers. No modificar pins a cegues. 
