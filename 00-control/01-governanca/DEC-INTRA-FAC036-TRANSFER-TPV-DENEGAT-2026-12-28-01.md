# DEC-INTRA-FAC036-TRANSFER-TPV-DENEGAT-2026-12-28-01

Data: 28/12/2026 · FAC-036 / UC023 / UC014. Continuació de l'acord explícit de Meriem: una intenció TPV sense cobrament no bloqueja una transferència acreditada (DEC-INTRA-FAC036-TRANSFER-INTENTS-MULTIPLES-2026-12-28-01).

## Motiu i abast

Retest real DEV: matrícula CURS 125467, IDPAG 3000059, intenció PENDING de 80 €, operació INTENT_CREATED, cap factura, cap cobrament, una notificació i cap fila payment_transaction. La consulta acredita presència de notificació, no el seu codi de resposta ni l'absència d'autorització bancària. El codi #2684 rebutja qualsevol notificació, inclosa una denegació autenticada que el receptor Redsys classifica `ERROR` sense encolar cap liquidació. Aquesta prohibició indiscriminada es considera **SUPERADA PARCIALMENT** per aquesta decisió; la custòdia, el bloqueig de cobrament/autorització i totes les altres condicions d'identitat romanen.

La transferència CURS ordinària (primera o fracció posterior) pot continuar també davant una única notificació canònica `ERROR` autenticada, amb codi numèric de resposta fora de 0000..0099, moneda EUR/978, terminal, IDPAG, DS_ORDER i import exactes de la intenció i versió/hash de la signatura acreditats. Si existeix el journal signat, ha de ser una sola fila `CAPTURED` amb aquesta mateixa identitat/hash; una fila orfe, contradictòria, amb revisió, una autorització (encara no processada), o qualsevol evidència no classificable manté el bloqueig. Es conserva compatibilitat amb notificació canònica autenticada anterior al journal. Aquesta decisió no generalitza la consideració de les denegacions als altres propietaris econòmics.

La mateixa comprovació s'executa en previsualització i sota els locks dels DS_ORDER i la transacció originals abans de l'emissió. No es modifica l'estat, la notificació, la intenció o el graf originals, ni el tractament dels callbacks tardans. Les cues, els rebuts, les reserves, les revocacions, els propietaris i els claims continuen essent causes de revisió. No s'inventa cap cobrament ni confirmació, ni es retorna una factura nova per un pagament ja facturat. Les notificacions contradictòries posteriors continuen sota l'owner Redsys, amb journal i incidència.

Alternatives descartades: obviar qualsevol notificació si no hi ha `payment_transaction`, exigir cancel·lació bancària d'un pagament autenticat denegat, o esborrar/modificar una notificació. La regla reutilitza la classificació de `RedsysCallbackService` i conserva el tancament segur quan no s'acredita la identitat.

## Proves i desplegament

Proves PHP WASM locals sense BD: `manual-uc023-denied-tpv-transfer-no-db.php` (28 casos negatius), `manual-uc023-pending-tpv-transfer-set-no-db.php` (21), `manual-uc023-pending-tpv-transfer-no-db.php` (20), `manual-uc023-commercial-review-no-db.php` i lint del servei: PASS. No representen una comprovació física DEV ni una execució de pagaments. Desplegar el servei `sif/src/Service/Uc023PendingTpvTransfer.php` sobre el conjunt complet #2684. Validar les dues files de metadata Redsys reals, la transferència acreditada i el resultat fiscal únic abans de donar GO a DEV. Sense DDL, sense modificacions a la BD/hosting, sense simular cobraments ni activar flags; mode transitori intacte.
