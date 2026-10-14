# UC-111 — Auditoria de fronteres, consolidació i control de vigència

**Data:** 14/10/2026. **Estat:** correccions acotades en branca; UC-111 oberta, NO-GO de desplegament. Aquesta revisió nova no presumeix l'acceptació dels informes anteriors.

## 1. Tall, fonts i límit efectiu

- Repositori: `orgmeriemprismacat-del/verifactu`.
- `main` revisat i rellegit abans de publicar: `78e6878c15b86092f80fc294c69df74a97a77d6c`; arbre `b67889ed369c932ac3bc1830112b423cca759050`.
- PR #825 **fusionada** el 13/10/2026 a les 12:38:57 UTC; head `ff45b5ab59628eb632cc4d7572e51c9fd49b21fa`, merge `8680b6e9076117ca7f89568e5208657442c6087b`. La font #820, head `8c6505d559b584b023739786c050228b715a2396`, no és una nova implementació a reintegrar.
- Consultats `AGENTS.md` (blob `c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3`), el registre de decisions en l'abast retornat, el protocol DEC-GOV-2026-10-11-01, els README dels canals/nucli/documentació, la matriu P1 i les fitxes 00/01/README d'UC-111. No es declara lectura exhaustiva de tot el registre ni revalidació de tots els dossiers històrics.

**Abast efectivament treballat:** A111-02, frontera del justificant; A111-03, writer de secretaria i entrada de projecció; lectura del contracte de concessió i lliurament A111-04/05. La inspecció del productor d'alta A111-01 i dels circuits posteriors A111-06…12 **no és exhaustiva**. Aquest lot no tanca el recorregut sencer ni afirma que les parts no inspeccionades siguin absents.

Execució sobre una **còpia local selectiva** de fonts completes, amb SHA Git de blob contrastat; no sobre un checkout integral. PHP CLI 8.4.24. No s'ha accedit a cap BD, hosting, SMTP, Redsys o AEAT. Les proves amb `mysqli` són dobles en memòria i no reprodueixen les coercions, el motor ni els locks de MySQL.

## 2. Regla conservada i substitució documental

Es conserva el contracte observat a `NovicePromotionGrantService`: JASOM origen, validació de secretaria, participant concordant i import íntegrament conciliat abans de concedir un **dret promocional futur**, no un descompte retroactiu al mateix JASOM. Declarar-se novell, aprovar un títol, obrir PAY o tornar de Redsys no equival a concedir-lo. El servei manté el dret existent en replay de l'origen i la unicitat per titular. No s'han canviat imports, fraccionament, caducitat, titularitat, qualificació fiscal ni la política d'ús posterior.

**SUPERADA PER aquesta revalidació:** només les afirmacions d'integració dels apartats 12–13/10 del README que deien «handler no hi és» o «journal/guards a candidata». Els fitxers són a `main` després de #825, però l'entrada és inactiva i les connexions pendents continuen obertes a #311/#755. No se supera tota la fitxa funcional ni s'esborra l'històric.

També es precisa el contrast d'A111-02: el blob de `original/web/ajax/enviarImatgeSocRecentTitulat.php` al tall actual és `7be648bf2cf8b8b8375e782c6eaaf5d731f1e3b1`, **no** `5719ff2b…`. El canvi visible de destinatari literal respecte de `codi-drive` no constitueix una adaptació segura de custòdia.

La suspensió preventiva d'una entrada insegura no és una exclusió comercial ni una aprovació del circuit final. Les decisions de fraccionament i la separació WEB/PAY del mateix entorn no es modifiquen.

## 3. Recorregut real contrastat, errors i recuperació

### Alta i justificant

`web/ajax/enviarInscripcio.php` conté la declaració novell i dependències de l'alta; només se n'ha llegit el tram inicial. L'encadenament complet fins a `NovicePromotionEnrollmentStager` queda **pendent de determinar en aquesta revisió**, no classificat com a absent per una cerca sense resultats.

