> **Topologia actual — SUPERADA la nota del domini compartit:** el 30/10/2026 la responsable ha separat DEV i PRE en dominis propis. DEV `https://intranet-dev.prisma.cat/`, PRE `https://intranet-pre.prisma.cat/`, PROD `https://intranet.prisma.cat/`. El SIF valida host exacte + arrel sense subcarpeta, mentre es mantenen HMAC i bases de dades separades. [Decisió vigent](../../../00-control/01-governanca/DEC-ENV-INTRANET-SEPARATE-ROOTS-2026-10-30-02.md). El DocumentRoot físic, la sessió, els secrets i la verificació HTTP continuen pendents; cap desplegament o activació autoritzats.

> **Aclariment d'entorns compartits 30/10/2026:** el retorn del panell UC-008 utilitza el mateix validador segur que UC-010 i respecta `https://intranet-pre.prisma.cat/intranet-dev` (DEV) versus `https://intranet-pre.prisma.cat/intranet-pre` (PRE). Els links es creen dins el prefix de l'aplicació i no al domini arrel. Gate d'UC-008/DEV/PRE i sessions sense activar per aquesta correcció. [Decisió](../../../00-control/01-governanca/DEC-ENV-INTRANET-SHARED-HOST-2026-10-30-01.md).

# UC-008 — Gestionar incidència · auditoria i reconciliació 2026-10-09

> **Comprovació aprovada i implementada en local (26/10/2026):** [resposta perduda, contingut/journal atòmics i recuperació](29-comprovacio-atomica-aprovada-2026-10-26.md). 22 MySQL + 10 HTTP de recuperació PASS; mode OFF per defecte, sense desplegament. SUPERADA la marca pendent dels talls següents només per al desenvolupament local aprovat.


