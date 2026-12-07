# UC-076 — reconciliació de #1332 amb main després de #1297

**SUPERADA PARCIALMENT PER** [el tall de l’entrada comuna sobre main cf062](09-consolidacio-entrada-comuna-2026-10-26.md). Aquest document conserva els SHA, proves i absències observades en el tall main33.

## Tall vigent i abast

Main reconsultat: **`33f16191f1d8006c94a742e011ddd04162a02a90`**. Ha integrat
#1297 fins a `147145f699cfdd7422bbfc366459c9a261995c40` mentre es consolidava
la candidata. No s'ha fet aquell merge des d'aquest front. La font UC-074/075/076
continua a #1316 **`2ee892600b5adea43c48f55e31f81acf25d29fad`**, no integrada.
Pantalla comuna #1333 `c98f7388d4f7d4d823066f674ad9b86e7502d0c6`, UC-005 de
destinatari; política/productor #1296 `b5043da18d8606cb1fcf8df1dedcc3c78a2fcdff`,
encara en branca. No es presumeix integrada cap d'aquestes dues.

Reconsulta posterior a la publicació inicial: els dos fronts han afegit
recuperació de l'execució UC-005. El seu gateway continua a `rectify.php` i
la proposta continua de destinatari; no s'atribueix aquella feina a UC-076
ni s'importen els seus fitxers. La prova estàtica queda a l'evidència nova.

Es continua **la mateixa #1332**, sense una segona candidata ni un executor nou.
La seva història fins a `fff23b69d` i els cherry-picks font es conserven a
`archive/uc075-main-candidate-before-main33-20261026`, cap `8477ccf68`. El nou
arbre es compon amb main actual com a pare per evitar tornar a mostrar el
delta AEAT ja integrat al diff de la PR. La mateixa #1332 s'actualitza amb
`force-with-lease` **només si encara apunta a `fff23b69d`**; un avanç concurrent
rebutja l'operació. No es fusiona cap PR ni es crea un merge commit propi.

El [tall anterior de 42 runners](06-integracio-candidata-2026-10-26.md) queda
històric a `2463ac38d`; evidència al commit `8477ccf68`. El nou codi no hereta
aquell PASS: té [proves pròpies i fonts exactes](../../05-proves-i-evidencies/UC-076/2026-10-26-main33/README.md).

## Composició i procedència

[Matriu individual i resolucions](2026-10-26-integracio-candidata-fonts.json).
Les fonts canòniques UC-076 segueixen sent les revisades al [backend](03-implementacio-reconstruccio-snapshot-2026-10-26.md)
i [consumidor](05-consumidor-intranet-2026-10-26.md); `codi-drive/` i `original/`
són només referència, sense desenvolupament ni dependències operatives.

| Famílies | Classificació i acció |
| --- | --- |
| Backend, API, consumidor i proves UC-076 | Promoguts idèntics des de #1316; cap reimplementació. |
| Runtime/operació AEAT | Ja integrat: es conserva main, incloses projecció BIGINT del capçal i regla de retry per errors tècnics de lectura fiscal. No es torna a la versió anterior de #1332 o #1316. |
| Writer UC-075 i client compartit | Preservats de la font propietària; prova productor/executor/replay i consumidor. |
| Manifest PAY | Adaptat per unió: **1.097 SIF / 128 WEB / 678 WEB-runtime**, totes les 1.077 entrades SIF de main més les 20 fonts UC-074/075/076. Zero duplicats o runtime crític no declarat. |
| Lifecycle de prova | Composició a nivell de fitxer conserva timezone de main i capacitat de test UC-075; no canvia comportament de producció. |
| Checker/procedència UC-009 | Mateixos guards/cardinalitats de main, només pin del main revisat actualitzat. Es repinen manifest additiu, checker, lifecycle i registre amb motiu, sense perdre els pins font: **73 + 117 = 190**. |
| Registre de decisions | Es conserva tot main, inclosa la confirmació UC-054, i s'afegeixen només les entrades UC-075/076. Dues referències alienes `022` del commit antic `58a3b04eb` es restitueixen a `021`, com a main. |
| Original/codi-drive/BD/configuració preexistent | Idèntics a main actual. Els avanços aliens de main s'hereten exactament; cap delta UC-076 ni reversió d'aquells arbres. |
| `config/uc074-fiscal-record.php` | Fitxer nou a main, promogut idèntic de #1316; defaults OFF i llistes buides verificats. No modifica flags efectius ni el fitxer compartit `config/sif.php`. |
| Pantalla comuna/productor general | Pendents als seus fronts #1333/#1296; no es modifica ni competeix la seva implementació. |

