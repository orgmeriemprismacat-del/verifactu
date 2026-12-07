# DEC-UC014-UC107-RESTORE-PRISMA-SHELL-DIRECT-HASH-2026-11-09-01

**Data:** 09/11/2026. **Estat: ACORDADA expressament per la responsable.**
**Font:** la responsable demana recuperar la capçalera, el footer i l'estil original de PrisMa al pagament, mantenir la URL `/confirmacio/HASH` com a l'original i revisar la manca de correus.

## Decisió i abast

1. **UC107 CURS:** quan el registre confirma el justificant autenticat V2 `uc107v2.`, navegar cap a `https://pay-{entorn}.prisma.cat/confirmacio/HASH`, amb el HASH com a sufix del path, sense fragment `#`. El token continua sent AES-256-GCM V2 validat al PAY; no recuperar el CBC antic ni passar el token al GET AJAX o a les capçaleres de diagnòstic. El servidor transporta al lector AJAX únicament el `view` efímer, opac i no autoritzador amb cookie HttpOnly.
2. **UC014 /efectPagAuto/:** conservar el POST canònic, validacions, HMAC, idempotència, intent SIF i enviament automàtic del formulari Redsys (sense la pantalla de consentiment redundant eliminada anteriorment), però recuperar l'estètica de PrisMa: CSS WEB del mateix entorn, capçalera i footer originals si els fragments de presentació estan disponibles, i fallback estàtic visible si no. Reutilitzar el shell existent `pay-billing-confirmation-shell.js`, sense noves consultes SQL de metadades després d'haver creat un intent.
3. **GET de confirmació i pagament:** conservar els recursos corporatius i els continguts originals, afegir un fallback per a capçalera/footer i exposar al propi HTML només el selector opac `view` generat per PAY quan el HASH és al path; la validació del token i de la matrícula continua al servidor.
4. **Correus de matrícula i cobrament:** no inventar reenviaments SMTP. La matrícula UC107 ja envia, quan correspon, després de COMMIT, amb control de resultat. A DEV, `mock` no lliura, `sink` només al servei local i `redirect` exclusivament a `WEB_DEV_SMTP_TEST_RECIPIENT`; informar-ne amb metadades no sensibles de diagnòstic. El correu de cobrament és un altre flux SIF, únicament després de CHARGE confirmat i worker autoritzat.
5. **Fronteres:** cap canvi de les rutes PACK/GRUP, d'esquemes, secrets, descomptes, factures, callbacks, cua ni dret a un cobrament. `Referrer-Policy:no-referrer`, `no-store` i `noindex` continuen obligatoris. El HASH al path pot ser visible en logs Apache; conservar la política de minimització, no registrar-lo en logs PHP ni carregar tercers abans del control de navegador.

## Alternativa descartada

No tornar a una segona pantalla d'acceptació abans de Redsys ni a una pàgina despullada de marca. No canviar la matrícula pendent UC020b (continua a la seva ruta WEB, sense pagament) ni habilitar enviaments reals a alumnes des de DEV per solucionar una absència de correu.

## Traçabilitat i lliurament

**Fitxers:** `web/public/pagina_efectuar_pagament_automatic.php`, `sif/private/checkout-release/pagina_efectuar_pagament_automatic.php`, `web/public/pagina_{confirmacio_inscripcio,pagament}_automatic.php` i còpies privades, scripts CURS i tests de URL/shell/missatgeria. **Relacions:** DEC-UC014-REVIEW-2026-11-09-01; DEC-WEB-PAY-HASH-DIRECTE-2026-11-05-01 (PACK/GRUP, sense sobreescriure'l); UC107; UC014; UC112; UC020b.

**DOCUMENTAT:** en aquesta decisió. **IMPLEMENTAT:** pendent de la PR corresponent. **PROVAT:** checks de codi a adjuntar, no HTTP ni SMTP real. **VERIFICAT A HOSTING / DESPLEGAT:** pendent, separat de la fusió. Cap enviament SMTP, FTP, canvi de flag, migració o reintenció d'un pagament pendent s'autoritza per aquesta decisió.
