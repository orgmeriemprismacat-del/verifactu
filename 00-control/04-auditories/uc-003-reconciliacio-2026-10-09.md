# UC-003 — Reconciliació concurrent 09/10/2026

**Origen de l'auditoria:** `main eda2f15fb6dc3bef8a3d78313e5f86b4d905e660` (baseline de lectura, no SHA de producció).

**Estat de sincronització:** durant la preparació documental, `main` ja havia avançat a `f237ad44d5728f9ee6a0f530fe60087fd363307b`. La branca documental apareix 6 commits ahead / 13 behind; cal comparar de nou abans de qualsevol merge. Els documents identifiquen explícitament els SHA de les fonts, no pressuposen l'estat del nou `main`.

## Àmbit de la branca
- `documentacio/04-casos-us/UC-003/`: fitxa de quatre estats; inventari i matriu de traçabilitat; UML ACTUAL Git (no PROD), DESENVOLUPAT i FINAL; proves/gates.
- Aquest fitxer de control. No hi ha canvis executables a `original/`, `sif/`, `codi-drive/` ni als canals.
- Full de ruta de reconciliació existent a PR #211, #209 i #156; cal revisió compartida amb #267 (claim fencing `LOCKED_BY+ATTEMPTS`), #221 (UC-004), #215 (UC-002), #240 (UC-016), #271 (PACK/GRUP).

## P0 de lectura contrastada del baseline
1. `sif/src/Service/RedsysCallbackWorker.php` L29–32: `markProcessed` sense assegurar `ok=true` + els dos UUID, corregit com a candidat a #211 però absent a #267.
2. `sif/src/Repository/RedsysCallbackQueueRepository.php` L98–155: terminal per `ID+STATUS`, sense `LOCKED_BY`/generació; #267 té fencing per `LOCKED_BY+ATTEMPTS`, cal sumar-hi la comprovació del resultat.
3. `original/web/realitzaPagamentAutomatic.php` L46: secret Redsys hardcoded històric. No reproduir-lo ni canviar `original/`; valorar revocació/rotació segons validesa actual.
4. Cap runtime de producció ni CI executable nova verificada; no es pot declarar UC-003 entregable.

## Contracte de col·laboració Codex / xats UC
- Revisar SHA actual de `main` abans d'escriure codi.
- No donar per integrades les PR #211/#267 només per existir.
- Reservar canvis de `RedsysCallbackWorker` i `RedsysCallbackQueueRepository` a una única reconciliació coordinada; evitar cherry-pick cec.
- Aplicar la migració fiscal, el canvi de serveis compartits i el cutover només amb proves dirigides, després proves regressió de variants; mai desplegar des d'aquest lot.
- Atribuir `PROVAT` a execucions concretes, no a suites simplement presents.

**Conclusió:** documentació parcialment contrastada, codi existent però amb gaps P0 i proves/preproducció pendents; producció NO VERIFICADA.
