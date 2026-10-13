# UC-016B - pla de baixa pur; correccio de prova font (13/10/2026)

Font: PR #234, head a9f2108884263c9696470431a50c94ba3a4e8810. S'afegeix GroupParticipantRemovalDecisionService com a planificador aillat, no connectat a cap endpoint, actor, gateway academic, SIF worker o servei d'execucio.

El contracte de prova antic de #234 era contradictori: per un pla amb rectificativa -120, refund 120 i baixa academica, el servei produeix RECTIFICATION -> REFUND -> ACADEMIC_REMOVAL (3 passos). No produeix dos passos ni alta academica primer. La prova antiga NO s'importa. Un test nou comprova la seqüencia real i la denegacio per procedencia ambigua.

Imports: nomes strings decimals, sense floats, enters monetaris ni subcentims; id_insc ha de ser enter positiu. Els camps executable i status indiquen plans, mai autoritzacio fiscal per a un refund o una baixa. Repricing i classificacio fiscal requereixen validacio externa, com la resta de UC-027/072.

Suite preparada: sif/tests/Unit/GroupParticipantRemovalDecisionPureTest.php, runner php sif/tests/run-uc016-removal-plan-pure.php. No s'ha executat MySQL/HTTP/E2E.

#234 continua DRAFT/NO-GO per coordinadors, journal, actor, gateway real, classificacio UC-074, conciliacio de fons i idempotencia real. Cap flag, migracio o desplegament activat.
