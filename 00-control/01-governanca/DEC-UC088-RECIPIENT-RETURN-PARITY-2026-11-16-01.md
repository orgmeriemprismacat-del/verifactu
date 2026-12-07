# DEC-UC088-RECIPIENT-RETURN-PARITY-2026-11-16-01 — Retorn TPV PACK/GRUP coherent amb CURS

- **Data d'aprovació funcional:** 16/11/2026.
- **Font:** la responsable exigeix que el retorn OK TPV de PACK no sigui una pàgina independent; la URL diferent no és l'únic problema, cal la mateixa experiència visual **i** el mateix comportament que el retorn del CURS.
- **Estat de la decisió:** ACORDADA (interfície i verificació de només lectura).
- **Abast:** UC-088, UC-015/016, retorn de cobrament receptor fiscal PACK/GRUP; no modifica cap decisió fiscal, bancària o de fraccionament.

## Problema i criteri

L'entrada respostaPagamentReceptor.php?view=... era una pàgina HTML autònoma amb CSS inline i pay-recipient-return.js feia una sola lectura automàtica. Diferia de respostaOkPagamentAutomatic.php (CURS), que usa el shell corporatiu de PrisMa, una targeta d'estat centrada, indicador de processament, reconsulta periòdica, missatges d'estat diferenciats i notes sobre PDF/correu.

**Regla:** totes les pantalles de retorn dels rebuts de CURS, PACK i GRUP han de compartir llenguatge visual i una experiència consistent de comprovació, independentment de l'endpoint intern que resolgui cada rebut.

## Implementació acceptada

1. El retorn del receptor PACK/GRUP reutilitza **els CSS i el carregador de capçalera/peu del retorn de CURS**, amb la targeta prisma-course-return, spinner i icones d'estat. Manté accessibilitat, viewport responsive i enllaç a Secretaria.
2. L'usuari veu «Estem confirmant el teu pagament» fins que la consulta backend de només lectura determini l'estat. La consulta s'executa automàticament amb cadència 3–8 s, aturant-se després de 120 s / 24 lectures o davant d'un estat terminal; ofereix reconsulta manual segura.
3. Només CONFIRMED comunicat pel SIF autoritzat mostra «El pagament s’ha registrat correctament». PENDING, PROCESSING, REVIEW, REJECTED, CANCELLED, expiracions i errors HTTP no s'han de convertir en un èxit per la URL de retorn del banc. La pantalla no acredita PDF, correu ni pagament total de la compra.
4. La continuació «Consultar el saldo restant» es conserva **únicament amb autoritat de checkout encara vàlida** i després de CONFIRMED o REJECTED, com al contracte anterior. Només permet obrir la confirmació fiscal de PACK/GRUP; no inicia cap cobrament automàtic. Un rebut en revisió mai no habilita un segon pagament.
5. El selector view de 32 hex, sessió privada HttpOnly, normalització 303 dels paràmetres Redsys i lector consultar_estat_pagament_receptor.php segueixen intactes. Es manté la URL interna del receptor: **no** es redirigeix un selector receptor a respostaOkPagamentAutomatic.php, ja que el lector i la capacitat de consulta no són els del CURS.
6. CSP estricta: scripts de mateix origen, estils/imatges corporatius del domini WEB de l'entorn, POST de continuació només a PAY de mateix origen; sense codi ni credencials Redsys al client de retorn.
7. L'origen canònic és web/public/; el destí PAY real és la còpia de sif/private/checkout-release/, mantenint els dos PHP/JS byte-idèntics i els dos SHA-256 del manifest. No modificar les plantilles immutables d'original/.

## Alternatives descartades

- **Només canviar la URL:** manté la diferència visual i de comportament, per tant no resol la incidència.
- **Fer servir el lector CURS per a PACK/GRUP:** confon view i l'autoritat de sessió i podria representar incorrectament un rebut.
- **Segon càrrec després del retorn OK:** contrari a idempotència i traçabilitat; el retorn bancari no és una confirmació fiscal ni SIF.

## Traçabilitat i estat de lliurament

- Fonts: web/public/respostaPagamentReceptor.php, web/public/js1619773569/pay-recipient-return.js.
- Miralls: els mateixos paths sota sif/private/checkout-release/ i les dues entrades corresponents del release-manifest.json.
- Test: web/tests/uc088_recipient_return_course_parity_no_db.cjs.
- **Documentat:** sí. **Implementat:** branca fix/uc088-recipient-return-course-parity-20261116.
- **Provat:** 15 comprovacions sintètiques en V8 sobre el JavaScript (sense efectes externs); test Node versionat per executar al checkout complet. **No** s'acrediten PHP real, navegadors, Redsys, MySQL ni SIF/AEAT.
- **Verificat PAY-DEV / desplegat FTP:** pendent. El merge a main no desplega automàticament els fitxers privats al hosting.
- **Sense canvis:** URL de cobrament real, Redsys, SIF, bases de dades, treballadors AEAT, import, receptor fiscal, política de permisos/flags.
