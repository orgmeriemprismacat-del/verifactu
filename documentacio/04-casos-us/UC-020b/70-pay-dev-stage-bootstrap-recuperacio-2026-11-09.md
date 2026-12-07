# UC-020b · Bootstrap del staging PAY i recuperació de matrícules pendents (09/11/2026)

**Abast:** correcció de codi del canal PAY-DEV, sense canvis a DDL, secrets, rols, pagaments, factures, regles fiscals, pujada documental ni entorns PRE/PROD.

**Decisions vigents:** `DEC-UC020B-CATALEG-UNIFICAT-CUSTODIA-2026-11-02-01`, `DEC-UC020B-PROVA-DOCUMENTAL-MATRICULA-2026-11-03-01` i `DEC-UC020B-VALIDACIO-SENSE-REACCEPTACIO-2026-10-26-03`. Cap decisió nova; el canvi restaura el comportament previst.

## Incidència confirmada al codi

- `sif/public/api/discount-sensitive/stage-pending.php` comprovava `SIF_ENV` i `SIF_UC020B_WEB_STAGE_DEV_ENABLED` abans que `config/sif.php` carregués `load-runtime-secrets.php`. Això podia rebutjar un POST vàlid amb `503` si els flags només constaven a l'INI privat de PAY.
- Després d'una correcció manual, el fitxer de `main` presentava **dos** guards i **dues** lectures de `php://input`. La branca elimina la duplicació i manté un únic carregador, un guard i una lectura acotada de 2049 bytes.
- Els guards no fiscals, la validació del cos, el HMAC, l'actor/rol, el control de replay, la connexió WEB de només lectura i la política `PENDING_VALIDATION` segueixen inalterats.

## Dades i evidències disponibles, sense POST nous

- Els rebuts WEB de `125305` i `125307` es van observar registrats a `web_dev` amb `VALID_DESC=0` i `PAGAMENT=0`; la matrícula `125308` va retornar també `PENDING_SIF`.
- Per `125305`, les consultes comunicades per la responsable no trobaven cap `commercial_operation` ni cap entrada autenticada de la ruta `/api/discount-sensitive/stage-pending.php` a `sif_dev` en el moment de la prova. No extrapolar aquest resultat a les altres matrícules ni afirmar que les dades del servidor continuen igual sense nou read-only.
- `PENDING_SIF` amb `sifOperationStaged=false` no identifica per si sol la causa: pot implicar flag desactivat, error de transport, política, autenticació o resposta incerta. No s'ha validat l'HTTP real després d'aquesta correcció.

## Procediment de recuperació sense duplicació

1. Desplegar només després de revisar la PR, preservant el `runtime-secrets.ini` privat i els altres fitxers PAY.
2. Verificar de **només lectura** `web_dev.inscripcions`, `web_dev.uc020b_pending_enrollment_request`, `sif_dev.commercial_operation` i `sif_dev.internal_api_request` per als casos concrets.
3. La utilitat canònica ja existeix: `web/app/scripts/uc020b-recover-pending-stage.php`, *CLI only*, amb mode de llistat per defecte i `--execute` per tornar a signar **el mateix** `REQUEST_HASH` original de manera idempotent. No crear una nova matrícula ni una clau nova.
4. **En un hosting sense CLI**, no copiar el recuperador a `public/ajax` ni habilitar una ruta web improvisada amb secret de preflight. Una futura passarel·la owner-only autenticada, CSRF, auditable i explícitament habilitada requeriria una revisió separada de seguretat.
5. Confirmar `SIF_OPERATION_STAGED`, estat `PENDING_VALIDATION`, cap `UUID_PAYMENT`/`UUID_FACTURA`, abans de provar expedient, document privat, revisió i cobraments. Cap `evidenceStored=true` sense `STORAGE_STATUS=READY`.

## Verificació del canvi

- **IMPLEMENTAT EN BRANCA:** codi i regressió estàtica a `web/tests/uc020b_stage_status_parity.test.cjs`.
- **PENDENT DE PROVES:** `php -l`, execució nativa de Node, HTTP/HMAC/TLS real, MySQL8, idempotència/retry, expedient i custòdia.
- **VERIFICAT AL HOSTING / DESPLEGAT:** no. No és un GO de compra ni de descomptes documentals.

Mai registrar o compartir `REQUEST_HASH`, `requestToken`, capçalera HMAC, dades d'identitat, SQL amb PII ni documents en un rebut públic.
