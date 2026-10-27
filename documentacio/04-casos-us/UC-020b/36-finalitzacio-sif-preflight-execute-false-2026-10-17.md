# UC-020b — Enduriment de PDO false en finalització SIF i preflight (17/10/2026)

**Estat: implementat a la branca propietària #973, NO FUSIONAT.** Font de governança: AGENTS.md, registre i protocol DEC-GOV-2026-10-11-01. Baseline main@8b7efc6d33391703e711e8cefd4119d20bb31c16. Sense noves decisions comercials, rols, textos fiscals ni flags.

## Recorregut i defecte

El trajecte de finalització de descompte documental és: REVIEW/DONE verificat -> proposta de preu i reconfirmació -> WEB CAS + rebut durable -> SIF FINALIZER amb payment fence -> dues transicions SIF (PRICE_PROJECTION/DONE i REVIEW/DONE). Si es perd el commit WEB, el cas necessita conciliació amb rebut, no una segona escriptura ni cobrament.

Els serveis propis de #973 que preparen o finalitzen aquesta transició encara acceptaven en alguns punts PDOStatement::execute(false) perquè només comprovaven prepare(), rowCount o llegien fetch després de l'execute no inspeccionat. Un driver amb ERRMODE_SILENT o una fallada de lectura no pot autoritzar un estat DONE. No es modifica cap taula ni SQL fiscal.

## Canvis executables

| Ruta | Abans / després i acció |
| --- | --- |
| sif/src/Service/SensitiveDiscountProjectionFinalizer.php | 51e959dd9e3847eae90b5425b2bad868797fdb9e -> **cdb19f0337fac46c0d259a153449ea89e99e083e**. Protegeix les dues UPDATE SIF i els dos helpers SELECT |
| sif/src/Service/SensitiveDiscountProjectionPreflight.php | 6027bb4eaae0099ac96bba4af750e9bab63b971c -> **bf04d3c4207e55dbfd5dcc7a8661f9c2c8850784**. Protegeix les dues variants de lectura |
| sif/tests/run-uc020b-projection-finalizer-fakepdo.php | **99a614b1d3eaa2dac0b64892965f81e385678413**. Sis assercions addicionals: false SELECT, false UPDATE de projecció i false UPDATE de review, amb rollback/rebuig |
| sif/tests/run-uc020b-projection-preflight-fakepdo.php | **3f9cbd55aefceee4ba1b46b619e45195e31d42db**. Quatre assercions addicionals: false SELECT SIF/WEB i absència d'efectes |

La classe finalitzadora continua exigint permisos per expedient, confirmació, versions de l'evidència, preu autoritatiu i **payment fence de tots els canals**, actualment propietat de #996. Replays del mateix rebut no fan noves transicions, canvis de rebut retornen conflicte. El catch transaccional existent fa rollback davant d'errors mentre SIF continua en transacció. No es reintenta cap mutació WEB en aquest servei.

## Proves verificades vs proves preparades

- **PASS estàtic 10/10**, verificació directa de blobs de GitHub de quatre serveis i quatre runners: nous checks de retorn a tots els punts indicats i presència dels casos falsos en els seus FakePDO. No és execució de PHP de les classes reals.
- **Proves de FakePDO addicionals PREPARADES, NO EXECUTADES al checkout complet:** 8 sobre WEB writer, 6 sobre WEB receipt verifier, 6 sobre SIF finalizer, 4 sobre SIF preflight: **24 assercions**. Aquests tests ja estan als runners existents registrats a la suite de 33; no constitueixen PASS.
- **Proves offline sí executades en el contenidor local, amb blobs exactes Git:** 33+17 (recuperació stage) i 34+10 (preflight WEB) = **94 PASS / 0 FAIL**, vuit lints PHP sense errors. No s'han executat aquests quatre runners SIF per no disposar del checkout íntegre.
- **NO EXECUTAT:** MySQL/InnoDB físic, autorització/locks, permisos/retenció UC116, HTTP/HMAC/SPA, Redsys, SMTP, documents fiscals i AEAT, migracions, 33 runners íntegres, E2E, deploy. La CI de GitHub no prova cap d'aquests gates al HEAD.

## Dependències i NO-GO

UC116 #958/#972 i #996 tenen propietat de custòdia i cobrament; #963 fallback AP; #978/#1052 promocions. La categoria 5–8 segueix en estat documental pendent fins que hi hagi prova/decisió, permisos i regla fiscal. Els textos lliures de factura podrien filtrar causa personal; no es dona per resolta la privacitat pel filtratge de camps interns.

**NO-GO** de merge, activació de flags, DDL, FTP i desplegament. El codi només reacciona de manera més estricta a fallades de PDO: cap nova via de cobrament o aprovació.
