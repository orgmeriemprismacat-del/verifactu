# SIF — qualificació dels passos38–89 i transicions CHECK

**Tall20 conservat com a antecedent.** La via vigent incorpora també la
[reconciliació additiva del baseline al pas90](MIGRACIO-SIF-BASELINE-ESTRUCTURA-I-DADES-2026-10-30.md).
Els resultats147/89 d'aquest document no s'han reetiquetat com a proves148/90.

Continuació20 de #1410, namespace de paquet `4bd-2026-10-29`; treball i aprovació
del 30/10/2026, Europe/Madrid. [EXEC20](../../00-control/01-governanca/EXEC-MIGRACIO-TRANSICIONS-CHECK-LAB-2026-10-30-20.md)
registra «doncs aplica i continua» i l'excepció exacta dels dos noms de CHECK,
exclusivament als laboratoris aïllats. La proposta anterior és història verificable
a76061595; no s'ha ampliat a BD DEV/producció.

**Estat de lliurament:** implementat i provat localment en candidata per als
[abasts i límits acreditats](../05-proves-i-evidencies/MIGRACIO-SIF-PREFIX89-PROVES-I-LIMITS-2026-10-30.md). No equival a aplicació real, dades
històriques resoltes, validació al hosting o activació fiscal.

## Existent / construït aquí / justificació / acció

| Existent | Construït o completat aquí | Justificació | Acció i límit |
| --- | --- | --- | --- |
| MigrationRunner, lock, sif_schema_migration | Ampliació de la modalitat delimitada1–37 a1–89 | Executar i registrar només efectes complets, inclosos els ja existents | Mateix runner/ledger; no seeds, nou executor o edició manual del registre |
| 146 SQL canònics; snapshot58 aplicats/88 pendents | Fonts originals intactes; pla actual amb89 pendents i147 fonts | Incorporar una correcció additiva nova sense canviar SHA històrics | baseline88 immutable; pending_current89 regenerat dels dumps i fonts |
| CREATE/ALTER canònics39–56 | StructureIntermediatePrefixGuard i comparador físic compartit | IF NOT EXISTS no prova equivalència; camps41/49 necessiten represa i procedència | Absència/exactitud/divergència comprovades; cap síntesi d'evidències històriques |
| WebInvoiceRelationOutboxMigrationGuard | Reutilització als42/43/45 amb contractes físics complets | El prelude42 crea fills compatibles amb la factura existent;45 pot ser no-op | No convertir UUID de factura a ASCII per encaixar el SQL històric |
| UsocFundScopeMigrationGuard | Reutilització al57 i comprovació de dades prèvies | Conservar la col·lació de l'UUID fiscal i detectar orfes | Cap traspàs econòmic ni backfill de factures inventat |
| CREATE/ALTER57–87 i guards de capacitat runtime | StructureRemainingPrefixGuard | Un guard runtime no substitueix la qualificació d'una migració completa | Contractes per fonts/SHA i fragments; fitxers mixtos inclouen tots els CREATE/ALTER |
| CHECK de deute i UC090 | StructureCheckTransitionGuard | Ampliar valors previstos conservant totes les proteccions anteriors | Set transicions sobre dos noms; DROP+ADD atòmic, només laboratori |
| Dashboard guard i reconciliació88 | Reutilització del guard, vuit ADD CHECK qualificats i comprovació d'orfes | Els noms no acrediten clàusula/enforcement/dades | Origen legacy/fresh preservat, progrés vinculat a SHA i monòton entre revisió/represa |
| Authorizer UC090 i quatre consumidors existents | Quatre codis absents incorporats a l'allowlist original | Els consumidors eren rebutjats abans d'accedir a la BD | Mateixos rols, grants, caducitat, actor, REQUEST_ID i empremtes; sense autogrants |
| ACTION_CODE VARCHAR(30) i acció de35 caràcters | Migració nova2026_10_30_000001 a VARCHAR(64) | El CHECK ampliat no corregeix la capacitat física del camp | Additiva i versionada; no editar CREATE67 o migració87 |
| Comparadors/importador UC011 #870 | Cap substitució ni adopció de HEAD | Propietat independent, perfil d'integració seleccionat i pinat | Handoff/conciliació amb propietari; cap writer fiscal en aquesta preparació |

La [matriu actual de89 fonts](MIGRACIO-SIF-EFECTES-89-PENDENTS-2026-10-30.md)
complementa l'export històric de88, conservat sense reetiquetar-ne els resultats.
Les classificacions raw de DROP/DML i routing no són una autorització d'execució;
la qualificació tècnica del runner i l'excepció EXEC20 són contractes separats.

## Contracte de seguretat i represa

