# UC-008 — Preparació durable provisional OFF/DEV, implementació i límits (21/10/2026)

**ESTAT:** implementació del protocol candidat a #1176, no a main; **proposta de decisió no aprovada**. No s'ha aplicat cap migració/DDL, no s'ha activat cap flag ni fet merge/desplegament. UC-008 **NO-GO** de l'entorn.

## 1. Font canònica i abast

- Repositori: orgmeriemprismacat-del/verifactu.
- Branca: integration/uc008-uc081-selective-20261018 (PR #1176 OPEN/DRAFT).
- Tall anterior a aquest lot: a58f0d193f5c74301cc52e7eaf4d2b345ee9a7d5.
- Decisió proposada PENDENT: 00-control/01-governanca/DEC-UC008-DURABLE-PREPSUBMIT-PENDENT-2026-10-21.md.
- Dependències preservades: #920 lifecycle/journal, #864 UI original, #1159 evidències, #1023 menú, #819/#1193 projector; fonts antigues #236/#315 només històriques. #758 i #663 integrades a main.

## 2. Implementació nova publicada (blobs Git revisats)

| Ruta canònica | Blob SHA | Funció |
| --- | --- | --- |
| sif/src/Service/IncidentCommandPreparation.php | 575c734d0bbb21e665ebde132314c30ed19e4341 | Servei de reserva immutable, actor, hash, relectura de journal, COMPLETED_AT |
| sif/public/sif/incidencies/actions.php | 2672779e25c49bc4aed2f11f4b9a3c47bd5958fe | POST prepare/prepared_status i assertPrepared abans de cinc mutacions només quan està activat |
| sif/public/sif/incidencies/index.php | b51d4d27828953d09e7539e9fe18a01914735f0e | Capacitat DEV exacta, exposada com a dada no secreta |
| sif/public/sif/incidencies/app.js | a22637ae692378cf4a7ea2f027bfc67f23bae65c | Prepare abans del POST, lectura de recuperació entre sessions, bloqueig previ a primera lectura |
| sif/tests/run-uc008-durable-prepare-no-db.php | b3839372d421e924e0fb2a3eaca4262ac | Proves PHP amb FakePDO, PREPARADES però execució nativa no acreditada |
| sif/tests/run-uc008-durable-browser-contract.cjs | ce7f6c7d9a4da0782807fec9d59d023d252f5189 | 11 regressions V8 del transport/UI |
| sif/tests/run-uc008-durable-source-contract.cjs | ba0a6742a78831a797189fc55c4e2bf77badb0f9 | 23 invariants estàtics de seguretat |
| .github/workflows/uc008-integrated-offline.yml | d9ce7e4a3c4f5623fba1143c3c301aa808d8a4b0 | Lint i runners nous sense MySQL ni xarxa |
| 00-control/01-governanca/DEC-UC008-DURABLE-PREPSUBMIT-PENDENT-2026-10-21.md | 7fdb6d7870c9fd3f34f4b37d96e2330e56cd3c39 | Model proposat i criteris pendents de decisió |

Les vies d'incidència SIF/AEAT/Redsys ja existents i la implementació propietària #920 es preserven, sense afegir writers fiscals ni restaurar versions originals/codi-drive.

## 3. Flux nou, exclusiu del prototip DEV

1. La sessió PAY valida actor/rol/CSRF; el panell mostra funcionalitat durable NOMÉS si SIF_UC008_DURABLE_PREPARE_ENABLED és literal 1 i SIF_ENV és dev/development.
2. La UI desa identitat no sensible de la comanda en sessionStorage segons el contracte anterior; el transport fa primer POST prepare amb exactament el JSON que s'enviarà després. La reserva al servidor guarda només actor, clau, correlació, tipus, incident i hash del JSON original, mai notes ni referències d'evidència.
3. Si i només si la reserva té resposta vàlida, s'envia el POST original. Al servidor, les mutacions de gestor exigeixen l'ordre preparada amb mateixa identitat, actor i hash. No es crea una segona implementació del lifecycle.
4. **SUPERADA PER la correcció de prova de payload del 21/10:** preparada_status comprova la identitat del journal, però mentre no existeixi un vincle criptogràfic comú per al contingut original manté REVIEW_REQUIRED, conserva COMPLETED_AT=NULL i no allibera la reserva. READY només indica que aquest actor no té una preparació activa. No retorna la clau.
5. En un dispositiu diferent del mateix actor, sense sessionStorage original, el primer refresh exigeix consultar prepared_status ABANS d'autoritzar noves ordres. Una preparació sense journal confirmat retorna REVIEW_REQUIRED i bloqueja; cap absència de journal no permet crear una nova clau.
6. Error de preparació, BD no disponible, esquema no aplicat, error de sessió/CSRF, desajust de hash/actor, col·lació o estat desconegut: NO s'envia una ordre nova en la UI del prototip.
7. Un opt-in explícit a fora de DEV retorna indisponibilitat davant mutacions, en lloc de fer fallback al writer anterior. La flag NO ha estat activada ni cap env modificat.

## 4. Proves executades i no executades

| Àmbit | Resultat | Qualificació |
| --- | --- | --- |
| Cinc runners JS preexistents del panell després del canvi | **132/132 PASS** | V8 i dobles Node/DOM/HTTP/Storage; no browser real |
| Runners nous de preparació web | **11/11 PASS** | V8 amb funcions exactes del JS; cap POST extern |
| Runner estructural nou | **23/23 PASS** | Anàlisi de blobs exactes de la branca |
| Suite PHP FakePDO run-uc008-durable-prepare-no-db.php | **14/14 PASS (PHP 8.4.24 CLI)** | FakePDO, els dos blobs de codi i runner exactes; no MySQL |
| PHP lint i test en GitHub Actions nou | **NO ACREDITAT** | L'estat dels jobs Actions i logs s'ha de reconsultar; no deduir PASS |
| MySQL 8, dues connexions, lock, col·lació, generated column | **NO EXECUTAT** | No existeix encara esquema real autoritzat |
| Navegador/HTTP, HMAC/CSRF/sessió, actor canviat, PRE | **NO EXECUTAT** | Verificacions d'entorn expressament pendents |
| AEAT, SMTP, Redsys, PDF o dades reals | **NO EXECUTAT** | Fora d'aquest lot, no activar |

A la preparació de les proves simulades s'ha ajustat el fixture de previous-session perquè representi expressament durablePrepare=false; i la regressió pending comprova només la branca de confirmació del journal original, no la porta READY del nou ledger. No s'han reduït les denegacions de producte.

## 5. Dependències encara necessàries per a GO

La proposta física amb ACTIVE_ACTOR_HASH únic i clau idempotent binària és només un document de revisió, **no una migració executada**. Cal autorització explícita per DDL, prova del model real amb MySQL 8, coherència de transaccions i journal sota concurrència, retenció i privadesa, i un procediment de revisió manual per a PREPARED mai enviat. El sistema no autoritza un retry nou perquè no vegi l'acció al journal.

També s'ha de resoldre la migració de les identitats de notificació #819, el menú/rols PRE, la verificació de revisions al hosting i els E2E de gestor amb dades sintètiques. La implementació en branca i els controls V8 no acrediten funcionalitat desplegada. Sense autorització expressa, cap merge, FTP, flags, schema o escriptura de BD.

**Conclusió:** nou codi d'implementació funcional preparat a la integradora i desactivat; arquitectura física, verificació nativa i activació pendents. UC-008 NO es pot declarar completa ni desplegable.


## 6. Execució nativa independent amb SHA exacte — addenda 21/10

Una còpia de treball local de la classe nova i del runner FakePDO s'ha comparat amb el SHA de blob Git publicat en la PR, **sense diferències**:

- Servei sif/src/Service/IncidentCommandPreparation.php: **575c734d0bbb21e665ebde132314c30ed19e4341**.
- Runner sif/tests/run-uc008-durable-prepare-no-db.php: **b3839372d421e924e0fb2a5fa1b2a3eaca4262ac**.
- PHP **8.4.24**, lint dels dos fitxers **PASS**, runner executat: **14 PASS / 0 FAIL / exit 0**.
- Abast concret: flag OFF/DEV exacta; prepare sense notes persistides; prepare idempotent; payload diferent 409; candidat SQL case-insensitive amb bytes diferents 409; un actor amb una sola reserva activa; prohibit executar sense preparació; REVIEW_REQUIRED per absència de journal; relectura actor-bound i COMPLETED_AT quan existeix justificant exacte; segon actor no allibera; journal casefold no confirma; rol denegat 403; identitat errònia 422; taula absent falla tancat.
- L'única dependència externa és un autoloader mínim local amb els mateixos espais de noms i la SifException canònica per executar les dues fonts exactes. El FakePDO és simulació de SELECT/INSERT/UPDATE i de duplicat 1062, **NO MySQL/InnoDB, HTTP ni navegador**.

La suite offline nova queda **PROVADA NATIVAMENT EN AQUEST ABAST**, però no canvia l'estat NO-GO perquè no s'ha creat/aplicat esquema, no s'ha resolt la revisió manual de PREPARED sense journal ni executat proves MySQL de dues connexions. El workflow Actions pot continuar en failure sense steps i això no equival a regressió demostrada.


### Verificació de sintaxi addicional de l'endpoint exacte

També s'ha reproduït la font íntegra de sif/public/sif/incidencies/actions.php amb hash Git **2672779e25c49bc4aed2f11f4b9a3c47bd5958fe**, coincident amb el blob publicat de #1176. PHP 8.4.24 amb php -l: **PASS**. Això valida la sintaxi de l'endpoint que distribueix prepare/prepared_status, però no és un test HTTP amb sessió/CSRF/BD. El servei i el runner continuen amb els dos lint PASS i **14/14 proves PHP simulades PASS**.


## Addenda — recuperació sense fals positiu de payload, 21/10/2026

El codi anterior de IncidentCommandPreparation::status marcava COMPLETED_AT després de trobar al journal la mateixa identitat. **SUPERADA PER** la correcció publicada: la identitat sola no prova el hash de contingut; el servei no escriu COMPLETED_AT en aquest prototip i retorna REVIEW_REQUIRED, fins i tot amb journal_identity_confirmed=true. PAYLOAD_SHA256 correspon al JSON HTTP; el PAYLOAD_HASH d'UC-081 correspon a la projecció del lifecycle, no al mateix missatge. L'actor no queda desbloquejat sense una futura prova comuna aprovada. Cap regla de retry nou introduïda.

SHA del servei revisat: 38e186393969117a0872ab6f0eab2f3f7afd805c; del runner FakePDO: 6514612ce0106f95ecbe5c1940218971c2eda500. PHP 8.4.24 natiu sobre aquests blobs byte-idèntics: sintaxi PASS, **22 PASS / 0 FAIL**. Control negatiu substituint només el servei pel blob anterior 2b1dc83a5789e0ccc976fd68edb14ada1e384bf5: **20 PASS / 2 FAIL**, els dos casos de fals READY. Contracte estàtic sobre fonts actuals: **35 PASS / 0 FAIL**. Aquestes proves no són MySQL real, concurrència ni HTTP. Decisions i migració segueixen PENDENTS; flag OFF/DEV.
