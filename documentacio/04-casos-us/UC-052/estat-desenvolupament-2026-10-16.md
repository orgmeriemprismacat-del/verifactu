> **ACTUALITZACIÓ PER AUDITORIA INDEPENDENT sobre `main@d86dbe48` (16/10/2026):** [nou dossier, SHA i evidències](auditoria-complementaria-main-d86dbe-2026-10-16.md). El recorregut base continua implementat només en #919/#976/#994 (NO a main). L'inspector #919 s'ha ampliat per advertir de leases `PROCESSING` antics, i el test read-only de release detecta **dues CLI absents del manifest de #976** (nou bloqueig de composició). 20 PASS del runner exacte ampliat, 10 PASS de prova local alternativa i 2 controls sintètics PASS d'aquest lot, no equiparables als 87 PASS històrics descrits a continuació. La proposta d'acció manual sobre INCIDENT roman pendent de decisió. **SUPERADA PARCIALMENT** la conclusió prèvia «no hi ha cap altre pendent de codi», quant a composició del paquet i observabilitat operativa; NO GO. Les captures i evidències antigues es conserven intactes.

# UC-052 — estat de desenvolupament del recorregut base, 16/10/2026

## Resultat i límit
**DESENVOLUPAMENT DEL RECORREGUT BASE IMPLEMENTAT EN CANDIDATES. PENDENT INTEGRACIÓ A MAIN.**
No s'ha identificat cap altre buit de codi propi després de resoldre C01/C02/C03 i de contrastar la frontera terminal de #994. No es declara UC acabada a main, E2E superada ni explotació autoritzada.

Autorització: continuacions expresses de Meriem per acabar d'implementar UC-052. Es preserva la prohibició de merge, FTP, desplegament, migracions i flags reals. Decisions consultades: AGENTS, registre canònic, DEC-GOV-2026-10-11-01 i contracte asíncron Redsys del 19/06; cap nova regla fiscal/comercial o permís de replay.

## SHA, propietat i punts de consolidació
Main reconsultat: `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`.

| Tram | Implementació real | Estat |
|---|---|---|
| Callback signat, custòdia, enqueue únic i REVIEW | Main; rutes/blobs al dossier de reauditoria | Integrat; no es reescriu |
| Claim, lock per ordre, fencing, backoff, incident+journal | Main; correcció terminal addicional #994 | Core main + dependència candidata |
| Health, inspecció exacta d'ordre i preflight | #919, tall anterior `29b989ccc7ea2084a5a34fed02bbfdbaf207c914` | C01/C03 resolts i provats en branca |
| Frontera d'error CLI, parser abans d'arrencada i wiring GRUP preservat | #976, commit `b10b22b6b40cc185760ac214c1a9b15a5d0c6bb0` | C02 resolt directament al propietari |
| Normalització de status fiscal abans de PROCESSED | #994, runtime provat a `c29095f811817ed5921eeee211eb4f5f0a09a8c2`; head reconsultat `8a490c8e3e452db1742441c437ba773bae659e06` | Implementat en branca; delta nou només docs/test de release, cap runtime canviat |

