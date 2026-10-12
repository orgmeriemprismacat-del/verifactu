# Reparació de bloquejos de #234 — 12/10/2026

DEC-PR-HYGIENE-2026-10-12-01; encàrrec «arregla-les per integrar-les o tancar-es», continuat amb «CONTINUA».
Head amb codi reparat 368ca0c785c338b4b86048beadc6a6e59d334855; branca feat/uc-016ab-postissue-2026-10-07.

ACTOR_ID vinculat al repositori i als replays ADD/REMOVE; actor diferent rebutjat. beginStep només reutilitza passos COMPLETED; IN_PROGRESS/FAILED/altres inacabats retornen conflicte per reconciliació, no tornen a executar efectes desconeguts. Reserva inicial amb INSERT/unique de migració existent conservada. 4 lint dels fitxers canviats i 10 proves pures dels mètodes reals amb PDO fixture PASS; també fingerprint dependent lint PASS. Cap alta/baixa/factura. Resta gateway, executor canònic REMOVE, concurrència MySQL i reconciliador supervisat; no s'afirma recuperació automàtica completa.

## Evidència exacta
- sif/src/Repository/GroupParticipantChangeExecutionRepository.php: b19fa88ebe5e9c54b4d5435098d0c34dfc736701, rellegit sense discrepància.
- sif/src/Service/GroupParticipantAdditionCoordinator.php: 90a27504c61455de83d52755bdd23280815e6507, rellegit sense discrepància.
- sif/src/Service/GroupParticipantRemovalCoordinator.php: a111a25a38d0a4e0c8ca4345d6c51ed918cc4fba, rellegit sense discrepància.
- sif/tests/run-uc016-actor-step-pure.php: 9be6a7548638f10bddc8a0db209edbd1e5f4f2ac, rellegit sense discrepància.
PHP local 8.3.6 CLI. Fonts PHP executades i Git blobs locals contrastats amb GitHub. Les proves PDO usen únicament fixtures, sense connexió ni efectes reals. CI/hosting/SMTP/Redsys/AEAT/MySQL/PHP8.4/E2E NO acreditats. No flag activada, no deploy, no hashes SQL canviats.
La nota d'auditoria anterior queda superada només pels defectes de codi reparats aquí; cap tancament d'UC ni GO global.
