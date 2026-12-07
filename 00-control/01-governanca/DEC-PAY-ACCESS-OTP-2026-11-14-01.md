# DEC-PAY-ACCESS-OTP-2026-11-14-01 · Accés al pagament mitjançant codi temporal

> **Àmbit PRE (17/11/2026): SUPERADA PARCIALMENT PER** [DEC-ENV-PRE-DEV-PARITY-NATURAL-MAIL-2026-11-17-01](DEC-ENV-PRE-DEV-PARITY-NATURAL-MAIL-2026-11-17-01.md) només l’exclusió de PRE i la seva redirecció QA. PRE conserva identitat i BDs pròpies, amb destinataris originals. Es mantenen els permisos, la idempotència, els requisits particulars i els pendents de validació funcional/fiscal o de contingut sensible. No acredita desplegament.

> **Revalidació de l'execució 16/11/2026:** el codi OTP de la PR #1768 i les correccions #1777, #1781 i #1782 ja han estat fusionats a `main`; els estats «en branca» dels apartats originals són històrics. **La política funcional de la decisió no canvia.** L'ampliació d'auditoria de la PR derivada incorpora events de denegacions/SMTP incert i SQL de control de les tres taules, sense alterar destinatari fiscal, import, factura o Redsys. Vegeu [revalidació actual](../../documentacio/04-casos-us/UC-1764/03-revalidacio-main-esquema-i-auditoria-2026-11-16.md); no hi ha evidència del DDL físic de `sif_dev` ni GO de DEV/PRE/PROD en aquest canvi.