Hi havia 15 paths canviats a tots dos costats. Onze són del front AEAT: es tria
main perquè ja incorpora la seva versió actual. Els quatre compartits són
registre, manifest PAY, procedència UC-009 i lifecycle; les resolucions són
explícites a la matriu. No s'ha reescrit un servei fiscal per resoldre el conflicte.

## Regla vigent i recorregut

`DEC-UC054-RETRY-CONFIRMACIO-2026-10-26-01` a main confirma la regla existent:
tres intents totals per defecte, backoff/pressupost limitat per errors tècnics,
incidència/revisió en esgotar-lo; resultat remot incert → REVIEW/UNCERTAIN,
sense autoreenviament. [Decisió canònica](../UC-054/2026-10-26-regla-vigent-reintents.md).
**SUPERADA** la motivació de bloqueig que prenia la proposta d'alertes
`PROP-UC054-QUEUE-HEAD-2026-10-18-01` com a nova decisió necessària. No s'ha adoptat
aquella proposta per canviar llindars, saltar el capçal o reobrir DEAD_LETTER.

El recorregut UC-076 es conserva: font immutable correcta → preview canònic →
confirmació humana UC-074 → únic writer → registre/control/cadena/cua/audit
atòmics → consulta/recuperació → worker AEAT canònic. El consumidor específic
desa UNKNOWN abans d'HTTP, permet traspàs a executor diferent amb fets aprovats
llegits del SIF i reprèn només les mateixes claus. No accepta arbres AEAT del
navegador ni modifica una factura/snapshot incorrectes. `SENT` continua separat
d'`ACCEPTED`/`REJECTED`.

El front comú continua sense derivació UC-076: `InvoiceTreatmentWorkflow` de
#1333 proposa destinatari UC-005 i el seu runtime fixa `/api/factures/rectify.php`.
No és un problema d'entorn; cal integrar-hi el contracte UC-076 quan el seu
propietari completi aquella peça. El bootstrap compartit continua només DEV/TEST.

## Lliurament i proves

Les verificacions noves s'executen al checkout net del nou arbre. No s'executa
el gate global #1309 ni cap migració. SQLite en memòria, PDO models, sessions
de fitxer, loopback HMAC i DOM/fetch són proves locals, sense dades o serveis
de producció. El checker, els pins i els lints són revisió estàtica executada;
el builder només genera codi local amb `readyToActivate=false`.

**Codi provat `89a4acf4d6cbc41786a8dc1c2eb5c5c08cee4fcd`: 44/44 runners PASS,
80 lints PASS, 190 pins PASS i inspector de 939 PHP sense absències/errors.**
S'hi inclouen les dues regressions noves de main sobre projecció BIGINT del
capçal i fallada tècnica de lectura immutable → retry limitat. Builder local:
2.711 fitxers seleccionats, font neta, zero dependències runtime absents i
`readyToActivate=false`. Els canvis posteriors són documentació/evidències;
no es declara verificació d'entorn ni PASS de CI.

La reconsulta d'Actions al commit publicat `6a61c5c06` informa FAILURE. Quatre
jobs relacionats exposen zero passos i no hi ha log disponible a la consulta
de mostra; no acredita una fallada de codi executada. [Evidència CI separada](../../05-proves-i-evidencies/UC-076/2026-10-26-main33/ci-observation.json).

**NO EXECUTAT / AJORNAT:** MySQL8 i concurrència real, hosting/sessió/RBAC,
HMAC/TLS entre servidors del projecte, navegador, certificat/AEAT TEST, PDF/QR/SMTP,
gate global #1309 i E2E d'entorn. **Pendents de codi:** derivació comuna UC-076
#1333 i consolidació del canal de sessió PRE/PROD. **Pendents de configuració i
decisió material:** causes/rols efectius, política/versionat i validació fiscal
aplicables. Cap causa o rol sintètic és política de producció.

Flags i allowlists efectius intactes, panell/bridge AEAT 503 i referència PROD OFF.
No s'ha fet merge, desplegament, FTP, SQL, activació o enviament des d'aquest front.
La candidata és codi revisable; no és integració d'UC-076 a main ni tancament de la UC.
