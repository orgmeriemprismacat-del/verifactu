# UC-106 — Crear reserva o inscripció abans del pagament

**Estat:** PARCIAL / NO-GO com a reserva acadèmica de places. **Tall de codi:** `main@6f72def5b5b638e0582733a174190da7717bd9c6` (15/10/2026).

- [Auditoria, recorregut executable, comparació d'orígens, proves i dependències](00-auditoria-i-consolidacio-2026-10-15.md).
- [Fitxa històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-106.md) i [UML històric](../../../documentacio-pendent-validacio/07-uml-integrat/uc-106-crear-reserva-abans-pagament.md), preservats sense promoció automàtica.
- [Decisions canòniques](../../../00-control/01-governanca/registre-decisions.md) i [protocol de decisions](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md).

**Clau:** `reserveIdPag()` no reserva plaça; una `commercial_operation` o `redsys_payment_intent` tampoc no prova aforament. Els writers comercials de `main` superen les afirmacions tècniques d'absència del dossier antic, però la UC continua sense orquestració de capacitat acreditada. No desenvolupar expiració, alliberament o cobrament tardà com a política aprovada mentre la decisió segueixi pendent.