El38 conserva el primer ALTER additiu i combina DROP CHECK, ADD CHECK i canvi
exacte de la columna generated en una única sentència MySQL8/InnoDB. Una
fallada dins aquesta sentència conserva el predecessor. El fitxer complet i
el ledger no són una transacció única: una interrupció després del DDL es
reprèn només després de comprovar tots els efectes físics i les dades.

UC090 identifica l'últim productor registrat i el primer pendent contigu.
Seleccionar un fitxer futur no autoritza adoptar-ne anticipadament el CHECK.
El76 repeteix les set accions del CREATE67 i s'acredita sense DROP redundant.
Els CREATE adjacents als80/84–87 i l'ALTER86 han d'estar complets abans de
registrar el fitxer: el guard de CHECK és un component, no un substitut del
guard del fitxer mixt.

Els catàlegs físics deriven de fonts immutables i captures natives MySQL8.0.40.
Es qualifiquen columnes/ordre/defaults/EXTRA/generació, charset/collation,
índexs/claus úniques, FK/regles/pares, CHECK/clàusula/enforcement i triggers.
Les previsions de dependències només provenen de fragments anteriors
seleccionats; l'execució/postflight requereix els pares físics reals.
Preflight i guards són SELECT-only. Una divergència queda en revisió sense
UPDATE, DELETE, REPLACE, IGNORE o desactivació de restriccions al migrador.

Al88 només s'afegeixen restriccions absents. La revisió vincula el nombre de
CHECKs ja comprovats a la mateixa empremta que fonts/context/ledger: cinc
CHECKs revisats no poden convertir-se en tres durant una represa. El perfil
fresh tampoc pot adoptar un legacy sense restriccions. La transició legacy
cap als vuit CHECKs només és legítima amb predecessor87 acreditat.

## ERD dels dos contractes modificats

Relacions físiques existents, sense inventar FK entre bases:

```mermaid
erDiagram
    factura ||--o{ withdrawn_course_debt_authorization : fk_withdrawn_auth_invoice
    uc090_postpayment_request ||--o{ uc090_postpayment_reviewer_grant : fk_uc090_review_request
    factura {
        char UUID_FACTURA PK
    }
    withdrawn_course_debt_authorization {
        char UUID_AUTH PK
        bigint ID_INSC
        int IDPAG
        char UUID_FACTURA FK
        varchar STATE
        bigint ACTIVE_ID_INSC UK "generated STORED"
        char LINK_TOKEN_SHA256 UK
        char UUID_INTENT UK
        varchar DS_ORDER UK
    }
    uc090_postpayment_request {
        char REQUEST_ID PK
    }
    uc090_postpayment_reviewer_grant {
        char REQUEST_ID PK,FK
        varchar ACTOR_ID PK
        varchar ACTION_CODE PK "64 caracters despres89"
        varchar GRANTED_BY
        datetime EXPIRES_AT
        datetime REVOKED_AT
    }
```

Crear aquests camps no crea token, intenció, ordre bancària o autorització.
Ampliar ACTION_CODE no insereix grants ni acredita cap dret econòmic.

## Dades i dependències que no resol el DDL

| Àmbit | Resultat de preparació / responsabilitat |
| --- | --- |
| WEB/GESTIO/INTRA copiables | Generadors i runner incremental existents amb dry-run, represa, comparació exacta, preservació d'ID/IDPAG i revisió de mateixa PK divergent |
| 976 divergències copiables i3 de configuració | Cua de revisió preservada; no s'han sobreescrit ni s'han convertit en èxits |
| Històric administratiu de factures | Reconciliador existent:65 absents i31 divergents en la fotografia inicial; cap factura corregida/importada per aquest DDL |
| UC011 #870 | Importació històrica, identitat/rectificatives i gates materials del propietari; perfil seleccionat126b, sense adopció automàtica de HEAD |
| INTRA/permisos | Exportador i backfill RBAC existents; semàntica, aprovació de grants i tall posterior separats |
| UC125/subscriptors | Consumidor amb CORREU/DATA, però sense DDL canònic acreditat en les fonts; dependència explícita, no inventar taula |
| UC090 | Correccions PHP/capacitat i estructura aquí; cap concessió real, devolució, saldo, SMTP o activació |
| Cutover i dades actuals | Exports frescos, comprovació de totes les PK/orfes, conflictes i dependències abans d'una aplicació controlada posterior |

La classificació inicial cobreix les81 taules de gestio i14 d’intranet_prisma:
95 taules i903 camps, amb tres revisions. És una fotografia dels dumps que
un assaig posterior no reescriu. Separadament, el dump de destí SIF conté95
taules i1.391 camps: és un altre inventari. Una restauració parcial de proves
no acredita totes les seves dades/triggers, integritat fiscal global o hosting.

## Ordre de preparació i aplicació posterior

