# UC-047: reconciliació executable amb main

Encàrrec UC-015 del 26/10/2026: revisar i implementar els pendents del PACK.
Mateixa regla OFF/ON; cap decisió fiscal ni activació nova.

Main fixat `46da43261aa29de0360ac4d99bf7830c6a7c5e6a`; owner reconciliat `aacbca8937fb670bf51aaca589b67f6de78a4ab8`. Merge intern de la candidata,
mai a main. Resolts els conflictes preservant auditoria CLI PaymentProcessPhaseAudit,
PaymentCliReportAudit, consumidor USOC i argument uc130_commercial_snapshot/DS_ORDER.
El delta de projecció es compon damunt del processador actual de main: OFF manté
la crida legacy de cinc arguments; ON fa una sola projecció amb set arguments i
writer separat, sense escriure primer marcadors legacy fora del journal.
Preflight abans de qualsevol efecte comercial: UUID vàlids, SIF compromès,
writer separat de reader i SIF, cap transacció WEB activa; inclou USOC_ALUMNE.

Les proves antigues s'han reconciliat amb el contracte de marcadors per estat
ja present a main: un canvi legítim d'estat conserva història; el replay del
mateix estat no duplica notes. El test CLI reconeix explícitament els dos camins
OFF/ON. Quatre assertions noves protegeixen UC130 i CURS ordinari amb OFF/ON;
un cinquè cas impedeix USOC sense writer quan ON.

PHP 8.4.27 real, contenidor local sense xarxa: runner de contractes **247 PASS**;
`php sif/tests/run-uc047-offline.php` **PASS**, incloent **27** controls de preflight
i **9** del servei legacy real OFF/ON. No confondre aquests controls amb MySQL.
[Evidència i hashes](../../05-proves-i-evidencies/UC-047/2026-10-26-main-reconciled-offline.json)
· [sortida íntegra](../../05-proves-i-evidencies/UC-047/2026-10-26-main-reconciled-offline.log).

Codi reconciliat en branca i provat offline; no integrat a main, no desplegat.
MySQL8, Redsys TEST, SMTP i E2E DEV segueixen pendents. Sense DDL, FTP o flags.
