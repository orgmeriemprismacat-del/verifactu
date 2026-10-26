# UC-047 — Reauditoria independent sobre main actual i correcció CLI (16/10/2026)

**PARCIAL / NO-GO.** Fonts revisades: `main@ac7ca979e6e9019bf425f60054038c9f60a8b6d4`; candidata #946 `fd058ee01f7279bb1d7ba51ba54f81b7560c2b69`. No s'ha donat per feta l'auditoria anterior. Aquesta addenda **SUPERA PER A AQUEST TALL** les afirmacions d'estat/proves de [l'auditoria precedent](00-auditoria-postcommit-2026-10-16.md); en conserva l'històric.

## Regla vigent, abast i fonts

Consultats `AGENTS.md`, README arrel/documentació/SIF, registre canònic de decisions (blob `3a8a07d8228fe3ef8d6bce9ecf1ac179a369a904`), protocol `DEC-GOV-2026-10-11-01`, plantilla PR, fitxa històrica UC-047 (`03e21c634ee22eee9507ef582a3ea92280d308f9`), UML històric (`54b9eb4aed781abcf0b4342f3289a69e1cbf9dbd`) i contracte WEB.fact_rels postcommit. Les declaracions genèriques de la fitxa històrica no proven persistència ni permisos del recorregut.

SIF és la font fiscal/econòmica. Resum WEB posterior al commit, sense nova factura ni CHARGE per reparar una projecció. No s'aprova cap model nou d'estat, checkpoint ni regla fiscal. L'absència de prova d'entorn no reobre la migració històrica: el dump del 13/10 informat com a poblat és diferent del writer de noves dades i de la verificació d'aquest resum.

## Integrat, en branca i absent

| Peça | Main revisat | Candidata / límit |
| --- | --- | --- |
| LegacySyncRepository | `050ebcdca74bce47325087e8c79c947176bea3ed` | Exacte, no es modifica |
| LegacySyncService | `3e01a8825cdf8a112e970a2f8e08b65e86dfcd07` | #946 `2f6ec15d431fb48d03eac1ad2e0b83bf22baf088`: delegació al verificador |
| RedsysLegacySyncingProcessor | `9465957d4b90405398ce73223e9e507bd584b639` | #946 `a55561c90cf31e05668df72f2e3b5d70dd3a605d`: guards abans del mode legacy_sync |
| LegacySyncPostCommitVerifier | Absent | #946 `76db931d66a305e47567d9c6a6058544dfe5fe76`; només resum, no atomicitat monetària |
| Runner postcommit | Absent | #946 `cdfe9dcd8b251978cd833137fc1bbbd6d651874d`, executat sencer |
| Writer WEB.fact_rels | #838 merged | Diferent del resum OBSERVACIONS, flags i entorn no verificats |
| Checkpoint per relació/versió i reobertura | No acreditat en aquest recorregut | Pendent de disseny/decisió/implementació; el journal del job no el substitueix |

Comparació Git main → candidata abans del lot: 22 commits propis, **257 darrere**, merge-base `e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7`. No s'ha reconciliat ni fusionat automàticament la branca. Els blobs main dels serveis del resum i els dos CLI continuen compatibles amb els revisats a #946; això no certifica la resta de 257 commits.

## Recorregut contrastat i recuperació

