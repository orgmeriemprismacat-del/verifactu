# Cobrament manual posterior de factures PACK/GRUP — revisió
Data: 2026-10-12. PR #707. Encàrrec de Meriem: assegurar atribució per inscripció i conservar-la després de canvi, baixa, compensació o devolució.

## Regles aplicades
DEC-FRAC-2026-10-11-01 i 05: cobrar sobre la factura existent sense duplicar emissió; conservar pagament, factura, línia, inscripció i procedència original. No es modifica cap regla fiscal ni s'aprova un nou tractament.

## Revisió del codi
- ManualSharedExistingInvoicePaymentService prepara un CHARGE, N assignacions i lots EXTERNAL_ALLOCATION amb shared_receipt_fund_ownership, en una transacció.
- La ruta inicial exigia un callback comptable. La continuació per ordre d'inscripció usa el pagador de la font autenticada existent, sense aprovació documental nova; conserva flag DEV/TEST i cobertura immutable. No és encara un endpoint operatiu connectat a la intranet.
- CourseChangeFundReconciliationService i EnrollmentCancellationFundReconciliationService consulten reconcileExistingPaymentAttributions abans de reconstruir lots. La reconstrucció només admet un únic origen no ambigu; una factura compartida incompleta falla amb 409.
- La cobertura del nou cobrament rebutja moviments previs de canvi, compensació o devolució: no ofereix encara cobrament posterior automàtic sobre una família fiscal transformada.
- Replay: s'ha afegit DATA_MOVIMENT a la lectura i comparació de la identitat immutable. Data canviada o absent retorna 409 abans de llegir lots. Es conserva el pagament original després d'operacions posteriors; no es recalcula amb el saldo actual.
- Afegida regressió negativa per data divergent/absent. No s'ha executat PHP en aquesta sessió (CLI PHP no disponible); lectura posterior verifica contingut remot exacte, no sintaxi ni comportament MySQL.

## Criteris pendents per completar l'encàrrec
1. Connectar la font autenticada existent del rebut i la seva identitat de pagador al backoffice; no imposar una aprovació documental nova ni passar atribucions arbitràries del navegador.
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

La proposta inicial d'aprovador comptable de #713 ha estat DESCARTADA posteriorment per Meriem. La continuació conserva la font del pagador del circuit existent i el repartiment per ordre d'inscripció; no designa un aprovador nou. El cobrament nou sobre famílies transformades continua bloquejat; no es retira el guard sense la conciliació completa.

Validació d'aquesta continuació: contingut, abast de diff i coherència de consultes revisats. PHP CLI/MySQL no disponibles; NO EXECUTATS lint, runner o diagnòstic al hosting. No s'han fet migracions, cobrament real ni desplegament.

## Repartiment manual per ordre d'inscripció — continuació

DEC-MANUAL-SHARED-ORDER-2026-10-12-01 aplica l'aclariment de Meriem: quan un rebut cobreix més d'una inscripció es reparteix per ordre d'inscripció, i el pagador prové del canal real de cobrament. No és ordre de rebuts ni d'arribada dels callbacks.

Nova entrada BankReceiptPaymentService::registerOrderedShared → ManualSharedExistingInvoicePaymentService::registerInEnrollmentOrder. Rep una font backend del pagador del rebut (type/ref + external_receipt_type/id), vinculada a la mateixa referència bancària/manual. Aquesta font consulta el circuit existent; no és aprovació documental nova. El wrapper construeix les atribucions sense rebre imports per alumne del navegador.

Ordenació estable: ID_INSC numèric ascendent; empat per ID de línia fiscal i UUID de factura. Només consumeix total net menys pagat prèviament sota locks. Exemple: dues inscripcions de 100; primer rebut 80 → 80/0; segon rebut 120 → 20/100. Una cobertura duplicada/corrupta o un rebut superior al pendent es rebutja.

Els lots DIRECT conserven el pagador enregistrat com a origen operatiu dels diners i la referència RECEIPT|hash(rebut) com a traça, no com a certificació bancària de titularitat independent ni autorització de devolució a un altre destinatari. No s'insereixen PROVIDER_VERIFIED/ACCOUNTING_APPROVED ficticis. Les distribucions excepcionals amb titular diferent mantenen l'entrada explícita amb context backend.

Restriccions: cada factura seleccionada ha de rebre import positiu (guard existent); si el repartiment s'esgota abans de cobrir totes les factures seleccionades, es rebutja el conjunt i cal seleccionar l'abast correcte. No s'elimina la protecció de famílies transformades ni s'activa PRE/PROD.

Tres regressions noves PREPARADES: 80+120; ordre numèric amb 0.01+0.02 i ordre d'entrada invertit; excés, duplicats, pagat superior al net i cobertura buida. El runner existent conté 13 mètodes. NO EXECUTAT PHP/MySQL.

Pendents d'integració: connectar l'adaptador real de transferència (no un callback que confiï en qualsevol POST); E2E i concurrència; ruta de cobrament nou després de rectificacions/canvis; pàgina de confirmació de facturació abans del TPV com a feina PAY separada. No s'ha desplegat res.

## Continuació: adaptador operatiu de transferència/intranet (PR #711)

**Preparat en branca, no desplegat.** `sif/public/api/payments/bank-receipt.php` admet ara l'acció interna `ordered_shared` sobre el mateix HMAC, la mateixa comprovació de rols i `PaymentActionGateway` del cobrament ordinari. `ManualSharedIntranetReceiptAdapter` registra en transacció l'origen operatiu del pagador a `manual_shared_receipt_payer_source` (migració `2026_10_12_000008`), i el resol per rebut amb `FOR UPDATE` abans de delegar al repartiment fiscal ordenat de #711. `ManualSharedExistingInvoicePaymentService` accepta la transacció externa perquè font, CHARGE, assignacions, lots i terminal d'auditoria siguin atòmics. Els reintents rebutgen canvis de rebut, família, operació, IDPAG o pagador sense mutar la imputació històrica.

El personal autoritzat consigna a la intranet qui figura com a pagador de la **transferència/rebut real**, no qui figura com a destinatari fiscal. És una declaració operativa traçada amb `RECORDED_BY`, **no una verificació automàtica de titular bancari**, ni aprovació comptable addicional, ni habilitació per tornar diners a un tercer. No s'accepten assignacions ni propietaris de fons dictats pel navegador. L'endpoint preparat `intranet/ajax/alumnes/sifCobramentCompartit.php` comprova sessió, permís de mutació, mateix origen i CSRF; `intranet/SifInternalApiClient.php` signa l'enviament al SIF.

**Bloquejos encara oberts:** el HTML/JS definitiu del workspace de pagaments encara no està promocionat a `intranet/`; cal generar el token `shared_receipt` des de la pàgina integrada, mostrar i capturar el pagador de la transferència sense dades bancàries sensibles, i verificar la selecció de factures del mateix PACK/GRUP. Els arxius `codi-drive/` són referència, no release. No s'han executat MySQL, PHP runner, proves de dues connexions, FTP ni E2E. La migració és pendent d'aplicar en un `sif_dev` aïllat; les flags DEV/TEST continuen apagades. El cobrament sobre famílies transformades segueix bloquejat. La confirmació de dades de facturació al PAY abans de Redsys és una altra feina.
