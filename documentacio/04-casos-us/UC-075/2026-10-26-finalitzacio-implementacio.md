# UC-075 — Finalització de la implementació i reconciliació del recorregut

**SUPERADA PARCIALMENT PER la [integració verificada](2026-10-26-integracio-main-verificada.md)**
la fotografia «candidata/no main» d'aquest tall. UC075 ja és a main pel merge
#1332@c9c055b642. Es conserven els SHA, proves històriques i límits d'entorn següents.

## Tall, autorització i estat

Continuació de l'encàrrec «continua fins a tenir la implementació del cas acabada».
S'aplica [DEC-UC075-IMPLEMENTACIO-2026-10-26-01](../../../00-control/01-governanca/DEC-UC075-IMPLEMENTACIO-2026-10-26-01.md):
codi, documentació i proves locals; cap merge, desplegament, FTP, migració de BD
o activació de flags sense autorització expressa. No s'introdueix un criteri
jurídic nou ni es torna a demanar la regla de reintents ja acordada.

| Font revalidada | SHA | Estat al tall |
| --- | --- | --- |
| main | `46da43261aa29de0360ac4d99bf7830c6a7c5e6a` | integrat; inclou el circuit comú UC-074 i els avanços UC-013/086/077/044 |
| candidata #1332 anterior a aquesta passada | `5df0d1d717221fb590f512f966e80c61974376b6` | OPEN/DRAFT; basada en main762, diferent del main actual |
| font UC-074/075/076 #1316 revisada | `8e888c791caeab0a881b5202a217b3f07411905b` | OPEN/DRAFT; propietària del servei aprovat i dels consumidors natius |
| font comuna #1333 revisada | `3eb803f4afe9c1358d36ea2b6d21f5762ed3db10` | OPEN/DRAFT; millores UC-005/076 que cal preservar |
| circuit comú UC-074 | codi `534d61271c0cab6cfb70948c55cb67ed169fab20`, font `802fb3dc22f81853226f51580f6bd13f5c78f785` | ja integrat pel merge main `46da43261`; no és una nova PR pendent de copiar |

Consultats AGENTS, registre/protocol, dossiers UC-074/075/076, política fiscal
del 10/10 i les decisions del [circuit comú UC-074](../../../00-control/01-governanca/DEC-UC074-TANCAMENT-CIRCUIT-COMU-2026-10-26-01.md).
La [fusió UC-074](../../../00-control/01-governanca/DEC-UC074-FUSIO-2026-10-26-03.md)
és una autorització d'aquell front ja executada; no autoritza fusionar #1332.

**IMPLEMENTAT I PROVAT LOCALMENT EN CANDIDATA; NO INTEGRAT A MAIN.**
Codi fixat `72969168e13a60eb1131acaca7b11f6a179f8e09`, amb els dos pares main
`46da43261` i candidata `5df0d1d71`. Publicació a la mateixa PR #1332, sense
fusionar a main ni les PR font. Els commits posteriors només documenten resultats.

## Mancances reals i resolucions d'aquesta continuació

| Mancança comprovable | Resolució necessària |
| --- | --- |
| La ruta d'anul·lació no tenia el mateix recorregut de preview/consulta/recuperació autoritativa que les altres correccions aprovades | Completar preview i consulta al SIF, recuperació per la mateixa operació i revalidació del handoff; un identificador importat no acredita aprovació |
| Calia connectar la confirmació comuna al context d'execució protegit | Confirmació expressa al bridge Intranet i a `confirm_case`, actor/rol servidor i writer aprovat; no s'afegeix una nova acció `preview_record` signada per ANULACIO |
| UC-075 havia de reutilitzar també la frontera d'identitat PRE/PROD ja preparada | Mateixos gates i connectors compartits; la flag fiscal sola no habilita un canal amb fonts o destí sense aprovar |
| main afegeix `previewByUuid`, `expected_source_fingerprint` i un executor comú que encara cridava els mètodes legacy | Preservar preview/guard de main i adaptar el pont UC-074 al productor tipificat, writer aprovat i `FiscalRecordUc075ExecutionContext`; conservar el default-deny legacy i els replays |
| La pàgina comuna i els assets havien evolucionat a main i #1333 | Composar els punts de muntatge i els estats pendents, preservant el circuit UC-074 integrat i els consumidors UC-005/076 propietaris |

