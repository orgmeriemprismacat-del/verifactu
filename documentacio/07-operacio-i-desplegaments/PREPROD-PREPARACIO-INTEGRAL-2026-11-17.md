# PREPROD · preparació integral WEB, PAY/SIF i INTRANET (17/11/2026)

**Estat:** PLA TÈCNIC / AUDITORIA DOCUMENTAL. **NO desplegat, NO activat, NO provat al hosting PRE.**  
**Abast:** preparar i verificar una release integrada de `main` als tres canals PRE; no autoritza còpies FTP, imports SQL, canvis de DNS/vhost, crons actius ni merges.  
**Base documental:** [entorns](../../sif/config/ENVIRONMENTS.md), [AGENTS](../../AGENTS.md), [governança](../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md), [registre decisions](../../00-control/01-governanca/registre-decisions.md). Les decisions existents prevalen; cap regla de negoci nova és aprovada aquí.

## 1. Topologia objectiu (no equival a estat desplegat)

| Canal | Host HTTPS | BD exclusiva | Connexió autoritzada |
| --- | --- | --- | --- |
| WEB | `web-pre.prisma.cat` | `web_pre` | només `pay-pre.prisma.cat` per operacions PAY |
| PAY / SIF | `pay-pre.prisma.cat` | `sif_pre` | lectura/bridge `web_pre` i `intra_pre` amb credencials específiques |
| INTRANET | `intranet-pre.prisma.cat` (arrel, sense subcarpeta antiga) | `intra_pre` | APIs PAY-PRE autenticades |
| TPV | Redsys sandbox | operacions sintètiques | mai TPV real |
| AEAT | TEST | `sif_pre` | `SIF_AEAT_MODE=test`, endpoint oficial TEST i certificat autoritzat per proves |

PROD continua a `gestio`, `factures` i `intranet_prisma`; no consumir-ne dades, serveis de mutació o secrets des de PRE. La futura BD `web` PROD és un projecte de cutover independent, no s'hi actua aquí.

## 2. Inventari de només lectura (primera execució real pendent)

Per a cada host, registrar responsable, data, URL, release/commit, PHP web i PHP cron, extensió `pdo_mysql`, `mysqli`, `curl`, `openssl`, `mbstring`, `intl`, llibreries PDF/QR, permisos, DocumentRoot real, sessió/cookies, `mod_rewrite`, TLS i credencials de lectura del canal. **No presumir que PAY-PRE usa el mateix path pla que PAY-DEV**: verificar arrel exacta i mapa FTP abans de copiar res. Només `public/` és exposable; `private/`, `config/`, `src/`, `scripts/`, `database/`, certificats i PDFs han de quedar fora del webroot i amb protecció real.

Capturar, sense secrets, una consulta SELECT-only a cadascuna de `sif_pre`, `web_pre`, `intra_pre`: `SELECT DATABASE(), CURRENT_USER(), VERSION();`, inventari d'`information_schema.TABLES`, collations, índexs i ledger de migracions. **STOP** si l'usuari/BD real no coincideix. No suposar que continuen buides per un document d'octubre.

## 3. Base de dades i dades de prova

- **WEB/INTRA:** la baseline objectiu versionada és greenfield InnoDB/utf8mb4, **81 taules WEB i 15 INTRA**, no els SQL legacy MyISAM de 80/14. Fonts: `web/database/schema-next/web_pre_greenfield_2026-10-10.sql`, `intranet/database/schema-next/intra_pre_greenfield_2026-10-10.sql`, [guia greenfield](../05-bases-de-dades/ARQUITECTURA-OBJECTIU-WEB-INTRANET-2026-10-10.md). Comptatges de la baseline històrica, **no** una expectativa final de taules després de totes les migracions fins avui.
- **PAY/SIF:** utilitzar inventari i motor de migracions de `sif/database/migrations/`; inspeccionar hash/ledger i drift amb els inspectors existents. No importar `sif_dev` a `sif_pre`, no reconstruir la cadena fiscal, no editar migracions ja aplicades ni reemetre factures.
- **Fonts de dades mínimes PRE:** catàleg de cursos/edicions, packs, preus, paràmetres, descomptes, rols/menús i usuaris QA, amb dependències i IDs consistents. Generar fixtures sintètiques o còpia mínima *revisada i anonimitzada*; no copiar dades personals de PROD.
- **Sense SSH:** imports de DDL per phpMyAdmin **només amb autorització separada**, preflight SELECT-only, còpia/recuperació contrastada, registre de SQL/commit i postflight. No reimportar si falla a mitja execució; DDL MySQL no té rollback transaccional complet.
- Referències: [inventari físic](../05-bases-de-dades/CATALEG-DEV-TEST-PRE-2026-10-10.md), [bootstrap i precaucions](../05-bases-de-dades/BOOTSTRAP-WEB-INTRANET-DEV-PRE-2026-10-10.md), [auditoria de migracions](../../00-control/06-desplegaments/auditoria-migracions-i-entorns-2026-10-10.md).

