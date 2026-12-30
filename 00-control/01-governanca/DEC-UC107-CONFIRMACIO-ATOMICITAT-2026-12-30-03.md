# DEC-UC107-CONFIRMACIO-ATOMICITAT-2026-12-30-03

**Data:** 30/12/2026. **Autorització:** encàrrec explícit de Meriem de revisar i corregir CURS, PACK i GRUP, integrar amb `main`, mantenir mode transitori i no activar flags. Seguiment tècnic de DEC-UC107-REVISIO-ALTES-DEV-2026-12-30-02; cap nova regla fiscal ni d'accés.

## Revisió i decisions

- Es reconcilia la revisió amb la correcció concurrent ja integrada (7b8c1b5af45e8e8457689f900832bb0a518aaf8a). Es mantenen els signadors nous d'invitacions, controls d'entorn, preflight SMTP i continuació de pagaments.
- CURS i afiliat USOC: la clau acadèmica ha de ser única, no buida i llegida completament abans del mutex i del replay, també a la còpia privada de PAY. Una fallada no inicia una nova reserva ni crea matrícula.
- PACK: es construeix el token acadèmic dins la transacció, abans de COMMIT; només es respon després de confirmPersisted. Una fallada d'encoder no provoca una alta confirmada sense resposta. Un error d'alliberament posterior a l'ACK no amaga el resguard. La negativa SMTP allibera el lock abans de tancar; finally preserva el resultat i registra errors de neteja. Es conserva el tractament dels COMMIT incerts i la idempotència.
- GRUP: la còpia privada de PAY emet gc2 acadèmic com WEB, conserva el journal/replay històric i utilitza un token de pagament independent. No es canvien els controls d'accés, les rutes de pagament ja decidides ni flags.
- Es recalculen els quatre hashes del release privat modificat; no s'activa cap configuració ni es toca cap BD operativa.

## Evidències locals i límits

- PHP WASM 8.5.13: 15 fitxers PHP (incloent dependències i la suite existent) sense errors de sintaxi; suite de preflight/enllaços/continuació `web/tests/uc107_enrollment_payment_preflight_20261230.php` PASS; nova suite `web/tests/uc107_enrollment_confirmation_cleanup_20261230.php` PASS (ordre de codi WEB/PAY, codec acadèmic, hashes manifest).
- La nova suite no executa MySQL, SMTP, TPV, HTTP real ni concurrència física. No s'ha desplegat per FTP, ni s'han reintentat o modificat matrícules preexistents.
- Pendent: DEV real amb CURS, PACK i GRUP, verificar una alta i reintent per tipus, correus de prova, URL i checkout; conciliació individual dels intents anteriors, inclòs l'informe de pagaments denegats (7 en REVIEW), sense deduir que comparteixin causa.