A `main`, `web/ajax/enviarImatgeSocRecentTitulat.php` construeix un nom amb dades rebudes, conserva l'extensió aportada i crida `move_uploaded_file` a `resguards/`. Retorna una ruta i després consulta configuració de correu i instancia el sender llegat. En aquest fitxer no es veu autorització de titularitat, vinculació autenticada de matrícula, política de MIME ni crida al servei privat SIF. El camí públic de la imatge del missatge tampoc coincideix amb el directori de destí. És una troballa estàtica del codi, no una explotació demostrada al hosting.

**Canvi del lot:** la mateixa ruta canònica retorna 503 amb `UC111_PRIVATE_EVIDENCE_BRIDGE_PENDING`, `document_stored=false`, `mutation_performed=false` i `notification_queued=false` abans de qualsevol dependència. No modifica documents ja existents ni permet reactivar el codi antic mitjançant una flag. La interfície consumidora, el missatge recuperable i el substitut privat encara requereixen integració; el 503 no és un upload satisfactori.

El tram llegit de `NovicePromotionEvidenceService::store()` ja prepara metadades abans d'escriure bytes privats, reutilitza la clau idempotent i tracta `PREPARED/FAILED/READY`. Necessita UUID de validació pendent, uploader autenticat, finalitat, retenció i storage privat. **Un camí local al servidor SIF no és un transport WEB→SIF**: falten la vinculació, el transport i els consumidors verificats. No s'ha inventat aquest pont amb un include entre servidors.

### Secretaria i projecció

`intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php` retorna **503 incondicional** abans d'includes i sessió. El cos històric unreachable encara invoca el mètode d'Intranet potencialment emissor de correu abans de `projectDecision`; no s'ha reactivat ni substituït per una segona implementació coordinadora.

El writer separat `LegacyNoviceDecisionWriter::apply()` treballa sobre connexió WEB dedicada: bloqueja exactament una fila `recent_titulat` unida a una matrícula JASOM, permet pendent→aprovat/denegat, reutilitza la mateixa decisió i rebutja la contrària. UPDATE compare-and-swap i una sola fila afectada; tanca statements i fa rollback en error. **Defecte corregit:** abans convertia el resultat a enter i després el validava. Això admetia estats no canònics en les fixtures i podia retornar un `REUSED` fals. Ara només accepta enters 0/1/2 o les cadenes literals equivalents, abans del cast. La prova no implica que un esquema MySQL correcte permeti tots els valors sintètics.

`/api/novice-promotion/manage.php` accepta POST amb autenticació interna, rols de gestió, acció `project_decision`, una sola operació CURS/JASOM i lectura legacy autoritativa per al projector. **Defecte corregit:** `positiveInt` ja no transforma decimals, notació científica o valors desbordats en una altra identitat; conserva enters positius i la representació decimal canònica dins del rang PHP. L'autenticació, la projecció i el contracte de resposta no es canvien.

El `request_id` funcional es valida a l'API però aquest controlador **no el vincula al journal durable**. El tram `begin()` de `NoviceSecretaryDecisionJournalRepository` sí que vincula actor, decisió, operació i matrícula mitjançant fingerprint i bloquejos. No s'ha demostrat un consumer que coordini aquest journal, el writer, el projector i l'outbox a través de l'entrada actual. Recuperar una fallada WEB→SIF no és repetir cegament l'UPDATE o el correu; segueix la dependència #755/#311. El reconciliador citat als dossiers anteriors no s'ha executat ni revalidat íntegrament en aquest lot.

### Cobrament, concessió, documents i avisos

