# UC-106 — Crear reserva o inscripció abans del pagament

**Estat:** PARCIAL per a matrícula persistent pendent de cobrament; control de places UC-115 PAUSAT i fora de l'abast de tancament actual. **Tall de codi:** `main@6f72def5b5b638e0582733a174190da7717bd9c6` (15/10/2026).

- [Auditoria, recorregut executable, comparació d'orígens, proves i dependències](00-auditoria-i-consolidacio-2026-10-15.md).
- [Evidència de proves offline, tall històric PHP i guard nou WEB/PAY](../../05-proves-i-evidencies/UC-106/2026-10-16-regressio-offline-matricula-persistent.md).
- [Regressió executable del pagament diferit WEB (8/8 PASS PHP, sense BD)](../../../web/tests/uc106_deferred_course_payment_policy_test.php), amb [evidència dels SHA i sortida](../../05-proves-i-evidencies/UC-106/2026-10-16-regressio-offline-matricula-persistent.md).
- [Diagnòstic agregat només lectura dels IDPAG compartits](../../../web/database/diagnostics/UC106_SHARED_IDPAG_READ_ONLY.sql) (no executat en dades del projecte).
- [Fitxa històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-106.md) i [UML històric](../../../documentacio-pendent-validacio/07-uml-integrat/uc-106-crear-reserva-abans-pagament.md), preservats sense promoció automàtica.
- [Decisions canòniques](../../../00-control/01-governanca/registre-decisions.md) i [protocol de decisions](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md).

**Coherència d'estats al pagament:** el selector AJAX ara admet `INSC CURS=M` només per a CURS (i tipologia legacy no T), igual que el lector de curs i PAY/SIF. **No** obre TALLER M, explícitament ajornat. Registre del canvi i de les 9 proves SQL sintètiques a [l'apartat 15 del dossier](00-auditoria-i-consolidacio-2026-10-15.md) i a [l'evidència de proves](../../05-proves-i-evidencies/UC-106/2026-10-16-regressio-offline-matricula-persistent.md). MySQL/HTTP/TPV no verificats.

**Canvi executable en branca:** quatre lectors del pagament de CURS individual rebutgen qualsevol altre registre amb el mateix IDPAG, inclosa una matrícula inactiva: selector AJAX, pantalla WEB, POST directe JasomNovicePaymentGate i lector PAY/SIF. El text WEB no promet reserva de plaça. No s'ha alterat l'alta POST ni els processadors de cobrament/factura. El merge virtual preserva les millores de main.

**Evidència vigent:** dos lots PHP sense BD amb proves realment executades: **8/8 PASS** del lector SIF i **8/8 PASS** del pagament diferit WEB (total **16/16 PASS**, sobre els seus blobs Git exactes); sintaxi PHP PASS; Node --check del test exacte PASS; **33/33 verificacions estructurals** sobre fonts reals GitHub en branca i fusió virtual, i predicat SQLite sintètic 6/6 PASS. **No executat:** 6 integracions MySQL, proves d'escriptors concurrents, Redsys/SMTP, cron, E2E i diagnòstic sobre dades reals. El test Node complet en un checkout WEB íntegre encara no s'ha executat. Aquesta evidència no acredita producció.

**Clau:** `reserveIdPag()` no reserva plaça; una `commercial_operation` o `redsys_payment_intent` tampoc no prova aforament. Els writers comercials de `main` superen les afirmacions tècniques d'absència del dossier antic, però la UC continua sense orquestració de capacitat acreditada. Decisió aprovada 16/10/2026 (DEC-UC106-2026-10-16-01): la inscripció no caduca automàticament per no haver pagat; el venciment de la intenció Redsys és independent. Verificar encara el reintent i la correlació sense doble alta. No implementar caducitat o alliberament de plaça mentre UC-115 estigui pausada.