> **Recuperació, 26/10/2026:** [7 comprovacions MySQL del rebut d'identitat i proposta de binding pendent](28-revisio-recuperacio-i-decisio-2026-10-26.md). No equival a prova del contingut ni aprova el protocol durable.


> **HTTP local 26/10/2026:** [sessió/HMAC/CSRF/navegador/MySQL reals i redacció d'errors](27-http-sessio-csrf-i-errors-2026-10-26.md), 17/17 PASS amb dades sintètiques. Intranet operativa/TLS/hosting/PRE encara no verificats.


> **Continuació local 26/10/2026:** [nucli UC008/081 reconciliat selectivament i proves natives](26-consolidacio-core-i-proves-natives-2026-10-26.md). 122 + 2 casos MySQL PASS; protocol durable de #1176 encara separat i pendent. Integració/CI/hosting no acreditats.


> **Increment local 26/10/2026:** [obertura manual, errors/reintents i replay segur de tancament](15-implementacio-panell-i-replay-2026-10-26.md). Revalidació local sobre `c9cea2863`; l’auditoria datada següent es conserva com a tall històric. Integració i acceptació d’entorn pendents.

> **Estat:** REVALIDACIÓ ESTÀTICA PARCIAL SOBRE MAIN, amb codi preexistent; ENDURIMENT PENDENT D'INTEGRACIÓ; CI SHA ACTUAL I ACCEPTACIÓ D'ENTORN NO VERIFICATS. Aquesta carpeta no acredita desplegament ni lliurament final.

## 1. Identitat i fonts immutables del tall

- Repositori: orgmeriemprismacat-del/verifactu.
- Main observat: `eda2f15fb6dc3bef8a3d78313e5f86b4d905e660` (09/10/2026 02:41 UTC). **És un tall**, no una afirmació sobre l'últim HEAD futur.
- Branca d'aquesta auditoria: `audit/uc-008-reconciliacio-2026-10-09`, creada des d'aquest SHA; només contingut documental i de control.
- PR candidata de codi existent: [#236](https://github.com/orgmeriemprismacat-del/verifactu/pull/236), DRAFT i sense merge. HEAD llegit: `9ea52829f4b98d676e47fc973f17d45d3e8fd385`, *diferent* de `ca0b9fa...` indicat al cos de la mateixa PR (metadades desfasades).
- Comparació real `main...fix/uc-008-preproduction-boundary-final-2026-10-08`: **diverged, 193 commits behind / 221 ahead**, merge-base `8beb42d9582febcaacebf6aea1b50a69f8478c92`; **66 fitxers al diff de la PR**. No fer merge directe.
- #214 tancada i substituïda per #236; #116 i #123 fusionades. També existeixen PR anteriors de lifecycle i panell (#18, #21, #22, #26, #28, #38).
- Fitxa i UML històrics (preservar, no copiar en bloc): `documentacio-pendent-validacio/06-fitxes-funcionals/uc-008.md` (blob `8f7b41496ee1c7e8a900d76f671d0bace846af34`); `documentacio-pendent-validacio/07-uml-integrat/uc-008-gestionar-incidencia-sif.md` (blob `75205d255ef36a28448c2ec6a3a81bab6a9d8854`). **Aquests documents contenen afirmacions d'estat de dates anteriors i enllaços a rutes ara renombrades.**
- Vegeu [traçabilitat i inventari](01-tracabilitat.md), [UML per superfície](02-uml-actual-final.md) i [proves i bloquejos](03-proves-evidencies.md).

## 2. Quatre estats (separació obligatòria)

| Estat | Conclusió que permet l'evidència |
|---|---|
| ORIGINAL | `original/intranet/` existeix i no conté `sif-verifactu.php` a la seva arrel; `original/` no és la font SIF. El baseline funcional anterior del panell UC-008 és **NO VERIFICAT**; conservar original intacte. Cal completar el mapa de fitxers/dependències originals. |
| ACTUAL PRODUCCIÓ | **NO VERIFICAT**: cap fingerprint dels PHP/JS o BD efectivament desplegats, ni rols, secrets, host, revisions o menú del servidor s'han comprovat en aquesta auditoria. `codi-drive/intranet-actual/` no equival a producció acreditada. |
| DESENVOLUPAT — MAIN | Lifecycle i capçalera SIF, API HMAC, panell, JS, intranet de lectura i scripts de prova existeixen amb les rutes i SHA de la matriu. Integració al repositori **no implica** que els canvis estiguin desplegats. |
| DESENVOLUPAT — #236 | Existeixen millores candidates sobre URL same-origin, frontera exacta d'entorn, preflight, evidències, tests i conciliació AEAT. Encara no integrades ni revalidades contra `main` actual. |
| FINAL | Separació segura dels entorns; panell SIF com a únic punt de mutació; intranet read-only i launch segur; idempotència de clau+payload i journal atòmic; concurrència; preflight i acceptació real amb JSON d'evidència; documentació vigent + tests traçables. **Objectiu, no estat desplegat.** |

## 3. Fitxa funcional contrastada

**Objectiu:** detectar, obrir, consultar, prioritzar, assignar, documentar, resoldre, descartar justificadament i reobrir incidències fiscals, econòmiques, documentals o d'integració sense alterar per aquesta via les factures, els cobraments, el ledger o la cadena AEAT. La reparació correspon a la UC específica.

**Actors:** operador de consulta, gestor autoritzat, integració intranet autenticada, workers Redsys/AEAT. El mateix backend determina els rols de lectura i gestió; la UI només presenta els controls.

**Precondicions:** connexió BD i migracions adequades; actor/rol verificats; a l'API interna signatura HMAC, timestamp, request-id i anti-replay; en accions del panell sessió/CSRF; correlació i clau idempotent per mutació. En preproducció real cal configurar hosts, rols i secrets sense fallback a producció.

**Flux principal:** (1) origen d'incidència o operador presenta l'estat; (2) s'obre/recupera la incidència per clau + payload; (3) el gestor consulta llistat/detall/timeline; (4) assigna i registra evidència; (5) resol o descarta amb motiu/criteri/evidències exigits; (6) les dades s'emmagatzemen amb journal i el panell retorna el resultat tipificat. Els enllaços a altres casos d'ús **no executen** reparació fiscal per si sols.

**Alternatius i excepcions:** mateixa clau amb mateix payload → resultat reutilitzat; mateixa clau amb payload divergent → conflicte; manca de rol/CSRF/HMAC → denegació; recurs/factura/pagament inexistent → validació/error; tancament sense evidència de resolució → denegació; reobertura des d'estat no tancat → conflicte; fallada de BD → rollback; incidents automàtics Redsys/AEAT → deduplicació per identificador de font. *Els estats exactes dels casos excepcionals s'han de mantenir consistents entre PHP, JS i dades.*

**Postcondicions:** capçalera `errors_verifactu`, identificador `UUID_INCIDENT` i timeline `sif_incident_action`; traça actor, rol gestor efectiu, motiu, evidència, correlació, data, clau i hash de payload. Una incidència no substitueix rectificatives ni noves emissions.

**Estats previstos/existents al codi:** `OPEN`, `IN_PROGRESS`, `RESOLVED` i `DISMISSED`; operacions `OPEN`, `ASSIGN`, `ADD_EVIDENCE`, `RESOLVE`, `DISMISS`, `REOPEN`. No suposar que totes les transicions són lliures: el backend ho valida.

## 4. Decisions de reorganització del codi

| Ruta | Decisió ara | Raó |
|---|---|---|
| `original/` | **Conservar immutable** | Referència històrica; no inferir PROD. |
| `sif/src/`, `sif/public/`, `sif/database/`, `sif/tests/` | **Conservar al seu lloc** | El SIF és desenvolupat; no copiar, moure ni reconstruir. Un futur PR petit només canviarà el codi justificat i provat. |
| `codi-drive/intranet-actual/sif-verifactu.php` i `js/sif-verifactu.js` | **Candidats a `intranet/`, sense moure encara** | És una còpia de procedència; cal contrast de l'original, includes, CSS, assets, menús i desplegament. El codi de `main` presenta URLs absolutes cap a intranet PROD, abordades a #236. |
| `codi-drive/intranet-actual/SifInternalIncidentClient.php`, `SifPanelLaunchToken.php` i `ajax/sif/` | **Candidats a `intranet/`, sense duplicar** | Consumidors directes de la intranet i dels secrets/rols; validar tests, llançament, rutes relatives i canvi d'host conjuntament. |
| `codi-drive/intranet-actual/preflight-sif-verifactu-*.php` | **Conservar en procedència fins validar-ne destinació operativa** | Gate depenent del runtime i BD d'intranet; #236 afegeix `preflight-sif-verifactu-bridge.php`. |
| `web/`, `intranet-alumne/`, `intranet-tutor/` | **Cap trasllat justificat de la UC-008 en aquest tall** | No s'han identificat consumidors propis nous que ho exigeixin. |
| `documentacio-pendent-validacio/` | **Conservar íntegra** | Històric no certificat; la #236 encara apunta a rutes antigues `documentacio/06-*` i `documentacio/07-*`. |
| `documentacio/04-casos-us/UC-008/` | **Crear aquesta documentació contrastada** | Separació de la documentació històrica, sense afirmar validació executable del codi de #236. |
| `00-control/` | **Registrar bloquejos transversals al protocol compartit** | Els altres xats/UC i Codex poden rebre conclusions sense tocar serveis compartits. |

**Component compartit crític:** `IncidentLifecycleService`, `IncidentRepository`, `IncidentActionRepository`, `InternalApiAuthenticator` i els workers són consumits també per UC-081 i fluxos Redsys/AEAT. No aplicar de cop els canvis de #236 als workers mentre hi hagi PR paral·leles.

## 5. Troballes i criteri de tancament

1. **P1 — #236 incompatible com a merge massiu:** branca antiga i diff que inclou rutes històriques ja reanomenades. Necessita extracció/reconstrucció selectiva sobre `main`; el seu text també cita un HEAD anterior.
2. **P1 — frontera d'entorn a main:** `codi-drive/intranet-actual/sif-verifactu.php`, línies 24–26, 74, 93–94, i `js/sif-verifactu.js`, línies 8–9, tenen URL absolut de producció. El candidat #236 usa URLs same-origin i valida hosts segons entorn; **no està fusionat**.
3. **P1 — correccions de domini en #236:** `openDetailedWithJournal()` i canvis de reconciliació AEAT mereixen revisió de concurrència i regressió creuada abans d'integrar-se. No assumir que totes les correccions són independents.
4. **P1 — CI i entorn:** el run 37793593091 reporta job `sif-tests` acabat en fallada amb `steps=null`. Això **no és una prova executada del HEAD**; executar tests PHP/MySQL i preproducció reals.
5. **P2 — documentació històrica:** rutes obsoletes, declaracions de completitud anteriors i baselines CI antigues no s'han de repetir com a estat actual.
6. **P2 — original/producció:** sense prova desplegada, l'inventari d'origens és parcial i cap camp `DESPLEGAT` és verificat.

**Gates de lliurament:** (a) delta #236 reconciliat en PR petites, tests passades i CI executable al SHA final; (b) control de components compartits/altres UC; (c) preflight BD+menú `ALREADY_PRESENT` amb `bridge.ok=true` en `intranet-pre`; (d) E2E read-only i gestor sintètic `ASSIGN → ADD_EVIDENCE → RESOLVE` en `pay-pre`; (e) JSON d'evidències reals amb host/entorn/revisió/frescor correctes i `uc-008-closure-validation.json` amb `ok=true`; (f) revisió final de fitxa i UML contra el **nou** SHA. **NO-GO per a producció en aquesta auditoria.**

**Nota de criteri documental:** l'encàrrec repetia `documentacio/04-casos-us/UC-001/`, però aquesta és la UC-008. S'ha utilitzat la carpeta correcta `UC-008/`, sense tocar `UC-001/`.
