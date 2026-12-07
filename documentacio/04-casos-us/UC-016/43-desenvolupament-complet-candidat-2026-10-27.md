# UC-016/43 · DESENVOLUPAMENT COMPLET EN CANDIDATA — GRUP ordinari

**Data:** 27/10/2026. **Estat del codi: DESENVOLUPAMENT COMPLET EN BRANCA**, no desplegat.  
**PR:** [#1372](https://github.com/orgmeriemprismacat-del/verifactu/pull/1372), apilada sobre #1367 → #1350; segueix DRAFT per les proves d'acceptació i la reconciliació de `main` mòbil.  
**Abast d'aquest tancament:** UC-016 base, alta i pagament de GRUP ordinari d'una edició (3–500 participants), cobrament fraccionat i un únic receptor fiscal per cada CHARGE. Els circuits específics UC-016A/B postemissió, subvencions i multireceptor no es declaren completats implícitament aquí.

## Codi implementat i consolidat

1. **WEB (UC-118/091/087/107):** composició i preus de grup calculats pel servidor, identificació de curs/edició, documents tipats, sessió i CSRF, prévisualització GET sense efectes, oferta HMAC/consentiment explícit POST i journal comercial immutable. Alta atòmica d'un `IDPAG` amb N inscripcions; recuperació d'ACK sense duplicar reserva/SMTP.
2. **Revalidació acadèmica efectiva:** GET llegeix DATAI/DATAF/HORES/DATA_RESOL autoritatius i els mostra amb HTML escapat abans del token. POST torna a llegir curs/edició, compara l'empremta del resum i captura un consentiment lligat a la sessió. `Uc118Uc091GroupHandoff` exigeix aquest consentiment, la transacció WEB i torna a comprovar l'edició bloquejada **abans** de `stageFromConfirmedSummary()` i del COMMIT WEB.
3. **SIF/PAY:** `RedsysGroupPaymentIntentService` conserva UC-088 `createRecipientScoped()`, guards de selecció fiscal i autoritat UC-130. Amb el mode UC-091 DEV/TEST activat explícitament: preview comercial WEB amb transacció RR → staging SIF reversible → `lockForNewInvoice()` → verificació del total i `paid_before` fiscal real → `Uc091GroupLockedPreIntentBoundary::verify()` → `DS_ORDER`. Error: rollback o savepoint; mai una ordre bancària anterior al preflight.
4. **Cobrament/postcommit:** reutilitza el callback, el worker Redsys, el CHARGE i assignacions a factures/inscripcions, ledger/outbox, projector WEB, document fiscal i retorn d'estat SIF de la candidata #1350. No introdueix un segon emissor de factures ni accepta un saldo declarat pel navegador.
5. **Privadesa i empaquetat:** PAY-only per handlers GRUP de consulta; manifests `sif/config/pay-domain-deployment.json` i dependències privades sumats de forma additiva, preservant UC-015/087/088/130 i WEB nou.
6. **Control de qualitat versionat:** tests UC-016 i UC-091/118/087, control de mètodes i consentiment acadèmic GET→POST→staging, prova `payment.paid_before` amb àlies explícit `null`, test del renderer de 8 columnes i prova de dates autoritatives. `sif/scripts/uc016-predeploy-gate.cjs` executarà el gate WEB UC-118/091 i el builder PAY estricte quan es realitzi QA.

## Defectes d'integració corregits en el tancament

- La versió WEB anterior de la candidata no verificava dades acadèmiques noves amb import inalterat. S'han portat els endpoints actuals de main, conservant escapament del títol.
- Els endpoints actualitzats requerien mètodes inexistents als helpers antics (`withAuthoritativeAcademicDates`, `fingerprint`, `captureAccepted`). S'han incorporat els dos helpers efectius de main.
- El handoff antic no consumia `uc118_consent` ni comprovava `verifyAcceptedLocked` abans del journal. Reconciliat amb la versió vigent de main, amb sessió actual i evidència acadèmica bloquejada.
- Els tests de l'antic renderer esperaven un nom de variable literal; ara accepten només dos renders segurs d'exactament 8 columnes i escapament per dada.

## Comprovacions fetes sense entorn extern

- **20/20 comprovacions estructurals** sobre blobs exactes GitHub: ordre de validacions WEB i SIF, existència de mètodes, rollback, guarda fiscal UC-088/130, privadesa i pre-`DS_ORDER`.
- **13 classes WEB inspeccionades, 0 mètodes invocats absents** en l'abast WEB UC-118/091 contrastat.
- Arbre Git complet `truncated=false`: manifest de **1.243 SIF, 141 WEB i 723 WEB-runtime**, sense fonts declarades absents, duplicats ni solapament de destinacions WEB.
- El gate de les **66 tasques preexistents UC-118/091** tenia tots els runners/fonts presents; s'ha afegit un control de consentiment i s'ha connectat aquest gate al predesplegament UC-016.
- Evidència exacta de codi i abast: [JSON de tancament](../../05-proves-i-evidencies/UC-016/2026-10-27-tancament-codi-ordinari-qa-ajornada.json).

**No són PASS PHP natius d'aquest HEAD.** Els tests PHP 8.4, Node complet, MySQL8/concurrència, Redsys TEST, HTTP/CSRF/SMTP, builder real, PDF/AEAT i hosting **es faran després de pujar el codi**. Queden agrupats a la [issue #1381](https://github.com/orgmeriemprismacat-del/verifactu/issues/1381).

## Límits de release

`DESENVOLUPAMENT COMPLET EN BRANCA` ≠ `PROVAT E2E` ≠ `VERIFICAT A DEV` ≠ `INTEGRAT A MAIN` ≠ `DESPLEGAT`.  
La PR és apilada i `main` continua canviant; abans de fusionar-la cal revisió de la composició final i el gate corresponent, sense substituir canvis nous d'altres fronts. No s'ha fet merge, DDL en entorn, FTP, activació de flags, cobrament, notificació real ni enviament AEAT. `SIF_UC091_GROUP_LOCKED_PREFLIGHT_ENABLED` continua OFF.