La frontera econòmica segueix sent SIF: `factura`, `fact_rels`, `payment_transaction` i `payment_allocation`; el grant llegeix factures emeses/pagades i CHARGE menys REFUND confirmats. Escriu `commercial_entitlement`, `novice_promotion_grant`, `commercial_entitlement_event` i l'enllaç de `discount_validation`. El recorregut concret productor de pagament→concessió postcommit **no queda acreditat de cap a cap** per haver llegit aquest servei. No s'ha creat cap factura, pagament, assignació ni PDF en aquesta tasca.

Es distingeixen l'**avís de decisió de secretaria** i el **lliurament del codi promocional després del cobrament**. `NovicePromotionPrivateMailWorker` reclama un intent, revalida el dret/destinatari/factures, desxifra el codi existent amb clau privada i el passa a una interfície de transport. El `NovicePromotionDeliveryAttemptService` té claim, backoff, límit d'intents i comprovació de claim vigent. No retorna el codi al navegador ni crea un segon dret en un reintent de correu.

**Límit concret:** el worker actual admet que un timeout SMTP pugui causar reenviament del mateix codi. Una acceptació seguida de fallada en persistir exigeix reconciliació; un claim obsolet es pot reclamar després del termini. Això no és una garantia d'email exactly-once. No s'ha verificat el runner/transport real UC-111 ni executat dos workers. La PR #841 és un altre circuit i exclou explícitament UC-111: no es pot atribuir el seu SMTP al lliurament del codi novell.

## 4. Matriu de consolidació i procedència

Les rutes s'interpreten dins del repositori; «consolidat» descriu ubicació/versionat, no activació ni prova E2E.

| Fitxer o dependència necessària | Classificació i decisió d'aquest lot |
|---|---|
| `intranet/LegacyNoviceDecisionWriter.php` | **Adaptat**. Base `b2228533264d90439ee3cd4d79cda455644e312a`; es preserva el writer nou sense SMTP, amb validació prèvia al cast. No restaurar el mètode monolític d'Intranet. |
| `sif/public/api/novice-promotion/manage.php` | **Adaptat**. Base `285c42cfcd652e2c397d6af3b821b99d7ed1f816`; correcció acotada d'ID, no nou projector/coordinador. |
| `web/ajax/enviarImatgeSocRecentTitulat.php` | **Substituït preventivament** per quarantena. Base canònica i `codi-drive/web-actual/` idèntiques: `5719ff2b7d198f2a19ba8634141ebd9f2d1df476`. Original `7be648bf2cf8b8b8375e782c6eaaf5d731f1e3b1` conservat. Pont privat **pendent**, no promoció cega. |
| `intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php` | **Ja consolidat, inactiu**. Blob `82cc9ad748c8bffe9ad78b451285c0404912f12e`. Sense canvis; mantenir 503 mentre falti el tall coordinat. |
| `sif/src/Repository/NoviceSecretaryDecisionJournalRepository.php` | **Ja consolidat**, blob `68b96c759bfafa6d76d4c88aa2dfe7956597e5b2`. Inspecció parcial de `begin`; connexió i checkpoints E2E no acreditats. |
| `sif/src/Service/NovicePromotionEvidenceService.php` | **Ja consolidat**, blob `47544cff5e2308bb7465b7c6bb519b5f8c0908fb`. Custòdia existent a reutilitzar; manca el pont verificat amb l'entrada WEB. |
| `codi-drive/intranet-actual/SifInternalNovicePromotionClient.php` | **Pendent de promoció/adaptació** amb dependències, blob `111ce9277c49daccffb8516b575cdf698f5f34a8`. No incorporat en aquest lot; el handler el cita però resta inactiu. |
| `codi-drive/intranet-actual/SifInternalUsocClient.php` | **Pendent de determinar l'adaptació compartida**, blob `ffa8f1a657b9ece9c17e55cfff68f30721c96536`. És dependència del candidat, també conté altres accions: no copiar en bloc per resoldre UC-111. |
| `sif/src/Service/NovicePromotionGrantService.php` | **Ja consolidat**; contracte de concessió llegit, productor i acceptació final no demostrats. Sense canvi de regla ni imports. |
| `sif/src/Service/NovicePromotionPrivateMailWorker.php` | **Ja consolidat**, blob `0f499fab0727df1e73e10d58bfe546ab628e1c3c`; transport/execució efectiva pendents de contrast. |
| `sif/src/Service/NovicePromotionDeliveryAttemptService.php` | **Ja consolidat**, blob `1f1e3fb52062c8a1248dfd99b81b32e0e2191824`; política existent preservada, no garantia exactly-once. |
| Alta completa, JS/pàgines de secretaria i consulta, A111-06…12 | **Pendent de determinar** en aquest lot. No declarar absents, complets o fora de prioritat per inferència. |
| Test estructural del writer | **Adaptat** al nou guard, base `80c7abcba12d1ddd9c189e917564339b194d0c97`. El runner complet exigeix el fitxer legacy real; no s'ha simulat per obtenir un fals PASS. |
| Tres tests nous i `sif/tests/run-uc111-boundaries.sh` | **Nous**, controlen fonts reals del canal amb fixtures/funcions pures. Sense DB, mail ni dependències de producció noves. |

