# UC-116 · Tall postmerge, fonts i cobertura de consulta (17/10/2026)

**Baseline verificada per GitHub:** `main@5e201bf307a53944bf8139250bd1d4f06792aa26`. `AGENTS.md`, registre de decisions, protocol, dossier 17/18, codi canònic i referències històriques consultats. **No** és inspecció de hosting, de dades reals ni una nova autorització de release.

**Fusió existent:** [#1117](https://github.com/orgmeriemprismacat-del/verifactu/pull/1117), `merged=true`, merge SHA `5e201bf307a53944bf8139250bd1d4f06792aa26`. La composició SELECTIVA del nucli UC-116 ja és a `main`; no s'han de tornar a fusionar les PR font apilades #950/#958/#972/#1029/#1049/#1075/#1098/#1114 com si fossin delta pendent. La [#1118](https://github.com/orgmeriemprismacat-del/verifactu/pull/1118) era una correcció posterior en branca en el tall inicial; **ara està fusionada a `main`**, merge `5995d68476e151098c13d90f8e215aa3d5812d1d`. Això no equival a proves de navegador/entorn.

## Contracte vigent i fronteres

- Descomptes documentals **TIPUS_DESC 5–8**: l'alumne aporta un document a WEB; la confirmació UC-107 V2 associa el `requestToken`, `ID_INSC` i `IDPAG` originals. `web/ajax/uc116-submeter-justificant.php` revalida recepció COMMITTED, categoria, no cobrament/factura i contingut màxim 2 MiB; envia al SIF per HMAC, sense URL de fitxer públic ni SMTP.
- `sif/public/api/discount-evidence/enrollment.php` i `manage.php` + serveis SIF creen expedient non-billable, grants per expedient, custòdia de bytes, versió/hash i decisió **manual** de Secretaria. Denegar no crea factura ni cobra; el projector WEB proposa Alumne PrisMa si hi ha dret, i si no tarifa ordinària, amb consentiment d'acceptació separat. El cobrament exigeix la procedència documental revalidada als guards de checkout.
- Errors i recuperació: falla d'upload després de COMMITTED = **matrícula existent, prova no confirmada**; no iniciar una matrícula fictícia. `REVIEW/PENDING_PROJECTION` és feina durable, no preu aplicat. Replays d'acceptació/decisió exigeixen mateix vincle; SMTP `SENDING` ambigu no es reintenta a cegues. Purga usa dry-run per defecte, journal/holds i comprovacions físiques posteriors.
- Gestió i Facturació poden **consultar metadades del descompte** a Consulta alumne; Secretaria conserva el circuit independent READ/DECIDE de bytes. Font de rols `intranet.usuaris.ROLS` ↔ `intranet.rols(ID,ROL)`, revalidada a la sessió. Els històrics 5–8 es llegeixen del WEB sense generar `UC116_DOC` ni autoritzar pagament. [Decisió aprovada](../../../00-control/01-governanca/DEC-UC116-CONSULTA-HISTORIC-DESCOMPTES-2026-10-17.md).

## Inventari selectiu i estat real al baseline

| Font/destí | Estat i evidència |
| --- | --- |
| `web/js1619773569/mostrarInscripcions.min.js` | **ADAPTAT a main**, blob `a872576c10a64c03f669c114e7a357172021583b`; preserva UC020/107 i el mòdul privat. L'allowlist MIME pre-alta és propietat de **#1118**, blob candidat `3307e2969fadf30e960c036af24ce7ac2dadb71e`: **JA PROMOCIONAT A `main` VIA #1118**, sense copiar el fitxer des d'una altra PR. |
| `web/ajax/uc116-submeter-justificant.php` | **JA CONSOLIDAT**, blob `a3b772475bb7fa6b3c97ce73097ed960439a5fce`. El PHP torna a comprovar MIME amb `finfo`: `file.type` del navegador mai és autoritat. |
| `web/ajax/enviarImatgeCarnetInscripcio.php` | **SUBSTITUÏT** al canònic per 503 abans de tocar bytes/SMTP, blob `4adbff4445cc6aef66feeb59d02d67e2916835a1`. No recuperar la ruta antiga d'`original/` o `codi-drive/`. |
| `web/ajax/enviarInscripcio.php` | **ADAPTACIÓ COMPARTIDA JA A MAIN**, blob `1268f890a1018eb9e694fc6420eb4a186c57c9d9`; UC107/UC020 tenen propietaris propis. Cap reescriptura competidora. |
| `intranet/UC116DiscountSummaryAccess.php`, `UC116DiscountSummaryReader.php`, `UC116DiscountSummary.php` | **JA CONSOLIDATS**: rols i sessió revalidats; lectura per ID i històric del WEB, no certificació de custòdia SIF. Blobs `fa50b293`, `61d87032`, `1defbcef`. |
| `intranet/alumnes-validar-descomptes.php` i `alumnes-descomptes-historics.php` | **JA ADAPTATS**: llistat històric read-only 5–8 independent del circuit UC019. No elevar `VALID_DESC` històric a dret a cobrar. |
| `intranet/alumnes-mostrar-alumne.php` | **PARCIAL A NIVELL CANAL**, blob `f6d71bef7054793722997ae456f9db0134ab026c`: la consulta directa UC116 per ID usa el nou API, però el cercador/modal/editor general reclama dependències no consolidades. |
| `intranet/js/general_v5.js`, `intranet/js/alumnes-mostrar-alumne.js`, `intranet/ajax/alumnes/mostraModalConsultaInformacio.php` | **ABSENTS del destí canònic** en inspecció directa de `main`. El JS de referència `codi-drive/intranet-actual/js/alumnes-mostrar-alumne.js` (blob `e2c11a4d...`) fa el POST al modal antic, però també està acoblat a mutadors obsolets. **PENDENT DE PROMOCIÓ SELECTIVA PEL FRONT INTRANET**, mai còpia en bloc. |
| `sif/config/pay-domain-deployment.json` | **JA CONSOLIDAT**, blob `63ceaac7b7af98a474d58a39c9fb898f425a3ed4`: 956 SIF, 124 WEB principals, 673 WEB runtime. No equival a paquet desplegat ni garanteix els assets Intranet. |
| Migracions SQL SIF/WEB, grants i dades | **PREPARATS / NO APLICATS**. `inscripcions` ha de ser InnoDB perquè el stager revalida locks. No activar cap transacció contra MyISAM ni migrar sense ordre expressa. |

### Defecte del consumidor compartit (sense PR competidora)

`intranet/alumnes-mostrar-alumne.php` inclou els dos scripts absents i remet, indirectament, a un endpoint de modal absent. Cal migrar **cercador, rehidratació del modal i editor legítim**, junt amb la sessió i scripts opcionals d'altres UC. Prova final requerida: usuari autoritzat a Consulta alumne, cercar matrícula, obrir fitxa/modal, veure categoria i estat UC116, sense llegir bytes ni habilitar mutadors GET retirats; usuari sense rol UC116 no en veu les metadades. La **consulta directa UC116 per ID**, ja integrada, continua sent el fallback funcional segur mentre el canal general és parcial. Propietat: fronts Intranet/Consulta alumne, no duplicar aquí.

### Operativa deliberadament no habilitada

`intranet/UC116SecretaryAccess.php` restringeix Secretaria a DEV i flag explícit; `sif/scripts/purge-discount-evidence.php` barra PROD. `intranet/InvoiceReadDatabaseConnection.php` restringeix el lector actual a development/test. No són motius per obrir flags: són límits de release. El venciment de tres mesos quan el dia no existeix al mes de destí manté `DELETE_AFTER=NULL` i bloqueja la purga fins a criteri formal sobre final de mes. No es formula cap decisió nova sobre excepcions.

## Evidència de la present revisió

- **PASS — inspecció estàtica:** `main` i merge #1117, SHA dels fitxers especificats, existència de paths canònics, diferències amb els consumidors `original/`/`codi-drive/`, manifest i dependència #1118.
- **Codi de prova nou, però NO EXECUTAT:** `intranet/tests/uc116-discount-summary-pure.php` prepara regressions sintètiques de tipus 5–8, estat històric, no autorització de pagament, dades no classificades i errors d'ID. El fitxer no confereix un PASS fins que la campanya acordada l'executi.
- **NO EXECUTAT, per ajornament exprés:** PHP lint i suites, Actions, MySQL real/ACID, HTTP/HMAC, navegador/cercador/modal, rol/sessió amb comptes reals, Redsys, SMTP, restauració/retenció i E2E DEV/PRE/PROD. No declarar cap `FAIL` de proves que no s'han fet.
- **Sense accions sobre entorn:** no merge, FTP, deploy, DDL, dades reals, secrets, flag, grant real, cron, ni alteració de `original/` o `codi-drive/`.

**Conclusió (posterior a #1118):** `NUCLI UC116 I PREFLIGHT MIME INTEGRATS EN MAIN / CONSULTA ALUMNE GENERAL PARCIAL / PROVES I OPERACIÓ PENDENTS`. La documentació històrica del README queda preservada, marcada explícitament com a fotografia superada pel tall postmerge.
