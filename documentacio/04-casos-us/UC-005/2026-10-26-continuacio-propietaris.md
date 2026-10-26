# UC005 — continuació als fronts propietaris, 26/10/2026

Després del lliurament de #1322, la responsable respon «fes» a continuar pels bloquejos de contracte, dins dels propietaris i sense merge ni desplegament.

## Codi publicat, encara no a main

- **#880**, commit `a565d4e3c4a6a158896f66ce94ed458f298d2b63`, fill de `ce3f64160f71cb7ff30f89475e36744d76fcb600`: el proxy conserva `fiscal_lines` i `operation_description`, valida estructura i imports exactes i no canvia la representació de les línies que forma part del fingerprint. 11 fitxers del lot verificats contra GitHub.
- **#1296**, commit `5c9619d01917a5c5add5e2d7e65481f49c760158`, fill de `77adaea33b8486e056159073189d4f3dee6d2c5c`: normalització compartida dels productors, validació amb el builder existent sota lock abans d'audit, snapshot executable a l'aprovació alternativa i projecció de les línies al lector. Preserva la correcció de policy-version d'aquesta PR. 20 fitxers del lot verificats contra GitHub.
- **#1322**: el codi de reutilització del PDF del commit `02bb427497dce09b7f0803590c7c5b88ddae88c0` es conserva; aquesta continuació només afegeix documentació de dependències. No s'ha importat cap runtime dels altres propietaris en aquesta branca.

Main remot revisat: `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`. Els tres PHP de productor/classificador/lector i les dependències builder/NormalizedRectificationLinesBuilder/fingerprint/repositori original tenien blobs idèntics a main i als HEAD inicials dels propietaris. Les branques poden contenir altres deltes antics; **no fusionar-les en bloc**.

## Proves executades de la continuació

- Proxy #880: **44/44 PASS**, sobre helpers exactes, sense HTTP. Contraprova del HEAD original: **0 PASS / 44 FAIL**. Regressions money111 i identitat30 PASS.
- #1296: **26/26 PASS** independent; **30/30 PASS** amb els helpers #880. Executa el productor alternatiu, repositoris i builder reals amb PDO simulat, el lector pur i el normalitzador dedicat. Conserva fingerprint entre snapshot, lector i proxy; cobreix replay, línia alterada, font original canviada, imports invàlids, camps ignorats i aprovació antiga sense snapshot. No executa el classificador dedicat complet, HTTP ni confirm fiscal.
- Contraprova #1296 original: **1 FAIL** per snapshot absent; resta **NO EXECUTADA** per sortida anticipada.
- Policy7, scopes7, resolver14, guards27, source AEAT29, source/queue32 i suite pura del builder17 PASS. Lint dels set PHP dels lots, YAML i diff PASS.
- Total de **31/31 blobs publicats** rellegits i iguals als locals revisats/provats. Els recomptes dels runners no equivalen a casos únics.

[Dossier propietari #880](https://github.com/orgmeriemprismacat-del/verifactu/blob/a565d4e3c4a6a158896f66ce94ed458f298d2b63/documentacio/04-casos-us/UC-005/2026-10-26-fiscal-lines-owner.md) i [dossier propietari #1296](https://github.com/orgmeriemprismacat-del/verifactu/blob/5c9619d01917a5c5add5e2d7e65481f49c760158/documentacio/04-casos-us/UC-074/2026-10-26-rectification-snapshot-owner.md), amb manifests i logs.

## Vigència i límits

**SUPERADA PARCIALMENT PER aquestes candidates** la manca de correcció publicada de UC005-LINES-01 i del snapshot alternatiu UC074 descrita al [tall inicial](2026-10-26-auditoria-consolidacio.md). Es conserva aquell informe com a fotografia dels SHA anteriors. Les correccions encara no són a main ni verifiquen la UC completa.

Els events antics sense snapshot no es reconstrueixen ni es modifiquen. Cal reaprovar amb una clau nova només després de reconciliar les execucions anteriors; no hi ha autorització per reemetre una R ni per saltar la idempotència del nucli.

Pendent: composició selectiva autoritzada dels deltes sobre main i proves completes. `TestDatabase::fresh` aplica migracions/truncats: no s'ha executat. MySQL/locks/rollback reals, HTTP/CSRF/HMAC/permisos, PDF final òptic, AEAT/SMTP/banc/hosting i crash expressament ajornat continuen **NO EXECUTATS / AJORNATS**. CI remota es comprova separadament, sense deduir-ne PASS dels resultats locals.

**UC005 i UC074 PARCIALS / NO-GO operatiu. Cap merge, desplegament, FTP, DDL, migració, flags ni secrets efectius modificats.**