- `sif/scripts/process-redsys-callback-queue.php` construeix dispatcher fiscal → RedsysLegacySyncingProcessor → RedsysCallbackWorker. El callback HTTP no és aquest worker. La cua pren/valida claim i evidència bancària abans del processador; el wrapper despatxa per variant.
- Mode `legacy_sync`: PACK verifica fons originals i pagament total; GRUP rellegeix balanç SIF sota locks WEB. Després es projecta el resum INSCRIPCIO/REGAL. #946 hi afegeix precondicions `ok=true`, SIF sense transacció oberta i UUID factura/pagament textuals no buits.
- Verificador #946: metadades InnoDB, transacció WEB pròpia, ordre determinista de files, UPDATE canònic, relectura de marcador/grup i COMMIT. Fila absent, grup contradictori, estat diferent del mateix UUID o postcondició falsa → 409 i rollback del lot **de resum**. Error transitori explícit → 503. Cap rollback de la factura SIF.
- Worker main (`3758593ff86ec2f136b22ac6612fe9a832befc94`): 409/422 → INCIDENT i journal per job, sense retry automàtic; errors tècnics → RETRY amb backoff 1/5/15/60 minuts, després INCIDENT al màxim. La persistència efectiva no s'ha provat a MySQL. El job pot no retenir els UUID del resultat quan la projecció llança excepció; cal reconstrucció per DS_ORDER/traça SIF, mai reemissió com a compensació.
- Revisats els `scripts/process-*.php` de main: criden directament el resum els CLI manual-course/manual-pack/manual-group i redsys-course/redsys-pack/redsys-group, sota `--sync-legacy` i èxit SIF. No és una outbox universal: els CLI retornen error, sense demostrar journal/retry durable del worker. El CLI redsys-gift continua `legacy_sync_executed=false`.
- CURS, rebuts compartits i deute retirat tenen projectors diferenciats. El guard de #946 per `legacy_sync` no certifica aquests camins. A CURS el wrapper pot encolar notificació després de la projecció. Els productors de rebut PACK/REGAL i transports són altres fronts; no s'han enviat correus.
- Ni el resum ni aquest lot generen PDF/QR/XML o AEAT. La identitat del document prové del resultat SIF; presència d'una nota no prova document READY, cobrament real, dret de consulta ni correu lliurat.
- PACK/GRUP poden confirmar la fase monetària WEB i fallar al resum posterior. També el preflight InnoDB del resum arriba després d'aquella fase: no garanteix atomicitat o motor dels projectors monetaris. Cal validar-los separadament.

## Correcció executable no coberta per altres fronts

S'han consultat els paths de les **97 PR obertes**, sense errors de consulta, abans d'editar. Només #946 porta els serveis/tests del resum. Cap PR oberta porta els dos CLI següents:

| Fitxer | Blob original main i #946 | Defecte i adaptació |
| --- | --- | --- |
| `sif/scripts/process-redsys-pack.php` | `6f6050f19008565a301ee05706e3dd0d36acd144` | Cridava syncPackFullPayment amb 3 arguments antics; ara 6: SIF PDO, WEB PDO, relacions, data, UUID factura i UUID pagament |
| `sif/scripts/process-redsys-group.php` | `02bf3aef75ddbce34c1dfd3b8d3ce172e2adb4e1` | Cridava syncGroupPaymentProjection amb 5 arguments antics; ara 7: SIF PDO, WEB PDO, relacions, import, data, IDPAG i UUID factura |

Abans: segon argument array en lloc de PDO → TypeError, **després** de poder haver escrit el resum. Reproduït invocant els mètodes reals amb PDO inerts i els arguments antics, sense connexions. Ara l'ordre és projecció monetària → resum → èxit, com al wrapper. Es preserven guards CLI/producció, origen de l'import i servei fiscal. No es crida un servei fiscal addicional ni s'implementa un altre projector.

Nou contracte estàtic `sif/tests/Contract/uc047-cli-projection-contract.php`: tokenitza els CLI sense incloure'ls ni executar-los; contrasta aritat amb ReflectionMethod, ordre PDO/UUID i ordre de fases. No és prova d'integració CLI/SQL.

Nou `sif/tests/run-uc047-focused-no-db.php`: executa les cinc proves versionades reals de RedsysLegacySyncingProcessorTest i GiftLegacySyncProjectionTest, sense bootstrap MySQL ni copiar cossos de mètodes. Conserva exit 1 davant el FAIL pendent.

## Consolidació amb codi-drive i original

