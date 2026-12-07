# DEC-UC017-UC018-DOCUMENT-UI-CURS-2026-11-28-01 — Paritat documental de REGAL amb CURS

**Data:** 28/11/2026. **Estat:** ACORDADA en l'abast de la interfície i continuació de desenvolupament. **Font:** la responsable demana «NO ES MILLOR QUE ESTIGUES TOT EN UNA LINIA COM A CURS?» i confirma «PERFECTE CONTINUA» després de concretar la distribució 3/3/2/4 en escriptori i vertical en mòbil.

## Decisió i motiu

REGALA i BESCANVIA reprodueixen la fila de CURS amb tipus de document, número, país emissor i telèfon. Mateix catàleg i criteris de format UC087; ES fix per DNI/NIE. Conservar les etiquetes i estils del país emissor, inclosa la retroacció accessible. Es descarta la disposició vertical en escriptori; es conserva en mòbil.

## Abast i límits

- #2062 / #2067: adaptar formularis, JS, POST i persistència documental del comprador i de la matrícula, amb miralls PAY i manifest. No canviar el receptor fiscal ni activar IDOtro.
- #2012 / #2050: mantenir conservació en memòria dels camps (tipus, número, país), sense consentiment implícit ni persistència PII al navegador.
- #1314 / UC107: conservar el mutex acadèmic legacy i rebutjar classificacions incompatibles, sense crear identitat composta nova. No reactivar la consulta anònima de duplicats. No reclassificar registres històrics ni requerir còpies físiques.
- La identificació de PAYER confirmada és independent del comprador i del receptor fiscal. La compatibilitat de formats de documents estrangers al checkout es manté com a seguiment tècnic.
- Migració preparada, no executada. Proves natives, MySQL, HTTP, navegador i CI ajornades. No autoritza fusionar, desplegar, executar DDL, canviar flags o activar fiscalitat.

## Traçabilitat
Candidata reconciliada a partir de main `a1b5a75c90a0614c2c3e036f86ce756cdc046c34`, preservant les correccions de #2050, #722 i UC107. Origen: PR #2067. Evidència de codi i estat final a la PR reconciliada.
