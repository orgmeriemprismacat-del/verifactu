# UC-116 — barrera estàtica de cutover WEB/INTRANET (lot de coordinació)

**Data:** 17/10/2026. **Baseline main fixa:** `eedccad53b4b5a67bbdd7dc786590c71ec746fcd`.
**Estat:** prova de contracte implementada en aquesta PR, sense merge. UC-116 **PARCIAL / NO-GO**.
No s'ha modificat `original/`, `codi-drive/`, ni els fitxers propietat de les PR obertes; no s'ha executat cap migració, desplegament, FTP, cron, SMTP, flag ni acció amb dades personals.

## Fonts i criteri de vigència

Consultats `AGENTS.md`, els README de projecte/canals, el registre i protocol de decisions, la fitxa UC-116 v2.2 (`documentacio-pendent-validacio/06-fitxes-funcionals/uc-116.md`, blob `e4eb68a90be247b28f7b685fa12cc44a227b6c1d`) i els dossiers #958/#972/#1029/#1035/#1049/#1074/#1075/#1086. Les DEC116-01…05 són decisions històriques de la fitxa; **no** són una aprovació nova per aquesta PR. Continua pendent traslladar-les/reconciliar-les al registre canònic sense perdre ni modificar l'històric. Especialment: Secretaria decideix manualment, rol per acció/expedient, no cobrar pendent i mateixa matrícula amb oferta AP/ordinària després de denegació. Retenció de tres mesos/final de mes, prova mínima per categoria i distribució concreta de permisos segueixen pendents de ratificació.

