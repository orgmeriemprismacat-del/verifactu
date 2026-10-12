# TALLER — enduriment mínim del bridge Redsys legacy i bloqueig de GO (12/10/2026)

**Relació funcional:** DEC-PAY-BILLING-CONFIRM-2026-10-12-01 (aprovat i registrat a `main`), #713 (documental), #743 (implementació parcial només CURS SIF). **No es canvia la decisió aprovada.**

## Troballa al fitxer antic

La pantalla `web/pagina_efectuar_pagament_taller_automatic.php` — canal TALLER — contenia:
- clau d'operació Redsys i codi de comerç literals al repositori;
- contingut de diversos camps `$_POST` injectat directament al HTML;
- destí Redsys literal en lloc de configuració privada i comparació de host;
- callback legacy amb identificadors personals i import en la query, sense encapsulació fiscal SIF;
- import de pagament acceptat des del navegador i ordre generat per temps, sense el contracte canònic de cobertura, idempotència, confirmació fiscal ni snapshot immutable.

Aquestes troballes són de **seguretat i arquitectura del codi**, sense prova que el fitxer concret s'estigui executant al hosting de producció.

## Correcció limitada preparada en branca

- Secrets/merchant/terminal via `REDSYS_MERCHANT_KEY`, `REDSYS_MERCHANT_CODE`, `REDSYS_TERMINAL` (no valors versionats).
- `REDSYS_GATEWAY_URL` exacte de la llista Redsys real/sandbox i comprovació obligatòria `SIF_REDSYS_EXPECTED_GATEWAY_HOST`; absència de configuració implica error, no suposicions.
- HTML: escapat de tots els punts de presentació directament provinents del POST, inclosos atributs; headers `no-store`, `no-referrer`, `noindex`, mètode POST obligatori.
- Query legacy: `rawurlencode` per impedir que un valor alteri paràmetres. **La PII continua viatjant en la URL legacy**: el canvi NO resol la privadesa fins substituir el callback.
- Prova estàtica nova `web/tests/uc014_taller_legacy_hardening_test.cjs` comprova els guards; no acredita cap processament econòmic.

## Bloquejos de seguretat i funcionals que NO s'han resolt

1. **Rotar/revocar fora de GitHub les credencials Redsys antigues que estiguin o hagin estat incrustades a l'històric.** Eliminar literals en un commit **no** revoca secrets ja exposats a Git. Fer servir gestor privat/INI del hosting; no enganxar claus al xat, Trello ni PR.
2. El callback `realitzaPagamentTallerAutomatic.php` encara rep dades identificatives per query i encara no aplica el circuit SIF signat, workers, conciliació, idempotència, fraccionament i destinatari fiscal confirmat.
3. Abans de cobrar, s'han de carregar import/inscripció/dades fiscals des de font autoritativa al servidor i preservar `DS_ORDER` amb unicitat/confirmació. Aquesta PR **no** impedeix manipulació econòmica d'un POST al circuit legacy.
4. Cal afegir a TALLER el pas exacte: pàgina de pagament → **confirmar dades de facturació** (editable + guard server-side) → Redsys. Confirmació no és cobrament ni factura.
5. Revalidació integral del PDF/QR i AEAT, callbacks normals/tardans, `REVIEW`, intents duplicats, errors i rollback en DEV quan existeixi infraestructura.

**Estat:** correcció tècnica parcial en branca, tests estàtics disponibles, **cap test PHP/MySQL/Redsys de servidor acreditat, cap desplegament**. NO-GO per activació/preproducció/producció fins a migració fiscal del TALLER i revocació confirmada de les credencials històriques.

**Accés operatiu:** la responsable només té FTP al hosting; no pressuposem shell/Bash. La publicació s'ha de planificar sobre la release completa i amb secrets privats, un cop certificat el flux.


## Ampliació de la correcció — callback i imports (12/10/2026)

Auditoria posterior de `web/realitzaPagamentTallerAutomatic.php`: hi havia **una segona clau literal** i es calculava la signatura però no es comparava amb la signatura rebuda **abans** d'enviar correus i actualitzar `inscripcions`/`factures`. Això és un bloqueig crític addicional.

### Controls preparats a la branca #753

