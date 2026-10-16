# UC-106 — Crear reserva o inscripció abans del pagament

**Estat:** PARCIAL per a matrícula persistent pendent de cobrament; control de places UC-115 PAUSAT i fora de l'abast de tancament actual. **Tall de codi:** `main@6f72def5b5b638e0582733a174190da7717bd9c6` (15/10/2026).

- [Auditoria, recorregut executable, comparació d'orígens, proves i dependències](00-auditoria-i-consolidacio-2026-10-15.md).
- [Evidència de proves offline, tall històric PHP i guard nou WEB/PAY](../../05-proves-i-evidencies/UC-106/2026-10-16-regressio-offline-matricula-persistent.md).
- [Diagnòstic agregat només lectura dels IDPAG compartits](../../../web/database/diagnostics/UC106_SHARED_IDPAG_READ_ONLY.sql) (no executat en dades del projecte).
- [Fitxa històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-106.md) i [UML històric](../../../documentacio-pendent-validacio/07-uml-integrat/uc-106-crear-reserva-abans-pagament.md), preservats sense promoció automàtica.
- [Decisions canòniques](../../../00-control/01-governanca/registre-decisions.md) i [protocol de decisions](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md).

**Canvi executable en branca:** guard de lectura d'IDPAG ambigu a PAY/SIF, i protector equivalent de la pàgina WEB: tots dos rebutgen un IDPAG de CURS compartit entre matrícules, encara que una sigui inactiva. Vuit tests PHP actualitzats i sis MySQL preparats: **NO EXECUTATS en el nou HEAD**. Contracte estructural WEB 14/14 PASS i predicat SQLite 6/6 PASS. MySQL/WEB/Redsys E2E i recuperació POST/TPV pendents; cap merge ni desplegament.

**Clau:** `reserveIdPag()` no reserva plaça; una `commercial_operation` o `redsys_payment_intent` tampoc no prova aforament. Els writers comercials de `main` superen les afirmacions tècniques d'absència del dossier antic, però la UC continua sense orquestració de capacitat acreditada. Decisió aprovada 16/10/2026 (DEC-UC106-2026-10-16-01): la inscripció no caduca automàticament per no haver pagat; el venciment de la intenció Redsys és independent. Verificar encara el reintent i la correlació sense doble alta. No implementar caducitat o alliberament de plaça mentre UC-115 estigui pausada.
