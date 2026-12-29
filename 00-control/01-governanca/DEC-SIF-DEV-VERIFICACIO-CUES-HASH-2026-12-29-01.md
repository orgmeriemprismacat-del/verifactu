# DEC-SIF-DEV-VERIFICACIO-CUES-HASH-2026-12-29-01

**Acordada 29/12/2026 per Meriem:** verificar hashes, cues fiscals i emissió real a DEV; integrar main en mode transitori sense activar flags. Continuïtat de [DEC-SIF-DEV-CONCILIACIO-CADENA-2026-12-29-01](DEC-SIF-DEV-CONCILIACIO-CADENA-2026-12-29-01.md).

**Motiu:** l'última consulta real aportada és cap/màxim/comptatge 32/32/32, 30–32 PENDING, hashes truncats i eliminació expressa de dades de prova. L'auditoria global UC035 comprova la cadena, però no inclou totes les cues i intents. Un snapshot coherent és necessari i no prova una nova emissió ni acceptació AEAT.

**Decisió:** ampliar el verificador privat CLI DEV existent amb `FiscalQueueSnapshotVerifier`. SELECTs dins la mateixa transacció consistent READ ONLY, amb límit de 20.000 files per taula (si se supera, no es retorna verificació parcial). Una cua exacta per cada registre natiu, UUID/ordre amb binding original, digest canònic de fila i cua amb HashCalculator, estats i resposta ACCEPTED, intents vinculats a la fila i cua exactes, comprovació de coherència terminal amb el validador existent. Cues REVIEW/PROCESSING/DEAD_LETTER i proves terminals absents/pendents de projecció es fan visibles i exigeixen revisió. No equiparar ATTEMPTS amb el nombre d'intents remots (un claim pot no iniciar HTTP). Sortida redacted, sense payloads, PII o errors lliures. El cap capturat independentment continua obligatori. Distingeix PASS de binding, REVIEW i FAIL; no autoritza emissió ni enviament. No prova custòdia o acceptació externa.

**Alternatives descartades:** validar només màxim i comptatge, confiar en cues pel UUID sol, reconstruir hashes, reintentar REVIEW o usar flags/endpoint públic per saltar autenticació. No hi ha escriptor nou ni alteració de l'emissor o worker.

**Evidència:** la pantalla DEV de previsualització del cas MICRO roman accessible amb dues línies 70/-14, EXEMPT E1, IVA 0 i total 56. phpMyAdmin de pay-dev.prisma.cat demana login; autorització d'accés no obtinguda. No hi ha resultat nou de consulta SQL ni una emissió definitiva observada. Les consultes de l'operadora o l'execució privada CLI són necessàries.

**Provat local:** 16 PASS SQLite amb fixtures de cues/intents, 36 PASS UC035 de regressió, lints PHP PASS (PHP WASM). MySQL físic, hashes reals, publicació FTP, enviament AEAT, E2E factura/PDF/correu NV. Cap canvi de dades, ACL, flags, DDL, secrets o runtime. NO GO operatiu fins a verificació real i prova de comanda inequívoca.

[Runbook](../../documentacio/07-operacio-i-desplegaments/SIF-DEV-CONCILIACIO-CADENA-2026-12-29.md).
