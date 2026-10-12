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

IMPLEMENTAT: connector candidat i correcció replay en #707.
PROVAT/VERIFICAT PHP, MySQL i E2E en aquesta sessió: NO.
Connector #707: INTEGRAT a main (fusió concurrent observada en revalidar).
Correcció DATA_MOVIMENT, regressió i aquest document: només a la branca de continuació; no integrats a main. DESPLEGAT: NO ACREDITAT.
No considerar aquest document ni la correcció puntual com a tancament funcional.
