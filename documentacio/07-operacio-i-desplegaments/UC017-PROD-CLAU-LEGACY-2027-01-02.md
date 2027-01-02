# Desplegament UC017 clau històrica curta — WEB/PAY PROD, 02/01/2027

Desplegar PAY primer perquè pugui verificar el nou token, després WEB per emetre'l. Només aquests fitxers de runtime de la correcció:

PAY PROD:
- sif/private/checkout-release/GiftLegacyLinkToken.php → directori privat real configurat a SIF_PAY_WEB_ROOT / GiftLegacyLinkToken.php.
- sif/private/checkout-release/release-manifest.json → el mateix directori privat / release-manifest.json, només canvi del hash d'aquest codec (respectar la resta del manifest i release existent).
- sif/src/Service/RedsysDeniedPaymentRetryLink.php → htdocs/src/Service/RedsysDeniedPaymentRetryLink.php (relatiu al directori SIF).
WEB PROD:
- web/app/GiftLegacyLinkToken.php → htdocs/app/GiftLegacyLinkToken.php.
- web/app/Slider.php → htdocs/app/Slider.php (excepció 1201 ja eliminada a #3199; neteja comentari).

Si el checkout privat no coincideix amb la resta del manifest versionat, verificar la projecció existent i actualitzar exclusivament el hash corresponent al codec; no substituir altres fitxers segellats cegament. No utilitzar una còpia del codi a l'arrel públic. No canviar params.keyEncriptar, secrets, flags o dades. Els dos consumidors han de llegir el mateix valor. Provar una reserva controlada i el seu enllaç de confirmació/pagament, sense generar càrrecs involuntaris. No repetir comandes de resultat incert fins a determinar-ne l'estat.

PHP 8.2 WASM: proves sense BD d'emissió/verificació v2 PROD amb clau curta, derivació DEV anterior, format llarg anterior, reemissió KO lectora, manifest i regressió UC107 PASS. Verificació a hosting pendent. L'admissió de clau curta no és una garantia de fortalesa criptogràfica.