## 5. Altres fronts: evitar implementacions competidores

| Front consultat | SHA observat i límit |
|---|---|
| #835 CURS/JORNADA | `c777c30b60cd96d2d0750f12d8b59c47ff38102a`, oberta/draft. Cèntims, snapshot, staging, intent i repartiment de descomptes; llista de fitxers contrastada. No es dupliquen aquestes correccions. |
| #839 callbacks/recovery | `4fd16eec209efaa1d5ca98eabf0c143e1ed0a0c5`, oberta/draft. Llista de fitxers consultada després d'avançar el head; cap dels tres executables d'aquest lot hi figura. No es modifica el worker/callback ni el manifest PAY compartit. |
| #838 projecció WEB | `a34ace7af463409bf9fb43616672c80bd8edb37b`, oberta/draft. Writer durable de `WEB.fact_rels`; no s'implementa un writer paral·lel ni es presenta integrat. |
| #841 notificacions de pagament | `44a1080dcbdb0238cd1023fb88e239b68007f40c`, oberta/draft. Metadata final consultada; llista de fitxers llegida en el head anterior. Exclou UC-111; no atribuir-li transport del codi novell. |
| #843 / #860 i índexs compartits | Regles/definicions generals i altres README en fronts oberts: no s'editen AGENTS, registre, README global, intranet/README ni documentacio/README. L'actualització és només del dossier UC-111. |

#311 i #755 continuen essent les dependències de la reconnexió: **no es tanquen**. Les proves de desconnexió són el 503 pre-includes del handler i l'absència de crida al journal en el controlador llegit; no un simple recompte de classes.

## 6. Proves realment executades

Ordre nova, segura i reproduïble en un checkout del commit d'aquest lot:

```sh
bash sif/tests/run-uc111-boundaries.sh
```

No carrega `bootstrap.php`, `TestDatabase::fresh()`, configuració de producció ni cap POST econòmic. No s'afegeix automàticament al workflow MySQL existent en aquest canvi.

| Comprovació | Baseline main amb regressió nova | Fonts corregides |
|---|---|---|
| Writer real amb doble mysqli | **FAIL**: 28 PASS / 19 FAIL | **PASS: 47/47** |
| Controlador real en GET, IDs i rols purs | **FAIL**: 25 PASS / 11 FAIL | **PASS: 36/36** |
| Upload en quarantena, GET/POST/PUT/DELETE/HEAD simulats CLI | Codi anterior només inspeccionat, **no executat** | **PASS: 5/5** |
| `php -n -l` dels PHP modificats/nous | No s'atribueix lint complet de main | **PASS: 7/7** |
| Lint de tres dependències inalterades materialitzades | SHA Git exactes verificats | **PASS: 3/3** |
| `bash -n` del runner i execució conjunta | — | **PASS**, sortida 0 |
| Rebuig del test-fixture si ja existeix mysqli | — | **PASS**, sortida 2 esperada, abans d'executar el writer |

