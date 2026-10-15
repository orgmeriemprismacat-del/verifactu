# UC-016 — lot preparatori pur de fingerprint i contracte acadèmic (13/10/2026)

Origen: PR #234 (head `a9f2108884263c9696470431a50c94ba3a4e8810`). Només s'integra l'algorisme determinista d'empremta i l'**interfície** del futur gateway acadèmic, sense cap implementació, injecció, endpoint ni escriptura.

- El fingerprint és **evidència de comparació**, no autenticació o autorització; ha de quedar vinculat a l'actor i a les dades del servidor abans d'emprar-se per al replay.
- El gateway és únicament un contracte PHP, no una connexió funcional amb la intranet.
- Test nou per garantir invariància davant reordenació de claus, detecció de canvi en ordre d'elements i en import/actor. Runner optatiu: `php sif/tests/run-uc016-fingerprint-pure.php`. Proves encara pendents d'executar sobre aquesta integració.
- NO-GO: cap alta/baixa, rectificativa, refund, crèdit, CHARGE, DDL, flag, worker, checkout o confirm remot activat.
- A la font #234, `GroupParticipantRemovalDecisionServiceTest::testExecutableRemovalPlanRequiresCanonicalCancellationEngine` espera **2 accions i ordre ACADEMIC_REMOVAL/RECTIFICATION**, però el planificador pot retornar **RECTIFICATION/REFUND/ACADEMIC_REMOVAL**. Aquesta discrepància s'ha de corregir abans de fusionar el servei de baixa i els seus tests.
- Pendents: protecció de replay d'actor i steps, procedència fiscal, gateway acadèmic real, handoff canònic UC-027/072, integració amb `main`, proves MySQL, HTTP i E2E.

No substitueix ni tanca la PR #234.
