# UC-020b · Origen autenticat d'expedient pendent sobre operació existent

**Data:** 17/10/2026 · **PR:** #973 DRAFT · **main de referència:** `489c2bcff4a1dae1b95c369c171e817f199a1142`.

## Abast resolt en codi

Es completa una frontera tècnica que faltava: **la petició PENDING sobre una operació comercial SIF ja creada**. No és una autorització comercial/fiscal, ni resol l'alta pública del client abans de crear inscripcions. El backend SIF manté la seva autoritat sobre l'operació, les parts i la tarifa. Els camps sensibles (causes, dades del justificatiu, percentatges i imports de factura) no s'accepten al transport.

- **SIF:** `SensitiveDiscountCaseIntakeAuthority` reconeix únicament les categories documentals amb regla de sol·licitud configurada al servidor, associada a productes explícits. Requereix un rol autoritzat i una concessió no revocada ni caducada per (`UUID_OPERATION`, `SUBJECT_PARTY_KEY`, `ACTOR_ID`), i invoca el servei existent `SensitiveDiscountCaseRegistrationService` sota els seus locks, idempotència i prevalidació econòmica. Retorna només UUID_VALIDATION i estat PENDING, sempre `payment_enabled=false`.
- **Superfície HTTP:** `POST /api/discount-sensitive/intake.php` exigeix HMAC `InternalApiAuthenticator`, transport amb nonce fresc i `request_id` de negoci estable, body JSON allowlisted, límit 4096 bytes i configuració privada. No exposa errors SQL, actor, motiu o dades personals. Sense bandera explícita DEV respon 503.
- **Concessió d'operació:** migració SIF `2026_10_17_000020_uc020b_operation_request_grant.sql`, NO executada. Taula InnoDB amb concessions per operació, actor i beneficiari, expiració i revocació. **No crea ni aprova cap concessió per defecte.** El FK `UUID_OPERATION` conserva el tipus i la collation de `commercial_operation`.
- **Configuració:** `sif/config/uc020b-intake.php` exigeix `SIF_ENV=development`, `SIF_UC020B_INTAKE_DEV_ENABLED=1` i quatre polítiques JSON privades i no buides: `SIF_UC020B_INTAKE_REQUEST_ROLES_JSON`, `...PENDING_STATES_JSON`, `...BENEFICIARY_ROLES_JSON` i `...RULES_JSON` (mapa de categoria a `rule_code`, `rule_version`, `product_codes`). **Cap percentatge o text públic es dedueix d'aquest catàleg.** Les regles de negoci encara són PENDENT DE DECISIÓ i no se n'ha activat cap.
- **INTRANET:** `SifInternalSensitiveDiscountIntakeClient` signa una crida HTTPS estrictament a `pay-dev.prisma.cat`, amb rol/actor revalidats des de la sessió; transport HMAC amb UUID4 diferent per reintent i requestId de negoci invariable. `requestSensitiveDiscountCase.php` exigeix POST, CSRF i el rol configurat `request-case`. No comparteix el controlador d'UC116 ni USOC. La pantalla `validar-descomptes-sensibles.php` incorpora un petit formulari d'operació, beneficiari i categoria, que omple l'UUID de validació retornada per la petició i continua al circuit de prova.

## Restriccions deliberades

La creació requereix una **operació SIF ja existent amb SOURCE_TYPE=INSCRIPCIO i SOURCE_ID d'una matrícula real** i un beneficiari a `commercial_operation_party`. Per seguretat, aquesta PR encara no elimina el bloqueig de l'alta pública WEB (`TIPUS_DESC 5..8 -> 503`), ni crea una matrícula o una operació fictícia. La preparació d'aquesta matrícula sense cobrament, places ni dades acadèmiques injustificades necessita coordinar el writer WEB i les decisions funcionals d'UC-020.

El grant d'operació que permet sol·licitar l'expedient **NO és automàticament** un grant per consultar/adjuntar/revisar evidències. El SIF d'UC-116 exigeix separadament una concessió revocable a `discount_evidence_access_grant` per UUID_VALIDATION i acció. Aquesta concessió és una responsabilitat d'autorització encara no provisionada; no s'ha inventat una política que transfereixi permisos.

El nou endpoint és intern i **no s'ha desplegat ni activat**. En PRE/PROD retorna 503 encara que algú activés una flag. No tocar ni copiar els serveis propietaris #958/#972, pagament #996 ni USOC. El P05 llegat continua retirat.

## Proves i límits

S'han versionat `run-uc020b-case-intake-authority-fakepdo.php`, `run-uc020b-intake-surface-static.php`, `uc020b-signed-case-intake-pure.php`, més regressions per a la pantalla i el gate. Manifest offline incrementat de 19 a **22 runners**. **No s'ha executat encara la suite completa ni els nous runners sobre aquest checkout**: les dades i scripts que ho requereixen continuen pendents i no s'afirma cap PASS nou. Es conserven sense reatribuir els 221 PASS locals del lot anterior.

**NO EXECUTAT:** MySQL amb permisos físics ni DDL, operacions reals, signatura HMAC host, navegació/CSRF amb sessions reals, UC116/WEB/PAY/Redsys, SMTP o factura, DEV/PRE/PROD/E2E. Falta també el payment fence global d'#996 i l'aprovació de les regles/categorització/retenció/fiscalitat.

**Estat: ORIGEN D'EXPEDIENT IMPLEMENTAT SOBRE OPERACIONS EXISTENTS EN BRANCA, UC-020b COMPLETA ENCARA PARCIAL / NO-GO.**