L'executor comú UC-074 ja és a main. Adaptar aquesta frontera necessària no
crea un segon motor ni competeix amb una PR oberta d'aquell circuit: el seu
dossier registra que no es va crear la PR i el merge integra la branca font.
Les funcions alienes al recorregut mantenen el propietari i les dependències.

## Regla vigent

UC-074 justifica que correspon un `RegistroAnulacion` sobre la mateixa factura.
No es dedueix d'una baixa, del signe d'un import o d'una devolució. La factura
emesa és immutable. No es genera una factura R, baixa acadèmica, cobrament,
REFUND, PDF nou o correu automàtic per haver creat aquest registre.

Modes: `NORMAL`, `RECHAZO_PREVIO` i `SIN_REGISTRO_PREVIO`, amb les precondicions
canòniques. `REJECTED` requereix `RECHAZO_PREVIO`; `SIN_REGISTRO_PREVIO`
exigeix registre PENDING, cua PENDING i zero intents. REVIEW/PROCESSING o un
resultat remot incert exigeixen reconciliació.

La [regla UC-054 integrada](../UC-054/2026-10-26-regla-vigent-reintents.md)
`DEC-UC054-RETRY-CONFIRMACIO-2026-10-26-01` fixa **tres intents totals per
defecte**, amb incidència/revisió en esgotar-los. Resultat remot incert: revisió
sense un altre SOAP automàtic. La proposta històrica
`PROP-UC054-QUEUE-HEAD-2026-10-18-01` no és un bloqueig nou d'implementació ni
requereix tornar a ratificar aquesta regla. Cap canvi de capçal o llindars.

## Recorregut i fronteres

1. **Entrada.** Consulta comuna de factura o URL nativa
   `/uc075-registre-anullacio.php`, bridge
   `/ajax/alumnes/uc075-registre-anullacio.php` i ruta fiscal signada
   `POST /api/factures/fiscal-record-correction.php`. Lectura/sessió/rols
   compartits; cerca exacta i no ambigua; factura rellegida al SIF. Sense dades
   fiscals ni tokens a les URL de navegació comuna. La pàgina dedicada manté
   el selector opcional UUID de la versió anterior, rellegit abans de preparar.
2. **Preparació i preview.** Referència/request funcional estables i
   motiu/mode/fets/base jurídica congelats amb la factura. Original, darrer
   registre, cua, transició, integritat i font ALTA immutable validats al
   servidor. El preview no és una execució fiscal.
3. **Aprovació UC-074.** Actor/rol servidor, política, causa configurada,
   evidència humana i confirmació explícita. Aprovació durable a
   `sif_audit_event`, vinculada a factura/font/petició/mode/entorn. El circuit
   comú deriva al mateix productor tipificat i no esquiva l'aprovació amb els
   mètodes legacy. La font esperada es revalida sota lock abans d'una aprovació
   nova; el replay exacte es recupera abans d'aquest control de font.
4. **Writer únic.** `createApprovedCancellationByUuid` rellegeix
   original/aprovació/registre/cua dins la transacció, amb context de l'actor
   autenticat. Replay exacte abans d'invalidar la font per l'efecte de la pròpia
   anul·lació, mantenint integritat i vincle d'aprovació.
5. **Persistència.** `factura_registres` ANULACIO, control, ordre/cadena global,
   `fiscal_queue` i estat local CANCELLED, amb `FISCAL_RECORD_EXECUTED` en la
   mateixa transacció. Identitat/imports/línies originals conservats. Una
   fallada d'audit impedeix confirmar el graf; la durabilitat física requereix
   encara prova MySQL.
