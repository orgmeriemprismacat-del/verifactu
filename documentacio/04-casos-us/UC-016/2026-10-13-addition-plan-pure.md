# UC-016A - integracio parcial del planificador d'alta (13/10/2026)

Font: PR #234 (head a9f2108884263c9696470431a50c94ba3a4e8810). S'incorpora una classe aillada de planificacio, sense endpoints, pagaments ni mutacions.

Adaptacions: id_insc i idpag estrictament enters positius; imports nomes en cadenes decimals exactes; es rebutgen floats, enters monetaris i subcentims. El camp executable de la font significa VIABILITAT DEL PLA, no autoritzacio fiscal o d'execucio. Cap servei actual invoca aquesta classe. El pla no crea F1, CHARGE, outbox ni mutacions academiques.

Proves preparades: sif/tests/Unit/GroupParticipantAdditionDecisionPureTest.php i runner php sif/tests/run-uc016-addition-plan-pure.php. No consta execucio real de la suite del lot.

PR #234 segueix DRAFT / NO-GO: requereix reconciliar journal, actor, passarel.la academica, fiscalitat i reexecucio amb MySQL, HTTP i E2E. No activar flags ni fer desplegament.