- `web/inc/TallerLegacyAmountGuard.php`: lectura servidor de `inscripcions` per `IDPAG`; exigència de registre únic, estat i validació, càlcul decimal en cèntims sense `floatval`, fraccionament coherent i import estrictament positiu que no pot superar el pendent. Sense fraccionament cal abonar exactament tot el pendent. JASOM queda exclòs d'aquest pont perquè necessita una validació acadèmica diferenciada.
- `web/pagina_efectuar_pagament_taller_automatic.php`: només permet iniciar intents **en sandbox**, amb `SIF_REDSYS_TALLER_SANDBOX_ONLY=1`, la URL exacta `https://sis-t.redsys.es:25443/sis/realizarPago` i host corresponent. Per defecte i en producció retorna `503`, sense preparar formulari ni signar cap nova operació. Els imports Redsys i visualitzats passen a sortir del guard servidor.
- `web/inc/TallerLegacyCallbackVerifier.php`: signatura **V1** verificada amb clau d'entorn i `hash_equals`, abans del primer correu/SQL. Comprova versió, ordre, import signat i coherència amb el retorn legacy. Una notificació absent, modificada o sense clau es rebutja sense processament.
- `web/realitzaPagamentTallerAutomatic.php`: elimina també la clau literal del callback, invoca el verificador abans dels efectes laterals i pren l'import del resultat verificat.
- `web/tests/uc014_taller_security_contract_test.php`: proves pures sense BD per format de cèntims, signatura V1 vàlida, falsificació de signatura, ordre, import i versió. El runner estàtic cobreix l'ordre de comprovació abans dels efectes.

### Advertiments imprescindibles

1. **No és un checkout TALLER segur ni un GO.** L'`IDPAG` de la query antiga no està unit criptogràficament a un intent fiscal immutable / `DS_ORDER`; comparar la signatura i l'import no resol atribució del cobrament, replay, duplicats, liquidacions tardanes ni una F1 errònia.
2. El fraccionament llegit des de WEB tampoc revalida atòmicament la cobertura fiscal SIF sota lock. El guard limita errors evidents d'import; no substitueix `redsys_payment_intent`, `CHARGE`, `payment_allocation`, conciliació ni registre AEAT.
3. **No fusionar/desplegar aquesta branca com a habilitació de cobrament TALLER.** La nova entrada legacy queda inhabilitada fora del sandbox; al hosting cal avisar secretaria i reconciliar les operacions iniciades abans del tall. El callback històric encara necessita un mecanisme de drenatge amb associació verificable `DS_ORDER`↔`IDPAG`; no és segur autoritzar-lo per signatura sola.
4. Rotar **fora de GitHub**, a la passarel·la/configuració privada, totes les claus V1 exposades històricament; no posar valors als tests ni a la documentació. El certificat AEAT no substitueix la clau Redsys.
5. **Criteri de sortida:** `node web/tests/uc014_taller_legacy_hardening_test.cjs`, `php web/tests/uc014_taller_security_contract_test.php`, `php -l` dels PHP afectats, després MySQL 8, Redsys TEST, idempotència, callback tardà, confirmació fiscal editable, factura/QR/AEAT i FTP/navegador.
6. Tall definitiu: **#779** (PAY→confirmació fiscal→SIF). Diferenciar *decisió fiscal aprovada*, *enduriment preparat a #753* i *implementació pendent a #779*.

## Paquet FTP i integració

Els helpers privats `inc/TallerLegacyAmountGuard.php` i `inc/TallerLegacyCallbackVerifier.php` s'han incorporat als manifests `sif/config/pay-web-dependencies.json` i `sif/config/pay-domain-deployment.json`. L'inventari no acredita que el paquet s'hagi construït o desplegat. La branca és divergent de `main`, no s'ha fusionat ni activat cap flag.


## Estat d'integració a main — 12/10/2026

**PR #753 FUSIONADA a `main`** amb commit `9d3e7787171bf45c02342de3d7f86a5f2bf0f7dc`.
La reconciliació ha preservat els manifests PAY i les incorporacions posteriors de `main`: 10 fitxers nous/modificats propis de TALLER, sense activar flags ni desplegar FTP.
**NO-GO funcional per a TALLER en PRE/PROD**: la pantalla legacy d'inici exigeix `SIF_REDSYS_TALLER_SANDBOX_ONLY=1` i Redsys TEST amb host explícit; en absència de configuració retorna 503. Per tant, **no publicar aquesta release en producció sense el pla operatiu de tall, drenatge i substitució SIF**: deixaria de funcionar l'inici dels pagaments legacy TALLER.
El callback V1 comprova signatura i import abans dels efectes, però l'`IDPAG` prové d'una query no signada, no existeix persistència immutable d'intent/ordre ni idempotència fiscal completa: NO dona seguretat suficient per liquidar factures en entorn real.
**Verificació**: 22/22 comprovacions estructurals PASS sobre el tree final; 10 workflows Actions del darrer HEAD de branca van concloure `failure`, sense logs de jobs accessibles (BlobNotFound). No s'ha acreditat `php -l`, les suites PHP/Node en execució, MySQL 8, Redsys sandbox E2E ni prova FTP.
**Operació pendent**: rotar les claus Redsys antigues exposades en l'històric fora de GitHub, configurar secrets privats i executar drenatge controlat d'ordres antigues abans de la migració completa #779.
**Distinció explícita**: fusió de codi ≠ GO, desplegament, rotació de claus, validació fiscal o habilitació dels pagaments TALLER.
