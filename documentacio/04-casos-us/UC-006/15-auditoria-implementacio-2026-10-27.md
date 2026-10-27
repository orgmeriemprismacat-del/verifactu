# UC-006 — auditoria i implementació, 27/10/2026

> **SUPERAT PARCIALMENT pel [tall de compleció](16-complecio-implementacio-2026-10-27.md):** resoltes les 18 fallades, consumidor Intranet implementat i suite ampliada amb 184 PASS / 0 FAIL. Aquesta auditoria i els seus logs es conserven com a evidència de la primera passada.

Baseline local: `159745089` (arbre inicial net, branca `work`). Encàrrec:
«audita i implementa el cas d'us uc-006». Aquesta passada aplica el contracte
existent; no aprova cap criteri fiscal nou ni substitueix els fronts d'altres UC.

## Contracte i fonts contrastades

Consultats `AGENTS.md`, els README de projecte/documentació/SIF/Intranet,
el registre canònic i el protocol de decisions, DEC-FRAC-2026-10-11-01..06,
DEC-MANUAL-SHARED-ORDER-2026-10-12-01, DEC-FUNDS-OWNER-PACK-GRUP-2026-10-12-01,
DEC-UC006-BAIXA-DEUTE-CURS-2026-10-12-01 i els dossiers UC006.
La consulta connectada de seguiments ha recuperat #702, #739 i #826:
preservació/reconciliació de fronts econòmics, fiscals i de canvi de curs;
no s'han importat branques antigues ni declarat absorció d'aquests fronts.

El codi vigent ja inclou `CourseChangeEconomicExecutionService`, la fase
`ECONOMIC_PENDING`, baixa econòmica, saldo, devolucions, procedència i auditoria
composta UC086. Les afirmacions antigues que els donen per inexistents no són
la situació d'aquesta baseline. La comprovació actual no acredita la totalitat
del cicle compartit E01–E13 ni l'activació de la variant escolar.

## Troballes corregides

| ID | Abans | Implementació i acceptació |
| --- | --- | --- |
| UC006-27-01 | Una baixa ja executada retornava èxit amb una decisió diferent sota el mateix `request_id`. | L'executor revalida la decisió contra el snapshot original i compara `DECISION_HASH`; conflicte 409 si canvien destinació, motiu o evidència. No consulta fons ja consumits per validar un replay. |
| UC006-27-02 | L'entrada directa `execute()` llegia el cas sense lock i podia confirmar la conciliació fallback abans del commit de la baixa. | `TransactionRunner` engloba lectura amb `FOR UPDATE`, snapshot, conciliació, efectes i auditories. Un error d'auditoria desfà també els lots fallback. BEGIN/COMMIT falsos no retornen èxit. La composició API manté `executeInTransaction()` i la transacció del caller. |
| UC006-27-03 | El retorn de Moodle amb revisió intentava inserir `CANCELLATION_ACCESS_RECONCILIATION_REQUIRED` (43 caràcters) a `ACTION VARCHAR(40)`. Fallava sense persistir l'estat recuperable. | S'emet `CANCELLATION_ACCESS_REVIEW` (26 caràcters), sense alterar l'esquema. La prova MySQL recorre revisió → resolució acadèmica → comunicació. No hi ha consumidor del literal anterior al codi SIF cercat. |
| UC006-27-04 | `ACADEMIC_REVIEW_REQUIRED` quedava fora dels estats de replay econòmic i intentava revalidar el saldo després d'haver-lo consumit. | Reutilitza la decisió econòmica aplicada i conserva l'estat de revisió; no crea crèdit, revisió econòmica o moviment addicional. Prova MySQL amb el finalitzador real. |

MySQL normalitza l'ordre de les claus dels camps JSON. Per això la decisió
emmagatzemada passa pel validador abans de comparar-ne el hash original.
Es rebutgen snapshots/decisions absents i decisions incompatibles amb l'import
original. No es recalcula el hash del snapshot persistit amb un ordre de claus
que MySQL ja ha canviat. No és una nova certificació criptogràfica de la BD.

Les proves pures antigues de l'escola també s'han reparat: el doble PDOStatement
declara un SQLSTATE d'èxit en lectures buides i la frontera comprova els tres
arguments requerits més l'opció existent `allowAtomicRevocation=false`.
No es retira cap comprovació del guard de producció.

## Flux implementat i fronteres

```mermaid
sequenceDiagram
    participant C as Caller autenticat
    participant G as Gateway UC086 o TransactionRunner
    participant E as Executor de baixa
    participant B as SIF MySQL
    C->>G: execute(decisió)
    G->>B: BEGIN
    G->>E: executeInTransaction
    E->>B: cas FOR UPDATE
    alt Economia ja aplicada, inclosa revisió Moodle
        E->>E: normalitzar amb snapshot original i comparar hash
        E-->>G: REUSED o conflicte
    else Primera execució
        E->>E: snapshot vigent, decisió i evidència fiscal
        E->>B: conciliació, destinació de fons i auditories
        E-->>G: resultat econòmic/fiscal
    end
    alt Error
        G->>B: ROLLBACK
    else Resultat confirmat
        G->>B: COMMIT
        G-->>C: resultat
    end
    Note over C,B: Fase acadèmica/Moodle i comunicació posteriors; no són una transacció distribuïda.
```

L'API `sif/public/api/enrollment-cancellations/manage.php` conserva HMAC,
actor/rols i auditoria composta. L'executor comprova el propietari del cas.
La prova HTTP local cobreix HMAC invàlid, rol insuficient, evidència fiscal,
rollback del terminal UC086 i replay. No certifica sessió/CSRF del navegador
Intranet al hosting ni els permisos configurats en producció.