**Total de casos funcionals/purs del lot: 88 PASS / 0 FAIL.** Els 19/11 FAIL de baseline són resultats de les noves regressions, no 30 incidents de producció. Algunes entrades no canòniques són enduriment del contracte; no s'ha demostrat que dades reals n'hagin patit les conseqüències.

El writer cobreix replays, decisió contrària, estat malformat, fila absent/duplicada, fallades de prepare/execute/fetch/commit i rollback amb dobles. No acredita dos clients MySQL ni el resultat d'una desconnexió de xarxa després d'un commit real. L'API prova la sortida GET abans de classes de negoci, no l'autenticació POST real. L'upload es prova en CLI, no amb les regles efectives d'Apache ni el consumidor JS.

**NO EXECUTAT:** el runner estructural antic complet (falta la còpia local íntegra d'Intranet legacy), la suite `sif/tests/run-uc111-tests.php`, MySQL, CI del nou commit en el moment de preparar aquesta evidència, HMAC/HTTP real, SMTP, navegador, Redsys, PDF/QR/AEAT i E2E. La suite MySQL existent prepara/resetja dades; no s'ha executat amb absència d'autorització de migracions/BD. Les extensions mysqli/pdo_mysql/mbstring tampoc estan disponibles en aquesta execució local.

Resultats estructurats i hashes dels fonts provats: [resultats.json](../../05-proves-i-evidencies/uc111-fronteres-2026-10-14/resultats.json). Els tests PHP són executables, no simples cerques textuals; el lint i les comprovacions estàtiques es compten separadament.

## 7. Pendents de codi/decisió, separats de l'entorn

**Codi/connexions que no queden resolts:** substituir la quarantena per upload privat autenticat i consumidor amb error recuperable; completar o acreditar l'alta→staging; integrar writer, journal, projector, outbox i client signat sense SMTP prematur (#755/#311); acreditar productor postpagament→concessió→preparació i lliurament del mateix codi; revalidar ús/consulta/canvis/baixes/refunds A111-06…12 en el seu abast UC-111. Les fronteres compartides de cobrament i projecció no es reimplementen.

**Decisions/contractes que no s'aproven aquí:** finalitat/retenció i tractament de justificants legacy, font d'identitat/email verificat i procediment d'acceptació SMTP incerta. No es dedueix aprovació fiscal del fet que existeixi un dret o una prova. Es conserva la regla existent fins a decisió expressa versionada.

**Configuració, dades i proves d'entorn posteriors:** connexions dedicades i esquemes correctes del mateix entorn, claus externes i rols HMAC, custòdia fora de DocumentRoot, destinatari verificat, PHP/extensió/driver reals; validació native mysqli dels tipus 0/1/2, InnoDB i CAS amb dues sessions, replays/payload/actor discrepants i fallades entre commits; HTTP real de secretaria/WEB/PAY, CSRF/RBAC i consumidor d'errors; concessió amb parcials/complet/refund/identitat, recuperació sense segon dret, document i correu; timeout i caiguda després d'acceptació SMTP, sense duplicar el cobrament.

La migració inicial de `WEB.fact_rels` **ja ha estat comunicada com a feta**: no es reobre com a pendent genèric ni es torna a executar. La verificació de dades i la sincronització de noves factures són separades (#838). No s'han reobert els casos i comprovacions expressament aparcats de TALLER/REGAL, ni es bloqueja tot P1 per la intranet completa.

**Lliurament d'aquest lot:** codi acotat, proves locals i documentació actualitzada conjuntament; no equival a UC-111 acabada. La quarantena i les correccions només es proposen en branca: cap merge, desplegament, FTP, migració, activació de flags ni correu real.