6. **Anul·lació rebutjada.** `FiscalRecordUc075CancellationOrigin` recupera
   només ALTA/SUBSANACIO anterior de la mateixa factura sota lock. Comprova
   hash, huella/XML i original congelat; predecessor/fingerprint/cadena
   continuen referits a l'anul·lació rebutjada.
7. **Consulta i represa.** Estat autoritatiu de la mateixa comanda i aprovació.
   El handoff d'execució només aporta factura/aprovació; comanda, evidència i
   aprovador es recuperen del SIF. La represa d'aprovació conserva request/input
   exactes. Es revaliden permisos; un bundle del navegador no fabrica aprovacions. UNKNOWN, resposta perduda, canvi de
   factura i recàrrega conserven la feina; cap referència nova per reemetre.
   El guard compartit `FiscalCancellationExecutionEvidence` exigeix l'event
   únic `FISCAL_RECORD_EXECUTED`, amb actor/request/entorn, aprovació, factura,
   ordre, hash i cua coherents amb el payload immutable; evidència absent o
   divergent bloqueja la recuperació sense crear cap efecte nou.
8. **AEAT.** Worker serial, ledger, transport i storage privat integrats;
   SENT no és ACCEPTED i CANCELLED és local. Rebuig, incertesa, reintents i
   reconciliació segueixen UC-054/077. Documents/comunicacions es regeixen pels
   seus processos, sense afegir SMTP/PDF d'anul·lació per inferència. Un capçal
   DEAD_LETTER continua bloquejat fins a la seva reconciliació UC054/077;
   preparar RECHAZO_PREVIO no permet saltar-lo.

## Consolidació i procedència

L'[inventari inicial](2026-10-26-inventari.json), la
[primera implementació](2026-10-26-fonts-implementacio.json) i els seus SHA
es conserven com a talls històrics. Les proves d'aquells arbres no es repinen
com si fossin del codi nou. SIF i els nous helpers són codi natiu: no tenir
homòleg a original/codi-drive no és funcionalitat pendent de còpia.

| Grup | Classificació i acció |
| --- | --- |
| Motor/mapper/XML/worker/reconciliació integrats a main | Ja consolidat; preservar millores i provar la frontera consumida |
| Servei aprovat, origen/context/API/UI UC-075 de #1316 | Pendent de promoció a main; adaptat/revalidat en la línia propietària i consolidat en candidata |
| Preview/guard de main i pont UC-074 | Adaptat per compatibilitat amb aprovació obligatòria i recuperació |
| Identitat compartida i assets comuns | Adaptat selectivament, preservant UC-005/076 i main |
| `anularFactura_Factures.php`, `Intranet::anularFactura`, modal antic | Substituït; conservar retirada/410, sense recuperar escriptures antigues |
| `AeatFiscalCorrectionService`/`AeatInvoiceRecordMapper` de #180 | Substituït pel motor/mapper i frontera actuals; història preservada |
| Causes jurídiques, rols i aprovacions/configuració efectives | Pendent de determinar/aprovar operativament; cap allowlist o secret inventat |

**SUPERADA PARCIALMENT PER aquesta continuació**, quant a estat de codi i
composició, la [primera auditoria](2026-10-26-auditoria-consolidacio.md), la
[implementació inicial](2026-10-26-implementacio-recorregut.md) i la
[candidata inicial](2026-10-26-candidata-integracio-main.md). Se supera també
el bloqueig que aquesta atribuïa a una nova ratificació UC-054. Es preserven
fonts/resultats històrics; no es promocionen previsions antigues de
permisos/outbox/PDF/QR com a fets sense revalidació.

## Proves i lliurament

[Evidència nova, ordres i logs](../../05-proves-i-evidencies/UC-075/2026-10-26-finalitzacio/README.md)
i [inventari de 169 fitxers revalidats](2026-10-26-fonts-finalitzacio.json).

