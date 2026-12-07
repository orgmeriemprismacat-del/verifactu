# UC-049 · 23 — Reconciliació sense pèrdues sobre main (27/10/2026)

**PR:** #1188, branca `audit/uc049-mail-boundary-20261020` (OPEN/DRAFT). **No merge a main, no FTP ni SMTP real.**

## Proveniència i conservació

El HEAD anterior `f7c647e503bebf6db4f7aac30202d21529e1cf12` ha estat preservat com a `archive/uc049-before-main-reconcile-20261027-f7c647e5`.

Rebase conservador basat en el HEAD `main@e9ef6ea38dc612a1b32ca40f6874dce5f9c0579c`. El commit consolidat `8695a4bae08eda23fea0fbeb888b8472ccd76017` trasllada les **88 rutes UC049 modificades** respecte de l'antiga base `85f5205795b3e4051810d6a3d2fc499ae1733cfb`; els arbres Git complets, no només el compare paginat a 300 fitxers, determinen les coincidències. **85 rutes** no han col·lidit amb main; les **3 rutes** següents sí, reconciliades selectivament:

- `sif/config/pay-domain-deployment.json`: preservar els 14 fitxers SIF i 27 runtime WEB afegits a main des de la base; afegir únicament els 13 paths UC049 propis, inclòs `Uc049FiscalAttachmentRecipientGuard.php`. Sense duplicats a `sifFiles`.
- `sif/scripts/run-payment-notifications.php`: preservar validacions noves d'arguments exclusius (`--dry-run` versus `--send-real`), comprovació d'UUID i protecció de configuració; afegir l'acord DEV: enviament a la bústia QA per defecte només sense mode explícit i fora de reintents/conciliació. Una ordre `--dry-run` és prioritària.
- `sif/src/Service/PrivatePaymentNotificationWorker.php`: preservar les revisions de main, inclosa `validNotificationUuid` i la resta de templates aprovades. Afegir `UC049_DEV_INVOICE_QA` únicament a development tant al selector de lot com a `processOne` per UUID. PRE/PROD queden denegats.

La PR s'ha verificat després del rebase amb **1 ahead / 0 behind**, `mergeable=true`, 88 paths respecte de la base i sense fusió. Posteriorment s'han afegit lints del worker/CLI compartits; cal considerar el SHA viu de la PR en cada revisió.

## Evidència acotada

Els controls de font després de reconciliar han passat **9/9 inspeccions**: DEV default, prioritat dry-run, QA template i denegació fora DEV, preservació de la validació UUID de main, manifest complet (incloent 27 WEB runtime), negativa GRUP i verificació fiscal abans del PDF. Els **30/30 PHP locals i 20/20 inspeccions estàtiques** del dossier [22](22-guard-adjunts-fiscals-2026-10-27.md) es refereixen als **mateixos blobs UC049 del guard/contractes** preservats després del rebase; no són reexecució sobre checkout complet del nou main.

No s'han executat proves MySQL, HMAC, SMTP, concurrència, QR/hosting ni deploy. CI amb `steps=[]` no prova el codi. L'estat **DESENVOLUPAMENT COMPLET** de tota UC049 continua pendent de la política/circuit d'enviament a receptors fiscals reals i d'integració/verificació conjunta amb UC058/UC016, segons els límits documentats al dossier 22. No reclassificar aquests pendents per haver resolt conflictes Git.
