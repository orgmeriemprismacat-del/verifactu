# UC-003 — Classificador de terminal: estats textuals estrictes (16/10/2026)

**Auditoria nova acotada**, sense considerar validacions antigues com a PASS actual. **Base immutable:** `main@d86dbe48e24dc3156296b071f99cc0354ad4f418`. AGENTS.md, protocol `DEC-GOV-2026-10-11-01`, registre canònic, decisions `DEC-FRAC-2026-10-11-01..06`, dossier UC-003 i PR #600/#602/#898/#901/#966/#994/#976/#902/#860 contrastats. No s'aprova cap nova regla comercial o fiscal: és un reforç del contracte terminal existent.

## Defecte propi, reproducció i resolució

El classificador integrat `sif/src/Service/RedsysWorkerResultClassifier.php` (blob inicial `925dee3e61c29d1b0be06280ae6da338add6d783`) convertia qualsevol `status` no nul amb `(string)`. Això té dues conseqüències observables amb `ok===true` i dos UUIDs vàlids:

- `status=false` es converteix en `''` i retorna **PROCESSED**, en lloc de rebutjar un tipus invàlid. La reproducció negativa amb PHP 8.4.24 retorna `false: ACCEPTED: PROCESSED`.
- `status=[]` o una matriu de projecció fiscal genera un warning de conversió abans de rebutjar-se; objectes no convertibles provoquen un Error en lloc de l'excepció de contracte. Un consumidor que capturi només `UnexpectedValueException` no obté una fallada previsible.

**Canvi de codi:** el classificador accepta només `status` nul/absent o `string`; els tipus no textuals es rebutgen amb `UnexpectedValueException` abans del cast. Es preserven el tractament ja existent de `PROCESSED`, `RETRY`, `INCIDENT`, l'espaiat textual històric, `ok` i els UUIDs exigits. No es canvien la cua, les factures ni el processador.

La **PR #994** (`8a490c8e3e452db1742441c437ba773bae659e06`, oberta i no fusionada al tall) normalitza al *worker* les projeccions fiscals de `status` abans de marcar PROCESSED. És una correcció diferent i imprescindible per evitar el PROCESSED persistent amb sortida CLI errònia: **aquest canvi defensiu al classificador NO la substitueix**. El classificador continua exigint que el worker li passi un terminal ja normalitzat. No s'han editat els fitxers de #994.

## Recorregut i frontera

`POST /api/redsys/callback.php` → validador de signatura i journal signat → `RedsysCallbackService` → notificació i `redsys_callback_queue` → claim / lock per `DS_ORDER` → `RedsysCallbackWorker` → dispatcher i handler fiscal → `RedsysLegacySyncingProcessor` (projecció i outbox postcommit) → terminal amb fencing → `process-redsys-callback-queue.php` → `RedsysWorkerResultClassifier` per comptabilitzar l'estat CLI.

- Error de signatura/correlació: no s'ha de liquidar HTTP. ERROR/REVIEW i evidència tenen contractes propis; no es modifiquen.
- Claim caducat o robat: fencing `LOCKED_BY + ATTEMPTS`; els locks i el reaper resten íntegrament en #898/#602 i codi integrat.
- Error tècnic: RETRY 1/5/15/60 min; error funcional 409/422 o intents esgotats: INCIDENT i journal. Cap camí d'aquest canvi fa reencua manual ni duplica un cobrament postcommit.
- Classificació terminal: el CLI només pot comptar `PROCESSED` amb resultat complet i tipus vàlid. **En el main inicial el worker encara pot persistir PROCESSED abans de descobrir un `status` fiscal no textual al CLI; depèn de #994.** No declarar aquest problema resolt només pel classificador.
- Els documents PDF/QR, AEAT, missatges SMTP, `WEB.fact_rels` i retorn navegador són consumidors separats. Cap `PROCESSED` n'acredita l'entrega.

## Inventari de procedència (SHA de blob al tall)

