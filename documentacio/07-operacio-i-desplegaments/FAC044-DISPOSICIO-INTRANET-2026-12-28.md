# FAC044 · Anul·lació, traspàs i conservació directes

Mode transitori, sense noves autoritzacions externes per al circuit ordinari acotat. Desplegar els fitxers complets del mateix commit de main, per FTP. Referència [decisió](../../00-control/01-governanca/DEC-FAC044-DISPOSICIO-INTRANET-2026-12-28-04.md).

## PAY-DEV

Des de sif/ al directori corresponent a PAY, DocumentRoot htdocs/public:
- `sif/src/Service/EnrollmentCancellationApprovalProducer.php`
- `sif/public/api/enrollment-cancellations/manage.php`
- `sif/src/Service/NativeCourseCancellationProjectionOwner.php`
- `sif/src/Service/CourseCancellationPendingDecision.php`
- `sif/src/Service/NativeCourseCancellationReservation.php`
- `sif/src/Service/PendingRefundCases.php`
- `sif/src/Service/Fac044NativeDisposition.php`
- `sif/src/Service/PendingRefundRuntimeOwner.php`
- `sif/public/api/payments/pending-refunds.php`

## INTRANET-DEV

Des de intranet/ al directori equivalent a INTRANET:
- `intranet/app/SifInternalApiClient.php`
- `intranet/app/IntranetCancellationCommand.php`
- `intranet/public/js/gestio-devolucions.js`

WEB: cap fitxer nou. No hi ha migracions noves ni SQL de preparació. No hi ha cap flag nou ni s'activa cap existent; utilitzar només els gates ja habilitats de les accions corresponents i conservar connexions, ACL i fence compartit. No substituir secrets ni configuració per exemples. Si el JavaScript anterior continua en memòria cau, tornar a carregar completament la pantalla.

## Crons
Cap cron nou: no generar OWNERSHIP/REQUEST ni fitxers d'autoritat de traspàs/conservació per als casos natius acotats. Conservar les cues existents de facturació, callbacks, projeccions/ACK, evidències de retorn real i recuperació, així com la via externa dels casos especials o antics encara pendents. No es modifica el cron de Comvive.

## Prova funcional DEV (dades i decisions reals)
1. Anul·lar edició amb una matrícula ordinària pagada de rebut únic i factura exclusiva: revisar impacte i preparar la baixa. Completar la resolució fiscal real aplicable, inclosa la rectificativa en el circuit vigent. Reprendre curs: completar la decisió REVIEW sobre reserva i comprovar que FAC044 mostra l'anul·lació i la mateixa reserva. No doblar expedient, rectificativa ni lot en repetir.
2. En un expedient pendent de decidir de baixa/anul·lació amb origen íntegrament rectificat i reserva de rebut directe, obrir la fitxa de la matrícula de destí ordinària (mateix alumne i destinatari fiscal, F1 emesa i pendent amb capacitat). Previsualitzar traspàs, confirmar import i validar ACK WEB, saldo i factura. Repetir operació i verificar idempotència. Import superior, canvi de versió, destinació no vàlida o cobertura no acreditada han de bloquejar.
3. Per conservar total/parcial, escollir conservar o dividir a FAC044, indicar referència/acord i motiu. Verificar que la quantitat conservada es correspon exactament amb la cobertura fiscal vigent i els lots, i el romanent segueix reservat. Si no hi ha aquesta cobertura, revisar la resolució fiscal real; no alliberar la reserva ni generar crèdit artificialment.
4. Si anul·lació, comprovar també l'opció de canvi de curs; si baixa normal, no oferir l'opció específica d'anul·lació. Revisar llistat, cerca, imports, estats, factures i historial. Registrar retorns només efectuats realment.

## No cobert / DEV NV
No crea automàticament els 15 expedients, no simula devolucions, no emet una rectificativa nova sense classificació fiscal real ni una nova F1 de destí de manera implícita. Conservació com a crèdit lliure sense cobertura fiscal actual, rebuts compartits amb diferents propietaris, múltiples lots/arrels, garanties i compensacions indirectes resten fora d'aquesta via. Les proves físiques PHP/MySQL/HTTP i les dades reals DEV no s'han verificat. Codi: lint de 11 PHP i JS; 14 contractes purs locals; les proves no escriuen cap moviment.