## 4. Configuració privada sense contaminació d'entorns

**PAY-PRE:** fusionar els valors que realment es necessitin a `private/config/runtime-secrets.ini` privat *de PRE* (no pujar la plantilla com a configuració real). Base: `sif/config/environments/preproduction.runtime-secrets.example.ini`. Contrastar:
- `SIF_ENV=preproduction`, `SIF_DB_DSN` → `sif_pre`, `SIF_LEGACY_DB_DSN` → `web_pre`, `SIF_LEGACY_INTRANET_DB_DSN` → `intra_pre`.
- Checkout privat PAY, si l'empra: `SIF_PAY_WEB_DB_*` per `web_pre` (no heretar `WEB_DB_*` del procés ni credencials de SIF). Usuaris MySQL separats i mínims per servei.
- `SIF_INTERNAL_API_KEY_ID` i `SIF_INTERNAL_API_SECRET` propis de PRE; HMAC de cada flux coherents WEB/PAY, mai els de DEV/PROD. Validadors d'origen, `CSP`, CSRF, retorns, callbacks, cookies i sessions sobre host PRE.
- Dades verificades de l'emissor i ruta privada dels documents; certificat AEAT de proves i custòdia; `SIF_AEAT_MODE=test`, endpoint TEST. `SIF_POSTPAYMENT_AEAT_TEST_PRE_ENABLED=0` inicialment.
- Redsys **sandbox** i URL de notificació PAY-PRE HTTPS; claus i FUC del terminal de proves autoritzat. No habilitar el cutover fins al drenatge i l'E2E prevists per cada modalitat.
- SMTP: distingir WEB (paràmetres de l'entorn), SIF (perfil de workers) i avisos interns; **cap enviament de PRE a destinataris reals** sense política QA comprovada i permisos explícits. Verificar `From`, `Reply-To`, i destinació efectiva sense publicar credencials.

**WEB-PRE / INTRANET-PRE:** confirmar loaders de secrets privats, DSN/host per entorn, rutes a PAY-PRE, rols/ACL, CSP, sessions, origen d'AJAX, plantilles i recursos. No deixar URLs `web-dev`, `pay-dev`, `intranet-dev`, `prisma.cat` de producció o paths privats DEV fixats en els fluxos PRE.

## 5. Release FTP i dependències

1. Fixar **un commit SHA concret** de `main` o una candidata de release; inventariar PR pendents, dependències dels fitxers, manifests/miralls checkout i assets estàtics. No desplegar directament una carpeta parcial com si fos una aplicació completa; `original/` i `codi-drive/` no es publiquen.
2. Preparar còpia/manifest SHA-256 i **backup dels fitxers remots PRE** que es substituirien. Verificar certificats FTPS; no baixar proteccions ni usar FTP sense xifrar per resoldre errors TLS.
3. Validar PAY-PRE **privat i públic** (nucli, rutes, PDF, workers, credentials) abans d'obrir WEB-PRE. Després WEB-PRE, després INTRANET-PRE, mantenint totes les operacions econòmiques OFF.
4. Comprovar que webroot i rutes no exposen `runtime-secrets.ini`, fitxers `.sql`, `private/`, `vendor/` no públic, certificats, logs o documentació interna. HTTP 403/404 controlat.
5. Congelar l'inventari `font → destí → SHA → dependència → verificació`. **No hi ha ordre de desplegament executable aprovat fins que els punts 2-4 hagin passat.**

## 6. Workers Comvive (primer passius)

Fer inventari per **nom funcional → script PHP real → cron PRE → flag → fitxer JSON privat → idempotència → política de retry**: Redsys callbacks, AEAT TEST, PDF/QR, notificacions de curs/pack/grup, resguards, incidències i sincronització INTRA. Distingir worker d'un consumidor de cua i no fer servir un diagnòstic com a worker actiu.

- Al hosting Comvive, comprovar amb un executor *read-only* el PHP del cron, SAPI, path, permisos `private/logs` i sortida/JSON; la versió PHP web no prova la de cron.
- AEAT: `scripts/comvive-postpayment-aeat-worker.php` fa la selecció per `SIF_ENV`. En PRE, el gate és `SIF_POSTPAYMENT_AEAT_TEST_PRE_ENABLED` i el destí **AEAT TEST**. Mantenir-lo OFF fins a verificar migracions, cadena, certificat, endpoint i autorització; no activar un segon worker AEAT competidor.
- Revisar **capacitat per lot** i claim/lease/idempotència abans d'augmentar concurrència. No assumir un únic registre per minut com a limitació definitiva sense inspeccionar la versió i cada script.
- Activar un sol consumidor funcional cada vegada, amb fixtures i comprovació de cues, reintents, `REVIEW/DEAD_LETTER` i no duplicació. Un JSON de llançament correcte no prova que s'hagi enviat un correu, acceptat una factura o creat un PDF.
- Referència: [worker AEAT multientorn](AEAT-COMVIVE-WORKER-MULTIENTORN-2026-11-13.md).

## 7. Gates funcionals abans d'autoritzar pagaments a PRE

| Grup | Comprovació mínima | Evidència |
| --- | --- | --- |
| WEB pública | home, cursos, fitxa/edició, packs, grups, perfils, tastets, CDD, qui som, metodologia, FAQ, docents, contacte, legals, responsive, URLs/canòniques, cerca, formularis i AJAX | captura, resposta HTTP i errors JS/PHP |
| Inscripció | CURS/PACK/GRUP, descomptes, fraccionament, dades fiscals, correu inicial, links de pagament (sessió i accés per codi segons política aprovada), consentiments | matrícula coherent WEB + missatges QA |
| Checkout | domini/URL/hash opac, caducitat enllaç d'accés vs dret a pagar, import correcte, un receptor fiscal, transicions a Redsys test | ordres i estats de prova, cap filtració de token |
| SIF | callback signat, cua/deduplicació DS_ORDER, idempotència, numeració, cadena, factura, fraccions, retorns/reintents, PDF privat/QR i estat AEAT TEST | ledger/UUIDs, pipeline i JSON sanejats |
| INTRANET | autenticació, rols, usuaris, alumnat, consulta factura, pagaments manuals, justificants, descomptes, incidències SIF, menús i notificacions | permisos + operació de prova autoritzada |
| Seguretat | no dades/credencials PROD, secrets privats, CSRF/HMAC, Cookies/host, CSP, permisos de documents i logs | comprovació negativa i positiva |
| Regressió | tests offline i MySQL 8 pertinents sobre commit fixat; E2E real amb PHP/FTP/Comvive/AEAT TEST | PASS amb versió, data i evidència |

**Bloquejos de política coneguts a `main` (no esquivar):**
- UC-1764, codi temporal d'accés a pagaments: el runbook i `sif/config/ENVIRONMENTS.md` condicionen l'activació al mode DEV; PRE requereix adaptació expressa, proves i aprovació. No canviar només flags.
- PACK fraccionat/UC-088: hi ha camins amb política DEV/TEST, PRE NO-GO. Revisar les variants CURS/PACK/GRUP i la política efectiva del checkout abans d'intentar E2E PRE.
- Altres flags de cutover fiscal, grup, regal, notificacions i mutacions legacy: OFF fins a GO individual; una instal·lació de codi no és autorització funcional.

## 8. Registre d'estat i criteri GO/NO-GO

| Control | Estat 17/11/2026 | Evidència necessària per passar |
| --- | --- | --- |
| Topologia i plantilles PRE al repo | DOCUMENTAT | contrast d'hosts, config real sense secrets |
| Webroots/TLS/versions PHP PRE | NO VERIFICAT | inspecció Plesk/FTP i preflight |
| Esquema/migracions `web_pre` / `intra_pre` / `sif_pre` | NO VERIFICAT | SELECT-only + ledger + SQL/DDL aplicats |
| Release complet i dependències coherents | PENDENT INVENTARI | manifest SHA d'un commit |
| Redsys sandbox/AEAT TEST/SMTP QA | NO VERIFICAT | E2E sense producció |
| Workers i logs privats | NO VERIFICAT | llançament passiu i després prova controlada |
| QA de totes les rutes i funcions | NO EXECUTAT EN PRE | acta de proves i incidències |
| Posada en servei PRE | **NO-GO** | validació tècnica i autorització explícita |

**Rollback:** conservar còpies i hashes dels fitxers PRE i procediment de restauració de configuració. No fer rollback destructiu de registres fiscals, pagaments confirmats o numeració; les incidències econòmiques es recuperen per reconciliació, rectificació i operació idempotent. No copiar dades PRE a PROD.

**Següent acció independent d'aquest document:** omplir primer l'inventari físic de PRE (host + DB + PHP + webroot + FTP + permisos + configuració sanejada), seleccionar un commit i obrir les tasques petites dels bloquejos. Cap PASS ni GO s'infereix dels fitxers de GitHub.