**ID:** DEC-PAY-ACCESS-OTP-2026-11-14-01  
**Data:** 14/11/2026  
**Estat de la decisió funcional:** ACORDADA en conversa amb la responsable de PrisMa: substituir la proposta d'emmascarar dades del correu i de la pantalla per un accés controlat amb codi temporal per correu, mantenint el checkout existent.  
**Estat de la solució tècnica descrita:** CANDIDATA, sota revisió; no equival a aprovació del desplegament ni a constatar que cada acció està implementada.  
**Abast:** accés públic al cobrament CURS a PAY/SIF, consulta fiscal posterior, manteniment de contacte alternatiu des d'Intranet. Cap canvi del model fiscal ni de la semàntica de cobrament.  
**Font:** decisió comunicada per la responsable el 14/11/2026 (codi temporal en lloc d'asteriscs; conservar dades fiscals per confirmació AEAT; no exigir Moodle). Revisió del codi i la migració additiva de la branca `feat/payment-access-otp-uc1764-20261114`.

## Problema i motiu

Un enllaç directe de pagament i els correus de recordatori poden exposar informació personal/fiscal abans de verificar que la persona que el consulta és la destinatària adequada. Emmascarar nom i DNI només al correu **no** resol el problema perquè cal mostrar al comprador les dades fiscals completes abans de confirmar-les. La verificació del correu reforça el control d'accés sense convertir el correu electrònic en una prova d'identitat fiscal.

## Regles acordades

1. El comprador accedeix amb el **mateix enllaç de pagament**, però sol·licita un **codi temporal per correu** abans de veure dades fiscals o avançar al pagament.
2. Després de verificar-lo, ha de poder **veure i confirmar les dades fiscals completes**; no se substitueixen per asteriscs en la confirmació.
3. Es manté la informació del curs i la funció econòmica actual: total, pagat, pendent i, si és fraccionat, import editable dins del saldo real; en pagament no fraccionat, l'import exigible. PAY/SIF torna a validar l'import al servidor.
4. **No** és una verificació d'identitat via Moodle ni una consulta censal obligatòria a l'AEAT; és una autorització limitada a la consulta/checkout.
5. El contacte autoritzat per Secretaria és diferent del destinatari fiscal: un centre o pagador alternatiu **no hereta automàticament nom/NIF de factura**.
6. El cobrament continua pel mateix circuit Redsys, deduplicació DS_ORDER, worker, factura, assignació, AEAT i notificacions. El nou registre d'accés no altera la cadena fiscal ni acredita pagament.
7. La informació de contacte i els codis temporals no s'exposen a logs, URL públiques ni formularis abans de verificació. Les revocacions han d'anul·lar accés i sol·licituds vigents.

## Disseny tècnic candidat (no confondre amb aprovació de producció)

- **Persistència exclusiva SIF:** `payment_access_contact` (historial de contacte alternatiu), `payment_access_challenge` (OTP i estat SMTP), `payment_access_audit` (traça). Sense DDL WEB ni Intranet.
- **WEB acadèmic autoritatiu:** `inscripcions.ID`, `IDPAG`, `CORREU`. Si no hi ha contacte alternatiu actiu, usar contacte acadèmic.
- **Canal d'administració:** Intranet autenticada → client intern signat → `api/payment-access/contact.php` per `READ/SET/REVOKE`; motiu obligatori i historial de revocació.
- **Canal públic PAY:** `/sollicitarCodiPagament/`, `/verificarCodiPagament/`, `/estatCodiPagament/`; `PaymentAccessOtpService` valida token HMAC signat, sessió, matrícula, contacte i vigència.
- **Criteris del codi candidat:** OTP de sis xifres, 10 min; màxim cinc fallades; mínim 60 s entre sol·licituds i màxim 4/h per inscripció; sessió confirmada de fins a 30 min sense ultrapassar la caducitat del token.
- **SMTP:** reutilitza el perfil de `WEB.params/autentificacioPagament` i `NotificationPhpMailerTransport`, sense modificar els dos workers postpagament ni `notification_outbox`. El lliurament SMTP acceptat no es confon amb lectura real.
- **Flag d'activació candidat:** `SIF_PAYMENT_ACCESS_OTP_ENABLED=1` i `SIF_ENV=development`; secrets fora de Git. La restricció de la migració és només `SOURCE_TYPE='CURS'`; suport PACK/GRUP requereix feina separada.

## Alternativa descartada i límits

**Descartat:** emmascarament generalitzat amb asteriscs de dades fiscals en correus i pàgines. Impedeix la comprovació completa que l'usuari ha de fer en l'últim pas. També s'evita crear un segon flux econòmic, una taula OTP a WEB o una verificació de Moodle.

**No acordat com a fet:** activació a PRE/PROD, ús d'OTP a PACK/GRUP, reaprofitament del worker de notificacions ordinàries, cap alteració retroactiva de factures ja emeses ni conservació indefinida de les dades d'accés.

## Traçabilitat i estats

| Peça | Estat al tall documental 14/11/2026 |
| --- | --- |
| Decisió funcional (codi per correu, dades visibles posteriorment) | **ACORDADA** |
| DDL de tres taules | **Versionat en branca**; la responsable comunica **aplicació manual a BD**, sense `SHOW CREATE TABLE` inspeccionat |
| PHP/JS/API de codi temporal | **En branca candidata**, no integrat a `main` |
| Diccionari i UML | **Documentats en PR documental**, no acrediten runtime |
| Verificació SQL, PHP/HTTP, SMTP real, import, Redsys, fraccions i multi-pestanya | **Pendents d'evidència en entorn** |
| Activació/desplegament a PRE/PROD | **NO** |

La branca funcional estava divergent de `main` el 14/11 (16 commits per davant, 42 per darrere en la comparació feta): **rebase/reconciliació selectiva abans de fusionar**, sense sobreescriure millores de `main`.

**Punts pendents específics:** verificar les tres definicions físiques a la BD, revisar els permisos del compte SQL, ampliar l'auditoria de fallades (els esdeveniments observats no cobreixen tots els errors), establir retenció i purga de dades personals, provar el control de sessions i les rutes privades després de la nova solució de cookies, i acreditar que la pantalla fiscal no és accessible sense codi.

**Fonts:** [diccionari de les tres taules](../../documentacio/05-bases-de-dades/PAYMENT-ACCESS-OTP-UC1764-2026-11-14.md) · [UML de seqüència, dades i components](../../documentacio/04-casos-us/UC-014/21-uml-acces-codi-temporal-2026-11-14.md) · [migració de la branca candidata](https://github.com/orgmeriemprismacat-del/verifactu/blob/feat/payment-access-otp-uc1764-20261114/sif/database/migrations/2026_11_14_0001764_payment_access_otp.sql).
