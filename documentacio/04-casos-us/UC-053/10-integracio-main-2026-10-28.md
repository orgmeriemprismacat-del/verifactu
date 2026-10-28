# UC-053 · Integració i desenvolupament complet a main · 28/10/2026

**DESENVOLUPAMENT COMPLET A MAIN** del recorregut UC-053 revalidat al dossier 08.
La [PR #1393](https://github.com/orgmeriemprismacat-del/verifactu/pull/1393) es va
fusionar el 28/10/2026 a les 02:08:44 UTC, amb resultat GitHub `merged=true`.
No queda cap manca de codi propi ni d'integració identificada dins els 17 criteris.

## 1. Autorització i SHA efectius

La responsable va indicar expressament: «completa la implementacio fins a donar
el cas d'us com a DESENVOLUPAMENT COMPLET. SI JA ESTA COMPLET INTEGRA'L AMB EL MAIN».
La [DEC-UC053-INTEGRACIO-2026-10-28-01](../../../00-control/01-governanca/DEC-UC053-INTEGRACIO-2026-10-28-01.md)
es va publicar abans del merge, amb la superació limitada de la prohibició anterior.

| Tall | SHA fixat i significat |
| --- | --- |
| Codi desenvolupat i provat | `8c615767c5bd233db3850072ac8f6c1d7de2e90f` |
| Candidata amb addendum documental | `db4ada526632d659256eb7f1fcb69b6ec3f43a1d` |
| Main inicial de la revisió d'integració | `673c94ab332e6495ce823fa0c101b76b0896b46b` |
| Integració concurrent UC-031 | `ef345ce3bc0a1d329a9bc6b85d808d1dcbf14bcc` |
| Main final abans de fusionar UC-053 | `e1a7f3bd9f0777b942e5a7e2bafba02af0bb6c6b` |
| Candidata reconciliada i autoritzada | `d99dc07dea8b2815fb6b22dd5a2abd3097174caf` |
| **Merge UC-053 i main rellegit** | **`3fc0d618dd8d553dda7252dadea29c2206c19373`** |
| Arbre del merge | `21e09aa9bcea87a773b8043c95326b14406b8ae2`, idèntic a la candidata revisada |

Els pares del merge són `e1a7f3bd…` i `d99dc07d…`. GitHub confirma la PR tancada
i fusionada, i el ref main rellegit retorna el mateix SHA de merge. La fusió
s'ha fet pel mecanisme ordinari amb SHA esperat, sense modificar proteccions,
estats de CI o revisions. Aquest addendum només actualitza documentació i evidència.

## 2. Abast complet i recorregut integrat

La [traça detallada dels 17 criteris](08-desenvolupament-complet-candidata-2026-10-28.md)
continua vigent per al comportament. La revisió d'integració confirma els mateixos
blobs de codi, consumidors i dependències necessàries:

1. Comparació canònica d'un conjunt explícit d'1–500 matrícules, amb context,
   autorització, previsualització i causa immutable per item.
2. Contracte V3 amb resum UC-047 estructurat, pertinença provada per matrícula,
   pont WEB, relacions i detall econòmic. Notes històriques, esquema incomplet,
   fonts caigudes o prova ambigua no poden acreditar un MATCH.
3. Lectura, hashes i replays vàlids V2 conservats. No s'importa el ledger antic
   `LEGACY_IDENTITY` ni es migra el seu contingut.
4. Investigació HTTP/CLI i panell amb prova congelada i actual, historial,
   diagnòstics i hash esperat. La manca de font actual no elimina la prova congelada.
5. Recuperació elegible del resum mitjançant UC-047, reserva durable, writer
   separat, recuperació després d'efectes parcials i reverificació de la causa.
6. Derivació UC-081 amb incident, OPEN, rebut i terminal UC-086 atòmics;
   reintents ancorats al mateix actor, context, causa i incident íntegre.
7. UI amb ordre exacta conservada abans de mutar, recuperació de resposta perduda,
   invalidació de revisió en canviar la petició i confirmació per rebut coherent.

Les entrades integrades són `/sif/reconciliacio/`, `/sif/divergencies/`, la CLI
canònica `review-sif-legacy.php` i la CLI privada `review-legacy-divergence.php`.
La persistència reutilitza el ledger de conciliació, l'auditoria i les incidències
existents. No s'afegeix una migració ni un productor fiscal, monetari, AEAT,
PDF, correu o Moodle.

Les famílies econòmiques complexes i les causes amb prova insuficient mantenen
estat de revisió amb UC correctiva identificada. Derivar no resol la causa;
la resolució continua exigint verificació. El desenvolupament d'UC-053 no
certifica el desenvolupament o la validació fiscal de totes les UC propietàries.

## 3. Verificació estàtica de la integració

L'[evidència exacta](../../05-proves-i-evidencies/UC-053/2026-10-28-integracio-main/main-integration-verified.json)
fixa els resultats següents:

| Comprovació | Resultat |
| --- | --- |
| Arbre complet del merge contra candidata revisada | Idèntic; 0 diferències |
| Paths del lot publicat, inclosa l'autorització | 123/123 blobs esperats |
| Fitxers de codi/proves del manifest | 32/32 blobs esperats |
| Fonts transitives de runtime | 67/67 blobs esperats; 142 dependències de classes ja traçades |
| Promocions pendents a main de la matriu 09 | 26/26 integrades |
| Blobs exactes dels fronts #918/#980/#997 | 6/6 preservats |
| Canvis concurrents UC-031, exclòs registre compartit | 108/108 paths preservats |
| Registre compartit | Prefix íntegre del main anterior, blob `f9a65186714fc8d5825ca2e4803b621dfc5792dd`, més les seccions UC-053 |

La matriu 09 es conserva com a fotografia anterior al merge: 65 ja consolidats,
10 adaptats, 18 substituïts i 26 pendents de promoció. **El pendent de promoció
a main d'aquests 26 fitxers queda resolt** per la comprovació anterior; no es
reescriu la classificació històrica. `original/` i `codi-drive/` romanen intactes.

El manifest PAY de main és ara `68d8c775dd6a28e6184f06e8ef1115964e958ecd`,
amb tres dependències UC-031 afegides. El mòdul UC-053 i el builder mantenen
la composició additiva amb UC-091. La comprovació estàtica acredita 1.294
entrades base i 1.307 compostes, sense eliminar entrades ni metadades alienes.
No s'ha executat el builder global ni es presenta aquest recompte com una prova runtime.

## 4. Proves i CI: resultat atribuït al seu tall

Les [execucions anteriors](../../05-proves-i-evidencies/UC-053/2026-10-28-desenvolupament-complet/README.md)
acrediten **14 suites, 483 PASS / 0 FAIL i sintaxi 32/32 PASS** sobre el codi
`8c615767…`, amb els límits PDO/DOM/I/O i subprocessos CLI de cada suite.
**No s'han reexecutat proves durant aquesta revisió d'integració.** Els hashes
de runtime i tests s'han verificat; no s'atribueix una nova execució al SHA de merge.

El manifest compartit PAY ha incorporat tres entrades concurrents després de
les 25 comprovacions històriques de packaging. La seva nova composició té
revisió estàtica de compatibilitat, sense declarar 25 nous PASS sobre aquest input.

La CI automàtica del merge `3fc0d618…` mostra **9 checks FAIL en 8 runs**.
Els nou jobs consultats tenen `steps: []`, `runner_id: 0` i cap runner assignat.
No hi ha execució funcional acreditada ni CI PASS; la causa d'arrencada no es
determina aquí. No s'ha rellançat cap workflow ni s'ha modificat cap porta.
El tall anterior `db4ada52…` conserva la seva evidència de 28 checks FAIL sense passos.

## 5. Estats i pendents posteriors

| Dimensió | Estat |
| --- | --- |
| DOCUMENTAT | Autorització, dossier, matriu i evidències versionats, amb superació històrica limitada. |
| IMPLEMENTAT | **DESENVOLUPAMENT COMPLET A MAIN** del perímetre UC-053 revisat; cap pendent propi de codi o d'integració identificat. |
| PROVAT | Execucions prèvies atribuïdes als seus blobs; cap execució nova durant el merge. |
| VERIFICAT EN ENTORN | **NO EXECUTAT / AJORNAT**: MySQL real, HTTP/SSO/navegador, grants, locks, concurrència i recuperació entre servidors. |
| DESPLEGAT | **NO**. Sense FTP, migracions, activació de flags, configuració de secrets o operacions reals. |

Continuen pendents configuració i dades d'entorn, permisos efectius, verificació
dels esquemes existents, QA ajornada, incidència d'arrencada de CI i qualsevol
activació/desplegament posterior. Els requisits concrets del writer UC-047 i
outbox/worker WEB continuen al dossier 08; no s'ha activat cap d'aquests flags.

**SUPERADA PER aquest dossier**, només pel perímetre de #1393, la qualificació
anterior de desenvolupament en candidata i integració/promoció pendent.
Es preserven el dossier 08, les matrius 07/09, els SHA, logs i límits històrics.
La qualificació segueix DEC-GOV-UC-DEV-2026-10-16-01 i no es converteix en
certificació de producció, aprovació fiscal nova o autorització de desplegament.