**Gap de lliurament Intranet confirmat:** `intranet/alumnes-mostrar-alumne.php`
referencia `js/alumnes-baixa-sif.js` sota flag, però aquest fitxer i els endpoints
`ajax/alumnes/sifBaixa.php` i `confirmacioBaixaSif_DonarBaixa.php` no són a la
carpeta canònica. Hi ha fonts a `codi-drive/intranet-actual/`, amb dependències
de sessió, autorització, connexions i `Intranet::aplicaBaixaAcademicaSif`.
No s'han copiat en bloc: la promoció revisada d'aquest consumidor i les seves
dependències és feina pendent de desenvolupament, a més de les proves d'entorn.
El backend corregit no completa per si sol la pantalla de baixa.

## Proves i evidència

PHP **8.4.24** CLI, MySQL **8.4.13** en contenidor local temporal amb port publicat
només a `127.0.0.1`. BD sintètica `sif_test_uc006`, amb els guards existents de
`TestDatabase` i migracions locals. Cap connexió a les BD operatives de PrisMa.
Els subprocessos HTTP hereten la mateixa configuració PHP mitjançant `PHPRC`.

Es compara la **mateixa suite ampliada de 172 mètodes** amb els dos serveis de
producció de `HEAD` i amb els serveis corregits. El script de comparació restaura
els serveis corregits abans de la segona execució. Mateixa BD/configuració;
`fresh()` aïlla les dades de cada test.

| Execució | Resultat |
| --- | --- |
| `php sif/tests/run-uc006-tests.php`, serveis inicials | **138 PASS / 34 FAIL** |
| Mateixa ordre, serveis corregits | **154 PASS / 18 FAIL** |
| Comparació de noms de fallades | **16 resoltes, 18 persistents, 0 noves** |
| Bloc `CompositePaymentAuditTest` dins del candidat | **12 PASS / 0 FAIL**, inclou HTTP local i els tres nous escenaris MySQL |
| `php sif/tests/run-uc006-cancellation-replay-no-db.php` | **23 PASS / 0 FAIL** |
| `php sif/tests/run-uc006-refund-money-no-db.php` | **20 PASS / 0 FAIL** |
| `php sif/tests/run-uc006-readonly-pure.php` | **12 PASS / 0 FAIL** |
| `php sif/tests/run-uc006-takeover-guard-pure.php` | **6 PASS / 0 FAIL** |
| `php sif/tests/run-uc006-debt-service-boundary-pure.php` | **3 PASS / 0 FAIL** |
| `php sif/tests/run-money-trail-pure.php` | **42 PASS / 0 FAIL** |
| `php sif/tests/run-cancellation-no-fiscal-effect-pure.php` | **18 PASS / 0 FAIL** |
| `php sif/tests/run-course-change-consolidation-pure.php` | **20 PASS / 0 FAIL** |
| Dos runners UC027 de wiring fiscal | **PASS**, comprovacions de fonts |

El runner UC006 incorpora ara els tests de repositori de casos, l'auditoria
composta i els nous tests de replay. Els resultats pures i MySQL se solapen;
no se sumen per presentar un recompte de cobertura únic.

[Logs, llista exacta de fallades i manifest de fonts](../../05-proves-i-evidencies/UC-006/2026-10-27/).

## Bloquejos restants, reproduïts a la baseline

| Grup | Mètodes fallits | Límit i següent validació |
| --- | --- | --- |
| Frontera UC020b | 11 | Vuit fixtures de canvi de curs, dues d'assignació externa i una de compensació invoquen writers fora d'una transacció. Adaptar les fixtures al contracte actual abans de concloure sobre els escenaris de negoci; conservar el fence. |
| Auditoria econòmica | 4 | Tres proves esperen `FAILED` on el gateway retorna `REJECTED`; una de refund sense origen espera una seqüència antiga. Reconciliar el contracte UC002/UC086 i verificar que la classificació i els efectes nuls són els correctes, sense canviar assertions només per passar. |
| Compensacions independents | 1 | Dues aplicacions legítimes del mateix crèdit xoquen amb la identitat externa del rebut. Reconciliar `provider_ref` del crèdit amb les claims de cada operació preservant el replay històric. No s'ha relaxat la unicitat global de rebuts. |
| Refund amb referència compartida | 1 | La prova espera una quantitat de claims que no coincideix amb la identitat actual. Contrastar la deduplicació i les aliases UC002 amb el servei real. |
| Incidència postcanvi legacy | 1 | Una prova estàtica cerca `$client->openIncident(` mentre també comprova el client intern `.request()`. Reconciliar amb el consumidor canònic; la prova encara llegeix `codi-drive`. |

També continuen pendents la matriu transversal compartida E01–E13 completa,
concurrència amb dos processos/callbacks tardans, titularitat bancària externa,
variants amb diverses factures, assumpció escolar i fiscalitat dependent dels
fronts #702/#739/#826 i dels dossiers F-03, i el consumidor Intranet absent
descrit més amunt. No s'han activat ni ampliat aquests
circuits per fer passar les proves. La validació fiscal per variant continua
**PENDENT VALIDACIÓ FISCAL** quan així ho estableix el contracte existent.

## Estat de lliurament

- **DOCUMENTAT:** auditoria actual, canvis, proves, límits i fonts.
- **IMPLEMENTAT:** quatre correccions en l'arbre local de treball; no s'afirma merge a main.
- **PROVAT:** regressions pures, MySQL i HTTP local descrits; suite àmplia encara vermella.
- **VERIFICAT:** absència de fallades noves respecte de la baseline per a aquesta suite; no verificació general d'entorn.
- **DESPLEGAT:** no. Sense DDL de hosting, FTP, flags, AEAT, Redsys o correus reals.

**UC-006 no tancada / NO-GO operatiu** mentre continuïn aquestes fallades i gates.
