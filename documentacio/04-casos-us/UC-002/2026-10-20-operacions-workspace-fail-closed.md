# UC-002 — Operacions del workspace: llista tancada (20/10/2026)

**Estat:** desenvolupat només a la branca propietària [#903](https://github.com/orgmeriemprismacat-del/verifactu/pull/903). **No integrat a main, NO-GO**. Baseline original revisada: `main@2e896a69ed75921cf65d157b1264f8590341eec5`. Main nou consultat: `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`; els seus 7 commits respecte al tall original no modifiquen els fitxers d'aquest lot. AGENTS, registre/protocol i DEC-FRAC consultats.

## Defecte verificat i regla tècnica

`intranet/SifPaymentWorkspace.php::decide()` acceptava silenciosament qualsevol valor d'`operation` que no fos `REALLOCATE`, `SPLIT` o `UNALLOCATE`. Per tant, `REFUND`, `CHARGE`, `CLAIM_PAYMENT`, valors buits o tipus no textuals podien continuar cap a l'acció `REGISTER_PAYMENT` del cobrament ordinari; el payload posterior sempre força `movement_type=CHARGE`. Un valor desconegut del navegador **no pot autoritzar reinterpretació econòmica**.

Es preserva l'absència del camp com a `PAY` per compatibilitat. `PAY` (case-insensitive, trim) continua per la ruta ordinària amb totes les seves altres verificacions; `REALLOCATE`, `SPLIT` i `UNALLOCATE` continuen derivant a UC-105 sense mutació; qualsevol altre valor explícit (inclòs null/array/bool) es rebutja amb InvalidArgumentException codi 422 abans de crear cap payload. No es canvien ni s'eleven rols, límits monetaris, rutes fiscals, permisos ni flags.

**Cap decisió fiscal nova:** tancament tècnic fail-closed de la frontera UI→SIF vigent. Cap `REFUND` o reclamació queda desviat cap al cobrament genèric. Els controls autoritatius de `sif/public/api/payments/register.php` continuen actius.

## Fitxers, origen i dependències

- **Adaptat a #903:** `intranet/SifPaymentWorkspace.php` (font existent de la branca, no restaurada de codi-drive/original).
- **Nou a #903:** `intranet/tests/uc002-operation-contract-test.php`; prova negativa sobre la classe canònica, sense HTTP, MySQL o dades reals.
- **Adaptat a #903:** `intranet/tests/run-uc002-tombstones.sh`, addició del nou test sense canviar la resta de verificacions.
- **Actualitzat a #903:** `documentacio/04-casos-us/UC-002/README.md` i aquesta nota.
- **Sense modificacions:** `original/`, `codi-drive/`, endpoints 503/410, receptor #929, controlador modal #1167, UI #1130, fiscal #1083/#1067 i notificacions #969.

La classe canònica i el runner tenen prioritat sobre còpies de comparació. El punt tractat queda cobert **en branca**, no a `main`, i no elimina les dependències d'emissor manual fiscal F1, font bancària, outbox/SMTP ni integració dels altres fronts. **SUPERADA PARCIALMENT** la manca de control d'operació explícita; no se supera cap NO-GO global dels dossiers anteriors.

## Evidència i verificacions pendents

- Reproducció estàtica de l'acceptació anterior i inspecció del canvi per blocs literals/únics.
- Test de regressió versionat amb **4 casos PAY admesos, 3 derivacions UC105 i 14 casos negatius**, cadascun exigint codi 422 tant en `decide` com en `buildPaymentPayload`.
- `php -l` del nou test: PASS en còpia local aïllada (PHP 8.4.24).
- La **suite sobre el checkout complet i el runtime canònic modificat** requereix execució/revalidació després de la publicació; si no s'ha executat, classificar com **NO EXECUTAT**, no com a PASS. No hi ha prova MySQL/HTTP/DOM/SMTP/AEAT/PRE/PROD.

Execució prevista, sense activacions:
```bash
php -l intranet/SifPaymentWorkspace.php
php -l intranet/tests/uc002-operation-contract-test.php
php intranet/tests/uc002-operation-contract-test.php
bash intranet/tests/run-uc002-tombstones.sh
```

La pàgina de cobrament i els AJAX nous continuen retornant 503, els GET retirats 410, i cap enviament o CHARGE s'ha executat.

## Reconciliació selectiva de #903 amb main nou (20/10/2026)

El `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54` té **7 commits i 21 paths** posteriors al `main@2e896a69ed75921cf65d157b1264f8590341eec5`; comparat amb els **110 paths** de la branca propietària abans de rebase, hi ha **0 solapaments de ruta**. Rebase selectiu: els 110 blobs de la candidata es preserven (excepte aquest apèndix documental), sobre l'arbre complet de main nou, amb un únic commit fill. HEAD anterior `828206c81e8e3cd6831bd6963c9c3152dcbe0cde` preservat a `archive/uc002-903-pre-main-20261020-828206`. Això NO fusiona la PR amb main ni #929/#1167/#1130. El PHP/JS, el runner i la resta del dossier continuen amb els mateixos blobs; cal reexecutar suite real després del rebase. **NO EXECUTAT**: E2E, MySQL, SMTP, CI acreditada, hosting, migracions, flags o desplegament. La UC continua **PARCIAL / NO-GO**.
