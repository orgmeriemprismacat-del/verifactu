# DEC-WEB-DEV-SIM-CONSUM-MERGE-2026-11-09-01 — Autorització d'integració a main

**Data:** 09/11/2026
**Estat:** ACORDADA expressament per la responsable
**Origen:** instrucció textual «integra'l amb el main», relativa a PR #1620.
**Abast:** integració del codi de consum de saldo *fictici de sessió* a `main`, incloent la dependència de base PR #1603.

## Acord i límits

- Integrar els canvis de PR #1620 i la seva dependència PR #1603 de manera coherent amb el `main` vigent; el merge de PR #1620 sobre `main` inclou ambdós conjunts de commits.
- El consum d'aquest tall afecta únicament la sessió PHP de prova del navegador en WEB-DEV. No consulta, aplica, reserva ni muta `credit_balance` o `payment_transaction` al SIF.
- L'endpoint està deshabilitat per defecte i requereix mode `simulation`, host `web-dev.prisma.cat`, `SIF_ENV=development`, BD `web_dev`, HTTPS, clau privada de QA i opt-in de runtime. No hi ha cap autorització de desplegament, activació de secrets, BD, SMTP, Redsys, AEAT, PRE ni PROD.
- Es manté el bloqueig `COURSE_CREDIT_CHECKOUT_NOT_AVAILABLE` per a inscripcions amb crèdit; aquesta PR **no tanca** el requeriment de consum real WEB→PAY→SIF amb Redsys TEST documentat a issue #1619.
- L'estat de les proves és separat del merge: comprovació de càlcul i contracte JS en V8 (20 casos PASS en revisió de codi); les proves PHP CLI/HTTP/MySQL/browser/FTP pendents. No declarar GO econòmic ni desplegament.

## Dependències, riscos i seguiment

PR #1603, PR #1620, issue #1619, issue #1494 i PR #1598 DRAFT. Preservar DEC-WEB-CREDIT-BALANCE-MODES-2026-11-03-01: els imports ficticis continuen sense autoritat econòmica.

**Decisió expressament limitada al merge del codi de prova**; no és cap aprovació fiscal ni una instrucció per retirar bloquejos del checkout real.

**Estat verificat 09/11/2026:** DOCUMENTAT i IMPLEMENTAT; PR #1620 MERGED a `main@a42d6a26946595c253d483a30b194dbd13d0179b` i PR #1603 marcada MERGED per GitHub en contenir-se els seus commits. VERIFICAT a GitHub: blobs principals; proves de càlcul V8 20/20. PROVES PHP/HTTP/FTP i DESPLEGAMENT: pendents. Consum econòmic real: NO-GO.
