# DEC-UC018-REGAL-PAGAT-SIF-2026-11-27-01 — Unificar la validació del regal pagat

**Data:** 27/11/2026. **Acord funcional:** la responsable sol·licita explícitament unificar la validació del regal pagat i que els regals històrics pendents es migrin a les taules necessàries per seguir el mateix circuit. Es conserva la regla UC-017/018 existent (1 F1/CHARGE/GIFT a la compra, 0 noves factures/CHARGE al bescanvi). **No és una aprovació de cutover.**

## Problema i contracte
- El precheck WEB acceptava FACT_REL positiu o text SIF PAID a OBSERVACIONS, però el writer només acceptava FACT_REL positiu. Cap d'aquests camps acredita un cobrament al SIF.
- Reutilitzar el verificador de pagament existent GiftRedemptionService::loadPaidGiftOrigin tant en la nova consulta signada com en el consum. Exigeix dret GIFT, origen REGAL amb estat pagat i UUID de factura i pagament, i CHARGE CONFIRMED amb import coherent amb el dret. Per a un bescanvi nou: dret no reclamat, ISSUED/ACTIVE, vigent, amb snapshot i SOURCE_ID de la compra coincidents amb regal.ID.
- Consulta de només lectura mitjançant action=preview a l'endpoint HMAC i rol ja existents. No publica UUID, import, ni informació del pagador. No reserva ni consumeix. WEB no fa fallback a FACT_REL ni OBSERVACIONS si el SIF no respon. L'alta nova repeteix la consulta abans de reservar IDPAG i inserir; els candidats existents conserven el camí de recuperació idempotent, que torna a verificar origen i cobrament en el redeem. El bloqueig FOR UPDATE del WEB i els guards de consum es mantenen.
- regal.FACT_REL i inscripcions.FACTURA_RELACIONADA es conserven per reconciliació, no com a prova de cobrament. Un regal amb FACT_REL=0 i CHARGE real pot passar el precheck. No es creen dades fiscals ni es modifica una factura històrica.

## Abast i límits
- Decisions tècniques de candidata: reutilització del path existent, acció preview i resposta booleana. No es canvien regles de caducitat, devolucions, import/romanent, cursos o fiscalitat. La verificació de devolucions, assignació efectiva de factura i coherència de l'històric requereix revisió separada; no s'interpreta un CHARGE com a prova de saldo net després d'un refund. No s'autoritza cap migració en aquesta PR.
- La consulta no és un lock distribuït: el problema P0 de validació de curs/edició i alta provisional abans del commit WEB continua obert a #1916/#722. Cal conciliació amb #1962 (SIF) i #2009 (writer/tokens i miralls), no sobreescriure aquests deltes. No canvi de flags ni activació.
- Proves: contracte estàtic preparat i hashes del mirall recalculats; PHP, MySQL concurrent, HTTP, Redsys, SMTP i entorn NO acreditats. **NO-GO** de fusió o desplegament.
