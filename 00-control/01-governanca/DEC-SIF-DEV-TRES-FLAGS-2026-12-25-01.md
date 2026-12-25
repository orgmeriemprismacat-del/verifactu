# DEC-SIF-DEV-TRES-FLAGS-2026-12-25-01

**Acord exprés (Meriem, 25/12/2026):** «doncs revisa què falta per poder activar els tres flags transversals, resol tot el que quedi pendent a nivell de codi i integra-ho amb el main, mantenint el mode transitori i sense activar cap flag.»

Motiu: la frontera DEV depenia indegudament del master de factura manual per a part de les seves garanties; els comptes dedicats i els wrappers de #2241/#2242 no s'aplicaven uniformement en DEV ni al mirall PAY. Complementa DEC-SIF-CONCURRENCIA-WEB-PAY-INTRA-2026-12-25-01, DEC-SIF-ESCRIPTORS-DEDICATS-2026-12-25-01 i DEC-INTRA-DEV-RELEASE-2026-12-25-01. No modifica criteri de negoci ni fiscal. L'alternativa de posar DRAIN=1 sense evidència, donar DML global o activar flags queda descartada.

Abast: tres flags de DEV, tripwire i grants, comptes i configuració dedicada, mirall privat, preflight i proves. No s'autoritza cap DDL, canvi de grants real, modificació de secrets, AEAT/QR, cobrament o desplegament.

**Estat:** codi candidat amb prova offline; manca qualificació física, inventari exhaustiu d'escriptors raw/triggers, provisionament de comptes i drenatge Redsys real. La integració no és GO operatiu. [Dossier i seqüència](../../documentacio/07-operacio-i-desplegaments/DEV-TRES-FLAGS-TRANSVERSALS-2026-12-25.md).
