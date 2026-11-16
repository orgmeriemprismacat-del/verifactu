# DEC-UC020B-FRACCIONAMENT-PENDENT-2026-11-16-01

**Estat:** SUPERADA PER [DEC-UC020B-FRACCIONAMENT-2026-11-17-01](DEC-UC020B-FRACCIONAMENT-2026-11-17-01.md). Aquesta era la proposta registrada abans de l'autorització expressa de 17/11/2026.

**Incident:** HTTP 409 a `/ajax/enviarInscripcio.php`, `UC020B_PENDING_COMBINATIONS_NOT_APPROVED`, referència `a7f5a1c67bd35b7a`, 16/11/2026. El formulari WEB envia `pagFrac=yes`; el writer UC020b no l'acceptava i desava `FRACCIONAT=0`.

**Conflicte:** DEC-FRAC-2026-10-11-03 reconeix descomptes ordinaris en fraccionaments, mentre la fitxa UC020b/30 (17/10) prohibeix expressament la variant provisional. Cal validació funcional per superar aquesta exclusió sense considerar aprovada la proposta pel simple report d'error.

**Alternatives:** 409 explicatiu, amagar fraccionament amb descompte documental, o registrar el pla sense cobrar-lo. La PR draft implementa provisionalment l'última amb `FRACCIONAT=1`, fingerprint i verificació WEB/SIF; no emet factures ni pagaments, no valida documents, no acumula promocions.

**Pendents:** aprovació funcional concedida el 17/11/2026; cal l'especificació de QA de la implementació i la superació parcial del dossier UC020b/30; proves PHP/HTTP/MySQL/SMTP/UC116/AEAT; compatibilitat post-aprovació amb les fraccions i la política de destinatari fiscal. **PENDENT VALIDACIÓ FISCAL** del recorregut complet. GO funcional de desenvolupament. Integració subjecta a comprovació de codi; NO-GO per activar flags o desplegar sense QA d'entorn.
