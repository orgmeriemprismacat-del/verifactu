# UC-020 · Reconciliació WEB→PAY→Redsys dels retorns d'error (20/10/2026)

**Tall verificat:** `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. Aquest dossier acompanya [#1162](https://github.com/orgmeriemprismacat-del/verifactu/pull/1162) però **no copia** el codi de les PR propietàries. Totes continuen DRAFT i sense integració a `main`. No canvia decisions, imports, fiscals, esquemes ni flags.

## Implementació real als fronts propietaris

| Frontera i contracte | PR / commit | Blob executable / prova | Estat |
| --- | --- | --- | --- |
| Preview `calcularPreu.php`: mai retornar HTTP 200 davant error de preu, descompte o historial AP/Jornada | [#963](https://github.com/orgmeriemprismacat-del/verifactu/pull/963) `bb52a4725da285e944f4bd5a96064bb39cc7c9ae` | Preview `d88442c11863b0a3a3e71fe5afe00cee4677b065`; regressió d'endpoint PHP amb fixtures `c8fc17ff9a09b301b683f588cf13c29270772be4` | EN BRANCA; 30/30 PASS offline registrat a la PR; no E2E HTTP |
| POST AP amb pricing OFF: les tres consultes de dret AP, tarifa base i tarifa AP han de fallar amb 503, **abans** d'IDPAG/SMTP | [#1052](https://github.com/orgmeriemprismacat-del/verifactu/pull/1052) `e2a65ed264a1402940485580f7eebb8699280b46` | `enviarInscripcio.php@e9979d1d2a72be9b90e34d7598bff615912cedbd`; runner `d423dcc321ef68e41b2335243060630417245bcf` | EN BRANCA; **39/39 PASS PHP 8.4.24**, fragment real 4461 bytes/hash 131 `82f53888` |
| Callback i replay Redsys: consulta binària DS_ORDER, inserció amb efecte confirmat, clau duplicada bloquejada i identitat de pagador/signatura | [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976) `867c5d09e0d1ef12c3e39253031fc77a03b7d461` | `RedsysNotificationRepository.php@f1ababeb3337d2b9a5d7bf9101956d82fc617c79`; runner `0190809d41d23f14c4c892e9965d66e91e02fd83` | EN BRANCA; **25/25 PASS** sobre **classe completa** byte-idèntica, `php -l` PASS |
| Checkout AP, repositoris comercials, mutex, saldo, revocació i escola | [#1060](https://github.com/orgmeriemprismacat-del/verifactu/pull/1060), [#1162](https://github.com/orgmeriemprismacat-del/verifactu/pull/1162) | Revisió/pròpies regressions ja versionades | EN BRANQUES; sense E2E, no afirmar que estigui integrat |
| Invoice F1 abans de cobrar / claims | [#1143](https://github.com/orgmeriemprismacat-del/verifactu/pull/1143) | `InvoiceBeforePaymentCoverageRepository` corregit a la seva PR, no a main | PENDENT conciliació i proves de dues sessions |

## Recuperació i límits funcionals

**Preview tècnicament indisponible:** resposta 503 i UI fail-closed, sense presentar tarifa ordinària com si fos una denegació de descompte. **Dret veritablement inexistent:** es conserva la regla CJ→AP→tarifa ordinària. **Pricing OFF:** el POST no renuncia a verificar AP; amb una fallada de consulta allibera la reserva acadèmica UC107 i retorna 503 sense crear IDPAG ni escriure matriculació, i amb una tarifa absent / preu desactualitzat conserva el 409 comercial.

**Intenció Redsys:** `DS_ORDER` es contrasta en bytes exactes (predicat `BINARY` recuperat de `main`); un `execute=false` o un `lastInsertId` incert no confirma una notificació. Només una `PDOException` concreta `23000/1062` permet buscar el guanyador sota `FOR UPDATE`; els replays han de coincidir també en IDPAG, signatura, import i hash del payload. No s'ha canviat la política de `CHARGE`, factura, rectificativa o AEAT.

## Procedència i evidència

- **Test POST executat realment** en PHP CLI 8.4.24: es llegeix el fragment exacte de `enviarInscripcio.php` publicat a #1052, 4461 bytes i checksum polinòmic 131 `82f53888`. El runner publicat i executat és byte-idèntic a `d423dcc321ef68e41b2335243060630417245bcf`. Resultat **39 PASS / 0 FAIL**: 1 èxit, 32 fallades SQL falses/excepcionals i 6 conflictes comercials conservats. El `php -l` del fragment i runner és correcte; **no** s'ha executat el POST complet amb DB real.
- **Test notificacions executat realment** en PHP CLI 8.4.24: fonts byte-idèntiques als Git blobs `f1ababeb...` i `SifException.php@666b776e462322f5112b52908a178e9a026cc979`, runner `0190809d...`; **25 PASS / 0 FAIL**, lints de les tres fonts PASS. El primer fixture de SQLSTATE nul era incorrecte; corregit el fixture i reexecutada la suite abans de publicar.
- **Workflow GitHub:** les tres PR inclouen workflow d'aïllament sense DB, però en aquest tall no hi ha cap run PR amb passos PHP confirmats per als nous HEAD; **CI = NO VERIFICAT**, no convertir PASS local en resultat d'Actions.
- **Fonts compartides no duplicades:** `web/ajax/enviarInscripcio.php` també té un delta a #973, el JS del preview es modifica a #1052/#963/#973/#1115 i la notificació/intent Redsys són compartits amb UC-016. Cal reconciliar els hunks propis, mai fer cherry-pick d'una PR antiga sencera a main.

## Pendent d'aprovació i gates

La part documental sensible UC-020b ([#973](https://github.com/orgmeriemprismacat-del/verifactu/pull/973)) continua **PARCIAL/NO-GO**: falten decisions sobre tipus 5–8, política/rols, evidència UC116, retenció, textos neutres, PII, compatibilitats i validació fiscal després de factura. El P05 segueix inhabilitat. No inventar polítiques ni activar-lo.

**NO EXECUTAT expressament:** MySQL/InnoDB real i dues sessions, HTTP/HMAC/CSRF, Carnet Jove SOAP, Redsys sandbox/worker/replays físics, facturació SIF/PDF/QR/AEAT, outbox/SMTP, permisos/GRANTs/DDL i DEV/PRE/PROD. Cap merge, FTP, canvi productiu, migració, flags o cobrament.

**Estat del conjunt UC-020:** tres vies tècniques addicionals implementades i provades offline als seus propietaris, **no integrades a main**. Implementació global i certificació conjunta encara PARCIAL / NO-GO.