- **PASS final: 96/96 runners** sobre el codi fixat; PDO/SQLite en memòria,
  sessió, HMAC/HTTP loopback, DOM i Chromium amb dades/transports sintètics.
  Inclou aprovació → writer real → audit/cua → pèrdua de resposta → recuperació,
  cas comú UC074 i regressions UC005/076/AEAT. No sumar assertions com a casos únics.
- Primera passada:95 PASS/1 FAIL perquè el PHP de la prova HTTP UC005 no tenia
  cURL. El canal es va negar correctament amb503. Repetida amb PHP8.4.27+cURL:
  64 comprovacions PASS, sense canviar l'aplicació. Primera execució preservada.
- **PASS sintaxi:**114 fitxers PHP/JS; inspector de988 PHP declarats sense cap
  dependència absent. **PASS estàtic:**190 vincles històrics i1.956 fonts de
  release amb el comprovador/loader canònics exactes de main, sense relaxar-ne els guards
  ni inventar aprovacions operatives.
- Manifest additiu:1.150 SIF/128 WEB/678 WEB-runtime. Setze fonts UC074 que ja
  eren a main però mancaven al manifest s'hi declaren amb els mateixos bytes.
  Builder existent local:2.764 fitxers, readyToActivate=false, sense secrets ni
  dependències absents. Cap paquet publicat/desplegat.
- Les dues contraproves UI contra5df fallen i el codi nou les passa; la revisió
  independent ha reproduït els desajustos SENT/REJECTED i la carrera de font,
  ara coberts. Els logs històrics conserven el seu SHA i els seus límits.
- **CI remota FAIL al tall publicat5dee:**40 workflows, cinc jobs inspeccionats
  sense passos exposats (`steps:null`), mostra de log404/BlobNotFound. Execució
  i causa no acreditades; cap PASS remot atribuït. [Observació exacta](../../05-proves-i-evidencies/UC-075/2026-10-26-finalitzacio/ci-observation.json).

**NO EXECUTAT / AJORNAT:** global #1309, MySQL real/migracions,
concurrència/locks/constraints/rollback/COMMIT durable, hosting/login/RBAC
reals, HMAC/TLS entre servidors, certificat/AEAT TEST i PDF/QR/SMTP/E2E d'entorn.
No executar `TestDatabase::fresh()` o DDL per completar un recompte.

## Pendents separats

- **Codi del recorregut UC075 revisat:** implementat i proves locals completades;
  cap mancança reproduïda pendent dins aquest perímetre. Les variants d'altres UC
  i la validació fiscal de les causes no es declaren implementades per inferència.
- **Integració:** publicació5dee a la mateixa candidata #1332. CI remota pendent de diagnòstic. Les fonts #1316/#1333
  queden amb els SHA revisats; no es dupliquen ni fusionen en paral·lel. Els
  increments UC075 del pont integrat es consoliden aquí. Merge sense autorització.
- **Decisió/configuració:** causes/fonts jurídiques, política, codis reals de
  rols, aprovació de fonts/credencials/orígens i seguretat del format legacy.
  Flags OFF i allowlists buides per defecte.
- **Dades històriques:** una aprovació antiga sense comanda recuperable no es
  reconstrueix a cegues. Es conserva la compatibilitat de l'API antiga amb input
  complet si prova el fingerprint exacte; la represa opaca exigeix el snapshot
  nou. No s'han reescrit aprovacions ni fet backfill fiscal.
- **Dades/entorn posteriors:** verificar esquema/grants instal·lats i fixtures
  autoritzades; dues sessions/replay/commit incert/audit durable i absència de
  nous efectes econòmics; després sessió/HMAC/UI/hosting i AEAT TEST amb XML,
  resposta/CSV/hashes i SHA de la versió provada.

Finalització del codi suportat, integració, validació fiscal/operativa,
verificació d'entorn i desplegament tenen estats independents. El final del
document no tanca la UC.
