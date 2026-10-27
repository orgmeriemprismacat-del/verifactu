# UC-091 · Integració selectiva amb main (27/10/2026)

## Perímetre de codi completat a la candidata

L'alta GRUP WEB per a un curs i una edició (3–500 persones) manté el resum i consentiment GET→POST amb idempotència durable, el preu per tram congelat, la revalidació sota lock abans del COMMIT i els documents acadèmics UC-087. El journal d'oferta UC-091 es desa atòmicament amb les matrícules UC-107 i l'IDPAG. Els SMTP són postcommit i els reintents dubtosos només consulten estat, no dupliquen inscripcions.

PAY recupera l'oferta acceptada a WEB dins de RR, crea el payload fiscal amb el constructor vigent, comprova brut/descompte/net i totes les relacions GRUP↔INSCRIPCIO i deixa la preparació SIF reversible. Després del bloqueig de cobertura SIF, una segona comprovació confirma quota, `paid_before`, matrícula, receptor i pagament abans de crear o reutilitzar `DS_ORDER`. Continua el writer bancari UC-016 existent, sense doble emissor. Es manté l'entrada independent UC-088 i la porta UC-130.

## Procedència i reconciliació

- Branca base: `main@bb9437827a3a8c3df985efeb6b63c31231320f07` (revisar l'últim `main` abans de la fusió).
- UC-091 original: #1364 (HEAD anterior `4a10f3e03e67b20d7f66699edd20a9f4a32b2704`).
- WEB amb conciliació de controls UC-087/118: #1370 (`99f5d0fbd5ccedc6a0a23b599f5eaea64c1a0528`), amb correcció d'escapat de títol (`5773e020b1a4604568f0a2c7f9643d0e1fe2adaa`).
- PAY/SIF amb UC-088/130, contracte UC091 i savepoints: #1372 (`66f1dd17092dde659927ddb291ac9aef25b3b1c9`).
- `GroupIntentSnapshotValidator` històric preservat byte a byte al bloc antic i ampliat amb la fracció UC091.
- Inventari PAY/WEB actual de `main` ampliat additivament; no s'han retirat dependències.

## Evidència i accions ajornades

Els 214 casos PHP/Node de la candidata antiga acrediten només aquells SHA, **no la nova composició**. La composició WEB recuperada conserva un lint PHP local anterior sobre el blob `5773e...`; la confirmació de la compilació, totes les regressions nadiues sobre aquesta branca, MySQL8 a dues sessions, HTTP/CSRF, HMAC de l'entorn, sandbox Redsys/worker fiscal i host queda pendent de l'issue QA postpublicació. Cal apuntar proves i resultat a SHA final després d'integrar. NO inventar PASSES.

**Estats separats:** codi ordinari UC091 implementat en candidata reconciliada; proves integrals ajornades; merge pendent de confirmar GitHub; cap DDL, SMTP, banc, flags, FTP ni deploy.
