# UC-075 — Finalització de la implementació i reconciliació del recorregut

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

**Estat d'aquesta passada: implementació i composició en curs de verificació.**
Els resultats nous i els SHA publicats s'han d'actualitzar després d'executar
aquest arbre. Els 77 runners anteriors no s'atribueixen a la nova composició.

## Mancances reals i resolucions d'aquesta continuació

| Mancança comprovable | Resolució necessària |
| --- | --- |
| La ruta d'anul·lació no tenia el mateix recorregut de preview/consulta/recuperació autoritativa que les altres correccions aprovades | Completar preview i consulta al SIF, recuperació per la mateixa operació i revalidació del handoff; un identificador importat no acredita aprovació |
| La confirmació i el context d'execució s'havien d'exigir també al servidor | Confirmació explícita al contracte signat, actor/rol servidor i proves de denegació; un control visual no substitueix aquesta frontera |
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
   fiscals o tokens a URL de navegació.
2. **Preparació i preview.** Referència/request funcional estables i
   motiu/mode/fets/base jurídica congelats amb la factura. Original, darrer
   registre, cua, transició, integritat i font ALTA immutable validats al
   servidor. El preview no és una execució fiscal.
3. **Aprovació UC-074.** Actor/rol servidor, política, causa configurada,
   evidència humana i confirmació explícita. Aprovació durable a
   `sif_audit_event`, vinculada a factura/font/petició/mode/entorn. El circuit
   comú deriva al mateix productor tipificat i no esquiva l'aprovació amb els
   mètodes legacy.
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
   Handoff conserva operació/input/evidència i revalida permisos; un bundle
   del navegador no fabrica aprovacions. UNKNOWN, resposta perduda, canvi de
   factura i recàrrega conserven la feina; cap referència nova per reemetre.
8. **AEAT.** Worker serial, ledger, transport i storage privat integrats;
   SENT no és ACCEPTED i CANCELLED és local. Rebuig, incertesa, reintents i
   reconciliació segueixen UC-054/077. Documents/comunicacions es regeixen pels
   seus processos, sense afegir SMTP/PDF d'anul·lació per inferència.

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

**PENDENT D'ACTUALITZAR AMB ELS RESULTATS EXECUTATS DEL NOU ARBRE.** Fixar
SHA/arbre, ordres, exits, stdout, contraproves, lints, procedència/manifest i
dependències. Separar inspecció estàtica, suites amb PDO/transport/sessió/DOM
sintètics i proves d'entorn; els logs anteriors conserven el seu propi SHA.

**NO EXECUTAT / AJORNAT:** global #1309, MySQL real/migracions,
concurrència/locks/constraints/rollback/COMMIT durable, hosting/login/RBAC
reals, HMAC/TLS entre servidors, certificat/AEAT TEST i PDF/QR/SMTP/E2E d'entorn.
No executar `TestDatabase::fresh()` o DDL per completar un recompte.

## Pendents separats

- **Codi/proves locals:** completar i verificar les resolucions anteriors i les
  regressions dels consumidors sobre l'arbre conjunt.
- **Integració:** publicar increments a les PR propietàries i candidata; no
  donar-los per main. El merge d'aquest lot continua sense autorització.
- **Decisió/configuració:** causes/fonts jurídiques, política, codis reals de
  rols, aprovació de fonts/credencials/orígens i seguretat del format legacy.
  Flags OFF i allowlists buides per defecte.
- **Dades/entorn posteriors:** verificar esquema/grants instal·lats i fixtures
  autoritzades; dues sessions/replay/commit incert/audit durable i absència de
  nous efectes econòmics; després sessió/HMAC/UI/hosting i AEAT TEST amb XML,
  resposta/CSV/hashes i SHA de la versió provada.

Finalització del codi suportat, integració, validació fiscal/operativa,
verificació d'entorn i desplegament tenen estats independents. El final del
document no tanca la UC.