1. Conservar dumps, deltes, dossiers de divergències i rebuts fora de Git.
2. Executar el preparador offline sobre sis fonts pinades i perfil UC011
   seleccionat; comprovar l'inventari actual147/58/89 i els SHA de totes les entrades.
3. Revisar estructura, dades divergents, IDPAG, orfes i propietats de cada fase.
   Estructura WEB/INTRA, motor GESTIO i prerequisit IDPAG usen els helpers existents.
4. En laboratori aïllat, obtenir revisió privada del prefix i executar la
   modalitat delimitada del MigrationRunner, amb writers declarats aturats,
   socket/UUID/esquema exactes i postflight per fitxer. No usar migrate() ordinari
   per suplir aquesta revisió: el seu contracte inclou tots els pendents/seeds.
5. Provar represa i replay; després executar/validar lots no fiscals i reconciliadors
   dins l'abast autoritzat. Les decisions de divergències i handoffs continuen separats.
6. Qualsevol aplicació a DEV requereix una fase posterior expressa amb estat actual
   inventariat, revisió i proteccions acordades. Per sobre14 aquesta modalitat
   continua bloquejant DEV abans de connectar: EXEC20 només autoritza laboratoris.

Les proves executades, els seus SHA i límits s'incorporen a l'evidència final
de continuació20. No inventar PASS per un procediment només preparat.


## Abast material del dump SIF i proves de preservació

El recompte offline complet, amb el parser existent i la font5545 pinada,
compta **1.104.645 files en95 taules**:26 amb dades i69 buides. Els quatre
corpus històrics assajades abans contenen294.413 files; les altres91
contenen810.232. No es pot presentar aquella prova com una restauració
completa del SIF.

Dins els canvis d'aquesta continuació, les dues taules preexistents amb dades
que reben ALTER són enrollment_fund_movement (12.930 files,57) i
commercial_operation_party (118.484 files,58). L’assaig natiu complementari
ha passat: un test,131,318s i sortida0; les131.414 files coincideixen amb la
font tipada abans i després dels dos ALTER. Replay sense DDL i183 inputs
pinats, inclosos els147 SQL, idèntics abans/després.

La càrrega de fixture es va interrompre després de100.600 files. La represa
les ha acreditat exactament abans d’inserir només les30.814 absents, amb155
checkpoints i cap sobreescriptura. El runtime global no ha canviat. Es conserven
i quantifiquen les FK que apunten a pares originals no restaurats en aquesta
fixture; no són una prova d’orfes globals ni un resultat del hosting. La prova
del ledger canònic és independent.

Les files originals de fiscal_sequence (2) i fiscal_chain_state (1) no són
els comptadors AUTO_INCREMENT. Cap prova dels segons acredita preservació
dels primers si no s'han restaurat i contrastat separadament. Aquesta
continuació no els modifica ni genera seqüències/hashes fiscals nous.


## Revalidació de dependències propietàries

UC011 s'ha reconsultat a112b9a7 (open/DRAFT/no merge), amb sis commits i 30
paths des de d88:68 blobs verificats. Dels35 paths crítics,32 continuen iguals;
els canvis afecten CLI, entrada privada i proves. No hi ha canvi de DDL, claims
o nucli del writer en aquest interval. CandidateIndex conserva el defecte
ja identificat. Els32 pins del perfil126b seleccionat continuen exactes;
HEAD no s'ha executat, copiat o adoptat. Una integració futura requereix revisar
la seva clausura de dependències i proves; no és només substituir la ref.

Per UC125 s'han contrastat mainbb95 i els fronts relacionats #869/#910 i el
predecessor #558:269 entrades SQL/138 blobs únics examinats, sense DDL de
subscriptors. És l'abast concret revisat, no una afirmació d'absència universal.
Les taules SIF de consentiments no són el mateix contracte. La revisió del
model de mailing queda explícita i no s'atribueix a UC011 o UC090.


## Límit de compleció:52 CHECK del baseline requereixen C21

Les proves actuals acrediten el prefix1–89 i els seus140 CHECK finals. També
s'ha identificat un buit independent de52 CHECK canònics en19 taules originals
del baseline. C20 no els aplica ni els considera resolts. El desenvolupament i
la qualificació additiva corresponen a C21; no reparar el ledger ni reexecutar
els58 fitxers antics per forçar-ne la presència.

Els [tres assajos natius, recomptes i límits de preservació](../05-proves-i-evidencies/MIGRACIO-SIF-PREFIX89-PROVES-I-LIMITS-2026-10-30.md)
i el [JSON agregat verificable](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuacio-prefix89-transicions-check-lab.json)
substitueixen qualsevol lectura del títol d'aquest dossier com a certificació
de tota la migració. Continuen separats les dependències propietàries, revisions
materials, aplicació real i acceptació funcional del hosting.
