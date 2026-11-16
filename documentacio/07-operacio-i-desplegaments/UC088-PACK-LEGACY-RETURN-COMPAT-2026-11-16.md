# UC-088 · Retorn PACK antic amb pantalla de receptor compartida

**Data:** 16/11/2026 · **Estat:** implementació en branca, pendent de lint natiu, PAY-DEV i prova real Redsys.

## Context i decisió
La PR #1862, ja integrada a main, ha incorporat l'aparença del CURS al retorn de receptor PACK/GRUP `respostaPagamentReceptor.php`.
Els retorns de PACK anteriors a UC-088 encara apuntaven a `respostaPagamentPack.php?view=...`, pàgina amb disseny propi i `pay-pack-return.js`.

No és segur redirigir aquests `view` a la URL de receptor: les sessions i les identitats són diferents (`PRISMA_PAY_PACK_RETURN` i `PRISMA_PAY_RECIPIENT_RETURN`).
Per tant, no es mou el selector entre contextos i no s'accepta mai URLOK/URLKO com a prova de liquidació.

## Implementació
- `respostaPagamentPack.php` queda com a wrapper PHP del retorn de receptor, però conserva el gate `SIF_REDSYS_PACK_RETURN_READ_ENABLED=1`. La pàgina pròpia antiga desapareix d'aquest entrypoint.
- El wrapper defineix el mode intern `PRISMA_PAY_LEGACY_PACK_RETURN`, que la petició no pot establir amb un camp GET. La pàgina compartida resol el `view` amb `PayPackReturnContext` o `RecipientScopedReturnContext`.
- Els paràmetres afegits pel banc es canonitzen amb 303 cap a la **mateixa URL de família**, sense canviar les cookies. Un `view` expirat o desconegut falla tancat.
- Si `PrismaPayUrls::webBase()` no existeix (PAY-TEST no té WEB-TEST), la pantalla compartida conserva la consulta en mode mínim de CSS local, sense recórrer a fitxers WEB d'un entorn diferent; el contacte tècnic és `suport.informatic@prisma.cat`.
- El mateix `pay-recipient-return.js?ver=3` representa estats PENDING, PROCESSING, CONFIRMED, REJECTED, REVIEW, CANCELLED i consulta l'endpoint read-only corresponent (`consultar_estat_pagament_pack.php` o `consultar_estat_pagament_receptor.php`).
- En PACK antic no hi ha formulari de continuació de saldo: només el circuit UC-088 amb token vàlid pot presentar-lo.
- `pay-pack-return.js` i el lector PACK continuen disponibles per a navegadors que tinguin carregada una pantalla antiga i per compatibilitat temporal. No eliminar fins verificar tots els pagaments i intents pendents.

## Seguretat i límits
No es modifiquen `DS_ORDER`, intents, Redsys, callbacks, workers, HMAC, factures, PDF, AEAT, permisos o flags d'activació.
Els resultats són exclusivament de lectura; les API signades i els seus guards continuen separats.
Ni el merge a GitHub ni el manifest acrediten el desplegament FTP a PAY-DEV.

## Fitxers que cal sincronitzar via FTP (només PAY)
Dins `htdocs/private/checkout-release/`: `respostaPagamentPack.php`, `respostaPagamentReceptor.php`, `js1619773569/pay-recipient-return.js` i `release-manifest.json`.
Els 3 PHP/JS tenen fonts a `web/public/` i miralls byte-idèntics al checkout privat PAY; el manifest conté els 3 SHA-256 actualitzats.
No copiar aquests handlers al DocumentRoot de WEB ni modificar la configuració de PROD.

## Comprovacions d'acceptació
- `php -l` de tots dos PHP, i `node web/tests/uc088_recipient_return_course_parity_no_db.cjs`.
- Retorn PACK antic amb cookie i `view` original: CONFIRMED, PENDING, REJECTED, REVIEW, CANCELLED; confirmar que no hi ha cap nova opció de cobrament des d'aquest selector.
- Retorn receptor UC-088 PACK/GRUP: mateixa experiència que curs, reconsulta automàtica; el saldo restant únicament si hi ha checkout autoritzat i vigent.
- `view` absent, duplicat, caducat o cookie aliena; 303 canònic amb paràmetres extra de Redsys; errors 410/503; estats de PDF incompatibles.
- Verificar amb navegador, SIF/MySQL i FTP reals abans d'integrar a PRE o PROD.

**No retirar el wrapper ni l'API antiga automàticament.** Un canvi futur requereix inventari i conciliació d'intents pendents, i proves de retorns bancaris tardans.
