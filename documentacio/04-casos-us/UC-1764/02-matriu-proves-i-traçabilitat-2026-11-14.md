# UC-1764 · Matriu de proves, acceptació i riscos de l'accés OTP CURS

> **ACTUALITZACIÓ · 16/11/2026:** les PR OTP #1768/#1777/#1781/#1782 estan **fusionades a `main`**. El test addicional [de contracte offline d'auditoria i DDL](../../../sif/tests/run-uc1764-audit-schema-contract-no-db.cjs) i el [SQL no destructiu de 46 columnes](../../../sif/database/diagnostics/2026_11_16_uc1764_payment_access_schema_readonly.sql) s'han afegit en una PR separada; 18 assercions de lectura de codi verificades estàticament, **sense executar Node ni MySQL real**. L'estat PENDENT de cada cas de prova E2E de la taula següent es manté. [Detall de verificació](03-revalidacio-main-esquema-i-auditoria-2026-11-16.md).


**Data:** 14/11/2026. **Estat de prova:** pla documentat; **no** es declara PASS per MySQL/HTTP/SMTP/Redsys/Chromium/FTP. El codi candidat es troba a `feat/payment-access-otp-uc1764-20261114`; la creació de les taules ha estat comunicada per la responsable, però no s'ha inspeccionat físicament.

## A. Evidència exigida i principi d'acceptació

Per cada cas registrar **entorn**, data/hora, SHA de runtime i de DDL, `ID_INSC` fictici, `IDPAG` fictici, acció, resposta HTTP, estat SQL abans/després i idempotència. No guardar codis OTP, correu real, secrets, DNI ni tokens complets en evidències o incidències. Diferenciar `SMTP_ACCEPTED` de lliurament a bústia i `VERIFIED` de cobrament registrat.

| ID | Escenari | Criteri d'acceptació | Estat |
| --- | --- | --- | --- |
| OTP-DB-01 | Tres `CREATE TABLE`, índexs, FK i `CHECK` a MySQL 8 | DDL físic coincideix amb migració; un sol `ACTIVE` per matrícula; timestamps i enums correctes | PENDENT |
| OTP-DB-02 | Registre de migracions | DDL aplicat manualment no es torna a fer sense reconciliar runner/historial; no hi ha canvis a WEB/INTRA | PENDENT |
| OTP-UI-01 | Obertura CURS vàlid sense OTP | Títol/hores/dates, preu, pagat, pendent i fracció editable; cap nom/DNI/correu acadèmic ni input hidden amb PII | PENDENT |
| OTP-UI-02 | Enllaç caducat, fals, revocat | Cap dada fiscal ni intenció Redsys; error públic genèric; `no-store` | PENDENT |
| OTP-UI-03 | No-fraccionat i fraccionat | Sense OTP el formulari no passa al pas fiscal; després de OTP es preserven els límits de saldo | PENDENT |
| OTP-SEC-01 | POST directe fiscal i a `/efectPagAuto/` | Sense grant vàlid → 403, **0** intents de cobrament i **0** factures | PENDENT |
| OTP-SEC-02 | Falsificar `Origin`, `Host`, `X-Requested-With` o token HMAC | Rebutjat; no filtra nom/correu; no accepta un token d'altra matrícula | PENDENT |
| OTP-SEC-03 | Token HMAC vell, grant de sessió vell i navegador diferent | No permet accés fiscal; grant mai excedeix token; cookie Secure/HttpOnly/SameSite i rotació | PENDENT |
| OTP-SMTP-01 | Sol·licitud iniciada manualment | `PREPARING → SENDING → SENT`; QA rep codi; `RECIPIENT_EMAIL_SNAPSHOT` diferenciat de `SMTP_DESTINATION_EMAIL` | PENDENT |
| OTP-SMTP-02 | SMTP incert o sense destinació QA | `UNCERTAIN`/fallada segura; cap suposició d'enviament ni reintent ambigu; no envia a contactes reals DEV | PENDENT |
| OTP-SMTP-03 | Correus postpagament normals | OTP sense resguard/BCC; cobrament confirmat manté missatge, destinatari i còpia obligatòria de resguard | PENDENT |
| OTP-OTP-01 | 1, 2, 4, 5 codis incorrectes | Fins a 4 errors, 5è invalida challenge; no s'obre la sessió | PENDENT |
| OTP-OTP-02 | Caducitat 10 min i 30 min grant | Codi caducat no verifica; un grant caduca abans de 30 min o token, el que arribi primer | PENDENT |
| OTP-OTP-03 | Repetir peticions ràpides / 4 hora | 429 després del límit; un challenge actiu per matrícula; cap enviament cec | PENDENT |
| OTP-OTP-04 | Codi verificat amb contacte nou o revocat | El contacte antic, challenge antic o grant antic no pot obrir el checkout | PENDENT |
| OTP-INT-01 | `READ` a Intranet | Historial versions de contacte i entregues amb destí previst/efectiu, sense dades públiques | PENDENT |
| OTP-INT-02 | `SET/REVOKE` sense rol/CSRF/HMAC, o amb rol `PAYMENT_CHANNEL` | No autoritza canvis ni exposa historial | PENDENT |
| OTP-INT-03 | `SET` centre autoritzat | Motiu/actor obligatoris; conserva fila antiga REVOKED i crea ACTIVE única, no canvia `inscripcions.CORREU` | PENDENT |
| OTP-INT-04 | Centre fiscalment diferent de l'alumne | No precàrrega de DNI/adreça/correu acadèmic; centre introdueix NIF i dades fiscals pròpies | PENDENT |
| OTP-PAY-01 | Primera fracció i segona fracció | Import exacte amb control de saldo; no doble cobrament ni doble assignació, factura segons norma SIF | PENDENT |
| OTP-PAY-02 | Doble callback Redsys, retorn navegació/reload | `DS_ORDER` deduplica; el retorn no emet ni confirma factura independentment | PENDENT |
| OTP-PAY-03 | Factura abans de pagar | Reutilitza factura existent quan correspongui, sense duplicar-la | PENDENT |
| OTP-PAY-04 | Accepted/accepted_with_errors/rejected AEAT | OTP no altera fiscal_queue, hash, intents AEAT ni worker SMTP ordinari | PENDENT |
| OTP-SCOPE-01 | `IDPAG` compartit PACK/GRUP | La candidata només accepta CURS amb IDPAG únic; no permet escalar-la per accident | PENDENT |
| OTP-COOKIE-01 | 40 enllaços visitats, 2 pestanyes i sessió OTP | Sense error HTTP 431; no es perden challenges per conflicte de cookies; cookies velles no bloquegen | PENDENT |
| OTP-OPS-01 | Flag OFF / ON només DEV / rollback | OFF preserva comportament actual; ON requereix secrets i cutover SIF; no s'activa PRE/PROD | PENDENT |
| OTP-AUD-01 | Sol·licitud, enviament, verificació, revocació | `payment_access_audit` correlaciona event i matrícula sense OTP/correu pla | PENDENT |
| OTP-AUD-02 | Codi erroni, rate limit, expiració, SMTP incert | **Deute conegut:** codi candidat no registra encara tots aquests esdeveniments en auditoria. Requereix criteri i implementació separats | NO COBERT |

