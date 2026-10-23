# UC-008 — Consolidació selectiva d'auditoria i regressions a la integradora (21/10/2026)

**Tall de partida de #1176:** `7ff747e81ec371056c6756fc28faa5a1a0cab986`. Font externa independent **#1204**: `d7ee05bec391d16e5b0b8567e6e0bdbbe676bb07`. Destinació: la mateixa branca `integration/uc008-uc081-selective-20261018`; aquesta nota i els quatre fitxers de #1204 **no canvien cap endpoint, repositori, lifecycle, migració ni notificació**.

## Promoció selectiva publicada, verificada per blob

| Ruta nova a #1176 | SHA blob Git comprovat | Font #1204 |
| --- | --- | --- |
| `sif/tests/run-uc008-main-boundary-audit.cjs` | `018da4674985d764d3bc9d58cd23d3ac9277ee3d` | fitxer exacte |
| `sif/tests/test-uc008-main-boundary-audit.cjs` | `8ddd107b2a76a042eea63f24fd63156a222d6757` | fitxer exacte |
| `.github/workflows/uc008-main-audit.yml` | `e69a8c293deb0c09d0f1b4e9a6397e518e0c919a` | fitxer exacte |
| `documentacio/04-casos-us/UC-008/20-auditoria-main-candidatures-i-gates-2026-10-21.md` | `9e58059989ac6b48e64ac942b11797f11557035d` | fitxer exacte |

Cap canvi al codi font de #920/#864/#1159/#1023/#1193. #1204 és la procedència complementària; **només la branca #1176 ha rebut aquests quatre fitxers, no main**. No hi ha hagut merge ni cherry-pick general de branques divergides.

## Evidència reproduïda sobre els blobs actuals de #1176

S'han carregat les fonts de GitHub de la branca i s'han executat els cinc runners JS de la **mateixa branca** en V8 amb dobles de Node builtins, DOM, `fetch`, `sessionStorage`, `crypto` i cicle de tasques. No s'ha manipulat el codi de l'aplicació ni els assertions; per al runner complet del navegador s'ha simulat correctament `setImmediate` deixant completar les microtasques entre esdeveniments. Un intent inicial amb el mock temporal massa simplificat va produir 55 fallades del *harness*, no del panell; el segon intent amb les microtasques reals reproduïdes ha acabat net.

| Runner versionat | SHA font de la prova | Execució V8 |
| --- | --- | --- |
| `run-uc008-panel-mutations.cjs` | `a544feb6a9f403ce052afd18136999f3db2676aa` | **60 PASS / 0 FAIL** |
| `run-uc008-pending-recovery.cjs` | `49d5d18eec9088dc94e1ca235bdf3d4e13b0220f` | **39 PASS / 0 FAIL** |
| `run-uc008-journal-receipt.cjs` | `736dab9190b522dbe8c734955eaae8cff3253a00` | **13 PASS / 0 FAIL** |
| `run-uc008-previous-session-refresh.cjs` | `54c001f07507426b25fc38c56e4919d19d931608` | **11 PASS / 0 FAIL** |
| `run-uc008-logout-contract.cjs` | `ae01df60af682a52e5ec7fda8801c4c391a5fd0a` | **9 PASS / 0 FAIL** |

Total: **132 PASS / 0 FAIL** en simulació V8. El JS productiu exactament executat és `sif/public/sif/incidencies/app.js`, blob `38e0e75434fab90cde66cf07630830478a84a9ad`; el runner de pending també llegeix `sif/public/sif/incidencies/index.php`, blob `8bb4efcb99079fb9d1d89f2177d4da9e3719a74d`. No és execució nativa Node CLI ni navegador HTTP real i no pot establir garanties de MySQL, sessions, TLS o persistència interdispositiu.

Comprovació addicional dirigida del nou auditor sobre els fitxers de la candidata #1176: **12/12 comprovacions de marcadors estàtics**, i els **4/4 SHA blob exactes** de les fonts històriques `codi-drive`. Les peces pendents de main que ja existeixen a #1176 es compten com a presents **en candidata**, no com a integrades a main.

## Límit funcional que impedeix declarar UC-008 acabada

La recuperació `IncidentOperationRecovery` de #1176 només pot confirmar un journal si coneix la `IDEMPOTENCY_KEY` exacta (actor, comanda, correlació i incidència). La marca de `sessionStorage` no sobreviu al canvi de pestanya/dispositiu o esborrat. **No existeix encara un registre durable previ al POST** al servidor. No s'introdueix una taula, regla fiscal ni política de retry sense decisió documentada. S'ha de resoldre explícitament el contracte de custòdia actor-bound i transaccions si es pretén GO.

El projector #819 encara té identitats històriques conflictives, el preflight #1193 només coordina els runners que obeeixen el mateix lock, i els permisos/menú PRE no estan verificats. Les proves obligatòries PHP/MySQL 8 (dues connexions, replay, col·lacions, locks, rollback), HTTP/sessió/HMAC/CSRF, navegador, menús i dades de PRE continuen **NO EXECUTADES** en aquesta continuació. Els runs d'Actions amb `steps=null` no demostren tests executats.

**Estat:** CODI i regressions de la composició actual PUBLICATS A BRANCA, proves estàtiques/JS SIMULADES PASS, acceptació d'entorn i arquitectura de recuperació PENDENTS. #1176 **DRAFT / NO-GO de UC-008**, sense merge, FTP, migracions aplicades, escriptura de BD, flag, AEAT ni desplegament. Es conserven íntegres els dossiers històrics i referències SUPERADA PARCIALMENT.
