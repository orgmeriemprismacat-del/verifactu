# DEC-CUR010-PROJECCIONS-EDICIO-2026-12-28-01 · Continuació del mutex PHP als projectors

- Aprovació: Meriem, 28/12/2026, continuació de l'acord de substituir progressivament els triggers i rutines per serveis PHP centralitzats (DEC-CUR010-ESCRIPTORS-EXTERNS-PDO-2026-12-28-01, PR #2560).
- Abast: frontera PAY de les projeccions i operacions que ja participen en `TransitionalProjectionIngress::runOrdinaryScope`, projector del fraccionament UC023 i confirmació de condicions econòmiques. Mateixa arquitectura, sense canvis de criteri fiscal, cap nou flag ni activació, DDL, canvi de permisos, execució real o desplegament.
- Alternativa descartada: afegir un segon mutex per edició en una altra sessió o donar per acreditada la cobertura només pel fet de tenir SIF.CURS. El named lock és d'una sessió i d'un servidor MySQL determinats.

## Implementació

- `Cur010ProjectionScope` deriva el conjunt complet d'edicions de les matrícules que el propietari original ha seleccionat. Comprova identitat de parent, IDPAG i estat canònic; compara UUID del servidor MySQL i identitats de les dues sessions. Nom i ordenació dels locks coincideixen amb CUR010. Una edició sense pare acreditat és REVIEW/conflicte; no hi ha fallback per etiqueta o curs aproximat.
- `CourseCancellationIngressFence::withProjectionEditions` reutilitza la lectura del marcador WEB auxiliar i l'arrel durable SIF. Adquisició NOWAIT, préstec exclusivament des de la mateixa sessió SIF, comprovació i alliberament només dels locks propis; no reexecuta GET_LOCK davant un resultat incert. Tanca transaccions abans d'alliberar; fallada de neteja obliga a recuperar la petició original.
- `TransitionalProjectionIngress`: pren el lease d'edició abans del mutex de cada matrícula i del lock WEB lifecycle. Revalida parella de sessions, propietat dels locks des de les dues BDs i roster en els checkpoints originals. Hereten la protecció els projectors CURS, PACK/GRUP, USOC alumne, deute retirat, UC004 (incloent l'alta inicial #2561), cobrament de factura i reassignació de cobrament/TPV que ja passen per aquesta frontera. El límit de membres i les autoritats econòmiques originals continuen.
- `CourseInstallmentFamilyWebProjection`: mateixa protecció al camí de projecció de UC023 que utilitzava directament el mutex SIF.CURS.
- `TransitionalCourseTerms`: lease en confirmació (no en preview), prohibeix noves escriptures amb edició anul·lada. Checkpoints abans del canvi, commit i després del commit. Es manté el ticket, journal, outbox i retorn del rebut original quan la frontera està disponible.
- En postcommit una edició històricament anul·lada no es tracta com a nova alta: els criteris del propietari original continuen decidint si pot reconciliar un cobrament, però un marcador o arrel no terminal bloqueja. Fora de DEV amb el gate preexistent qualificat no s'aplica aquesta nova frontera.

## Límit explícit

S'ha confirmat per lectura del codi que `GiftRightAcademicRecovery`, `GiftRightCourseChange` i `GiftRightTransfer` tenen el propietari `PendingRefundRuntimeOwner` sota `withEditions`; `GiftRedemptionOrchestrator` passa per `withCurrentEnrollment` abans de reconciliar. Això **no** acredita cadascun dels escriptors directes ni el procés desplegat: no s'afegeix una adquisició en sessió WEB diferent que es bloquejaria contra l'owner SIF. Pendents la verificació dels punts d'entrada independents, UC047 (incloent regal sense matrícula), resolució de projecció FAC044 no ordinària, pagament directe i portals/crons desplegats, així com proves MySQL de dues sessions (incloent recuperacions i lots heterogenis). Readiness físic, triggers i rutines mantinguts. NO GO per retirar-los.

## Evidència

- Lint PHP WASM dels cinc fitxers de servei i el contracte nou PASS.
- `sif/tests/cur010-projection-edition-scope-no-db.php`: PASS (identitat, normalització, lock original, estat històric, connexió estàtica).
- `sif/tests/TransitionalCourseTermsTestStandalone.php`: PASS; `sif/tests/run-uc023-family-projection-pure.php`: 29 PASS, 0 FAIL.
- Cap prova MySQL, cap simulació operativa, ni execució/correu/desplegament DEV/PRE/PROD. Estat IMPLEMENTAT PARCIAL, QA físic NV.
