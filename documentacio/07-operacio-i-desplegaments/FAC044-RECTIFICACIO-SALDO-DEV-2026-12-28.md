# FAC044 · Rectificativa massiva i saldo lliure · DEV

Decisió [DEC-FAC044-RECTIFICACIO-SALDO-2026-12-28-05](../../00-control/01-governanca/DEC-FAC044-RECTIFICACIO-SALDO-2026-12-28-05.md). Mode transitori. Cap flag, migració, cron ni document d'autorització externa nou. Respectar els gates de les rutes existents (FAC044/CUR010/UC006, UC074 i UC005, consulta alumne i traspàs), ACL i serveis fiscals; no activar-ne cap per aquest desplegament.

## FTP

PAY DEV, mantenint el docroot i les rutes actuals:
- `sif/src/Service/Fac044MassCancellationRectification.php` (nou)
- `sif/src/Service/FiscalCorrectionCaseRuntime.php`
- `sif/src/Service/FiscalCorrectionCaseExecutor.php`
- `sif/src/Service/Fac044NativeDisposition.php`
- `sif/src/Service/PendingRefundCases.php`
- `sif/src/Service/PendingRefundRuntimeOwner.php`
- `sif/src/Service/StudentWalletDirectTransfer.php`
- `sif/public/api/enrollment-cancellations/manage.php`

INTRANET DEV:
- `intranet/app/IntranetEnrollmentWalletReader.php`
- `intranet/app/ajax/alumnes/consulta.php`
- `intranet/public/js/alumnes-mostrar-alumne.js`

WEB: cap fitxer nou. No cal executar SQL ni generar/acreditar un roster. Les dades existents s'han de validar i només tramitar casos reals de DEV legítims.

## Acceptació DEV pendent

1. Confirmar una anul·lació de curs amb matrícula pagada i cobrament directe únic, F1 exclusiva exempta (preu o cobrat). Comprovar que el fill UC006 i la rectificativa canònica UC074/UC005 es corresponen; el saldo fiscal net queda zero i l'expedient apareix pendent de decidir, amb reserva exacta. Reprendre *la mateixa* operació per comprovar que no es duplica factura, reserva o baixa.
2. En un expedient elegible, conservar tot l'import; en un altre, repartir entre retorn i conservació. Verificar que només baixa la reserva per l'import conservat, queda l'esdeveniment versionat amb el segell i no hi ha cap moviment bancari ni alta de crèdit duplicada.
3. A Consulta alumne → Gestió de diners, comprovar disponible real i motiu, preparar traspàs total o parcial a matrícula activa impagada del mateix alumne amb F1 de destí existent i capacitat. Confirmar una sola vegada i recuperar ACK original si cal; comprovar dèbit/crèdit de ledger, factura de destí i projecció WEB, i que el saldo disponible disminueix.
4. En cas d'error UNCERTAIN no reiniciar amb una referència nova ni editar SQL: recuperar la mateixa operació, verificar documents i moviments existents. Els casos fora d'abast han de continuar en revisió, no crear fiscalitat ni un saldo amb dades inferides.
5. Únicament proves autoritzades al DEV real; no cridar passarel·les de producció ni fer retors bancaris per provar una conservació.

Prova local: `php sif/tests/fac044-mass-rectification-free-retention-no-db.php` i `php sif/tests/fac044-native-disposition-no-db.php` (contractes purs; sense efectes). No prova d'integració real MySQL, PHP del servidor, AEAT ni dels 15 expedients; aprovació del criteri de classificació amb Facturació pendent.
