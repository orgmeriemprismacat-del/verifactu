# FAC044 · Acció directa des de la INTRANET (DEV)

Decisió [DEC-FAC044-ACCIO-INTRANET-2026-12-28-03](../../00-control/01-governanca/DEC-FAC044-ACCIO-INTRANET-2026-12-28-03.md). Desplegar els fitxers del mateix commit de main, per FTP, en mode transitori. **No afegir ni activar flags, no generar fitxers d'autoritat per a la nova via, no executar SQL de dades.**

## PAY-DEV

Des de sif/ al directori corresponent de PAY (el DocumentRoot és htdocs/public):
- `sif/src/Service/Fac044OriginalTpvReturn.php`
- `sif/src/Service/PendingRefundCases.php`
- `sif/src/Service/EnrollmentCancellationRouteAuthority.php`
- `sif/src/Service/PendingRefundIntakePreparation.php`
- `sif/src/Service/PendingRefundRuntimeOwner.php`
- `sif/public/api/payments/pending-refunds.php`
- `sif/src/Service/EnrollmentCancellationApprovalProducer.php`
- `sif/public/api/enrollment-cancellations/manage.php`
- `sif/config/pay-domain-deployment.json`

Conservar connexions DEV sif_dev, web_dev, intra_dev, autenticació interna actual, i propietari/fence compartit ja qualificat i configurat. La pantalla i escriptura FAC044 i el propietari compartit han d'estar disponibles amb la configuració existent; no es canvia ni es força cap gate. La baixa segueix el gate UC006 pagat existent. No s'exigeix el gate antic de direct intake per a la nova acció, ni el de signed approval per a la baixa directa.

## INTRANET-DEV

Des de intranet/ al directori equivalent a l'actual INTRANET:
- `intranet/app/pages/gestio-devolucions.php`
- `intranet/public/js/gestio-devolucions.js`
- `intranet/app/IntranetCancellationCommand.php`
- `intranet/public/js/baixa-curs.js`
- `intranet/public/css/gestio-devolucions.css`
- `intranet/public/js/facturacio-analitzador-tpv.js`
- `intranet/app/PendingRefundInbox.php`

No cal cap fitxer nou a WEB, ni cap migració. No copiar configuracions example o secrets. Netejar la memòria cau del navegador si no es veu el nou formulari. Cap tasca nova a Comvive.

## Crons i fitxers que ja no calen per al nou circuit ordinari

- No preparar draft-roster.json ni regenerar OWNERSHIP/REQUEST, ni executar sif/scripts/process-fac044-course-owners.php, sif/scripts/issue-fac044-source.php, sif/scripts/publish-fac044-intake.php o les seves tasques programades per obrir aquests casos.
- intranet/scripts/cron/devolucions-incorporar-peticions.php no és una dependència del nou formulari ni de la baixa directa. Si només estava programat per aquesta preparació, desprogramar a Comvive després de comprovar si té peticions antigues pendents. No es manipula el cron real ni s'esborren peticions o certificats. Conservar els scripts de recuperació/compatibilitat per a l'històric, usos especials i UC090 que encara es tramiten per la via antiga.
- **No aturar** els crons de facturació, callbacks, projeccions, registre de retorns/justificants, notificacions i AEAT que realment mantenen el sistema.

## Prova real

1. A Gestió de devolucions, obrir «Obrir expedient d’un cobrament». Introduir l'ID real de matrícula i la comanda TPV/UUID/referència. Des de l'Analitzador TPV, l'acció del rebut conciliat preomple la referència.
2. Seleccionar motivació comercial real i import: per duplicat, indicar l'altre cobrament; per reducció, ha d'existir UC090 registrada. Comprovar i veure alumne, curs, factura, import i estat. La previsualització no crea cap cas. Confirmar només si escau. Repetir la consulta del mateix rebut: obrir el cas existent, no duplicar.
3. Per un cobrament ordinari que cobreix la matrícula, no inventar un excés. Iniciar la baixa des de Consulta alumne; triar el motiu/decisió real i acabar la resolució fiscal amb els serveis existents. Recuperar preparació i tramitar decisió de baixa; per a rebut directe únic i factura exclusiva, no cal el paquet extern. Confirmar la baixa acadèmica amb el recorregut vigent.
4. Si el rebut ja està vinculat a un expedient, recuperar-lo. No reutilitzar registres de prova com a acreditacions. Si el saldo està compromès, hi ha un rebut compartit, cobertura incompleta, o falta la rectificativa/classificació real exigida, revisar l'origen abans d'actuar; no forçar la reserva.
5. Validar l'aparició, cerca, imports, estats, factures, cancel·lar retorn i incidències. Registrar només retorns efectivament efectuats, amb justificació original i el circuit UC028 vigent. No fer devolucions bancàries per crear material de demostració.

**Els 15 cobraments:** cal motiu operatiu real per a cadascun, encara que la seva fila CHARGE sigui CONFIRMED. No hi ha creació massiva automàtica dels 15 ni verificació de les dades de DEV en aquesta PR. Les vies massives, multi-arrel i moviments de diners que exigeixen consentiment/atribució continuen en els propietaris existents. No es declara validada la demo física.

## Evidència local

11 fitxers PHP d'execució: lint PHP WASM PASS; 3 JS: node --check PASS; política operador 12 comprovacions, rebut directe 20, petició directa 58, disponibilitat, TPV original, reducció nativa UC090, context UC006: PASS. Contractes Node (nou operador, TPV original, simplificació prèvia, formulari, modal, canvi d'opció, enllaç de canvi de curs): PASS. La prova antiga cancellation-2008-approval-producer.php no completa l'exportació OpenSSL (línia 101) a PHP WASM; reproduït amb l'original de main, no atribuïble al canvi. No es declara PASS complet d'aquesta suite. MySQL 8, PHP natiu al hosting, flux HTTP autenticat, documents reals, retorn/rectificació i els 15 expedients DEV: NV. No s'han executat operacions financeres ni simulat cap cas operatiu.