La recuperació V2 UC-107 ja és a `main` (#1034); l'adaptació posterior UC-116 viu a #1086 i exigeix validació operativa. No interpretar un token V2 o una prova sintètica com a acreditació d'identitat o dret de document.

## Traça comprovada i propietat de canvis

| Fitxer / circuit | SHA font o PR propietària | Estat davant main i acció |
|---|---|---|
| `web/ajax/enviarImatgeCarnetInscripcio.php` | `main` = `codi-drive/web-actual` blob `b1c2be26bb29287150cf044099267afdf32cf630`; `original` `48c6962d2b6a5b1c4b0843288408276af118c838` | **Pendent de promoció/retirada.** `main` encara fa `move_uploaded_file` a `carnets/` i construeix URL pública; #950 té stub 503 blob `4adbff4445cc6aef66feeb59d02d67e2916835a1`. No copiar origen ni crear fix competidor. |
| `web/js1619773569/mostrarInscripcions.min.js` | main blob `feb655868026c16d1d29bd3666fc05ff3e924fd9`; #950 blob `9f4709a1cdd5094029969fde0f50fbd06f30498b` | **Pendent de reconciliació #950.** Main conserva contracte UC107 V2 però crida endpoint públic a la línia ~2391; #950 el retira amb un JS que conserva l'alta antiga per GET/confirmació no-V2. Cal integrar selectivament amb `main` actual i connectar adaptador `submitDocumentaryEvidence` de #1049/#1075 després de COMMITTED; no substituir whole-file. |
| `web/inc/JasomNovicePaymentGate.php` i `sif/src/Service/RedsysCoursePaymentIntentService.php` | main i HEAD #996 coincideixen: blobs `8375e7e815315ef9458c09de512f4141af242c64` i `debecacd26c09614a96fe161a466c3406722da5b` | **Ja consolidats en main a la fotografia revisada** pel que fa a aquests dos blobs, independentment que #996 continuï oberta; això **no acredita** tot el circuit ni E2E. |
| Nou upload autenticat WEB→PAY, proveïment i worker comercial | #1035 (productor alternatiu) / #1049 (projecció + client) | **En branques, requerint reconciliació.** No publicar dos productors que creen el mateix cas amb contractes i noms diferents. |
| Custòdia privada/revisió/purga | #958 → #972; inspecció orfes #1029 | **En branques**; no aprovar descàrrega o supressió física basant-se en una classe o un runner sintètic. |
| Secretaria i missatges genèrics | #1075 | **En branca**: pàgina independent, grants per acció, cues; falta comprovació de configuració real i dades. |
| Acceptació d'oferta i recuperació d'accés UC107 | #1074 → #1075 → #1086 | **En branques**; no cobrar automàticament ni reemetre tokens fora d'UC107. |
| Manifest PAY SIF | #1060; barrera complementària #1086 | **Propietat aliena.** `Uc116ReleaseManifestGuard` verifica 35 paths SIF; aquesta PR no duplica ni modifica el manifest. |

## Nova barrera executable, independent de les PR propietàries

`web/scripts/check-uc116-channel-cutover.cjs` consulta **només fitxers locals**, no fa xarxa ni cap mutació. Retorna JSON amb `ok`, nombre de paths i codis d'error; no imprimeix contingut de fitxers, tokens ni noms de persones. **No autoritza cap deploy**, només pot impedir declarar el contracte de tall com a preparat si falta algun dels elements principals.

Comprovacions específiques: ruta pública retirada amb 503 sense storage/SMTP, `.htaccess` de `carnets` denegat, alta WEB encara V2 i sense crida a l'upload públic, adaptador UC116 connectat nominalment al JS, endpoint privat vinculat a UC107 i client PAY, pàgina d'acceptació, pàgina/API de Secretaria i absència d'URL directa pública als seus dos fitxers. La comprovació nominal de cadenes **no demostra la semàntica ni execució real** del wiring.

```bash
node web/scripts/check-uc116-channel-cutover.cjs
node web/tests/uc116_channel_cutover_contract.test.cjs
```

Codis de sortida: **0** = contracte estàtic satisfet; **1** = almenys una mancança; **2** = error de lectura; **64** = ús incorrecte. Un 0 no prova autorització, HTTPS, MySQL, permisos, bytes, SMTP ni E2E. Complementar-lo amb la barrera PAY de #1086 i els tests específics dels propietaris.

## Proves i limitacions d'aquest lot

- **PASS 18/18:** runner Node amb 18 assertions sintètiques, inclosa retirada pública, configuració Apache, persistència de V2, wiring, autoritat del backend i rutes de Secretaria.
- **PASS:** `node --check` dels dos fitxers; cap llibreria npm externa.
- **Revisió estàtica real de GitHub:** `main` falla materialment pels punts anteriors (ruta pública i crida JS) i manca encara dels mòduls nous que existeixen només en branques. La PR #950 soluciona una part però reintrodueix un flux de confirmació antic.
- **NO EXECUTAT:** runner complet contra un checkout íntegre del repositori privat; no s'ha clonat ni manipulat el repo local. Cap test de navegador, HMAC real, TLS, PDO/MySQL/ACID, SMTP, Redsys, retenció física/backup o E2E DEV/PRE/PROD. Proves d'entorn expressament ajornades.

## Contracte de recuperació i criteri de GO

1. Fracàs d'upload o transport HMAC: no presentar `PENDING_REVIEW` sense ACK durable; no crear còpia pública, factura o cobrament. Revisar retry/replay amb ID estable i `UUID_VALIDATION` per la PR propietària.
2. Denegació definitiva: cua de projecció comercial; WEB revalida AP/ordinari i mateixa matrícula; cal acceptació expressa de la nova oferta, sense inferir-la d'una URL o document. Fallades tècniques ≠ denegació.
3. Retenció/revocació: inspecció read-only de #1029; decisió explícita sobre final de mes, política de còpies i holds abans de purga. Cap esborrat en aquesta PR.
4. Release: reconciliar #950 amb main UC107 V2; escollir productor únic #1035/#1049; integrar el stack #958/#972/#1049/#1074/#1075/#1086 sense sobrescriure main; coordinar 35 paths PAY amb #1060; passar barreres i tests de cada propietari. Un merge, DDL o activació requereixen autorització expressa separada.

**SUPERADA PARCIALMENT:** els textos antics que diuen que els guards WEB/SIF de pagament són absents del `main` no són vigents per als dos blobs idèntics aquí citats. **NO SUPERADA** la constatació que l'upload públic encara existeix a `main` o que el circuit complet continua sense proves d'entorn i sense GO.
