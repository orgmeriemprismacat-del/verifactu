# UC-017 / #2038 — Validació del reintent amb custòdia WEB per HTTPS (08/12/2026)

Base revisada: `f571f26c1284c930640d819267e624a1f4fa1f57`. #2032, #2053, #2149, #2155 i #2150 integrades. Contractes DEC-UC017-PAGAMENT-RECUPERAT-2026-11-27-01 i DEC-UC017-PDF-REGAL-HTTPS-2026-12-08-02; cap nova política. #2150 habilita el correu PROD de manera separada: el retirement segueix limitat a DEV/PRE. No activar ni ampliar el scope de PROD.

## Delta
El correu KO comprovava la retirada signada però no la disponibilitat de la targeta WEB exigida al nou intent. Ara fa la mateixa comprovació de metadades (no descàrrega) després del preview bancari i abans d'emetre el token. Prova congelada requerida fins i tot si es desactiva un flag; si falta/és invàlida o el transport falla, conserva el correu de contacte sense URL. No es muta el document, l'intent ni el registre; el POST PAY revalida sempre. El check de correu és una foto puntual, no una reserva.

## Prova offline
`php sif/tests/run-gift-denied-retry-web-card-no-db.php` — fixtures, sense BD, xarxa, fitxers reals, SMTP ni TPV. El runner exercita el helper de la classe real amb transport injectat; no és prova de la ruta HTTP ni del worker.

## QA de transacció pendent (només DEV aïllat)
El runner general protegeix `sif_test*`; no desactivar el guard físic del servei ni connectar tests destructius a la BD DEV existent. Per provar el retirement positiu amb el guard real, usar una instància MySQL local descartable i independent amb esquema `sif_dev`, configuració i dades completament sintètiques, sense SMTP/Redsys real. No canviar el runner general ni executar migracions contra hosting.

- Preflight read-only: SELECT DATABASE(); verificar InnoDB, columnes, índex únic DS_ORDER i IDPAG nullable en redsys_verified_intent_retirement; confirmar migració 2026_11_28_0002038 aplicada en l'entorn aïllat.
- KO definitiu amb signatura, import/terminal/moneda/hash coherents; un sol intent PENDING i operació INTENT_CREATED. Reobrir amb OTP REGAL i POST HMAC journalled.
- Injectar fallada de metadades WEB després de la retirada (timeout o prova diferent): el rollback ha de deixar el mateix snapshot, intent PENDING, UUID_INTENT, INTENT_CREATED i zero proves de retirement noves. Cap DS_ORDER nou, factura, CHARGE o dret.
- Reintentar amb metadades originals: prova immutable de retirada, intent antic CANCELLED, nou DS_ORDER PENDING, mateix UUID_OPERATION/line, IDPAG NULL, mateixa prova PDF. Cap càrrec fins al callback.
- Dos POST independents simultanis: una única comanda nova o bloqueig retryable; reobertura reutilitza el mateix DS_ORDER. Prova d'error d'ACK de locks i replay posterior.
- Callback tardà contradictori de l'ordre antiga abans de liquidar la nova: REVIEW i no emissió automàtica. Callback OK coherent de l'ordre nova, sense contradicció: una factura, un CHARGE, un dret GIFT, una notificació idempotent.
- Correu KO sense metadades o amb OTP/retirement OFF: contacte sense URL; PROD manté només contacte fins a decisió/implementació de reintent PROD separada. Revalidar mateix cos abans/després del claim.
- Proves HTTP DEV/PRE amb WEB HTTPS HMAC i certificat, sense obtenir bytes del PDF abans de pagament. QA SMTP DEV destinatari de prova i PRE segons política autoritzada; no executar enviaments reals sense autorització.

Estat: proposta de correcció acotada; QA MySQL8/hosting/CI pendent. Cap migració, flag, enviament, pagament o desplegament executat.