| Ruta | Blob de la base / sortida | Classificació |
| --- | --- | --- |
| `sif/src/Service/RedsysWorkerResultClassifier.php` | `925dee3e6` → `05e865b0` | **Adaptat en aquesta branca**, no a main |
| `sif/tests/run-uc003-result-classifier.php` | `93bd99e1` → `c4cf0022` | **Adaptat**: conserva 12 proves i n'afegeix 5 (nul, fals, array buit, matriu fiscal i objecte), escalant warnings |
| `sif/src/Service/RedsysCallbackWorker.php` | `3758593ff86ec2f136b22ac6612fe9a832befc94` | **Pendent de promoció #994** per normalització abans del terminal; no editat aquí |
| `sif/public/api/redsys/callback.php` | `15bf0259ffab16f13c4c5ee31626a3db17a25e14` | **Ja consolidat** |
| `sif/src/Service/RedsysCallbackService.php` | `fbbbe4430615c08f9d7e659bae877c82e54a1221` | **Ja consolidat** |
| `sif/src/Repository/RedsysCallbackQueueRepository.php` | `c5fcbe6c8b15fb655657b7e10940fb39a41be920` | **Ja consolidat**, executori MySQL no verificat |
| `sif/src/Service/RedsysLegacySyncingProcessor.php` | `9465957d4b90405398ce73223e9e507bd584b639` | **Ja consolidat** per aquest perímetre |
| `sif/scripts/process-redsys-callback-queue.php` | `17cc36476afbdb97685502893b78b419cbc07ad3` | **Ja consolidat**; adaptacions de CLI reservades a #976 |
| `web/realitzaPagamentAutomatic.php` | `25dec43354acb7d369650c93e8800129b2ee87d4` | **Adaptat** canònic, conserva via legacy sota gates, no és cutover desplegat |
| `codi-drive/web-actual/realitzaPagamentAutomatic.php` | `ac648c72925675afa451a1c80a940a9ce0329171` | **Substituït** per al circuit SIF; no promocionar els INSERT fiscals llegats |
| `original/web/realitzaPagamentAutomatic.php` | `16400aaf2cd450391629a27af55cbbd1011a5bed` | **Històric immutable**, no copiar, no reproduir secrets |
| `sif/config/pay-domain-deployment.json` | `c1d4e4d2e8cdb4696edaf2f9117a37e2e5d70082` | **Pendent d'adaptació al front propietari** #976/#902 i builder #860 |

La diferència de les còpies `codi-drive/` no és defecte del canònic: els guards, la separació WEB/PAY i les vies fiscals retirades tenen prioritat. Les dependències transitives i els entorns de les variants no inspeccionats íntegrament són **PENDENT DE DETERMINAR**, no absents.

## Evidència executada i límits

**PHP 8.4.24 CLI**, fonts reproduïdes byte a byte amb blob Git inicial idèntic a `925dee3e6` i `93bd99e1`, i blob candidat coincident amb `05e865b0` i `c4cf0022`. Només fitxers PHP de classificador/runner; sense connexions, secrets, BD ni simulacions econòmiques.

| Comprovació | Resultat |
| --- | --- |
| Runner original al blob de main | **PASS 12 / FAIL 0** (cobertura anterior, insuficient) |
| Runner ampliat contra el classificador de main, control negatiu | **PASS 13 / FAIL 4**, exit 1; defecte reproduït |
| Runner ampliat contra el classificador corregit | **PASS 17 / FAIL 0**, exit 0 |
| `php -l` classe i runner corregits | **PASS 2 / FAIL 0** |
| MySQL, dues connexions, HTTP/Redsys, settlement fiscal, PDF/QR, AEAT, SMTP, hosting i cron | **NO EXECUTAT**, ajornat; no fer connexions ni migracions |

Ordre de reproducció segura: `php sif/tests/run-uc003-result-classifier.php`; aquest runner no carrega configuració ni obre BD. El control negatiu es va fer en un directori de treball efímer aïllat, no contra `main` escrit ni contra un entorn.

## Dependències que impedeixen completar/autoritzar tota la UC

1. **#994** ha d'integrar-se, després de reconciliar-se amb main (102 commits de retard respecte del tall). No duplicar `RedsysCallbackWorker.php`, runners ni els dossiers 17–19.
2. El manifest PAY al tall no declara `src/Service/RedsysWorkerResultClassifier.php`, `src/Service/WebInvoiceRelationOutbox.php` ni `src/Service/WebInvoiceRelationWriter.php`. El builder aborta el paquet incomplet. **Reserva #976/#902/#860**; prova acotada `php sif/tests/run-uc003-release-manifest-contract.php` publicada en #994, FAIL als manifests observats. No editar manifest des d'aquesta branca.
3. **#966** és certificació documental en branca: reconciliar el text posteriorment sense declarar-lo integrat ni superar el dossier històric silenciosament. Les lectures del 09/10 que indiquen absència del fencing queden **SUPERADES PER** la integració #602 i la revalidació del 15/10; es conserva l'històric.
4. Cal comprovar la configuració real PAY/SIF, selectors de gateway i cutover, `redsys_callback_queue`/intents/journal, cron/worker, evidències de replay i autorització fiscal de les variants. **No s'ha comprovat ni activat cap flag.**

**Estat final d'aquest lot:** correcció executable i proves locals publicables, **no fusionada**, sense GO de UC-003, PRE ni PROD. Cap merge, FTP, desplegament, DDL, migració, canvi d'entorn, enviament de correu ni activació.
