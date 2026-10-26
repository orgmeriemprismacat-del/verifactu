# UC-074 → UC-075/076 · Evidència de revisió estàtica · 24/10/2026

**Font:** branca `feat/uc074-fiscal-record-approval-boundary-20261024`, base `main@175bb506144a2b13223f310a83e5a79e8eb4536f`.

Aquest control **no és una prova PHP** ni una execució de MySQL: és una inspecció estàtica amb lectura de blobs GitHub de la branca. Resultat: **23/23 PASS ESTÀTICS / 0 FAIL**.

Comprovacions:
1. Nou mètode aprovat d'anul·lació dins FiscalRecordService.
2. Nou mètode aprovat de subsanació dins FiscalRecordService.
3. Lectura bloquejada de factura/registre anterior.
4. Guard de classificació abans de crear el registre fiscal.
5. El guard és invocat dintre de la mateixa transacció.
6. UUID de decisió separat del payload aportat pel client.
7. UUID de decisió persistit com a camp explícit al registre fiscal.
8. Reciclat de registre lligat a la mateixa decisió.
9. FiscalRecordRepository comprova el camp immutable de la decisió en replay.
10. Source fingerprint calculat a partir del registre SIF.
11. Motiu declarat només permès amb allowlist tipificada.
12. Aprovació idempotent per REQUEST_ID.
13. Preflight de transició de registre existent.
14. Event d'aprovació consultat sota bloqueig.
15. Mode i tipus de registre congelats.
16. Estat AEAT i nombre d'intents de cua congelats.
17. Evidència de font fiscal.
18. Evidència del contingut exacte de la petició.
19. Mètodes CLI anteriors preservats (pendent cutover, no un GO).
20. Fixture de replay sense decisió persistent.
21. Fixture de subsanació real aprovada.
22. Runner de MySQL opt-in.
23. Tots nou fitxers focalitzats rellegits de la branca.

Blobs rellegits: `FiscalRecordService.php@16ca6d6b1ffac14918cf4e118a22f92d8cb23910`; `FiscalRecordRepository.php@a0c0c9df44b7f097d8c15cd9122db566687b9127`; `FiscalRecordUc074EvidenceGuard.php@fe225766e27d65ca049a0634f3ae0307f65a3d85`; `FiscalRecordUc074ApprovalService.php@55e6316454334fc18b9114fb5c53acfc01799a86`; `FiscalRecordUc074Fingerprint.php@164732ebcbb0b9ecfc8a368dd7f67fed72e10661`; `InternalFiscalRecordApprovalScopeResolver.php@d8b07e405c2aa0d384e3d0dbf1239b0ca1887dd9`; suite integració `FiscalRecordUc074BoundaryTest.php@2834f733508ae124503e4fd7052c9479c54e4f5c`; runner pur `b6ee6d70b2aeeea42252a0dec330e5e0a24ec11d`; runner MySQL `c1d041daccef7c03b367cd29c9c8d4155c5af2a2`.

**NO EXECUTAT:** `php -l` sobre tots els PHP del nou HEAD; runner pur `php sif/tests/run-uc074-fiscal-record-approval-no-db.php`; MySQL `php sif/tests/run-uc074-record-approval-mysql.php` (requereix SIF_ENV=test, test DB localhost i opt-in, pot fer TRUNCATE); suites UC075/076/005/009; tests de dos processos, replay real i AEAT; HTTP/HMAC, rols a Intranet, DEV/PRE/PROD i desplegament.

**No merge, FTP, DDL, migracions ni flags.** El resultat només acredita inspecció estàtica dins del lot.
