# FAC044 · Retest real, coherència de desplegament i originals amb descompte · 30/12/2026

## DEV observat
- La responsable demana verificar el funcionament de l'apartat, sense necessitat de recuperar ni crear els 15 expedients antics. No s'han alterat dades de prova.
- Sessió real, llistat, filtres, quatre expedients només consulta, capçaleres amb nom del curs, imports, pestanyes i historial funcionals. Formulari retorn: tipus total/parcial, data, TPV/transferència, referència, selector de justificant i peu Indicar un problema/Cancelar retorn visibles. Correctament bloquejats als casos QA només consulta; no són prova d'una confirmació operativa.
- Pendent de decidir: targetes Sol·licitar devolució i Conservar diners visibles però inactives a QA; el canvi de curs està condicionat per l'origen anul·lació de curs i l'elegibilitat autoritativa. Obertura directa de cobrament mostra el formulari d'excés, duplicat i reducció; no s'ha afirmat un motiu inexistent ni reservat diners.
- A2026/2947 es consulta pel context FAC044: total fiscal 180 EUR, línia directament atribuïda 200 EUR (la projecció adverteix que no mostra totes les línies). Aquesta observació no prova la forma de la línia negativa; la diferència apunta a revisar la conciliació d'originals amb descompte. PDF contextual manté «el pin de sessió no coincideix amb el fitxer desplegat».
- Recuperació de baixa 125458, mateixa referència CANCEL-eb542ebd3394a7ebeb601dff6bbdf356, 180 EUR i A2026/2956 correctes en revisió desada; cap baixa/reserva confirmada. Accés Preparar rectificativa visible. Terminal de factura A2026/2956 cerca i selecció correctes, Rectificar imports HTTP 503 amb referència 7997371b5584daca. Missatge genèric anterior a diagnòstic nou; no inferir l'excepció interna PAY.
- **Desplegament no alineat:** l'HTML real de Consulta alumne carrega /js/baixa-curs.js?v=2008-9-v30-contextual-fiscal; main actual v32-fac044-linked-fiscal-partial-payment. No es pot considerar DEV validat amb #2840 i les correccions ordinàries posteriors.

## Correcció tècnica
El classificador fiscal permet un original ordinari amb una única línia positiva de matrícula i descomptes negatius inequívocament del mateix original (mateixa matrícula o sense identificador independent, suma exacta, IVA exempt i un únic desglossament). La conciliació posterior de la baixa pagada exigia que tota línia fos INSCRIPCIO, bloquejant la reserva després d'una rectificativa manual legítima. Es reutilitza la mateixa prova fiscal de lectura per a l'arrel exclusiva, amb factura F1 original en estat ISSUED/RECTIFIED, bloqueig de totes les línies i registre ALTA immutable, exacta execució UC005 vinculada a l'esdeveniment UC074, total net i font controlats. El camí existent continua fent la resta de proves d'imports, classificació, arrel i rectificativa, titularitat i reserva; no s'admet cap altre propietari ni s'infereix una acreditació. Només s'aplica al recorregut pagat amb rectificació efectiva (no al camí NO_FISCAL_EFFECT, no a originals agrupats, no amplia l'àmbit de l'emissió automàtica AL012 ni CUR010, ni autoritza conservar/traspassar saldo). La prova d'emissió continua ISSUED-only. No s'ha modificat cap decisió fiscal; criteri AL012 pendent de validació fiscal segons DEC-FAC044-INDIVIDUAL-RECTIFICACIO-2026-12-30-01.

## Proves locals i estat
- 28 comprovacions pures de l'abast ordinari i del descompte, incloent rebuig d'original RECTIFIED per emissió, titular/matrícula diferent, línia aliena, import no conciliat, estat històric, IVA i absència de desglossament; PASS PHP WASM.
- Contracte d'enllaç UC005 PASS; 41 comprovacions de rectificació individual, fracció i conservació protegida PASS. Lint PHP i JS PASS; 11 suites Node FAC044/refund PASS sense DOM ni HTTP.
- No s'ha emès ni confirmat document, baixa, devolució, canvi de curs, retenció o traspàs. Pendent acceptació física després de desplegament, especialment adquisició/validació de justificant real, moviment bancari prèviament executat i recuperació, cancel·lació/incidència/represa sobre expedients operatius i anul·lació massiva. No es registra ni inventa cap cobrament, motiu o titularitat; casos complexos ajornats segons DEC-FAC044-ESSENTIAL-DEMO-2026-12-29.
- Flags, ACL, gates, mode transitori, pins, crons i esquema intactes. No GO de circuit complet DEV.

## Paquet de publicació coherent (des de main)
Com que s'ha confirmat versió v30 carregada, aplicar els fitxers FAC044 que han canviat després d'aquell candidat, amb les dependències del nou abast de conciliació.

PAY DEV (arrel FTP plana htdocs; no afegir directori sif):
- sif/public/api/factures/rectify.php
- sif/src/Service/FiscalCorrectionClassifier.php
- sif/src/Service/EnrollmentCancellationExecutionService.php
- sif/src/Service/EnrollmentCancellationReservation.php
- sif/src/Service/Fac044IndividualCancellationRectification.php

INTRANET DEV:
- intranet/app/IntranetCancellationCommand.php
- intranet/app/ajax/facturacio/facturaManual.php
- intranet/app/pages/alumnes-mostrar-alumne.php
- intranet/public/js/baixa-curs.js

Per PDF contextual, FTP binari i pins de blob Git vigents: comprovarSessio.php 5852b3560787d877a6c6a3373c72fe26097bf46d, SifInvoiceReadContext.php 14e20c6ea27cf042eda2a7e7bf955d6a1b54e99d. Són valors de referència només si els fitxers desplegats corresponen a aquella versió; no són acreditació de bytes desplegats. No desactivar el pin. No activar flags. Recarregar la fitxa i verificar v32, recuperar la mateixa baixa (no duplicar), tornar a preparar la rectificativa i, si encara falla el terminal, contrastar el log privat SIF_UC005_RECTIFICATION_FAIL amb la referència PAY del candidat actual. No cal cron, SQL ni generar fitxers d'autorització de prova.
