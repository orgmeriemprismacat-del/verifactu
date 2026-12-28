# DEC-CUR010-ESCRIPTORS-EXTERNS-PDO-2026-12-28-01 · Concurrència PHP: escriptors externs PDO

- Estat de decisió: **APROVADA** (Meriem, 28/12/2026). Implementació parcial; QA físic, DEV, PRE i PROD no verificats.
- Motivació: continuar substituint els triggers/rutines específics de CUR010 per escriptors participants en una frontera PHP compartida, sense credencials noves. No retirar una protecció que encara no té substitució acreditada.
- Abast: WEB, altres portals, PAY i crons. Mode transitori, cap flag nou/activat, cap DDL ni simulació operativa. INTRA continua propietària del coordinador acadèmic; SIF de l'economia.
- Alternativa descartada: eliminar readiness físic només perquè existeix la taula auxiliar o perquè alguns escriptors ja tenen mutex. SQL extern amb el mateix compte pot ignorar named locks.

## Implementació

`Cur010PdoEditionLease` usa exactament el nom `cur010:<sha256>` de l'owner INTRA, amb edició normalitzada de la fila pare, connexió WEB DEV no persistent, adquisició NOWAIT, comprovació de sessió i titularitat i relectura actual de pare i matrícula. No altera cap transacció pròpia del caller. Només s'aplica al fence DEV preexistent. Un marcador d'admissió ocupat, edició anul·lada o divergència bloqueja una nova escriptura. Compatibilitat anterior a la migració només si es prova absència de taula (1146). Els miralls del petit contracte són idèntics; el `release-manifest.json` PAY està actualitzat. No es copia en bloc el fitxer UC020b de WEB al mirall PAY (ja diferien a main).

| Escriptor | Acció |
|---|---|
| WEB UC020bPendingEnrollmentWriter i mirall PAY | Lease després del mutex acadèmic, abans de transacció; replays de rebut originals no fan nova escriptura; check abans d'allocator/INSERT. |
| WEB Uc116DocumentaryAcceptanceService i mirall PAY | Lease només a accept, després del checkpoint HMAC, abans de transacció; check abans del journal i canvi de preu. Preview original només lectura. |
| PAY UsocSecretaryLegacyWriter | Lease abans de transacció; check abans de validar/rebutjar i crear oferta. |
| PAY DiscountEvidenceCommercialProjectionService | Lease a apply, després de l'acreditació SIF i abans de transacció WEB; check abans de nova projecció, preserva journal original. Consumidor CLI `sif/scripts/project-discount-evidence.php` hereta la protecció. |
| PAY SensitiveDiscountWebProjectionWriter | Lease abans de transacció WEB i check abans de CAS nou; conserva preflights, rebut original i ordre SIF/WEB. |

Revisió estàtica de 831 PHP de WEB i scripts PAY (inclou fitxers dels crons), 445 classes SIF amb noms relacionats amb projecció/academia/inscripció/regal/USOC/grup/curs/legacy i els 12 PHP canònics del portal alumne. És una cerca de DML literal, no una prova exhaustiva de SQL dinàmic, dependències externes o execució. No s'ha identificat DML literal de quatre taules CUR010 al portal alumne. El portal tutor canònic no conté implementació operativa completa; no es pot acreditar el seu codi desplegat. No s'ha copiat `original/` ni `codi-drive/`.

## Evidència i límits

Lint PHP WASM dels 11 PHP canviats o nous i contracte pur `sif/tests/cur010-pdo-edition-lease-no-db.php` PASS: normalització, nom de lock idèntic a INTRA, rebuig de claus errònies i miralls iguals. No s'ha executat MySQL, cap transacció, cap cron, cap correu ni cap HMAC real.

Readiness físic no retirat: cal qualificar els propietaris de projeccions de cobrament/recuperació (inclosa la UC047 i les branques de PACK/GRUP/USOC/REGAL), `GiftRightAcademicRecovery`, `GiftRightCourseChange`, `GiftRightTransfer`, `LegacyGiftUsageReconciler`, `TransitionalCourseTerms`, rutes legacy de pagament directe i l'abast real dels portals/crons desplegats. Alguns ja tenen mutex de matrícula/propietari SIF; no s'han de duplicar locks d'edició en connexions diferents sense verificar les crides imbricades de `CourseCancellationIngressFence`. El mateix compte MySQL no impedeix escriptures externes directa. Cap ordre DROP ni canvi a readiness fins a cobertura i concurrència comprovades. NO GO per anul·lacions sense triggers/rutines.
