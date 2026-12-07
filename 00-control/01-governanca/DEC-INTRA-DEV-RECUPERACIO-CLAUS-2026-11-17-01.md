# DEC-INTRA-DEV-RECUPERACIO-CLAUS-2026-11-17-01

**Data:** 17/11/2026  
**Estat:** ACORDADA expressament (preparar una contrasenya per als usuaris `45171998` i `40360802` mentre falla el login DEV).  
**Responsable:** direcció tècnica de PrisMa.  
**Abast:** INTRANET DEV i dades `intra_dev.usuaris`; exclusió expressa de PRE/PROD, WEB, PAY/SIF i SUPERADMIN.

## Problema i decisió

El login de `intranet-dev.prisma.cat` no permet completar ara la gestió de credencials. Es prepara una operació **local** per generar dos valors `PASSWORD` amb el format legacy existent i fer-ne l'assignació amb phpMyAdmin. Perquè els dos comptes després puguin iniciar sessió, el login DEV continuarà amb allowlist explícita i ID de BD fixat al **JSON privat V2**. Els noms exactes són `45171998` i `40360802`, subjectes a verificar que existeixen a `intra_dev.usuaris`. Mai s'inventaran identificadors ni es creen comptes.

**Regla:** el generador és HTML local sense xarxa; requereix el `keyEncriptar` vigent de WEB-DEV i valida 12–64 bytes de contrasenya. Produeix dues sentències SQL limitades a `intra_dev.usuaris`, coincidència exacta `ID + USUARI`, amb inicialització condicionada a buit per defecte. El restabliment d'una contrasenya no buida exigeix selecció explícita. El resultat `ROW_COUNT()` es verifica per cada compte. Cap material secret ni SQL generat es versiona. La clau d'encriptació no circula pel xat.

**Regla d'autorització:** els dos noms no s'habiliten fins que `additional_login_accounts` contingui les dues parelles nom/ID reals, amb ID únic, positiu i no reservat. Configuració malformada = 503 fail-closed. Es preserven els comptes existents `meriem_developer` (ID17) i `77922662` (ID1), el control de sessió, el format xifrat i els rols DB. El gestor SUPERADMIN no canvia. No es publica cap reset web.

**Alternatives rebutjades:** contrasenyes en clar/MD5 al SQL; fabricar comptes o canviar IDs; saltar-se l'allowlist, sessió, CSRF o l'error 503; publicar claus al GitHub; nou endpoint web de restabliment temporal.

**Risc acceptat/pendent:** el sistema encara usa una contrasenya xifrada de forma reversible, amb HMAC que no autentica l'IV. Aquesta tasca conserva estrictament la compatibilitat, no redissenya l'autenticació legacy. La solució tampoc resol les fallades de configuració/hosting independents.

## Traçabilitat i evidència

- Codi: `intranet/app/IntranetDevAllowedAccount.php`.
- Eina local: `intranet/tools/dev-password-recovery/generador-local.html`.
- Runbook: `intranet/tools/dev-password-recovery/README.md`.
- Test: `intranet/tests/test-dev-recovery-accounts.php`, més el test històric.
- **DOCUMENTAT / IMPLEMENTAT:** en PR. **PROVAT:** només estàtic/sintètic si s'executa. **VERIFICAT / DESPLEGAT:** pendent de SQL real, JSON privat, FTP i HTTP.

