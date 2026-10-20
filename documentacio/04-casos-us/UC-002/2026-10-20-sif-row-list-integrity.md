# UC-002 — SIF read integrity: col·leccions realment de llista (20/10/2026)

**Estat:** IMPLEMENTAT NOMÉS EN BRANCA [#903](https://github.com/orgmeriemprismacat-del/verifactu/pull/903). Base revisada `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`; HEAD de partida `3b73276711a884dea59e99c3788100d434d19f73`. Sense merge/DDL/FTP/flags/desplegament. No es modifica `original/` ni `codi-drive/`.

## Defecte, regla i recuperació

`SifPaymentWorkspace::projectInvoiceView()` comprovava únicament `is_array()` per a `payments`, `lines`, `relations` i l'opcional `resolved_relations`. PHP també interpreta els objectes JSON deserialitzats a arrays associatius, i `foreach` en pot recórrer les files. Un mapa `payments: {receipt_1: {...}}` o una llista amb índexs dispersos es podia marcar com a `read_integrity=true`, presentar una factura cobrable i deixar arribar un nou intent al controlador. No es declara que això s'hagi explotat: els quatre punts UC-002 continuen HTTP 503 i SIF revalida sota lock.

El contracte vigent requereix **llistes JSON de files amb índexs consecutius**, inclosa la llista buida legítima. Es conserva `is_array` i s'afegeix `array_is_list` a les tres col·leccions obligatòries i, si es declara, a `resolved_relations`. Si qualsevol és una estructura associativa o dispersa, `read_integrity=false` i `SifPaymentWorkspace::decide()` retorna `REVIEW_SIF_SNAPSHOT` amb `mutation_allowed=false`. `buildPaymentPayload` no pot construir `REGISTER_PAYMENT`; cal rellegir/conciliar la resposta canònica SIF. Les files visibles poden romandre com a informació històrica; no es converteixen en autoritat econòmica.

Aquesta correcció és un enduriment de format, **no una nova decisió fiscal**. No modifica el salari d'un pagament, el ledger, el fingerprint, el rol o el repartiment; manté DEC-FRAC, DEC-IDEMP i els guards de família fiscal. **SUPERADA PARCIALMENT** la manca de validació estructural de llistes, no el NO-GO general.

## Canvi, prova i dependències

- **Adaptat:** `intranet/SifPaymentWorkspace.php` de la branca propietària #903, preservant la resta del codi.
- **Ampliat:** `intranet/tests/uc002-sif-read-integrity-test.php` amb 5 fixtures negatives (pagaments associatius, pagaments dispersos, línies associatives, relacions disperses i relacions resoltes associatives). Cada fixture exigeix `read_integrity=false`, `REVIEW_SIF_SNAPSHOT`, `mutation_allowed=false` i que el builder rebutgi crear un payload.
- **Actualitzat:** `documentacio/04-casos-us/UC-002/README.md` i aquest dossier.

Verificació de font: blobs del HEAD de partida de `SifPaymentWorkspace.php` `6e620da715f320150b7640c1d0bbad34213294fa` i test `3a6b7b4663a1dd227a1b0e3269d93069df4a958c`, revisats; punts de substitució únics. Prova local del comportament de `array_is_list` en PHP 8.4.24: arrays associatius/dispersos rebutjats, llista regular i buida acceptades. **NO EXECUTAT en aquesta sessió:** bateria PHP canònica completa després de publicar, HTTP darrere de 503, MySQL8/dues sessions, navegador, SMTP, AEAT, PRE/PROD. No presentar aquestes proves com a PASS.

```bash
php -l intranet/SifPaymentWorkspace.php
php -l intranet/tests/uc002-sif-read-integrity-test.php
php intranet/tests/uc002-sif-read-integrity-test.php
bash intranet/tests/run-uc002-tombstones.sh
```

**Dependències intactes:** #929 (UC-023, emissor manual fiscal pendent), #1167 (modal/notes), #1130 (JS original), #969 (worker CURS), #946 (journal WEB) i validació del contracte HTTP SIF. 503 de les entrades i 410 dels mutadors antics preservats. No s'emeten factures, no es registren diners i no es toquen dades reals.
