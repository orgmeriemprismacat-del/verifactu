# Cobrament manual posterior de factures PACK/GRUP — revisió
Data: 2026-10-12. PR #707. Encàrrec de Meriem: assegurar atribució per inscripció i conservar-la després de canvi, baixa, compensació o devolució.

## Regles aplicades
DEC-FRAC-2026-10-11-01 i 05: cobrar sobre la factura existent sense duplicar emissió; conservar pagament, factura, línia, inscripció i procedència original. No es modifica cap regla fiscal ni s'aprova un nou tractament.

## Revisió del codi
- ManualSharedExistingInvoicePaymentService prepara un CHARGE, N assignacions i lots EXTERNAL_ALLOCATION amb shared_receipt_fund_ownership, en una transacció.
- La ruta exigeix aprovador comptable backend, flag DEV/TEST i cobertura comercial immutable. No és un endpoint operatiu connectat a la intranet.
- CourseChangeFundReconciliationService i EnrollmentCancellationFundReconciliationService consulten reconcileExistingPaymentAttributions abans de reconstruir lots. La reconstrucció només admet un únic origen no ambigu; una factura compartida incompleta falla amb 409.
- La cobertura del nou cobrament rebutja moviments previs de canvi, compensació o devolució: no ofereix encara cobrament posterior automàtic sobre una família fiscal transformada.
- Replay: s'ha afegit DATA_MOVIMENT a la lectura i comparació de la identitat immutable. Data canviada o absent retorna 409 abans de llegir lots. Es conserva el pagament original després d'operacions posteriors; no es recalcula amb el saldo actual.
- Afegida regressió negativa per data divergent/absent. No s'ha executat PHP en aquesta sessió (CLI PHP no disponible); lectura posterior verifica contingut remot exacte, no sintaxi ni comportament MySQL.

## Criteris pendents per completar l'encàrrec
1. Integrar aprovador comptable autenticat i autorització real del backoffice; no passar atribucions del navegador com a evidència.
2. MySQL 8 aïllat: dues inscripcions, rebut 80 + segon rebut 120, una i múltiples factures; quadratura per UUID_PAYMENT i factura, línia, inscripció i titular.
3. Provar rollback al lot N, replay, data/import divergents i dos processos amb lock UC-021/Redsys.
4. Sobre els lots originals, executar canvi → baixa → compensació i devolució, comprovant cadena d'origen, titularitat i no duplicació. Beneficiari bancari i efectes fiscals UC-074 requereixen validació separada.
5. Provar replay del rebut original després d'aquestes operacions sense nova factura, CHARGE, lot ni reassignació.
6. Adaptar el cobrament nou després de transformacions a la família fiscal completa amb proves; el rebuig actual és una protecció, no implementació d'aquest cas.
7. Validació al hosting per FTPS/navegador/phpMyAdmin; no executar suites destructives a sif_dev ni publicar runners CLI com endpoints.

IMPLEMENTAT: connector #707; correccions de replay a la continuació #711.
PROVAT/VERIFICAT PHP, MySQL i E2E en aquesta sessió: NO.
Connector #707: INTEGRAT a main (fusió concurrent observada en revalidar).
Correcció DATA_MOVIMENT, regressió i aquest document: només a la branca de continuació; no integrats a main. DESPLEGAT: NO ACREDITAT.
No considerar aquest document ni la correcció puntual com a tancament funcional.

## Continuació de la revisió — PR #711

El COUNT anterior del replay només detectava titularitat absent, SOURCE_TYPE diferent o UUID_OPERATION diferent. SQL `NULL <> valor` no és TRUE: un lot amb UUID_OPERATION NULL podia superar la comprovació. Una fila de titularitat existent amb pagador, propietari o evidència buits tampoc es rebutjava.

Correcció: lectura bloquejada de tots els lots EXTERNAL_ALLOCATION originals amb la seva titularitat; comparació estricta de UUID_OPERATION, source, moviment, quantitat de lots i identitats. DIRECT exigeix mateix pagador/titular; THIRD_PARTY/ASSIGNMENT exigeixen titular diferent i evidència no buida. No s'inventa evidència ni s'actualitza cap lot en replay. La quantitat de lots ha de coincidir amb la comprovació global de quadratura.

Quatre regressions noves preparades: titularitats originals completes; NULL/origen incorrecte/camps absents/base contradictòria; lots absents/duplicats; replay repetit amb PDO de només lectura que rebutja consultes de saldo mutable i moviments derivats. Aquest últim és una prova de control de flux sobre fixture, NO una execució de canvi/baixa/devolució real ni prova de locks MySQL.

Diagnòstic de només lectura per phpMyAdmin: `sif/database/diagnostics/2026_10_12_manual_shared_original_receipt_readonly.sql`. Comprova imports i titularitat originals dels rebuts MANUAL_SHARED sense mostrar referències de titularitat ni dades bancàries. No valida tots els descendents de provenance ni substitueix E2E.

Aprovador comptable autenticat i documentació suficient: dependència #713, encara PENDENT DE DECISIÓ. L'encàrrec CONTINUA no designa cap aprovador ni converteix una proposta de #713 en regla acordada. El cobrament nou sobre famílies transformades continua bloquejat; no es retira el guard sense la conciliació completa.

Validació d'aquesta continuació: contingut, abast de diff i coherència de consultes revisats. PHP CLI/MySQL no disponibles; NO EXECUTATS lint, runner o diagnòstic al hosting. No s'han fet migracions, cobrament real ni desplegament.
