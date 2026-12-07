# UC-020b — Client signat WEB→SIF, suite PHP nativa exacta

**Data:** 24/10/2026 · **Propietària:** PR #973 (branca DRAFT, no integrada a `main`) · **Àmbit:** només client signat HTTP intern, preparació HMAC i verificació de respostes, sense efectuar xarxa.

## Procedència comprovada

Les dues fonts obtingudes del HEAD actual de la branca #973 s'han reconstruït en un directori temporal aïllat, i s'ha comprovat el seu hash Git real després d'escriure-les; **coincidència byte a byte** amb els blobs del repositori:

| Fitxer | `git hash-object` local = blob GitHub |
| --- | --- |
| `web/inc/UC020bWebStageClient.php` | `4980c646462724b32854be42a7a27c854ae49713` |
| `web/tests/uc020b_web_stage_hmac_pure.php` | `6665700264029b9e856a6f8853572873da32a3d5` |

## Execució efectiva

Entorn local efímer, **PHP CLI 8.4.24**, sense dades personals ni secrets reals; les credencials de l'exemple són purament sintètiques.

```sh
php -l web/inc/UC020bWebStageClient.php
# No syntax errors detected
php -l web/tests/uc020b_web_stage_hmac_pure.php
# No syntax errors detected
git hash-object web/inc/UC020bWebStageClient.php
# 4980c646462724b32854be42a7a27c854ae49713
git hash-object web/tests/uc020b_web_stage_hmac_pure.php
# 6665700264029b9e856a6f8853572873da32a3d5
php web/tests/uc020b_web_stage_hmac_pure.php
# UC020b WEB stage HMAC: 32 PASS / 0 FAIL
# exit 0
```

La suite real comprova que la signatura HMAC coincideix amb la representació canònica, `X-SIF-Request-Id` té nonce UUIDv4, la signatura no revela dades identificatives, el token de negoci idempotent no canvia mentre el nonce de transport sí canvia, i que URL productiva/HTTP/configuració invàlida no poden preparar staging. També rebutja `READY_FOR_PAYMENT`, `REJECTED`, `CANCELLED`, `FAILED`, `PENDING_PAYMENT`, `PENDING_REVIEW`, canvi de subjecte o inscripció, flags `payment_enabled/sif_case_created/fiscal_authorized=true`, i replay en tipus incorrecte.

**Regressió verificada:** els negatius de status afegits després de l'enduriment de `PENDING_VALIDATION` funcionen en la **classe real completa**, no únicament en el mètode extret o en V8. Aquesta evidència substitueix, per a aquests dos blobs, l'anterior estat `PHP NO EXECUTAT`.

## Límit explícit

Aquesta suite `pure` **NO crida `stage()` contra PAY**, no prova que `curl_setopt_array` falli si l'extensió no pot aplicar opcions, ni fa cURL/HTTP real, HMAC servidor real, BD WEB/SIF, Redsys, factura, contingut documental, SQL, concurrència, SMTP o AEAT. Per al guard cURL recent només hi ha test estàtic. El FakePDO SIF `run-uc020b-web-commercial-stager-fakepdo.php` i la recuperació `uc020b_pending_stage_recovery_fakepdo.php` continuen **pendents d'execució PHP nativa**.

**No hi ha merge, flags activats, DDL, FTP ni desplegament.** La política de categories 5–8, consentiment privat i `payment_fence` intercanal continuen pendents a [issue #1304](https://github.com/orgmeriemprismacat-del/verifactu/issues/1304).
