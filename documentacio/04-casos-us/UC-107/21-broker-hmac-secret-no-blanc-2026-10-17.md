# UC-107/21 · Broker de recuperació V2: HMAC no buit

**Tall revisat:** 17/10/2026, `main@eedccad53b4b5a67bbdd7dc786590c71ec746fcd`.
**Àmbit:** exclusivament les credencials del protocol privat de recuperació V2 WEB↔Moodle/Secretaria. No canvia cap matrícula, preu, usuari, comprovant, callback, operació SIF o AEAT.
**Decisions preservades:** `DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01`, `DEC-UC107-CONFIRMATION-V2-2026-10-16-02` i `DEC-UC107-RECUPERACIO-V2-PORTAL-SECRETARIA-2026-10-16-03`; no és una decisió funcional/fiscal nova.

## Incidència comprovada al codi canònic

El mètode privat `Uc107RecoverySignedProtocol::secret()` només verificava `strlen($secret) < 32 || strlen($secret) > 4096`. Un secret de **32 espais** satisfà el límit de longitud, però és públicament predictible. Si WEB l'accepta, una petició HMAC signada amb el secret previsible pot arribar a la capa de titularitat/verificació; és un defecte de la frontera d'autenticació del broker, encara que els guards posteriors puguin denegar l'emissió.

El preflight de UC106, `intranet-alumne/scripts/uc106-runtime-preflight.php`, ja exigia `trim($portalSecret) !== ''`. Aquest preflight no substitueix la verificació **en temps d'execució al WEB**. La configuració d'altres servidors pot ser diferent o el preflight pot no haver-se executat; cal que l'emissor i el verificador comparteixin la mateixa condició de seguretat.

**Regla tècnica additiva:** secret HMAC PORTAL/SECRETARIA amb longitud entre 32 i 4096 bytes i `trim($secret) !== ''`. `Uc107RecoverySignedProtocol::secret()` és cridat tant per `sign()` com per `verify()`; els dos fallen amb `UC107_RECOVERY_UNAVAILABLE` / 503 davant un secret buit o només espais, tabuladors, retorns o salts de línia. Les claus sintètiques llargues de l'antiga bateria continuen sent compatibles. No s'infereix ni es prova entropia criptogràfica general; és una protecció mínima contra una configuració manifestament incorrecta.

L'entrada WEB ja comprova HTTPS, host, timestamp, nonce, MAC, canal i cos exacte. Aquest canvi **no reobre** V1 AES-CBC ni el decoder, ni permet bypass de `UC107_CONFIRMATION_RECOVERY_ENABLED`. Les credencials PORTAL i SECRETARIA continuen independents, i `params.keyEncriptar` roman a WEB. El broker fa fail-closed abans de llegir la matrícula: cap INSERT d'auditoria, cap token i cap nova IDPAG en una configuració denegada.

## Fitxers i procedència

| Fitxer | Origen `main` (blob SHA1) | Tractament |
| --- | --- | --- |
| `web/inc/Uc107RecoverySignedProtocol.php` | `3b4c45b6fb45566b6b0b4d95d24dd571c9e94169` | Adaptat: validació compartida d'emissió/verificació, sense canviar el MAC ni el format dels missatges |
| `web/tests/uc107_recovery_hmac_whitespace_no_db.php` | No existia | Nou: regressió offline de canals PORTAL/SECRETARIA i HMAC previsible construït expressament (15 PASS natius) |
| `documentacio/04-casos-us/UC-107/README.md` | `c42ceecee9ff67ddca8389da547144e49893ba62` | Índex canònic i rectificació de l'estat postmerge |
| `documentacio/04-casos-us/UC-107/16-recuperacio-confirmacio-portal-secretaria-2026-10-16.md` | `0f2f670e5380bde32a13ccd84483215cba64f7b4` | Nota SUPERADA PER a la confusió antiga `Moodle.username = WEB.USUARI` |
| `00-control/01-governanca/DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01.md` | `81623ea0acbea33c711572dfd18741aae2524aa5` | Nota SUPERADA PER: mutex ja cablejat pels cinc escriptors |
| `documentacio/04-casos-us/UC-107/21-broker-hmac-secret-no-blanc-2026-10-17.md` | No existia | Aquest contracte i evidència |

**No tocats:** `original/`, `codi-drive/`, `sif/`, web checkout, PHP d'altes, BD, migracions, `Uc107ConfirmationRecovery`, UI de Secretaria ni el shell Moodle de la PR #1082 (front propietari).

## Prova focal preparada

```bash
php -n -l web/inc/Uc107RecoverySignedProtocol.php
php -n -l web/tests/uc107_recovery_hmac_whitespace_no_db.php
php -n web/tests/uc107_recovery_hmac_whitespace_no_db.php
```

La regressió comprova els casos de secret de 32 espais, 40 tabuladors, mixt de blancs, secret massa curt/llarg, MAC vàlid amb un secret blanc previsible al **verificador WEB**, canal Secretaria independent, bloqueig de secret blanc de Secretaria, denegació de reutilització d'una credencial entre canals i funcionament positiu HMAC de Moodle/Secretaria, amb identificadors i secrets completament sintètics.

**Proves nadiues executades, delimitades:** PHP CLI **8.4.24** amb `php -n` sobre **blobs exactes de GitHub** (`source before=3b4c45b6fb45566b6b0b4d95d24dd571c9e94169`, `source after=48b0a55929bcffecb5571d5e2acbe76fb0e8dc5e`, `test=db6bc0d2ac42c01eb6df38188950e92543c3dabc`). **Abans: FAIL reproduït (exit 255) perquè accepta 32 espais**. **Després: 15 PASS / 0 FAIL (exit 0)**. `php -n -l` del servei i del test: **PASS**. [Evidència JSON de fonts, ordres i límits](../../05-proves-i-evidencies/UC-107/2026-10-17-hmac-blank-key-regression-local.json). La prova no utilitza MySQL, HTTP, Moodle, SMTP, Redsys, secrets reals ni flags. **`UC107-FIN-01..17` i E2E continuen NO EXECUTATS, ajornats expressament.** GitHub Actions no s'ha declarat verda; el workflow dedicat queda preparat.

## Límits i situació operativa

La recuperació continua **sense activació d'entorn**: DDL de `uc107_confirmation_reissue_audit` i binding `uc106_campus_enrollment_binding` preparades però sense execució; verificacions humanes de titularitat reals pendents, grants i secrets per entorn no comprovats, flags inactius, i encara no hi ha E2E autoritzada. El codi dels cinc escriptors i del broker està integrat a `main` fins al baseline citat; aquesta correcció mínima queda **EN BRANCA** fins a integració per autorització. UC-107 no es declara funcionalment completa per aquest canvi.
