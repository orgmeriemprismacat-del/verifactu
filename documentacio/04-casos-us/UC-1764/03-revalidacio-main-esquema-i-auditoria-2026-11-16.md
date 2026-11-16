# UC-1764 · Revalidació del mòdul OTP i esquema SIF — 16/11/2026

**Estat del treball:** revisió de la versió de GitHub `main`, correcció selectiva en una PR separada de diagnòstic/auditoria. **No** s'ha accedit a `sif_dev` real ni al FTP/SMTP/Redsys de Comvive; cap flag ni credencial canviats i cap DDL/DML executat. No hi ha acreditació de GO PRE/PROD.

## 1. Quines dependències ja estan integrades?

| Peça | Estat verificat al repositori |
| --- | --- |
| [PR #1768](https://github.com/orgmeriemprismacat-del/verifactu/pull/1768), OTP i pagador autoritzat | **FUSIONADA** el 14/11/2026, no és una branca funcional pendent |
| [PR #1777](https://github.com/orgmeriemprismacat-del/verifactu/pull/1777), checkout OTP / control Redsys | **FUSIONADA** el 14/11/2026 |
| [PR #1781](https://github.com/orgmeriemprismacat-del/verifactu/pull/1781), cache-busting JS OTP | **FUSIONADA** el 14/11/2026 |
| [PR #1782](https://github.com/orgmeriemprismacat-del/verifactu/pull/1782), diagnòstic 503 i bloqueig del botó | **FUSIONADA** el 14/11/2026 |
| [PR #1765](https://github.com/orgmeriemprismacat-del/verifactu/pull/1765), cookies 431 | **FUSIONADA**; finalment manté rutes AJAX originals i **expira les cookies `pay_access_<endpoint_hash>_<view>` després de consumir-les**, no crea `PRISMA_PAY_BROWSER_ACCESS` |
| Auditoria de denegacions | **Proposta en aquesta PR**: nous events de codi erroni, límits, expiració i SMTP incert; no es pot donar per desplegada |
| Comprovació BD física i FTP | **PENDENT**; no existeixen resultats reals d'aquestes comprovacions en aquest treball |

La pàgina CURS és de la seva pròpia branca funcional però ja integrada; **PACK/GRUP no adquireixen OTP** per aquest fet. La passarel·la LIVE de diagnòstic DEV pot generar càrrecs reals: no fer una transacció LIVE simplement per provar el codi temporal.

## 2. Verificacions estàtiques efectivament realitzades

- Les **7 parelles** de fonts CURS WEB i còpies privades PAY inspeccionades a `main` tenen el mateix blob SHA-1 de GitHub i bytes de text coincidents: `PagamentCursAutomatic.php`, `CourseBillingConfirmation.php`, les pàgines de pagament, confirmació fiscal, confirmació d'inscripció i els dos JS.
- DDL `2026_11_14_0001764_payment_access_otp.sql`: **46 camps**, repartits en `payment_access_contact` (14), `payment_access_challenge` (21) i `payment_access_audit` (11).
- **46/46 camps** identificats al diccionari, inclòs `SMTP_DESTINATION_EMAIL`. Comprovació estructural d'events, transaccions, SQL read-only, índex ACTIVE, FK i nou diagnòstic amb **18/18 assercions estàtiques de lectura de codi** satisfetes.
- **No** s'ha executat Node `sif/tests/run-uc1764-audit-schema-contract-no-db.cjs` ni `php -l` sobre els fitxers versionats, perquè només s'ha disposat de lectura de repositori via connector, no d'un checkout local executant exactament aquests bytes. Les assercions anteriors **no són proves funcionals**.

## 3. Nou SQL de validació de BD (no destructiu)

[**`sif/database/diagnostics/2026_11_16_uc1764_payment_access_schema_readonly.sql`**](../../../sif/database/diagnostics/2026_11_16_uc1764_payment_access_schema_readonly.sql).

Aquest SQL es pot executar des de phpMyAdmin amb **`sif_dev` seleccionada** i un compte amb accés a aquesta BD, **sense ROOT ni `performance_schema`**, i comprova:

1. Les **tres taules** i el motor InnoDB.
2. L'existència i els **tipus de les 46 columnes**, especialment `SMTP_DESTINATION_EMAIL`.
3. Els vuit índexs explícits esperats, inclosa la propietat **UNIQUE** de `uq_payment_access_active_source`.
4. La clau forana `fk_payment_challenge_contact`.
5. Els **nou constraints CHECK** esperats a MySQL 8.

`OK` al resultat de la consulta reflectirà el DDL visible a l'usuari; si apareix `MISSING`, `NOT_UNIQUE` o `TYPE_MISMATCH`, el runtime OTP segueix **NO-GO** fins a preparar una migració additiva que respecti `sif_schema_migration`. El SQL **no executa `ALTER`, `UPDATE`, `DELETE` ni `INSERT`**. La seva existència al repo no acredita que l'hagi executat el hosting.

## 4. Ampliació de l'auditoria (PR candidata)

La taula d'auditoria ja recollia `OTP_REQUESTED`, `OTP_SMTP_ACCEPTED`, `OTP_VERIFIED`, `CONTACT_CHANGED` i `CONTACT_REVOKED`. La correcció específica afegeix:

| Event nou | Moment de registre | Resultat funcional |
| --- | --- | --- |
| `OTP_REQUEST_RATE_LIMITED` | Límit de sol·licituds de la matrícula | 429; sense generar challenge nou |
| `OTP_CODE_REJECTED` | Codi de sis xifres incorrecte amb sessió vinculada | Increment del comptador dins la mateixa transacció |
| `OTP_ATTEMPTS_EXHAUSTED` | Cinquè intent incorrecte | Challenge `INVALIDATED` |
| `OTP_CODE_EXPIRED` | Intent sobre challenge autenticat però caducat | Challenge `INVALIDATED`, error 403 |
| `OTP_SMTP_UNCERTAIN` | SMTP/evidència incerta amb estat SENDING | `UNCERTAIN`, sense certificar lliurament ni reintent cec |

Cap event desa OTP, DNI, correu complet ni adreça fiscal: només context identificador, UUID i hash del destinatari. **L'auditoria no és universal:** un token invàlid o no associable a una matrícula no genera automàticament una fila a `payment_access_audit`. L'event rate limit s'enregistra sense enviar correu i la concessió de sessió continua lligada a `ID_INSC` i `IDPAG`.

## 5. Proves que continuen sense evidència

| Capa | Què cal validar |
| --- | --- |
| BD real | SQL read-only a `sif_dev`, fila a `sif_schema_migration`, columnes, privilegis i unicitat de contacte actiu |
| PHP i tests | `php -l` servei/endpoint; `php sif/tests/payment_access_otp_policy_no_db.php`, `node sif/tests/run-uc1764-audit-schema-contract-no-db.cjs`, test UI OTP, regressions cookies |
| Navegador | Sense PII ni inputs ocults abans del codi, 403 en POST fiscal sense grant, 10 minuts/5 errors/4 cada hora, sessions simultànies, revocació de contactes |
| SMTP DEV | Bústia QA efectiva (`SIF_DEV_SMTP_TEST_RECIPIENT`), `SMTP_DESTINATION_EMAIL`, resultats incerts, correu original i resguard de cobrament no alterats |
| Redsys/SIF | Sandbox **no LIVE**, pagament total/fraccionat, DS_ORDER únic, worker, PDF/factura/AEAT i no duplicació |
| Desplegament | Verificar PHP/JS/CSS i mirall privat físic a PAY-DEV per FTP, flags i secrets fora de Git |

**No activar/desactivar flags o fer un pagament real per deduir que la BD és correcta.** El log privat `UC1764_OTP_FAILED trace=...` i la referència pública de 16 caràcters permeten diagnosticar el 503 sense mostrar secrets. Per als permisos de lectura de metadades, **no cal ni s'ha de donar permís `performance_schema` o ROOT** a l'usuari de WEB/SIF.

**Fonts de seguiment:** [dossier funcional](README.md) · [diccionari](../../05-bases-de-dades/PAYMENT-ACCESS-OTP-UC1764-2026-11-14.md) · [contracte d'integració](../../03-contractes-i-integracions/PAY-ACCESS-OTP-CONTRACTE-2026-11-14.md) · [runbook DEV](../../07-operacio-i-desplegaments/PAY-ACCESS-OTP-DEV-2026-11-14.md).
