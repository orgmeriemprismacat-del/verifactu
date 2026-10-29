# UC-087/27 — Retorn PACK de només lectura, en codi, amb gate OFF (21/10/2026)

**Base:** `main@c9b69d6da6f746131402725da030fc81cc83a681`. **Origen propietari:** [PR #1006](https://github.com/orgmeriemprismacat-del/verifactu/pull/1006) (retorn PACK/status, encara DRAFT) i codi canònic ja integrat via [#1201](https://github.com/orgmeriemprismacat-del/verifactu/pull/1201) (consulta fiscal del rebut amb receptor únic). **Norma:** `DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01`. Aquesta integradora preserva main, no fusiona els 90 paths del front original.

## Recorregut integrat com a codi
1. PAY prepara PACK mitjançant la confirmació fiscal/scope/nonce ja integrada per #1194 i les prevalidacions actuals. Després de comparar la resposta d'intent SIF amb l'operació autoritativa, i **només** amb el flag explícit `SIF_REDSYS_PACK_RETURN_READ_ENABLED=1`, `web/pagina_efectuar_pagament_grup_automatic.php` crida `PayPackReturnContext::remember`. Crea una capacitat opaca de lectura separada de sessió PRISMA_BILLING, per `DS_ORDER`, `IDPAG` i `UUID_INTENT`, amb TTL 12 h i límit 20 contexts; cap fallback a una altra operació.
2. Els retorns Redsys OK i KO comparteixen la mateixa URL `respostaPagamentPack.php?view=<selector-opac>` que **no** declara cap pagament confirmat. `PayBrowserPrivacy::exchange` aplica POST→303→GET i elimina paràmetres bancaris, duplicats i selectors no canònics. El selector opac per si mateix no dona accés; també cal sessió vàlida HttpOnly/Secure/SameSite=Lax i host PAY exacte.
3. La pàgina de consulta carrega `pay-pack-return.js` de la pròpia release; només mostra estats enumerats retornats per `ajax/consultar_estat_pagament_pack.php`. AJAX exigeix GET, host/capacitat de sessió i petició same-origin, i truca `PayPackStatusClient` que signa POST HMAC contra el PAY/SIF intern, sense redireccions, amb TLS verificat.
4. `sif/public/api/redsys/pack-status.php` limita l'entrada a 4 KiB, exigeix POST, després exigeix el flag **OFF per defecte**, després comprova HMAC, anti-replay i rol `PAYMENT_CHANNEL` abans de llegir dades. Retorna únicament el resultat calculat per `RedsysPackPaymentStatusService` ja integrat: `PENDING/PROCESSING/CONFIRMED/REJECTED/REVIEW/CANCELLED`. Totes les quotes, lots i fons del SIF són autoritatius; `CONFIRMED` requereix **un receptor fiscal únic per CHARGE** i comprovació de l'assignació en cèntims. No surt cap NIF al navegador.
5. El retorn mai no crea una nova ordre bancària, ni reemet factura, ni valida per si sol qui és el destinatari legal fiscal. Diferents receptors dins un mateix `IDPAG` exigeixen **pagaments separats**: aquesta promoció de retorn no implementa el motor de partició, encara pendent de #856/#1006.

## Cutover separat i respecte de les rutes existents

Nou flag proposat per codi: `SIF_REDSYS_PACK_RETURN_READ_ENABLED`. **La PR NO el configura ni l'activa en cap entorn.** Sense valor exacte `1`, el handoff manté l'URL genèrica, el context, el client, l'AJAX, la pàgina i el status SIF són fail-closed (503). Això és independent de `SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED` i de l'activació de fraccions. Es mantenen `SIF_UC087_IDOTRO_ISSUANCE_ENABLED` OFF i les 7 rutes UC069 HTTP 503.

**No tocar** `original/`, `codi-drive/`, dades, DDL, secrets, FTP o hosting. Les regles de PAY/GRUP/CURS actuals queden intactes fora de les insercions PACK. L'endpoint estat només pot llegir, no actuar sobre Redsys.

## Procedència i paquet de release

**Blobs exactes del propietari que es conserven:** `web/js1619773569/pay-pack-return.js@375893ab520d45c1d7c141db16779ebc4b2c89ed` i el test `web/tests/uc015_pack_return_browser_test.cjs@dee32da38c2074a325906c25c11485f8bccced58`.

**Blobs de #1006 adaptats únicament al gate OFF:** `web/inc/PayPackReturnContext.php`, `web/inc/PayPackStatusClient.php`, `web/ajax/consultar_estat_pagament_pack.php`, `web/respostaPagamentPack.php`, `sif/public/api/redsys/pack-status.php`; runners d'ingrés HTTP i errors públics actualitzats al flag. No hi ha dependència de worker nou.

**Canvis selectius sobre blobs de main:** handoff de `web/pagina_efectuar_pagament_grup_automatic.php`, filtratge de retorn de `sif/src/Http/PayBrowserPrivacy.php`, mapping de `sif/config/pay-web-routes.php`, inventaris `sif/config/pay-domain-deployment.json`, `pay-web-dependencies.json/php`.

La release declara 965 fonts SIF (964 abans), 127 WEB (124 abans), 676 WEB runtime sense canvi, i 81 dependències privades PAY (76 abans), sense duplicats. Test additiu `sif/tests/run-uc087-pack-return-release-gate-static.cjs`.

## Proves i límits de l'evidència

**20/20 comprovacions estàtiques PASS**, executant el codi JavaScript exacte del test amb 15 fitxers actuals GitHub injectats com a lectures fs en V8 aïllat. Inclou gates OFF, ordre abans de DB/HMAC, ingress limitat, origen i sessió, handoff després de validació d'intent, retorns OK/KO, token opac/sanitització, manifest/dependències, signatura/TLS i contracte de receptor fiscal únic de #1201.

**NO EXECUTAT / AJORNAT:** `node` natiu amb checkout complet, runners HTTP loopback, PHP natiu, MySQL 8/concurrència/rollback, Redsys sandbox, efecte real del 303/cookies/HMAC a l'Apache de hosting, builder de release real, PDF/QR/AEAT, SMTP i entorns DEV/PRE. L'evidència estàtica és **codi preparat**, no certificació d'activació. Cal executar la suite de status PACK, els dos tests ingress/errores, test navegador, i paquet PAY estricte quan la fase d'entorn sigui autoritzada.

**Estat final d'aquest lot:** implementació de retorn PACK llegible i empaquetable a nivell de codi **amb gate desactivat**; #1006 i #856 continuen amb fraccions per receptors diferents, reconciliació bancària i serveis pendents. **UC087/088 global encara PARCIAL/NO-GO de desplegament.**
