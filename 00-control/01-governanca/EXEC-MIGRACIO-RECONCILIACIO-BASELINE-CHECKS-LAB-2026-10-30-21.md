# EXEC-MIGRACIO-RECONCILIACIO-BASELINE-CHECKS-LAB-2026-10-30-21

**Encàrrec vigent ACORDAT; continuació tècnica de #1410, 30/10/2026.**
Font: instrucció expressa «continua fins acabar la migracio» i «doncs aplica i
continua», amb els límits de laboratori d'[EXEC20](EXEC-MIGRACIO-TRANSICIONS-CHECK-LAB-2026-10-30-20.md).
No registra una aprovació funcional nova ni amplia l'excepció de DROP.

## Problema acreditat

El dump SIF pinat5545 i l'oracle MySQL8 reconstruït contenen95 taules,
1.391 columnes i cap CHECK. Entre els58 fitxers ja registrats hi ha31 fonts
que declaren68 ocurrències de CHECK, incloses successions sobre els mateixos
noms. Exemple: els quatre CHECK de fons a les fonts000030/000034/000036.
L'aplicació dels89 pendents/extensió de continuació20 no reconcilia per si
sola els contractes físics d'aquells fitxers registrats.

## Regla tècnica i abast

Auditar el baseline físic respecte les fonts, decisions i consumidors. Per
cada nom de CHECK identificar l'últim productor canònic, incloses les
successions anteriors ja aplicades i les dels pendents. No restaurar una
clàusula antiga substituïda. No inferir equivalència perquè coincideixi el nom.

Preparar una migració additiva nova posterior a la de capacitat UC090, amb
guard SELECT-only i fonts/catàleg SHA tancats. Absent i dades compatibles:
ADD de la restricció final. Exacta/enforced: no-op. Divergent, no enforced,
col·lisió de nom, camps absents o dades incompatibles: revisió, sense DROP,
UPDATE, DELETE, REPLACE, IGNORE o relaxació de comprovacions al migrador.

Conservar les147 fonts anteriors,58 registres inicials i historial de ledger.
Únic MigrationRunner/lock/registre, després del postflight complet. Verificar
també els altres contractes estructurals del baseline; un recompte de camps,
índexs o FK no substitueix l'equivalència de les seves definicions.

Només laboratoris MySQL8 aïllats amb socket/UUID/versió comprovats. Cap SQL a
web_dev,gestio_dev,intra_dev,sif_dev o producció. Les excepcions exactes
DROP TRIGGER d'EXEC17 i DROP CHECK d'EXEC20 es conserven; cap altre DROP,
TRUNCATE, seed, grant, activació fiscal, emissió/reemissió de factura,
cobrament, hash fiscal/AEAT per importació, SMTP, desplegament o merge.

## Alternatives, evidència i estats

Es descarta marcar els58 com a físicament correctes pel seu ledger, reexecutar
el seu DDL amb substitucions no autoritzades, canviar SHA històrics o crear un
segon executor. Un export que omet CHECKs i un target que ja els conté s'han
de distingir pel preflight actual: la reconciliació només afegeix els absents
després de provar la clàusula final i les dades.

Proves pertinents: catàleg final/últim productor, nom/clàusula/enforcement i
col·lisions, dades divergents preservades, ADD amb interrupció abans del ledger,
represa/replay, increment sobre els esquemes147 ja acreditats i preservació
dels corpus originals de fons i participants. Proves de continuació20 mantenen
els seus bytes i abast; no es reetiqueten com a prova de continuació21.

DOCUMENTAT; IMPLEMENTAT/PROVAT segons els fitxers i evidències resultants.
No VERIFICAT al hosting, DESPLEGAT ni certificat globalment. Els handoffs
UC011, permisos, model UC125 i decisions de divergències segueixen separats.