## B. Ordre d'execució recomanat

1. **Sense mutació**: comparar `SHOW CREATE TABLE` de les tres taules, `information_schema`, índexs i `sif_schema_migration`. No reexecutar `CREATE TABLE IF NOT EXISTS` com a suposada correcció.
2. **Proves offline**: `php -l` sobre PHP nou/modificat, `node --check` sobre JS nou/modificat, `php sif/tests/payment_access_otp_policy_no_db.php` de la branca funcional, test de paritat dels mirrors PAY si aplicable. No declarar PASS sense executar.
3. **HTTP PAY-DEV sense dades reals**: errors 403, absència de PII, token, cookies, CSRF, OTP, SMTP de QA i grants.
4. **MySQL 8 TEST/DEV controlat**: concurrència de claims, índex ACTIVE, revocacions i historial, cas centre, rates i caducitats.
5. **E2E funcional Redsys de proves**: total, dues fraccions, factura prèvia, callbacks duplicats, correus i resguard.
6. **Revisió de seguretat/operació i GO separat**: permisos, retenció, recuperació després de 431, auditoria d'errors i reversió sense modificar cap registre fiscal.

## C. Dependències de release que no s'han de barrejar

| Dependència | Motiu | Criteri |
| --- | --- | --- |
| PR funcional/branch `feat/payment-access-otp-uc1764-20261114` | Runtime i DDL han de coincidir amb aquests documents | Reconciliar amb `main`, no sobreescriure rutes/codi posteriors |
| PR #1765, correcció cookies 431 **fusionada a main** | Cookies per vista `pay_access_<endpoint_hash>_<view>`, eliminades en el primer AJAX (cap URL nova), independents de la sessió OTP `PRISMA_PAY_ACCESS` | Proves multi-pestanya i checkout privat **conjuntes pendents**; fusió no acredita FTP |
| Mirall `sif/private/checkout-release/` i manifest | Les pàgines PAY privades són còpies desplegades | Validar paritat, SHA i files reals FTP |
| `SIF_REDSYS_COURSE_CUTOVER_ENABLED` + `SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED` | OTP exigeix el camí canònic; no s'ha de poder saltar pel legacy | Tall compatible i prova de denegació |
| `SIF_PAYMENT_LINK_REVOCATION_ENABLED` | El control de bloqueig de link és condicional | No declarar revocació funcional si no s'executa aquest guard |
| `SIF_DEV_SMTP_TEST_RECIPIENT` i perfil `WEB.params` | Evitar enviaments a persones reals des de DEV | Confirmar per log restringit de la prova, sense divulgar correu |
| `payment_access_audit` | Declarada append-only, però el codi no registra tots els errors | Registrar una incidència i pla de completesa |

## D. Evidència de sortida

No donar un **GO** amb «els fitxers existeixen» o «les taules estan creades». S'exigeixen captures o resultats **sense dades personals** dels controls de la matriu, registre de l'SHA, paritat FTP, validació real de permisos, dades de prova d'identitat fiscal, i prova del retorn Redsys/worker sense doble càrrec.

**Traçabilitat:** [funcional](README.md) · [contracte d'integració](../../03-contractes-i-integracions/PAY-ACCESS-OTP-CONTRACTE-2026-11-14.md) · [operació](../../07-operacio-i-desplegaments/PAY-ACCESS-OTP-DEV-2026-11-14.md) · [diccionari](../../05-bases-de-dades/PAYMENT-ACCESS-OTP-UC1764-2026-11-14.md).
