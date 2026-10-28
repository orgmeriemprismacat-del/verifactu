# UC-030 — Composició amb la continuació canònica UC-031

## Estat del tall i abast

**IMPLEMENTACIÓ I COMPOSICIÓ COMPLETES I PROVADES EN #1391; INTEGRACIÓ UC-030
PENDENT.** No queda manca de codi pròpia identificada en el recorregut declarat.
Aquest increment resol els selectors incompatibles, diagnòstics, manifest,
configuració privada i predecessor SUBSANACIO. Les execucions finals donen
**587 PASS PHP, 43 PASS JavaScript i 18 lint PASS; 0 FAIL**. Les
[evidències finals](../../05-proves-i-evidencies/UC-030/2026-10-28/composicio-canonica/README.md)
fixen ordres, fonts i límits. Els PASS històrics es conserven al seu tall.
El nou commit queda fixat al cos de #1391; els blobs exactes de la composició
són a l'[inventari vigent](08-inventari-composicio-2026-10-28.json).

La responsable manté l'encàrrec exprés «completa la implementacio fins a donar
el cas d'us com a DESENVOLUPAMENT COMPLET». La concreció tècnica de la
composició forma part del desenvolupament autoritzat. No aprova el merge
UC-030, la nova excepció operativa, el desplegament ni cap activació. Es manté
la [decisió UC-030 amb l'addenda de composició](../../../00-control/01-governanca/DEC-UC030-CONTINUACIO-CAPCAL-2026-10-28-01.md).

L'abast segueix essent decidir i executar l'anul·lació d'un registre improcedent
mitjançant **UC-074 → UC-075**, i recuperar un rebuig conegut amb revisió humana
específica. El terminal revisat pot correspondre a `ALTA`, `SUBSANACIO` o
`ANULACIO`; el successor d'aquest contracte és exclusivament `ANULACIO`
amb `RECHAZO_PREVIO`,
aprovat i executat pel circuit canònic. No es crea un altre writer fiscal ni
s'amplia UC-030 a la producció de `SUBSANACIO`.

## 1. SHA reconsultats i fet nou integrat

| Element | SHA / estat verificat |
| --- | --- |
| `main` reconsultat després de la certificació documental UC-031 | `e1a7f3bd9f0777b942e5a7e2bafba02af0bb6c6b` |
| Arbre de `main` e1a7f3bd | `35b79bf1ab806437967b388095d7f59e505625cc` |
| Integració del runtime UC-031 | `ef345ce3bc0a1d329a9bc6b85d808d1dcbf14bcc`, arbre `780313b27196c2d6fd48e0582e5ef0edc8efff2f` |
| Pares del merge ef345ce3 | `673c94ab332e6495ce823fa0c101b76b0896b46b` i `9820d754085b3ddfdb972fde1d1347d5abcedd18` |
| #1392 UC-031 | **MERGED**, 28/10/2026 a les 01:50:36 UTC; cap `9820d754085b3ddfdb972fde1d1347d5abcedd18` |
| Runtime UC-031 qualificat a la seva candidata | `e968050c02b6359412f54076e95b99b3f57641da` |
| #922 UC-077, encara oberta | `3c40534ac691b8ae8df6f6f97439bd180529bcb9` |
| #924 UC-054, encara oberta | `a06978916f28c56adbb6edba018fb6b2276de3cf` |
| #1391 UC-030 publicada abans d'aquest increment | `c8d053bf80b677d670e1675f3775125bacf6e28a`, OPEN/DRAFT |

Fonts: [merge real](https://github.com/orgmeriemprismacat-del/verifactu/commit/ef345ce3bc0a1d329a9bc6b85d808d1dcbf14bcc),
[PR #1392](https://github.com/orgmeriemprismacat-del/verifactu/pull/1392),
[comparació e968050 → 9820d754](https://github.com/orgmeriemprismacat-del/verifactu/compare/e968050c02b6359412f54076e95b99b3f57641da...9820d754085b3ddfdb972fde1d1347d5abcedd18)
i [autorització d'integració específica UC-031](../../../00-control/01-governanca/DEC-UC031-INTEGRACIO-2026-10-28-01.md).

El cap 9820d754 i el merge ef345ce3 tenen el mateix arbre. Els 33 paths del
delta e968050 → 9820d754 corresponen a la incorporació UC-128 i documentació
de governança/inventari UC-031; no canvien els selectors, els diagnòstics ni el
manifest UC-031. Per tant, la composició UC-030/031 pendent no s'ha resolt en
aquell delta, però les dependències UC-031 ja són **codi canònic**.

Main ha avançat després a e1a7f3bd, merge de la certificació UC-031
`84f2e6034efcc58847fc2ed3c7cce46e582a46fc`, el 28/10/2026 a les 01:54:58 UTC.
El delta ef345ce3 → e1a7f3bd té **14 paths exclusivament documentals**; cap
runtime, prova, configuració o manifest canvia. El [rebut UC-031 de main](../UC-031/06-integracio-main-2026-10-28.md),
blob `f923b4515aa559f812162489417a57c938fcbed7`, certifica el seu perímetre i
no integra UC-030. La consolidació preserva el registre de decisions nou,
blob `f9a65186714fc8d5825ca2e4803b621dfc5792dd`, amb totes les addendes UC-031.

**SUPERADA PARCIALMENT PER aquest tall** la fotografia del [dossier 06](06-descoberta-i-revalidacio-fronts-2026-10-28.md)
que situava aquests canvis exclusivament en branques. Es conserva la
contraprova de substitució literal i el seu FAIL al SHA original. També queda
superada la manca d'integració de la correcció documental DEP-UC030-02: la
política reconciliada UC-031, blob `919ba04c14fca3a7b9cdd34d21148964e9d0d942`
al merge ef345ce3 i `611f2ef1df0c9b5982924a618d48278a4c79550c` amb l'addenda
d'integració a e1a7f3bd, és ara a main. Això no transforma el seu certificat
en un justificant UC-030.

## 2. Propietat i procedència dels fitxers compartits

La lectura dels blobs als tres SHA fixats comprova paritat exacta. No es
dedueix de l'estat obert de les PR que el seu codi continuï pendent d'integrar.
Els mateixos blobs es mantenen a main e1a7f3bd, perquè el seu increment és
exclusivament documental.

| Path canònic | Blob a main ef345ce3 | Paritat amb la font oberta |
| --- | --- | --- |
| `sif/src/Aeat/SerialWorker.php` | `bf05937171ffef1c6ddfd2d13d581972e8e57b50` | #922 i #924 |
| `sif/src/Repository/FiscalQueueRepository.php` | `c8560dc13a998a6032275018e105a2f0619bdbc0` | #922 i #924 |
| `sif/src/Repository/FiscalQueueSchedulingHead.php` | `2e3b8e96a7505ba914a1cee492996e5fd653c6fd` | #922 i #924 |
| `sif/src/Repository/FiscalQueueTerminalResolutionRepository.php` | `735d1f7d528fdf494da4be6e42156ccf33b8c22c` | #922 i #924 |
| `sif/src/Repository/FiscalQueueMetricsRepository.php` | `61a3d65915d49592c8d1e9909bf319aea607f9b6` | #922 i #924 |
| `sif/src/Repository/AeatOperationsReadRepository.php` | `48366296e8dd74dc907f7f5e436d7b648654531d` | #922 i #924 |
| `sif/src/Service/AeatQueueOperationalAlerts.php` | `58486c59d981c298db28f33685c8da5d7ee6250f` | #924; #922 no conté aquesta classe |

Font de procedència: [inventari UC-031 integrat](../UC-031/05-consolidacio-implementacio-2026-10-28.json),
blob `2acad6bdfdc2681a16a0c96ddb5ce4616cc3ed6f`. La paritat és específica
d'aquests fitxers; no qualifica tota la UC-054/077 ni totes les branques font.
Les PR #922/#924 continuen obertes i no s'han de fusionar en bloc.

La via de consolidació és **estendre el selector canònic ja integrat dins de
la mateixa #1391**, preservant-ne les millores UC-031, i fer-hi convergir el
consumidor UC-030. No es publica una alternativa en una altra PR ni un
increment divergent sobre les branques font antigues. Les peces comunes
conservades són **ja consolidades**; l'extensió necessària del selector i les
projeccions és **adaptació de main**. Els components específics UC-030 són
implementació de la candidata fins que s'integrin. `original/` i `codi-drive/`
es preserven com a procedència; no aporten un nou camí de recuperació.

## 3. Dos contractes dins d'una única selecció de cua

| Contracte | Prova del terminal | Productor i límit |
| --- | --- | --- |
| UC-031 | `FISCAL_QUEUE_TERMINAL_RESOLVED`, protocol `UC031_TERMINAL_CORRECTION_V1` | Certificat atòmic de l'execució `SUBSANACIO` aprovada. Es preserva el verificador integrat. |
| UC-030 | `AEAT_REJECTED_HEAD_REVIEWED` | Revisió humana append-only, separada de l'aprovació/execució `ANULACIO` UC-074/075; exigeix gate i rols explícits. |

L'extensió ha de conservar la verificació de cada contracte. Un certificat
UC-031 no substitueix la revisió humana UC-030; una revisió UC-030 no acredita
una subsanació. Una evidència corrupta, ambigua o incompatible no es converteix
en absència benigna ni permet continuar per una comprovació menys estricta.

Worker, claim, descoberta i diagnòstic han de derivar el mateix capçal efectiu
de `FiscalQueueSchedulingHead`. La compatibilitat de `AeatEffectiveQueueHead`
no pot mantenir una segona política de selecció. Es preserva l'ordre per ID,
sense saltar `PENDING`, `RETRY`, `PROCESSING`, `REVIEW` o terminals no resolts.
`HOLD`, deadlines, pressupost d'intents i gates de remissió continuen vigents.

La revisió inicial UC-030 exigeix successor `PENDING` amb zero intents. La
validesa duradora del justificant continua ancorada a identitats, hashes,
aprovació, execució i evidència; no desapareix quan el successor progressa.
Un nou terminal del successor necessita la seva pròpia resolució; no hereta
una autorització general de continuació.

### 3.1. Correcció de l'omissió del predecessor SUBSANACIO

**SUPERADA PARCIALMENT PER aquesta revalidació** la restricció pròpia
«predecessor ALTA o ANULACIO» dels talls UC-030 anteriors. No era una limitació
aprovada del contracte UC-075: excloïa una anul·lació que el productor i
l'executor canònics ja permeten. La correcció inclou `SUBSANACIO` com a
**predecessor rebutjat**; el nou registre segueix essent exclusivament
`ANULACIO/RECHAZO_PREVIO` aprovat i executat per UC-074/075.

Fonts reconsultades a main e1a7f3bd:

| Font | Blob i prova concreta |
| --- | --- |
| `FiscalRecordUc075CancellationOrigin.php` | `93fcdf8cc315edfa7e421b9be1bb4c30f7da4054`, línies 27–46: admet explícitament ALTA, SUBSANACIO i ANULACIO; comprova identitat, hash i origen immutable del mateix predecessor. |
| `FiscalCorrectionCaseSource.php` | `c792227dd2688ef5881c936403c216b4853925fd`, línies 107–135: `REGISTRATION_CANCELLATION` deriva RECHAZO_PREVIO d'un estat REJECTED, sense excloure SUBSANACIO, i invoca el preview UC-075. |
| `FiscalRecordPayloadBuilder.php` | `07a381ce10607e81fd61475e9362574042b6da48`, línies 9–16 i 83–97: crea ANULACIO, conserva el tipus/ID/hash del predecessor i pren la seva font AEAT immutable. |
| `FiscalRecordTransitionValidator.php` | `2ff19b7f0e51ac05f57442b37b552e7ab9b941b0`, línies 43–63: qualsevol anul·lació després de REJECTED exigeix RECHAZO_PREVIO; no exclou SUBSANACIO. |
| Política canònica d'anul·lació, §5 | `611f2ef1df0c9b5982924a618d48278a4c79550c`, línies 105–119: la precondició és «registre anterior REJECTED». La superació UC-031 afecta §4 i la fila històrica de §6, i conserva UC-075. |

La «font ALTA immutable» descrita a
[DEC-UC075-IMPLEMENTACIO-2026-10-26-01](../../../00-control/01-governanca/DEC-UC075-IMPLEMENTACIO-2026-10-26-01.md),
blob `2caace8c86ec7ad4674c13f42a12c6d2a8a607c0`, és el `RegistroAlta` AEAT;
el codi canònic el pot obtenir d'un registre intern `SUBSANACIO`. No s'ha de
confondre el tipus de missatge AEAT amb l'allowlist del tipus intern.

Defecte concret de la candidata UC-030: `AeatRejectedHeadProof::inspect()`
rebutjava aquest predecessor per una allowlist de dos tipus i classificava
qualsevol tipus diferent d'ALTA com a `RegistroAnulacion`. La correcció admet
els tres tipus interns i exigeix `RegistroAnulacion` només per ANULACIO;
ALTA/SUBSANACIO mantenen `RegistroAlta`. El consumidor valida la projecció del
predecessor SUBSANACIO sense relaxar els tipus ni la prova del successor.

La [contraprova abans del canvi](../../05-proves-i-evidencies/UC-030/2026-10-28/composicio-canonica/before/subsanacio-predecessor-before.log)
registra **4 PASS / 1 FAIL**: els productors canònics creen SUBSANACIO,
ancoren el rebuig i aproven/executen l'ANULACIO exacta; la revisió UC-030 falla
amb 409 pel filtre propi. La [mateixa sonda després de corregir-lo](../../05-proves-i-evidencies/UC-030/2026-10-28/composicio-canonica/subsanacio-predecessor-after.log)
registra **9 PASS / 0 FAIL**, incloent descoberta, confirmació explícita,
remissió única del successor amb worker real i transport sintètic,
status/replay amb el mateix rebut i preservació immutable del rebuig original.
Són evidències locals del subcas, no AEAT ni BD d'entorn. **No se sumen de
nou als totals únics** si el runner de composició també cobreix el subcas.
[Fonts, ordres i conjunt de proves](../../05-proves-i-evidencies/UC-030/2026-10-28/composicio-canonica/README.md).

Les causes reals, rols/configuració i qualificació fiscal operativa conserven
els pendents existents. Aquesta correcció tècnica no decideix que un cas real
hagi de ser anul·lat ni afegeix una operació de subsanació a UC-030.

## 4. Consumidors, diagnòstic i paquet

Es preserva l'entrada `intranet/uc030-revisio-capcal.php`, el seu AJAX i
`sif/public/api/aeat/rejected-head-review.php`. `discover` localitza un únic
successor aprovat sense IDs externs, amb límit de 50 candidates i prova
completa. `preview` presenta les dades; `confirm` exigeix motiu, consentiment
explícit i identitat de comanda; `status` i el replay resolen una resposta
perduda sense generar una altra revisió. El lector UC-030 no crea el successor:
continua derivant a UC-075 quan falta l'anul·lació aprovada i executada.

El diagnòstic ha de distingir recompte físic `DEAD_LETTER`, terminals amb
resolució verificada i terminals encara bloquejants. Es conserven la fila
històrica i les incidències. La revisió no equival a enviament, acceptació
AEAT, tancament d'incidència o disponibilitat global del sistema.

A main ef345ce3, `FiscalQueueMetricsRepository::snapshot()` ja consumeix
`FiscalQueueSchedulingHead::terminalCounts()` i `next()`. Després de la
composició, la projecció UC-030 no pot afirmar que el preflight només observa
el capçal físic. La candidata ja explicita
`legacy_preflight_uses_physical_head=false`,
`preflight_uses_effective_head=true` i
`scheduling_contract=UC030_UC031_TERMINAL_V1`; el consumidor valida aquests
literals i conserva `observation_only=true`. La lectura directa del codi
confirma aquest contracte; les mètriques reals i el worker el comproven en
els 18 casos de composició. DEP-UC030-03 queda resolta a la candidata, amb
històric, incidències i HOLD preservats.

També es corregeix l'ordre de configuració de l'endpoint: carrega
`config/load-runtime-secrets.php` abans d'avaluar el gate UC-030, mitjançant
`require_once` i sense crear connexió a BD. Això evita que una configuració
privada explícita quedi ignorada perquè el gate es comprova abans de carregar-la.
El gate absent/OFF continua denegant abans de la connexió. Aquesta adaptació
reutilitza el carregador canònic; no aporta secrets ni activa cap entorn.

El manifest PAY canònic `sif/config/pay-domain-deployment.json`, blob
`68d8c775dd6a28e6184f06e8ef1115964e958ecd`, conté **1.294 entrades SIF, 141 WEB
i 750 WEB runtime**. La darrera adaptació integrada prové d'e968050/#1392.
Les variants antigues #922 (`2f30363de73a890af45bc01c633b5ae4c88b7760`) i #924
(`77cacd6507a56d46c1b6b311440edb66acb8f72a`) no són la base del paquet actual.
Cal preservar tot el manifest de main i afegir les dependències UC-030
necessàries. Al tall anterior hi faltaven sis fonts:

- `public/api/aeat/rejected-head-review.php`;
- `src/Service/AeatEffectiveQueueHead.php`;
- `src/Service/AeatRejectedHeadPolicy.php`;
- `src/Service/AeatRejectedHeadProof.php`;
- `src/Service/AeatRejectedHeadReviewService.php`;
- `src/Service/AeatReviewedHeadReceipt.php`.

L'[inventari del tall anterior](../../05-proves-i-evidencies/UC-030/2026-10-28/descoberta/publication-followup.json)
conserva la manca reproduïda. La candidata local ja conté **1.300 entrades
SIF: les 1.294 de main més aquestes sis**, amb 141 WEB i 750 WEB runtime.
El recompte i la presència de les sis fonts s'han contrastat per lectura;
el manifest de procedència i els resultats finals es fixaran amb el nou SHA.
Enumerar fonts no genera una release, no qualifica el hosting i no autoritza
FTP o desplegament.

## 5. Criteri de revisió i certificació final

La [decisió canònica de desenvolupament](../../../00-control/01-governanca/DEC-GOV-UC-DEV-2026-10-16-01.md),
blob `19f5d06c68f4a5d40f055a6a1767f2c16023f4bc`, exigeix contrastar codi,
consumidors, dependències, persistència, errors i recuperació **integrats en
un SHA fixat de main**. El seu estat `DESENVOLUPAMENT ACABAT` correspon a la
qualificació de desenvolupament complet demanada; ni una proposta ni una PR
oberta basten per certificar-lo.

Per tancar el perímetre de l'increment cal comprovar:

1. Una selecció canònica que preservi UC-030 i UC-031, amb worker/claim, ordre
   intercalat, errors d'integritat i HOLD coherents.
2. Descoberta, revisió, confirmació i recuperació accessibles al consumidor
   real, amb dades suficients, permisos i gates independents; cap writer antic.
3. Diagnòstic compartit i projeccions UC-030 consistents, sense retirar
   terminals històrics ni anunciar enviament o acceptació inexistents.
4. Fonts i dependències canòniques, manifest com a unió preservant main,
   procedència i decisions actualitzades.
5. Proves realment executades atribuïdes als seus blobs i entorns; els PASS
   històrics no acrediten automàticament la nova composició.
6. Publicació de la candidata concreta, autorització **expressa** de merge
   UC-030 abans d'integrar-la, i relectura estàtica del SHA real de main després
   de la integració abans de certificar desenvolupament canònic complet.

La certificació de desenvolupament no exigeix reprendre MySQL, concurrència
real, navegador/sessió en hosting, HMAC/TLS entre hosts, custòdia privada,
certificats o AEAT quan aquestes comprovacions estan expressament ajornades.
Es mantenen **NO EXECUTAT / PENDENT D'ENTORN**, amb les dades, configuracions i
autoritzacions corresponents. Una decisió funcional essencial no resolta dins
del perímetre s'ha d'identificar com a tal; no es pot amagar sota QA ni donar
per aprovada pel merge d'UC-031.

**Ratificació operativa:** la proposta UC-030 i els supòsits fiscals reals
conserven els seus estats pendents. La composició tècnica inactiva no activa
la continuació, no assigna rols i no concedeix permisos. L'autorització
UC-031 només va permetre integrar #1392; no modifica la prohibició expressa
de merge UC-030.

## 6. Evidències i estat de lliurament del nou increment

**Reconsulta abans de publicar:** main ha avançat a
`94a80d08f6ea42491c2eeb2452df22e2c1f03a6f`, arbre
`78f83eec8d2440f425e95cf14d1cb2ea16024484`, incorporant UC053 i UC007.
Els 191 paths des d'e1a7 no alteren cap runtime de les fonts materialitzades
provades: l'única intersecció de l'inventari245 és `intranet/README.md`.
Selectors, worker, claim, UC074/075, mètriques i manifest PAY romanen exactes.
L'arbre de publicació parteix d'aquest main més nou i conserva íntegres les
rutes, consultes, scripts i documentació UC007/053; no incorpora una versió
antiga d'aquests fronts. Les proves mantenen el seu tall e1a7 i els hashes,
sense generar un nou PASS per inferència. [Contrast per path](../../05-proves-i-evidencies/UC-030/2026-10-28/composicio-canonica/main-reconciliation.json).
Registre de base `6eb29b5f1d594fbe1fef171a104949080ab607a9`, preservat com a
sufix canònic exacte després de l'única addició UC030; checker UC128 PASS.

**Darrer tall de publicació:** `main@3880abd4940552de3c8582bb056ade82fff58b27`,
arbre `9abb93da11937c5cc6894df08ad4bedcbc53a34b`. Els vuit paths addicionals
respecte de 94a80d08 són la certificació documental UC053; no canvien codi,
proves, configuració o manifest. Es preserven tots i el registre canònic
`d765031ff4ca63794ef666b12a9353c27c6382a0`, amb l'única addició UC030 anterior.
Aquest és el `base_tree` definitiu de la publicació d'un pare sobre #1391.

La revisió estàtica focal d'UC007 confirma la compatibilitat requerida per
UC075: `query.php` conserva POST HMAC i `view(uuid_factura)`/`search(criteria,limit)`;
el validador accepta el mateix `num_visible` i UUID. UC075 conserva cerca exacta
amb límit 2, unicitat, autorització i readback, i crida el client SIF directament.
Els blobs revalidats són `f21dd831dcb1e479df36e48134ab9415df42f9ed` i
`1b0dea6bf112832cec11fc1bcd2f2f0b0c5eb28b`. No és una nova prova d'entorn.

| Dimensió | Estat en redactar aquest tall |
| --- | --- |
| Revisió remota estàtica | PASS: merge UC-031, paritat dels blobs compartits, base i regles de certificació contrastats. |
| Implementació de la composició | Completa i revisada a #1391 per a l'abast declarat; 0 pendent de codi propi identificat. |
| Proves de la nova composició | **587 PASS PHP / 43 PASS JS / 18 lint PASS; 0 FAIL**. Els 18 casos de composició són dins les 396 assertions de l'agregador UC030, no s'afegeixen de nou. |
| Proves històriques UC-030 | [Tall de descoberta](../../05-proves-i-evidencies/UC-030/2026-10-28/descoberta/README.md), atribuït a c8d053bf i les seves fonts; contraprova històrica conservada. |
| Continuació específica de #1391 integrada a main e1a7f3bd | No. L'endpoint `rejected-head-review.php`, `AeatReviewedHeadReceipt.php` i el directori d'aquest dossier eren absents a ef345ce3 i el delta documental e1a7f3bd no els incorpora; el recorregut nominal UC-074/075 es manté integrat. |
| Merge UC-030 | Sense autorització expressa en aquest encàrrec. |
| Entorn, desplegament, flags | NO EXECUTAT / NO ACTIVAT; ajornaments i prohibicions vigents. |

No es crea PDF, QR, factura rectificativa, devolució, moviment econòmic, baixa
acadèmica o notificació nova pel fet de revisar el capçal. No es reescriuen
factura, registre, evidència, resultat AEAT o incidència originals.
El [seguiment #1388](https://github.com/orgmeriemprismacat-del/verifactu/issues/1388)
i la [PR #1391](https://github.com/orgmeriemprismacat-del/verifactu/pull/1391)
conserven la seqüència auditada i fixen el SHA de publicació de cada increment.

### Tancament dels pendents de codi

| Pendent | Resolució acreditada en aquesta candidata |
| --- | --- |
| DEP-UC030-01: el terminal impedia progressar al successor aprovat | Revisió explícita, justificant immutable i selector compartit. El worker executa una vegada el successor verificat. |
| DEP-UC030-02: política històrica REJECTED→SENT | La supersessió documental ja és integrada a main per UC031; es preserva el rebuig real DEAD_LETTER. |
| DEP-UC030-03: preflight només reconeixia el capçal antic | Mètriques i worker consumeixen el mateix selector. Recompte físic i resolt separats, lectures sense locks. |
| DEP-UC030-04: substitució del selector030 pel031 perdia els rebuts030 | Un únic selector canònic reconeix cada contracte sense fallback; cas mixt real amb els dos justificants i replay PASS. |
| Manifest sense sis fonts030 | 1.294 entrades canòniques preservades +6: 1.300 úniques i presents. No hi ha build/desplegament. |
| Configuració privada i predecessor SUBSANACIO | Loader abans del gate i coherència amb el writer075. Contraproves i regressions finals preservades. |

La bateria completa va reproduir dues expectatives de tests obsoletes després
d'integrar UC031: SQL antic del doble de boundary i UC076 PENDING/0 executable.
S'han adaptat al selector i a la revisió manual duradora canònics, sense
restaurar l'antic comportament. El resultat anterior 16 runners PASS/2 FAIL
queda preservat; l'execució final completa és **18 PASS/0 FAIL**.
Les dues negatives031 de SQL silenciós exigeixen error d'infraestructura i
cap modificació persistent, mantenint les altres 38 proves.

El lliurament reconcilia l'arbre actual de main i només hi aplica el delta
UC030; conserva totes les addendes canòniques UC128/031. Es publica com a
commit d'un pare sobre la mateixa branca1391, sense merge ni canvi de refs
de main. Cap branca font antiga es fusiona ni substitueix els fitxers nous.
La revisió de les PR1390/1393/1394/1395 no troba solapament de runtime del
selector. #1394 porta 12 addicions diferents al manifest sobre una base
anterior: no s'importa ni es copia sobre el manifest canònic.

**Pendent real final:** integració UC030 amb autorització expressa i posterior
relectura estàtica de main segons DEC-GOV-UC-DEV. Ratificació d'ús, configuració,
dades i proves d'entorn conserven els seus estats independents; no es fan
passar per desenvolupament de codi absent.
