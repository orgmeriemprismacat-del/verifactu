# FAC044 · Retorn d’excés al comprador original REGAL

27/12/2026 · Meriem autoritza completar codi i integrar amb main en mode transitori, sense activar cap flag. Increment parcial: NO GO operatiu. Continua vigent la separació del dret REGAL i del diner del comprador, i el contracte de doble evidència FAC044.

## Abast i motiu

- El consumidor de rebuts assignats pot registrar un retorn bancari ja executat al comprador REGAL, no al beneficiari. Només una F1 original no rectificada, exclusivament REGAL, amb operació GIFT_PURCHASE PAID, el dret comercial ja creat i exactament dos CHARGE Redsys confirmats del mateix regal; el pagament original de l’operació cobreix tot el preu i l’altre és l’excés íntegre. Es verifica relació fiscal congelada, import comercial, absència de lots o rectificatives i totes les assignacions. Es preserva l’estat del dret; no s’autoritza anul·lació, ni es modifica el titular, ús o caducitat.
- La decisió privada ACCOUNTED_GIFT_EXCESS_RETURN exigeix dues signatures independents del domini FAC044 de custòdia, mateix graf i rebut, mateix document, import exacte, referència externa de retorn única, data real, acreditació de retorn al pagador original i absència de nova obligació fiscal. No es decideix el tractament fiscal per inferència. Els casos REGAL ja existents UNCLASSIFIED no es recategoritzen retrospectivament: el saldo i les proves signades determinen l’excés.
- Amb locks d’ordre, factura, operació i entrades SIF, el propietari registra REFUND/INVOICE_REFUND mitjançant PaymentService i claims externes. Tanca només l’expedient de custòdia (CANCELLED, imports pendents zero, import conciliat i esdeveniment específic), com altres terminals de custòdia; el retorn econòmic és visible a l’historial, no s’afirma una nova devolució bancària. Reexecució verifica el registre i la claim compromesos sense repetir el pagament, ni consumir lots. Preview no escriu. No s’utilitza IDPAG ni la matrícula del beneficiari com a titular.
- Alternatives descartades: devolució genèrica UC028 de matrícula; heurística per import/DNI; relaxar graf o emetre una rectificativa sense disposició fiscal; reobrir un dret o alterar el preu del regal.

## Evidència i límits

4 PHP lint PASS i prova pura d’excés/contracte de doble evidència PASS (inclou divergències, imports i referències). MySQL8/HTTP/concurrència no executats. Cap flag, cron, DDL, ACL efectiva, desplegament o retorn real modificat. No s'ha completat el propietari general del comprador REGAL: encara requereix contracte de decisió, reserva, fiscalitat del retorn del principal i dret utilitzat/parcial. No admet grafs amb fraccions, altres mètodes, devolucions prèvies, ni múltiples factures. El pagament del comprador no s’ha de confondre amb els diners de la matrícula.

## Deute explícit

- Custòdia CURS: saldos de múltiples F1 i traspassos previs continuen REVIEW; cal repartir cobertura i arrels per document i línia, provar tota la cadena de traspassos i conservar la projecció absoluta WEB/SIF.
- UC071: segueix admetent una parella de documents fiscals ja emesos, no emissió automàtica multiàmbit. Cal contracte fiscal per document, journal idempotent de múltiples operacions i integració amb UC074/UC005/issueInvoice; PENDENT VALIDACIÓ FISCAL.
- Validar productors, escriptors i recuperació contra MySQL8/HTTP i credencials/gates físics quan es faci la migració. No GO.
