# UC-053 · Auditoria i consolidació del recorregut canònic · 28/10/2026

> **Tall històric conservat. SUPERADA PER [la continuació UC-053/08](08-desenvolupament-complet-candidata-2026-10-28.md)**
> la qualificació de pendent dels gaps implementats després d'aquest tall: resum
> versionat, detall WEB/econòmic, investigació/derivació i declaració de runtime.
> Els SHA, les proves i les conclusions sobre `main` d'aquest document continuen
> referits al tall original. La continuació distingeix desenvolupament complet
> en candidata, integració pendent i proves d'entorn ajornades.

**Estat:** correcció de codi en aquesta candidata, proves locals diferenciades per font,
dependències obertes i verificació d'entorn ajornada. **UC-053 no es declara acabada.**
Aquest tall és una auditoria nova; no adopta com a resultat propi les auditories anteriors.

**Publicació:** [PR #1393, esborrany](https://github.com/orgmeriemprismacat-del/verifactu/pull/1393),
branca `audit/uc053-main-anchor-20261028`,
[commit de codi i proves `e4acc336c2cbd0e20800b57f22cd224b51ecba80`](https://github.com/orgmeriemprismacat-del/verifactu/commit/e4acc336c2cbd0e20800b57f22cd224b51ecba80).
Els 47 fitxers d'aquest commit s'han rellegit a GitHub i tots els blobs concorden.
L'addendum posterior només incorpora l'estat de publicació i CI; conserva el codi provat.

## 1. Encàrrec, fonts i SHA

La responsable demana auditar UC-053, resoldre la consolidació possible i publicar
codi/documentació, sense merge, desplegament, FTP, migracions ni activacions.
S'han llegit `AGENTS.md`, README del repositori/SIF/documentació, protocol de decisions,
registre canònic, dossiers UC-053/082, fonts històriques i PR relacionades.

| Font | SHA revisat | Estat observat |
| --- | --- | --- |
| `main` | `ebc252d5fbe687741405b14262c1feddb821b272` | Base canònica d'aquesta auditoria |
| Arbre de `main` | `60d4e64bfb154c302c0308201e93bf0f9b494949` | Inventaris SIF, Intranet, documentació i control sense truncament |
| #1356 UC-082 | head `68a93862e4c7471f5afe667fe170a1814cfc3720`; merge `9dd5685d087ed291cb89e4e31411038548523208` | Integrada: comparador, panell, resolució i recuperació canònics |
| #1348 UC-081 | head `c4916933db5149b9be7cfe6e2c9cd6ec6f395052`; merge `4bf225b1eb70abbe2de52aef6d44050dcdab1028` | Integrada: lifecycle actual; les PR antigues no en proven l'absència |
| #946 UC-047 | head `1c4d21e0abf21f41a203aafb3a83a827a739b1e7`; merge `bf529eff422da73372b4441a9e2944f9456cd4b8` | Integrada: resum versionat i journal |
| #918 UC-053 | `80a78582d1559a8941e136a38f432acba16ea1ee` | Oberta/draft, contracte alternatiu no integrat |
| #992 UC-082 històrica | `9d9d57158a987315f205c2c7c480add019081c8c` | Oberta/draft; no és el productor canònic de #1356 |
| #980 diagnòstic CSV | `3a36a882a924dfd9f4b029fc54b73cb12f0305c0` | Oberta/draft; correcció `RECTIFICATIVA` |
| #997 worker WEB | `49e38d1521d84c2ed9323e99760f66605958e68d` | Oberta/draft; correcció del recompte quan perd el lease |
| #1021 regressions UC-053 | `2ac73d2d1e746b3e709d29421cb5d82206a090ff` | Apilada sobre #918 antiga; contrastada amb el HEAD #918 actual |
| #926 / #1027 UC-082 històriques | `4a1f8953a99445456ab48c2534a79a7b2c966904` / `3ce83c9fb8118792b11b5164208d771fb7b9c80a` | Obertes; no dependències runtime automàtiques del comparador actual |
| #976 manifest històric | `cc78ab8038091a57aabd55bfd0ee62a2570aa3f6` | Oberta; també omet el worker identificat en aquest tall |

També comprovats els merges #838 (`9539fa74eddb3e400434df3e6d68ed56f3698fe5`,
pont WEB.fact_rels) i #1329 (`76261957de7c39f780273b360e017fcf69965779`, UC-044).
Les referències completes i els blobs consten a les evidències d'aquest tall.

**Regles aplicades, sense política fiscal nova:**
[DEC-GOV-2026-10-11-01](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md),
DEC-UC047-STATE-2026-10-16-01 i DEC-UC082-IMPLEMENTACIO-2026-10-27-01 /
DEC-UC082-INTEGRACIO-MAIN-2026-10-27-02 al
[registre](../../../00-control/01-governanca/registre-decisions.md).
La resolució ha de provar la mateixa causa i origen, conservar la prova congelada
i delegar qualsevol reparació del resum a UC-047. No s'aprova cap reparació fiscal
o monetària general. L'autorització antiga de fusió d'UC-082 no autoritza fusionar aquest lot.

## 2. Implementació integrada, en branca i cobertura absent

La #1356 ja aporta una via utilitzable per investigar divergències d'inscripcions;
la #918 no s'ha de copiar damunt d'aquesta via. El registre canònic distingeix
expressament els dos contractes:

| Propietat | `main`, via #1356 | Via històrica #992 → #918 |
| --- | --- | --- |
| Productor / consumidor | `LegacyReconciliationComparisonService` / `LegacyReconciliationWorkflow` | Lots #992 / `SifLegacyReconciliationService` #918 |
| Tipus de run | `SIF_LEGACY` | `SIF_LEGACY_IDENTITY` |
| Font | `WEB` | `SIF_WEB` |
| Tipus d'item | `LEGACY_ENROLLMENT` | `LEGACY_IDENTITY` |
| Referència | `INSCRIPCIO:<id>` | Hash de la identitat congelada |
| Contracte de prova | `UC082-ENROLLMENT-2`, snapshot del lot i hash per inscripció | Evidència v1 d'identitat i estat auditat UC-053 |
| Resolució | `VERIFY` / `SYNC_SUMMARY` | `RECHECK` / `RECOVER_SUMMARY` |
| Entrada | Panell canònic i dues CLI | CLI privada `reconcile-legacy-divergences.php` |

**Integrat:** comparació acotada per 1–500 inscripcions, permisos de servidor,
previsualització, persistència del lot, resolució per causa, reparació UC-047,
comandaments recuperables i auditoria UC-086. També el writer/outbox d'enllaços WEB.

**En branca:** contracte més ampli de la #918 amb fonts/versionat UC-047,
inventaris per identitat, verificador econòmic compartit i resolució del seu propi
ledger. Les 301 comprovacions offline d'aquest tall no converteixen el codi en
integrat ni demostren composició amb les bases de dades actuals.

**No acreditat com a implementació completa del recorregut global:** conciliació
de totes les factures sense origen/enllaç, equivalència/migració dels dos tipus de
ledger, reparació fiscal o monetària per rectificativa/devolució/canvi de curs,
tancament global de sentinelles econòmiques i coordinació completa dels plans
històrics amb el panell actual. El comparador canònic llegeix moviments individuals
existents, però no inventa atribucions ni certifica el banc, AEAT, PDF o Moodle.

**SUPERADA PER aquest tall**, només quant a estat de codi: l'afirmació dels dossiers
anteriors que no hi ha panell/comparador/resolució canònics i que #946 encara no
està integrada. Es preserven aquests dossiers a les seves branques i els documents
de `documentacio-pendent-validacio/`; no es promocionen ni es reescriuen en bloc.
Els pendents fiscals, de cobertura global i d'entorn no queden superats.

## 3. Recorregut real i recuperació

| Etapa | Entrada, consumidor i efecte comprovats al codi |
| --- | --- |
| Accés HTTP | `/sif/reconciliacio/index.php` i `actions.php`; sessió existent d'Intranet, TTL 30 minuts, POST/CSRF, cos màxim 64 KiB, rols del servidor. Producció denegada a l'adaptador. |
| Accés privat | `sif/scripts/reconcile-sif-legacy.php` compara directament; `review-sif-legacy.php` accepta JSON per stdin per al workflow. L'accés al procés privat és la frontera d'autorització CLI. |
| Previsualització | Dues sessions SIF/WEB independents, lectures sense escriptura de negoci. Captura `factura`, `fact_rels`, pagaments/assignacions, `enrollment_fund_movement` i `inscripcions`. Notes personals substituïdes pel recompte de marcadors. |
| Confirmació | Hash actual confrontat amb preview; run/items/auditoria i terminal UC-086 dins el commit SIF. `COMPLETED` és lot calculat, no totes les causes resoltes. |
| Resolució | UUID_ITEM, causa, hash de preview individual, motiu i COMMAND_KEY. Lock per item, validació de prova congelada i reserva durable abans de qualsevol possible commit WEB. |
| Reparació | Només `SYNC_PENDING`, sense conflicte d'origen i amb writer separat autoritzat. `LegacySummaryRecoveryService::project()` opera sobre la inscripció seleccionada i les factures relacionades; no reemet factura/cobrament ni sincronitza participants aliens. |
| Verificació final | Fonts SIF/WEB presents, causa desapareguda i nova lectura després de la reparació. Sota locks SIF es verifica que snapshot i identitat de l'item són els comprovats. |
| Commit terminal | `reconciliation_item`, `legacy_reconciliation_command`, `sif_audit_event` i terminal UC-086 es confirmen conjuntament. Resultat recuperable per COMMAND_KEY. |

Les captures dels dos servidors són seqüencials, no una transacció distribuïda.
El resum estructurat UC-047 té revisions, estat/historial WEB i journal SIF; el
comparador canònic acotat usa els marcadors i dimensions exposats pel seu snapshot,
**no és equivalent al classificador de sis taules de #918**.

### Errors i què es conserva

- Entrada/rol/CSRF/sessió invàlids: denegació de l'adaptador; no inferir permís
  del JSON. Errors HTTP/CLI sense SQL ni secrets.
- Esquema/font indisponible: no hi ha un lot falsament correcte; les transaccions
  pròpies de lectura es desfan quan correspon.
- Causa present o font absent: l'item no es resol. Una reserva de comandament
  ja confirmada continua disponible per investigar/reprendre.
- Commit WEB fet i terminal SIF fallit: UC-047 conserva el journal; el comandament
  queda pendent. Les reserves noves conserven el hash de l'evidència de l'item i
  només es reprenen si encara concorda. La petició de recuperació pot tenir
  REQUEST_ID/CORRELATION_ID nous: el vincle és item + COMMAND_KEY. Es comprova
  l'estat aplicat abans de repetir una reparació.
- Comandament `PENDING` antic amb `RESULT_JSON=null`: 409 abans de consultar
  les fonts de negoci o reparar-les. Es conserva l'intent antic; cal una nova
  previsualització revisada i un COMMAND_KEY nou. Si WEB ja s'havia corregit,
  el nou comandament verifica i tanca sense tornar a executar el writer.
- Resposta perduda després del terminal: el replay retorna el rebut completat;
  aquest lot confronta el rebut amb l'item, les columnes del comandament i un
  únic event terminal d'auditoria, inclòs `after_hash`. No rellegeix les fonts
  vives per reconstruir un rebut històric.
- Prova d'item/run alterada o canvi durant la verificació: 409, sense resolució
  terminal indeguda. Els formats aliens/futurs necessiten el seu consumidor explícit.

**Documents i notificacions:** aquest resolutor no genera PDF/QR, correus,
notificacions AEAT ni altes acadèmiques. Registra evidències i estat de conciliació.
La correcció fiscal, bancària, documental o d'accés es fa al seu cas d'ús autoritzat;
la presència d'aquests serveis al repositori no acredita que UC-053 els executi.

### Subrecorregut dels enllaços WEB

`InvoiceRepository::createInvoiceGraph()` encola el UUID de factura dins la
transacció fiscal quan l'outbox està autoritzada. El worker privat
`sync-web-invoice-relations.php` fa claim amb lease, crida el writer WEB i confirma
DONE/RETRY/REVIEW_REQUIRED/SKIPPED amb token i event. Els reintents no creen
factures o pagaments. El defecte de recompte de #997 no és una prova que el writer
hagi duplicat cap factura: és un fals recompte d'operació finalitzada quan el
claim ja no li pertany. L'omissió del worker al manifest és un problema addicional.

## 4. Correcció consolidada en aquest lot

**CORR-UC053-CANONICAL-ANCHOR-2026-10-28**, correcció del contracte ja vigent,
base `LegacyReconciliationWorkflow.php@d83dda00c5406db1adf093baee59750cb1399ac2`.

El codi anterior carregava l'item amb un filtre de tipus de run i una referència
`INSCRIPCIO`, però no comprovava el contracte complet. A més, tornava a llegir
l'item sota lock i no usava aquesta lectura per detectar un canvi d'identitat.
La prova reproduïda verificava una inscripció i podia resoldre una altra després
d'un canvi coherent de l'item/run entre lectures.

La correcció restringeix la resolució al run WEB completat i item/versió/codi
canònics, confronta les columnes amb la prova congelada, recomputa els hashes
del productor i manté la mateixa identitat fins al commit. Reconstrueix l'ordre
original dels camps JSON per tolerar la reordenació dels objectes de MySQL sense
modificar els hashes històrics. Els replays també validen identitat física,
resultat, actor, acció i prova disponible del comandament. La mateixa suite
produeix **14 PASS / 47 FAIL** sobre el blob base i **61 PASS / 0 FAIL** sobre
la candidata; són comprovacions locals del workflow real amb dependències simulades.

### Reserva, recuperació i compatibilitat

La reserva durable nova escriu, en el mateix INSERT i al camp JSON ja existent,
`contract=UC053-CANONICAL-RESERVATION-1`, `phase=RESERVED` i
`item_evidence_hash`. El fingerprint d'entrada del comandament es conserva.
No cal DDL nou. L'anchor es comprova abans de qualsevol nova lectura de fonts
de negoci o reparació, i es torna a comprovar la identitat de l'item sota lock
abans del terminal. Això tanca també la deriva entre dos intents separats.

| Estat persistent | Comportament de la candidata |
| --- | --- |
| `PENDING` nou, reserva i evidència coherents | Pot reprendre l'intent i verificar el que ja s'ha aplicat. |
| `PENDING` amb evidència canviada | 409; no consulta ni repara fonts de negoci amb aquella autorització. |
| `PENDING` antic, sense anchor (`RESULT_JSON=null`) | 409; conservar intent i tornar a previsualitzar amb una clau nova. No inventar ni emplenar retrospectivament una prova. |
| `COMPLETED` nou | Rebut, item, comandament i event terminal únic han de compartir prova, acció, actor i `after_hash`. |
| `COMPLETED` antic sense anchor | Replay admès si tampoc l'event antic porta anchor i la resta de comprovacions són coherents. |
| Terminal absent, ambigu o inconsistent | 409; el JSON del comandament no és suficient per declarar èxit. |

La cerca del terminal limita a dos resultats per detectar ambigüitat i compara
COMMAND_KEY amb semàntica binària, coherent amb el DDL existent. La sintaxi i
el pla SQL en MySQL real, els locks i la concurrència són **NO EXECUTAT** en
aquest tall; la prova PDO valida el flux i les decisions de l'aplicació.

No hi ha classe runtime nova ni dependència per copiar des de `codi-drive`.
S'afegeix la regressió executable
`sif/tests/run-uc053-canonical-resolution-boundary-no-db.php`.
El detall final dels reintents i els recomptes són a l'evidència del mateix lot.

## 5. Procedència i promoció selectiva

La [matriu per fitxer](07-matriu-consolidacio-2026-10-28.json) fixa origen, destí,
blobs, classificació, acció, dependència i prova. Resultat del contrast:

| Família | Classificació i acció |
| --- | --- |
| Comparador, workflow, CLI/panell UC-082 i dependències UC-047 / pont WEB | **Ja consolidats** a main. El workflow és **adaptat** per la correcció d'aquest lot. |
| Motor, fonts i CLI de #918 | **Pendents de promoció coordinada** del contracte propi. No sobreescriure el panell de main ni barrejar tipus d'item. |
| Worker ja canònic | **Pendent de promoció al paquet**: falta la seva entrada al manifest; el canvi funcional de recompte pertany a #997. |
| Diagnòstic CSV i tests auxiliars | Correccions **en branca**, #980/#997/#1021. No duplicades. |
| `facturacio-comprovar-idpags.php` de codi-drive/original | **Substituït** com a solució UC-053. Mateix blob històric; pantalla TPV amb URL fixa de producció. No es promociona. |
| Endpoints antics de guardar/guardar-enviar dades econòmiques | **Substituïts** per tombstones 410. No restaurar GET econòmics ni SMTP antic. |
| `efectuarPagament.php`, `Intranet.php`, callback simple WEB | **Adaptats**: es preserven guards 503/410, procedència i millores. La diferència de l'origen no es classifica com a error. |
| Callback GRUP antic que emetia factures directament | **Substituït** pel camí durable SIF. No copiar escriptures fiscals antigues. |
| Fitxa/UML històrics UC-053 | **Pendent de determinar/revalidar** fora de les afirmacions acotades superades aquí. |

No s'ha trobat cap peça legacy necessària per a aquest lot que pugui promocionar-se
fora dels fronts propietaris. `original/` i `codi-drive/` queden intactes.

## 6. Defectes amb un altre front propietari

S'han inventariat 192 PR obertes i 8.936 entrades de fitxers, sense errors de
paginació. Cap PR oberta toca les dues classes canòniques noves; el panell sí
solapa #992 i el manifest PAY solapa 30 PR. No es modifica cap d'aquestes rutes
compartides en aquest lot. La reconsulta anterior a publicar detecta 193 PR,
amb #1387 nova i un HEAD nou de #1295; s'han rellegit tots els seus fitxers i
no afegeixen cap solapament amb aquest lot. Els dos talls es conserven a l'evidència.

| ID | Fitxer i prova | Estat/dependència |
| --- | --- | --- |
| UC053-CSV-RECTIFICATIVA | `documentacio/05-bases-de-dades/diagnostics/exports_4bd_2026_10_11/reconcile_4bd.py`; el test #980 falla 2 casos a main i passa 6/6 a la branca | Incorporar/coordinació #980; no hi ha correcció competidora aquí |
| UC053-WORKER-LEASE-REPORT | `sif/scripts/sync-web-invoice-relations.php`; `finish=false` encara incrementa processats a main. Test #997: main 5 PASS/4 FAIL, branca 9/9 PASS | Incorporar/coordinació #997; la prova executa el bucle real amb I/O simulat |
| UC053-RELEASE-WORKER-OMISSION | `sif/config/pay-domain-deployment.json@191a72fcebd2cc1257ab5bd2c2bc9bf11fd00738`; `sifFiles` no conté `scripts/sync-web-invoice-relations.php` | FAIL estàtic executable a main i també #976; coordinació amb propietaris del manifest i #997 |
| UC053-CONTRACT-COEXISTENCE | #918/#992/#1027 i panell #1356 tenen contractes diferents | Decidir/promocionar explícitament el contracte que correspongui; cap equivalència automàtica ni merge massiu |

La prova mínima de paquet es pot repetir, sense crear cap release:

```sh
node -e 'const fs=require("node:fs"); const m=JSON.parse(fs.readFileSync("sif/config/pay-domain-deployment.json","utf8")); const p="scripts/sync-web-invoice-relations.php"; console.log({path:p,inSifFiles:m.sifFiles.includes(p)}); process.exit(m.sifFiles.includes(p)?0:1)'
```

## 7. Proves i límits

[Resultats, ordres, SHA i logs del tall](../../05-proves-i-evidencies/UC-053/2026-10-28-auditoria-main/README.md).
S'han utilitzat fitxers i dependències descarregats per SHA immutable i bytes
verificats com a blobs Git, en snapshots separats. No és un checkout integral
de totes les aplicacions ni una release construïda.

- **PASS local:** regressió nova del workflow contra la candidata; control negatiu
  sobre el blob base; suites UC-053 de #918 i composicions de contracte explícites;
  diagnòstic #980, bucle worker #997 i panell JavaScript de main.
- **FAIL vigent a main i no reparat per aquest lot:** regressions de #980/#997 i
  entrada del worker absent al manifest. No convertir aquests resultats en PASS
  perquè les seves branques sí que passin.
- **Revisió estàtica:** traça de classes, adaptadors, persistència, índexs de
  fitxers/PR i procedència. No equival a validació funcional al hosting.
- **NO EXECUTAT:** suite MySQL/HTTP `run-uc082-mysql.php`, locks i commits reals
  entre dos servidors, proves CI remotes, build estricte complet, navegador real, grants,
  SMTP, AEAT, PDF, TPV, migracions, hosting i desplegament. Els 69 PASS MySQL de
  #1356 són històrics, no proves reexecutades sobre aquesta correcció.

Les verificacions d'entorn ajornades al registre i #1239 continuen ajornades.
No s'han sol·licitat credencials, executat DDL, activat flags ni fet proves reals.

### CI automàtica observada després de publicar

GitHub ha creat 17 execucions automàtiques sobre `e4acc336…`, totes amb conclusió
`failure`. Els 20 jobs/checks associats no tenen runner assignat (`runner_id=0`)
ni passos (`steps=[]`); dos workflows addicionals del recompte de 17 no creen
cap job. Per tant, **FAIL de CI, proves no executades**: aquests estats no són
una regressió de test demostrada ni un PASS remot. Els logs focals no estan
disponibles i la causa detallada no s'ha pogut llegir amb l'accés disponible.
No s'atribueix el bloqueig a facturació, permisos o sintaxi sense evidència.

Els 17 fitxers de workflow tenen el mateix blob a base i candidata. En dos
d'ells s'ha reproduït **FAIL estàtic YAML** amb PyYAML 6.0.3, tant a base com
a candidata: `uc106-verified-campus-binding-no-db.yml` i
`uc088-single-recipient-payment-fraction-no-db.yml`, per noms de pas amb
`: ` sense cometes. Són defectes preexistents fora del canvi UC-053; no s'han
modificat. Són compatibles amb els dos runs sense jobs, però no expliquen
per si sols el bloqueig dels altres 20 jobs.

[Verificació de la publicació](../../05-proves-i-evidencies/UC-053/2026-10-28-auditoria-main/publication-verification.json)
i [estat de CI amb IDs i límits](../../05-proves-i-evidencies/UC-053/2026-10-28-auditoria-main/publication-ci.json).
No s'han rellançat workflows ni ampliat les verificacions d'entorn ajornades.

## 8. Configuració, dades i validació posteriors

Després de publicar el codi i quan la responsable autoritzi l'entorn:

1. Reconciliar les PR propietàries i la llista del paquet; conservar el SHA exacte
   de la candidata i el que finalment es desplegui. Verificar que no es recupera
   cap ruta legacy retirada.
2. Verificar parella SIF/WEB del mateix entorn, PDO amb excepcions, taules InnoDB,
   esquema run/items/auditoria, taula `legacy_reconciliation_command` i journal
   versionat UC-047. L'esquema del repositori no prova migració al servidor.
3. Configurar, segons rols ja autoritzats, `SIF_RECONCILIATION_READ_ROLES` i
   `SIF_RECONCILIATION_MANAGE_ROLES`. Validar sessió signada, CSRF, TTL i denegació
   de producció; no ampliar permisos des d'aquesta auditoria.
4. Per a reparació de resums, validar l'escriptor WEB separat i els seus grants
   (`SIF_UC047_WEB_WRITE_*`), mantenint OFF fins a autorització. Per al pont
   d'enllaços, validar `WEB_BRIDGE_WRITE_*` i els flags
   `SIF_WEB_FACT_RELS_OUTBOX_ENABLED` / `SIF_WEB_FACT_RELS_WORKER_ENABLED`.
5. Fer fixtures per factura abans de cobrament, fraccions, PACK/GRUP per
   inscripció, rectificativa, assignació individual, font absent, causa que
   persisteix, font canviant, JSON reordenat per MySQL i contracte aliè.
6. Provar pèrdua de resposta abans/després de commit WEB i terminal SIF,
   concurrència entre actors, deriva del mateix UUID_ITEM i fencing del worker.
   Incloure reserves noves recuperables, un `PENDING` antic sense anchor i
   rebuts antics/nous contrastats amb l'auditoria. Comprovar que no hi ha nova
   factura, CHARGE, correu o reparació aliena. La recuperació d'un pendent antic
   exigeix nova preview i clau; no editar el ledger per simular la prova absent.

**Criteri de lliurament:** aquest lot resol el defecte canònic reproduït i publica
la traça actualitzada. La integració de les dependències, les decisions de
coexistència/cobertura i l'acceptació posterior són pendents explícits;
l'existència d'aquest dossier no tanca UC-053.
