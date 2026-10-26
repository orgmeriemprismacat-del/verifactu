# UC-020b · Producció d'outbox neutre post-DONE

**Data:** 17/10/2026 · **Branca/PR:** #973 DRAFT · **main llegit:** `e3d5c96187f775ad2e154fab5a8975ff9ccbfcda`.

## Codi executable introduït

El servei `SensitiveDiscountNeutralNotificationOutboxService::enqueue(PDO $sif, PDO $web, string $actor, string $requestId)` reutilitza el `NotificationOutboxRepository` canònic de SIF i el `SensitiveDiscountWebReceiptVerifier` del mateix front. No usa el navegador com a font de veritat de la identitat, el rebut o l'adreça de correu.

1. Resol el pare, inicia una transacció SIF i bloqueja operació → cas → REVIEW → PRICE_PROJECTION. Comprova un únic REVIEW/DONE i PRICE_PROJECTION/DONE, actor/revisor/subjecte, hashes canònics i el payload de projecció DONE.
2. Exigeix dues closures servidor obligatòries: autorització actual de l'actor per cas i **aprovació explícita de plantilla/versió**. No existeixen permisos ni aprovacions per defecte.
3. Torna a verificar el rebut WEB en una transacció de lectura amb InnoDB, identificadors, proposta/confirmació, SHA i import, i després rellegeix de WEB l'email del destinatari i l'estat de la matrícula; compara import, curs, edició, tipus i validació. No accepta un email del POST.
4. `SensitiveDiscountNeutralNotificationPlan` crea un envelope neutre amb clau idempotent per matrícula i hash de correu. El payload afegeix `case_fingerprint` (hash de validació i operació) i `web_receipt_sha256`, perquè un nou expedient o rebut no pugui ser tractat com el mateix missatge per l'outbox.
5. Invoca `NotificationOutboxRepository::enqueue` sota la transacció SIF i exigeix retorn `true` del commit. L'enviament SMTP és responsabilitat d'un worker diferent, amb relectura del hash del destinatari i política de lliurament. El resultat exposa `delivery_performed=false` i `payment_enabled=false`.

El codi no emet factura, no genera URL de pagament, no recupera el motiu privat ni conserva cap justificant al missatge. El text genèric `COURSE_PRICE_UPDATED_ALUMNE` és únicament un codi candidat: l'usuària encara ha d'aprovar-ne els textos i permisos abans de configurar una closure `templateApproved` real.

## Seguretat, concurrència i límits

- La clau única `NOTIFY|UC020B|PRICE_CONFIRMED|ID_INSC:n` es conserva al repositori d'outbox canònic. Un nou consentiment/rebut/email o cas per la mateixa matrícula deriva en 409 pel payload diferent, no en una notificació duplicada.
- Fallada d'insert/commit a SIF provoca rollback o obliga a conciliació; mai s'infereix lliurament de missatge només perquè s'ha encolat.
- La lectura del correu posterior al rebut és una font WEB autoritativa, però el hash s'ha de contrastar **també al worker abans del lliurament** si el destinatari canvia entre enqueue i SMTP. No existeix aquest worker UC-020b en aquesta PR.
- No s'ha activat cap superfície HTTP: falta productor autenticat WEB/INTRANET, configuració dels grants d'UC-116 i el payment fence compartit del front #996. `main` encara no conté UC-116 #958/#972 ni aquest servei. La suite E2E/entorn queda ajornada.

## Proves PHP 8.4.24 executades

| Runner | Cobertura | Resultat |
| --- | --- | --- |
| `run-uc020b-neutral-notification-outbox-fakepdo.php` | Lectura SIF/WEB, hash, outbox idempotent, rol, plantilla, email, errors de commit i rollback | **32 PASS / 0 FAIL** |
| `run-uc020b-neutral-notification-plan-pure.php` | Pla neutral, hash opac cas/rebut, no exposició PII, email/plantilla | **37 PASS / 0 FAIL** |
| Suite `run-uc020b-offline-suite.php` `--only=...` | 4 runners locals (verificador WEB, coordinador, pla neutre, outbox neutre) | **4/4 processos PASS, 155 asserts** |

**Blobs Git exactes dels dos nous fitxers:** servei `b64ea811742bc5c2c9c5a170aa8f684a475dd577`; test `104450d91262b98b1290b99a911552d3e1b97071`. **Blobs modificats:** pla `d490c242c58ec36abbaca4a70c09097294da614f`, runner pla `77e0e7c2b65e3e7a9e82b1a600d4b260cb6c0c7c`, suite `126ad0cebe10a35c1430af79f22e46d98ef6e8a1`.

**Límit de les proves:** FakePDO; el test substitueix `NotificationOutboxRepository` i `SensitiveDiscountProjectionPayload` per adaptadors fidels al contracte, mentre que executa les classes reals de planificador, verificador WEB i servei d'outbox. **La integració amb el repositori d'outbox real i el payload canònic real ha de provar-se en un checkout complet**. No són proves MySQL/SMTP/HTTP. Cap migració, flag, merge ni desplegament s'ha executat.

**Estat UC-020b:** més codi de producció complet, però encara PARCIAL/NO-GO fins al productor WEB/INTRANET, autorització actual, decisions de catàleg/plantilla, payment fence #996 i integració amb UC-116.