**No competència:** no es copia process-redsys-callback-queue.php a #919. La correcció s'ha fet dins la candidata unificada #976, que ja és propietària del script. Es preserven els orígens de #882 i el seu head, però no s'ha de promocionar aquella versió antiga com a segona candidata del mateix fitxer.
[Dossier i regressió C02 a #976](https://github.com/orgmeriemprismacat-del/verifactu/blob/b10b22b6b40cc185760ac214c1a9b15a5d0c6bb0/documentacio/04-casos-us/UC-016/16-worker-cli-error-boundary-uc052-2026-10-16.md).

## Què s'ha completat
1. Consulta operativa privada per DS_ORDER exacte, preparada i limitada, sense snapshots, errors crus ni identitat del worker.
2. Health i preflight read-only amb errors d'arrencada/configuració sanititzats, mantenint SQL i semàntica.
3. CLI de processament: arguments invàlids rebutjats abans d'autoload/config; bootstrap/config/connexions/runtime dins try; error constant `REDSYS_CALLBACK_QUEUE_PROCESSING_FAILED`, exit 1. Guard productiu abans de connexions, wiring i classifier preservats.
4. Dependència terminal #994 contrastada: el status fiscal és fiscal_status i el resultat es valida amb el mateix classificador abans de persistir PROCESSED. Recuperació/rollback/incidència reexecutats amb les classes originals d'aquella candidata.

L'error d'un lot no prova que cap job anterior hagi fet commit. Inspeccionar i recuperar per la via idempotent, mai repetir cobrament bancari per un error genèric. PROCESSED no garanteix PDF READY, AEAT ACCEPTED o correu lliurat; aquestes són dependències de cada venda.

## Evidència executada ara
PHP 8.3.6; fitxers exactes i hashes Git verificats contra GitHub.

| Prova | Font | PASS / FAIL |
|---|---|---|
| Health CLI | #919 | 20 / 0 |
| Inspect CLI | #919 | 20 / 0 |
| Errors health/inspect/preflight | #919 | 8 / 0 |
| Ingress/reaper i claim | Main, PDO simulat | 8 / 0 |
| CLI worker, errors i guard productiu | #976 corregida | 12 / 0 |
| Recuperació/terminal/journal | #994, classes originals i PDO simulat | 19 / 0 |
| **Total local** | Fonts separades, no E2E integrat | **87 / 0** |

C02 abans de corregir: **1 PASS / 11 FAIL** sobre blob `17cc36476afbdb97685502893b78b419cbc07ad3`. Després: 12/0 sobre `8d05b39845751d936058ed3b21fbce33f5613c08`; runner `c4d708b575a68da6143073b52dfab89776167e85`.
La primera preparació parcial del runner de #994 faltava PayloadIdempotencyValidator i la seva interfície: 6 PASS/13 errors de càrrega locals; s'han incorporat les dependències originals, sense modificar-les, i el runner complet passa 19/0. No era un defecte reproduït del producte.
Els 16 blobs de fonts/runner #994 s'han verificat exactes. No se sumen els 109 PASS històrics de la seva PR. Dos lint dels nous fitxers C02 PASS i estructura YAML del workflow #976 PASS; els lint anteriors es conserven al seu tall.

## Què queda després del desenvolupament
- **Integració:** #919 + modificació del script a #976 + contracte terminal #994 han de ser incorporats a main amb autorització expressa i conservant els seus propietaris. No s'ha fet merge ni rebase en aquesta continuació.
- **Verificació d'entorn ajornada / NO EXECUTAT:** MySQL8 descartable, dues connexions/workers reals, crash postcommit real, HTTP/Redsys sandbox, hosting, SMTP, PDF/QR, AEAT i CI remota. No s'atribueix PASS a un workflow sense passos/logs.
- **Configuració/dades:** verificar parelles de BD i credencials per entorn, merchant/terminal/keys, esquema ja aplicat i supervisió/cron, sense reaplicar migracions per inferència.
- **Extensió pendent de decisió:** replay manual d'INCIDENT no té contracte aprovat d'actor/evidència/locks/CAS/efectes/journal. No es desenvolupa ni es declara executable per existir una incidència resolta. La base revalidada d'UC-052 és cua/retry/locks/incidència/consulta, no un nou botó de reencuat.
- **Altres UC:** fiscalitat i elegibilitat de cada variant, projecció acadèmica, retorn, documents i notificacions mantenen els seus dossiers i gates. Aquest estat no les certifica.

**SUPERADA PARCIALMENT PER aquesta implementació:** C02 com a falta de desenvolupament pròpia als dossiers anteriors d'UC-052. Continua sent dependència d'INTEGRACIÓ. C01/C03 ja estaven resolts; es conserva tota l'evidència FAIL històrica i el salt de 56→68→87 comprovacions, sense convertir-la en PASS d'un únic desplegament.
