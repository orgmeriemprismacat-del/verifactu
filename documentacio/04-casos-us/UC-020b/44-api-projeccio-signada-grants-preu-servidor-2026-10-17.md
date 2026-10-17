# UC-020b — Endpoint signat, permisos per acció i tarifa autoritativa

**Tall 17/10/2026. Propietat:** PR #973, encara DRAFT. Aquesta fitxa registra una implementació tècnica a la branca, no una decisió de desplegament ni una nova autorització funcional/fiscal. Es respecten AGENTS.md, DEC-GOV i DEC-UC020-FALLBACK-2026-10-16-01.

## Recorregut implementat

1. PAY incorpora POST /api/discount-sensitive/projection.php, **DEV-only**, desactivat per defecte i amb JSON de com a màxim 4.096 bytes. Denega altres mètodes i no és un endpoint de navegador.
2. Reutilitza InternalApiAuthenticator (HMAC, path exacte, timestamp, nonce únic, actor i rols signats); el transport request id no és la clau idempotent de negoci. Sense HMAC verificat no obre el writer WEB.
3. Connexió WEB pròpia i sense fallback; verifica amb SQL que DATABASE() és web_dev i autocommit=1. No comparteix credentials amb UC-019.
4. SensitiveDiscountProjectionCaseAuthority exigeix origen INSCRIPCIO, categoria original 5-8, resolució manual APPROVED/REJECTED, snapshot SENSITIVE_DOCUMENTARY_PENDING, request ID associat només al mateix cas i grant vigent per actor/cas/acció. Llegeix la taula existent discount_evidence_access_grant, però requereix codis nous UC020B_* explícitament configurats; cap grant d'UC116 (READ_EVIDENCE o DECIDE_DISCOUNT) no habilita projeccions. Durant transaccions SIF el grant es protegeix amb FOR SHARE.
5. SensitiveDiscountProjectionApplication només accepta action, uuid_validation i request_id; acknowledge accepta també una prova opaca. No hi ha preus, DNI, causes, actors, rols ni tipus documentals aportats pel client. El preflight existent rellegeix SIF+WEB i un proveïdor privat de tarifes autoritatives, i retorna una proposta tipificada. La inspecció signada, QUOTE_PREVIEW, no crea work durable i només revela import, revisió i necessitat de confirmar; no inclou categoria sensible.
6. El dispatcher ja existent invoca prepare, acknowledge, complete, reconcile i reconcile-notification; els dos darrers no accepten nous imports. Les barreres de preu, permisos, rebut WEB i pagament continuen sent comprovacions obligatòries dels serveis sota locks. La resposta error és neutra (UC020B_PROJECTION_REJECTED) i payment_enabled=false.

## Fronteres que continuen explícitament sense aprovar

La ruta requereix un **proveïdor PHP privat** al camí fix sif/config/private/uc020b-projection-hooks.php, fora del DocumentRoot i ignorat per Git. La configuració no carrega PHP d'una ruta enviada per POST ni d'una clau JSON. Exemple de forma a sif/config/uc020b-projection-hooks.example.php, que retorna sempre false o 503. Són **set closures obligatoris, sense defaults permissius**: autorització de cas sota locks, inexistència d'efectes econòmics als ledgers reals, tarifes WEB autoritatives (AP després de denegació o ordinària segons DEC aprovada), validació de revisió de preu, consentiment autenticat, fence de cobrament de tots els canals i reconstrucció de preu després d'una CAS WEB.

La taula de grants d'UC116 es reutilitza per llegir permisos, però la seva administració actual només provisiona UC116_DOC. **Encara no hi ha un procediment aprovat de concessió/revocació de permisos UC020B_* per a INSCRIPCIO**. Aquest endpoint no crea grants ni concedeix rols, i fallarà fins que existeixi el procediment i els registres verificats.

El worker de projecció UC-116 només admet UC116_DOC/NON_BILLABLE amb IDPAG; no s'ha reutilitzat per a la matrícula provisional INSCRIPCIO del UC-020b. La notificació comercial també continua desactivada si no hi ha política expressa d'outbox.

## Codi i blobs a la PR #973

| Fitxer | Blob Git SHA |
| --- | --- |
| sif/public/api/discount-sensitive/projection.php | f6f34fd22d4a687cbe60080246a578e7943abe13 |
| sif/config/uc020b-projection.php | 9653042b1f5cf5af5288b0050119bff225cbc6a3 |
| sif/config/uc020b-projection-hooks.example.php | 84c176a3785c6bf8a85ba392f4a7e7f525a0851e |
| sif/src/Service/SensitiveDiscountProjectionCaseAuthority.php | 5364c6dc16b2e753373be9607e7435506e36a167 |
| sif/src/Service/SensitiveDiscountProjectionApplication.php | 51b15db0e37a63e80dac20044c26494bc8cc30c4 |
| sif/src/Service/SensitiveDiscountProjectionServiceFactory.php | c22a3fb2b2c8d040733e6b8de7e9da1742e3cf73 |
| sif/src/Service/SensitiveDiscountProjectionWebConnection.php | ce8d40df2f2272732408a8bb4304f4138bb4cc2a |
| sif/tests/run-uc020b-projection-entry-boundary-fakepdo.php | a4ebe6bd94a5b4e52cc6fa2837d920b9e371c2fe |
| sif/tests/run-uc020b-projection-route-config-offline.php | 21c05a485337b6258cfe10328b8ed6c5bd6eb0ef |
| sif/tests/run-uc020b-offline-suite.php | ba2b31b393a2d44aed2d451704ff7c5e65b2dc9f (37 runners) |
| .github/workflows/uc020b-offline-no-db.yml | 0c2ed47cb1077056fe584ec05d59c76b961e2fed |

## Proves executades i diferides

**Realment executat en PHP 8.4.24** sobre el fitxer de configuració GitHub exacte amb git hash-object coincident (9653042b...): 1 PHP lint PASS i **3 comprovacions 503 PASS/0 FAIL**, per flag inactiu, mode producció amb flag aparentment actiu i desenvolupament sense política/credencials. No s'ha connectat a cap BD.

**Només versionat, encara NO executat íntegrament:** el runner FakePDO de l'autorització i els cinc passos, el runner estàtic de ruta/config, i la suite agregada de 37 runners. No atribuir PASS de CI ni de PHP per les peces noves sense execució del checkout complet. Tampoc no s'han acreditat lints de totes les classes noves.

**No executat:** permisos/grants o quote en MySQL real, HMAC HTTP, consens/consentiment amb Secretaria, pagaments Redsys, SMTP, factures PDF, AEAT, INNODB de web_dev, PRE/PROD, E2E, migrations i flags.

## Pendents de finalització funcional

S'han de confirmar el proveïdor autoritatiu de tarifes/versionat i elegibilitat AP, el consentiment real de l'import/revisió, el procediment de grants UC020B_* (sense heretar rols UC116), que la barrera de #996 cobreix tota matrícula pendent INSCRIPCIO, i l'adaptador autenticat d'Intranet/WEB per presentar i recollir la reconfirmació. Després cal executar els 37 runners del HEAD i la verificació d'entorn separada.

**Estat:** API signada, comprovació per expedient i composició de preu/serveis en branca. **Funcionalitat de punta a punta encara PARCIAL / NO-GO d'activació**. Sense merge, DDL, FTP, desplegament ni secrets al repositori.
