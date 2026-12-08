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

## 07/12/2026 — DEC-UC017-UC018-VISUAL-INTEGRACIO-2026-12-07-01

**ACORDADA expressament:** «fes», en resposta a la proposta d'integrar [#2107](https://github.com/orgmeriemprismacat-del/verifactu/pull/2107) i ajornar les proves visuals completes fins a la QA global REGAL. Motiu: acabar la consolidació visual i sincronitzar WEB/PAY sense repetir desenvolupament; alternativa de deixar la branca pendent descartada en aquest abast. **SUPERADA PARCIALMENT** la restricció anterior de fusió, només per #2107. Es manté 1 columna en mòbil, 2 en tauleta (768–991,98 px) i 4 en escriptori; controls tàctils de 44 px en mòbil, alineació i errors accessibles. Cap canvi d'identitat, validació, fiscalitat o pagament.

Evidència del codi reconciliat: `c741fc6793293458ba2ef46df37004cf0137c72f`, 64/64 assercions V8 amb adaptadors, 6/6 parelles WEB/PAY idèntiques, sis SHA-256 actualitzats i 975 entrades del manifest preservades. Les proves natives Node/PHP, navegador complet i DEV/PRE es mantenen pendents. DOCUMENTAT i IMPLEMENTAT EN BRANCA; integració només acreditada per merged=true. Cap FTP, DDL, canvi de flags ni GO operatiu; #1916/#2013/#2062 mantenen els criteris d'acceptació.
