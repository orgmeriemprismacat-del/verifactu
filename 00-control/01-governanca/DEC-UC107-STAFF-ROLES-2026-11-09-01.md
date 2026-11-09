# DEC-UC107-STAFF-ROLES-2026-11-09-01 — Recuperació UC107 per rols numèrics d'Intranet

**Data:** 09/11/2026.  
**Estat de decisió:** ACORDADA expressament per la responsable en la conversa de configuració del runtime WEB/PAY/INTRA.  
**Estat de lliurament:** DOCUMENTAT i IMPLEMENTAT en la branca d'aquesta decisió; proves offline i revisió de main s'han de consignar a la PR. Sense validació MySQL/HTTP ni desplegament.  
**Decisió base:** [DEC-UC107-RECUPERACIO-V2-PORTAL-SECRETARIA-2026-10-16-03](DEC-UC107-RECUPERACIO-V2-PORTAL-SECRETARIA-2026-10-16-03.md). Aquesta decisió concreta els rols, sense substituir la verificació personal, la sessió ni l'auditoria de l'emissió.

## Regla aprovada

La recuperació de confirmacions UC107 des de la pantalla autenticada d'Intranet ha de ser accessible només a usuaris que tinguin un d'aquests rols vigents a `intra_dev.usuaris.ROLS`:

| Rol | ID de `rols.ID` |
| --- | --- |
| Administrador | `1` |
| Secretaria | `2` |
| Developer | `8` |
| Superadmin | `78` |

Els IDs 1, 2 i 8 consten al volcat de `fitxers-bd/intranet_prisma (3).sql`; el 78 consta als SQL de Superadmin del 07/11/2026. Verificar els identificadors i les assignacions al servidor `intra_dev` abans del GO.

```ini
UC107_CONFIRMATION_RECOVERY_STAFF_ROLES="1,2,8,78"
```

La política només concedeix accés quan el rol està realment present a la sessió autenticada i contrastada amb l'usuari; no equival a concedir un rol, crear-ne un, ni anul·lar revocacions. El rol únic `0` i la resta de rols no estan inclosos.

## Criteri tècnic

- Els dos validadors `Uc107ConfirmationRecovery::staffAuthorized()` (WEB) i `Uc107RecoveryPrivateClient::staffAuthorized()` (client intranet) accepten IDs numèrics d'**un dígit 1–9**, a més dels identificadors de 2–50 caràcters que ja admetien. Rebutgen configuracions malformades sense recuperar cap token.
- `WebRuntimeSecrets` incorpora únicament les quatre variables UC107 necessàries: `UC107_CONFIRMATION_RECOVERY_ENABLED`, `UC107_CONFIRMATION_RECOVERY_STAFF_ROLES`, `UC107_RECOVERY_PORTAL_HMAC_SECRET` i `UC107_RECOVERY_SECRETARY_HMAC_SECRET`. No habilita un prefix `UC107_*` genèric.
- `IntranetRuntimeEnvironment` incorpora únicament `UC107_CONFIRMATION_RECOVERY_ENABLED`, `UC107_CONFIRMATION_RECOVERY_STAFF_ROLES`, `UC107_RECOVERY_SECRETARY_HMAC_SECRET` i el path privat `PRISMA_COURSE_ACCESS_CODE_ROOT`, necessari per al client compartit. No importa la clau del canal PORTAL Moodle.
- El valor de `UC107_RECOVERY_SECRETARY_HMAC_SECRET` de WEB i INTRA ha de coincidir **privadament**. No s'incorpora cap secret real al GitHub ni es canvia la separació del canal PORTAL.

## No es modifica

No es canvien les comprovacions de sessió Intranet, rol vigent, CSRF, comprovació explícita d'identitat per l'operador, `verificationRef`, HMAC de canal, nonce, timestamp, autoritat WEB, operació original, unicitat IDPAG, emissió V2 i auditoria append-only. No hi ha cap escriptura fiscal, cobrament ni enviament de correu. Les flags continuen controlades per cada entorn; una fusió de codi no és autorització de desplegament ni activació de l'endpoint.

## Alternatives descartades

- Assignar noms de rols (`SECRETARIA`, `DEVELOPER`) al runtime mentre Intranet signa identificadors numèrics: no coincideix amb l'autenticació real.
- Posar `02` o inventar IDs per evitar la validació antiga: divergiria de `rols.ID`.
- Ampliar el carregador a qualsevol variable `UC*`: difon secrets a processos que no els necessiten.
- Confiar només en el control de la pantalla Intranet: el receptor WEB ha de repetir l'autorització.

## Traçabilitat i proves

**Codi:** `web/app/inc/Uc107ConfirmationRecovery.php`, `web/app/inc/Uc107RecoveryPrivateClient.php`, `web/app/inc/WebRuntimeSecrets.php`, `intranet/app/IntranetRuntimeEnvironment.php`.

**Proves addicionals:** `web/tests/uc107_numeric_staff_roles_no_db.php`, `web/tests/uc107_web_private_runtime_ini_no_db.php`, `intranet/tests/uc107_private_runtime_secretary_keys_no_db.php`. **Proves existents a preservar:** `web/tests/uc107_confirmation_recovery_no_db.php`, `web/tests/web-private-runtime-secrets-no-db.php`.

**Pendent al servidor:** comprovar `intra_dev.rols`, assignacions efectives, desplegament del client privat compartit Intranet, mateixa HMAC de Secretaria a WEB i Intranet, comprovacions PHP/MySQL/HTTPS/CSRF i reemissió/auditoria controlades. No s'han llegit ni modificat secrets reals.
