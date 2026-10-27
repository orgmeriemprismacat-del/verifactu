# UC-016/42 — Conciliació UC-091 oferta WEB i cobertura SIF abans de Redsys

**Data:** 27/10/2026. **Branca DRAFT** `integration/uc016-uc091-locked-reconcile-20261027`, apilada sobre la PR #1367 i la candidata UC-016 #1350. **Codi implementat en branca, no integrat a `main`, no desplegat.** No es declara `DESENVOLUPAMENT COMPLET` fins a completar el contracte WEB, proves natives i validació del circuit.

## Bloqueig d'integració resolt dins de la frontera PAY/SIF

La candidata UC-016 #1350 comprovava el total i `paid_before` SIF però no consumia encara l'oferta UC-091 congelada. La branca `integration/uc091-uc016-locked-preflight-20261027` contenia una implementació prèvia del lector i la barrera, però era anterior a les proteccions UC-130/UC-088 de la candidata principal i tampoc incorporava el transport explícit `payment.paid_before` de #1364.

S'han promogut **selectivament** sis classes SIF i el cablejat dins del `RedsysGroupPaymentIntentService` actual, preservant:
1. `create()` ordinari amb guard de tipus GRUP i selectors fiscalment incompatibles **abans d'UC-130**.
2. `Uc130LegacyCheckoutOwnershipGuard` i `createRecipientScoped()` UC088_V1 separada, sense importar l'implementació antiga que els ignorava.
3. Lectura WEB autoritzada en la mateixa transacció `REPEATABLE READ` que les inscripcions. Quan UC-130 ja en té una d'oberta, es reutilitza; quan la crea UC-016, s'allibera amb `rollBack()` en `finally`.
4. `Uc091GroupCommercialPreflight::previewAndBuild()` abans d'`stageAndEnrich()` per comparar preu i participants sense inventar un saldo fiscal.
5. `lockForNewInvoice()` de la font SIF, verificació del total i `paid_before`, després `Uc091GroupLockedPreIntentBoundary::verify()` comparant oferta, línies, relacions i operació **abans de crear `DS_ORDER`**.
6. Rebuig explícit de l'àlies legacy `payment.paid_before` que contradigui la quantitat fiscal bloquejada; transport canònic `$candidate['payment']['paid_before']`.
7. `SIF_UC091_GROUP_LOCKED_PREFLIGHT_ENABLED` desactivat per defecte, acceptat només en entorns DEV/TEST amb la ruta atòmica compartida. PRE/PROD han de rebutjar l'activació.

**No hi ha nova numeració fiscal, emissor alternatiu, callback ni cobrament.** El rollback SIF de staging i l'outbox original es mantenen.

## Proves i paquet

- 6 classes SIF afegides al manifest `sif/config/pay-domain-deployment.json`, sense duplicats.
- 8 runners PHP purs/fake PDO UC-091, un control Node de seqüència i un gate `scripts/uc091-uc016-locked-native-gate.cjs`, tots versionats. El gate principal `sif/scripts/uc016-predeploy-gate.cjs` també els invoca.
- 3 regressions de `paid_before`: resultat canònic, àlies consistent i rebuig del contraditori.
- **19/19 controls estructurals V8 PASS** sobre blobs GitHub exactes: [evidència](../../05-proves-i-evidencies/UC-016/2026-10-27-uc091-locked-fence-consolidacio-estatica.json).
- **No executats en aquest tall:** `php -l` i runners PHP natius amb checkout complet, Node del checkout, builder real `--require-complete`, MySQL8/locks, Redsys TEST, callback, worker, ledger, WEB/HTTP DEV, SMTP, fiscalitat i desplegament. Els PASS de V8 no equivalen a aquestes execucions.

## Bloqueig restant per a la UC-016 completa

La font autoritativa WEB de l'oferta acceptada encara no existeix a `main` ni en aquesta candidata: és a #1328/#1364, juntament amb `uc091_group_quote_snapshot`, les migracions WEB i helpers UC-118/091. La pàgina `web/DescompteGrup.php` presenta **7 mètodes amb canvis concurrents** respecte del seu avantpassat, amb **24 solapaments de hunks**, inclosos `enviarDades` i `mostraResumDades`. Una còpia completa perdria millores de UC-087, escapament HTML i altres controls de `main`. No s'han reemplaçat aquests mètodes ni aplicat SQL, i el flag roman OFF.

Per qualificar el desenvolupament complet cal reconciliar aquests mètodes sense pèrdues, integrar i provar el productor WEB i la migració en entorn de proves, executar el gate positiu i les suites amb MySQL8/Redsys TEST/retorn/ledger. Desplegament a producció i validació fiscal externa són gates posteriors i separats.

**Estat certificat:** bloqueig de cablejat PAY/SIF **implementat** en branca, però **UC-016 GLOBAL = PARCIAL / NO-GO**, encara no `DESENVOLUPAMENT COMPLET`. Sense merge a main, DDL, FTP, flags, banc o AEAT.