| Fitxer / origen | Classificació | Resultat |
| --- | --- | --- |
| Serveis/repository SIF esmentats | Ja consolidats parcialment / adaptats en #946 | No hi ha homòleg homònim als arbres codi-drive/original revisats; no copiar-los en bloc |
| Dos CLI PACK/GRUP | Adaptats | Entrades canòniques SIF, signatures reconciliades aquí |
| `intranet/ajax/alumnes/efectuarPagament.php` `d79af654a4caccc6764b646f9cd3649641b5d4b8` | Adaptat, via original substituïda | 503 + return preservats; dues candidates codi-drive comparteixen `c8494ae641e924352e5cb92b81bfd1278761c659`, sense aquella barrera |
| `original/intranet/ajax/alumnes/efectuarPagament.php` `ff46d67acc3e3a85ccca76b13b9add6f3d55deb3` | Substituït com a entrada final | GET + sessió delegava efectuarPagament; no es restaura |
| `web/PagamentRegalAutomatic.php` `b26cc6c77ef84b84237143b37962cd4a69404e9b` | Ja adaptat a checkout/cutover | No conté el lector OBSERVACIONS de la candidata |
| `codi-drive/pay-prisma-cat-canvis-verifactu/PagamentRegalAutomatic.php` `edd9cdda901956ed334284f8d9ed0035cde06506` | Pendent de determinar/promoció selectiva pel front REGAL | Llegeix marcador PAID; no copiar damunt del checkout actual ni donar-lo per consumidor WEB integrat |
| `original/web/PagamentRegalAutomatic.php` `5b2ffd781ba946ac94cf0c0fa5fc7976474a4c61` | Substituït parcialment | Referència de FACT_REL, no contracte SIF final |

No s'ha editat codi-drive ni original. Una diferència amb origen no és un defecte per si mateixa.

## Proves executades i defecte reservat al propietari

PHP **8.3.6**, PDO sense drivers; bytes de fonts remotes restaurats exactes i comprovats amb Git blob abans de les proves finals.

| Prova | Main / abans | Candidata + lot |
| --- | --- | --- |
| Contracte estàtic dels dos CLI | 0 PASS / 9 FAIL, exit 1 | **9 PASS / 0 FAIL**, exit 0 |
| Runner postcommit íntegre | No existeix a main | **24 comprovacions PASS**, exit 0 |
| Runner focalitzat de 5 tests existents | **3 PASS / 2 FAIL**, exit 1 | **4 PASS / 1 FAIL**, exit 1 |
| Sintaxi PHP dels 14 fitxers SIF locals focalitzats | No es certifica suite global | **14 PASS** |

El FAIL PACK de main és la fixture obsoleta sense uuid_payment; ja corregit pel propietari a #946. **No s'ha duplicat la correcció.**

El FAIL restant és `GiftLegacySyncProjectionTest::testCandidatePaymentPageRecognisesSifPaidProjection`: cerca lexicalment una barra inversa on el font PHP de la candidata en conté dues. El test i la candidata tenen els mateixos blobs a main/#946 per a aquesta expectativa. **És un defecte de comprovació del text font, no una prova de fallada runtime del regex.** Fitxer propietat #946: documentat i reproduïble amb el nou runner, sense editar-lo aquí. Cal corregir-lo al front propietari i provar el comportament del consumidor real abans de GO.

**NO EXECUTAT:** suite oficial, PDO MySQL, CLI amb serveis/BD reals, locks de dues sessions, motors del hosting, SMTP, Redsys sandbox, PDF/AEAT, DEV/PRE/PROD, desplegament. No s'han executat verificacions d'entorn ajornades.

## Dependències i gates

- #946 segueix única candidata UC-047; aquest lot s'hi afegeix sense reemplaçar els seus fitxers propietaris.
- #838 merged: writer WEB.fact_rels, sense activació acreditada.
- #918 OPEN `cc978ddd4b160e174550ae29a6935f50f4d6ab03`: diagnosi UC-053; no reparador.
- #883 OPEN `6a109a837d86187440950c818f682768c66928a6`: històric 13/10 versus sincronització nova.
- #969 notificacions CURS i #902 PACK/REGAL, més front GRUP #976: no s'han tocat els seus fitxers.

Pendents de codi/decisió: estat versionat del mateix UUID, checkpoint i recuperació per relació, defecte del test REGAL, comprovació dels altres projectors i harmonització dels CLI manuals. Reconciliar branca amb main sota revisió abans d'integrar.

Pendents de configuració/dades/proves posteriors: DSN i permisos mínims per parella d'entorn, files/orígens/grups verificats i motors InnoDB reals; MySQL amb dos workers, fallada entre commits WEB/SIF, replay, estats canviants, errors SQL, notificació i consumidors WEB. No crear WEB TEST com a entorn oficial sense confirmació. Cap dada real ni secret s'ha utilitzat.

**DOCUMENTAT / IMPLEMENTAT EN BRANCA / PROVAT LOCALMENT: sí, acotat. VERIFICAT A ENTORN / DESPLEGAT: no. UC-047 no completada.** Cap merge, FTP, DDL/migració, flag ni activació.
