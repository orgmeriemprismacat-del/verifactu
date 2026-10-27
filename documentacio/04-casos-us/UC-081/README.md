# UC-081 · Cicle complet d'una incidència

**Integració a main autoritzada, 27/10/2026:** [revisió, fonts i resultat efectiu](03-integracio-main-2026-10-27.md).

**Continuació implementada, 27/10/2026:** [versió d'expedient exigida al panell,
control optimista, journal atòmic i proves de concurrència](02-implementacio-control-versio-2026-10-27.md).
Aquest increment completa el control de versió pendent del tall inicial següent.

Auditoria i correcció sobre `main` local `159745089`, 27/10/2026.
UC-081 comparteix implementació amb [UC-008](../UC-008/README.md):
no té un servei, una cua de reparació o un ledger econòmic paral·lel.

## Contracte i cobertura actual

| Requisit | Implementació contrastada | Verificació |
| --- | --- | --- |
| Obrir i identificar origen/recurs | `IncidentLifecycleService::open`, `IncidentRepository::openDetailed` | Lifecycle, journal atòmic i cinc regressions OPEN noves |
| Prioritat i responsable | `assign`, severitat LOW/MEDIUM/HIGH/CRITICAL | Lifecycle i concurrència amb processos MySQL |
| Investigació i evidències | `addEvidence`, journal append-only | Replay dins del cicle i rebuig dels cicles superats |
| Resolució justificada | `resolve`, criteri, notes i evidència obligatoris | Criteri vinculat al hash v2; compatibilitat històrica guardada |
| Descartar i reobrir | `dismiss`, `reopen` | Transicions, residus de tancament i journal |
| Autorització | Rols read/manage/open al servidor, sessió/CSRF al panell, HMAC a l'API interna | Tests de seguretat del conjunt UC008; configuració del hosting pendent |
| Consulta i gestió al canal oficial | `sif/public/sif/incidencies/index.php`, `api/incidents/manage.php` | 57 regressions Node del panell amb DOM/HTTP simulats |
| Recuperació d'una resposta incerta | `IncidentCommandReceipt`, contracte UC008 aprovat | Mode OFF per defecte; proves atòmiques separades |
| Reparació material | UC fiscal/econòmic/documental propietari | El lifecycle no emet factures, diners ni reenviaments AEAT |

La fitxa històrica `documentacio-pendent-validacio/06-fitxes-funcionals/uc-081.md`
no és una descripció actual del codi: la UI i el nucli de recuperació de #920
ja estan integrats selectivament a través d'UC008. Reconsulta GitHub: #920
continua OPEN/DRAFT, mentre que #1336 està MERGED, commit `cf062bcf0260d551f0c0f2d6dfd4471adfbc718c`.
Això no implica que tot el contingut o tots els pendents de #920 estiguin integrats.

## Defecte corregit: evidència d'obertura omesa al replay

Abans, `open()` només comprovava el hash de la capçalera quan trobava la mateixa
clau. Aquest hash no inclou l'evidència ni l'actor del journal: una petició amb
evidència contradictòria podia rebre `ok=true/reused=true` sense que aquesta
evidència quedés registrada. També es retornava èxit si faltava l'event OPEN.

Ara es bloqueja la capçalera i es valida el hash de l'OPEN original, incloent
actor, rol i evidència. Evidència diferent retorna 409; forma invàlida retorna
422. Un journal absent retorna 409 i no es fabrica un event retrospectiu.
El replay legítim després d'assignar, tancar o reobrir continua retornant
la incidència existent amb l'estat actual, sense modificar-ne la prioritat.
La severitat de comparació és la de la petició inicial, no la capçalera actual.

`IncidentActionRepository::append` incorpora el paràmetre opcional
`requireExisting=false`; només aquest replay exigeix existència i lectura
`FOR UPDATE`. És necessari amb REPEATABLE READ quan un INSERT perdedor acaba
de recuperar la fila guanyadora: el snapshot anterior encara podria no veure
el journal confirmat. Els callers existents de dos arguments es preserven.
No es canvien taules, migracions, hashes històrics ni flags.

```mermaid
sequenceDiagram
    participant C as Canal autoritzat
    participant S as IncidentLifecycleService
    participant I as Capçalera incidència
    participant J as Journal append-only
    C->>S: OPEN amb clau i evidència
    S->>I: Crear o reutilitzar amb hash de capçalera
    S->>I: Llegir FOR UPDATE
    alt Incidència nova
        S->>J: Afegir OPEN
    else Replay
        S->>J: Llegir OPEN FOR UPDATE i validar contingut
        J-->>S: Mateix event o conflicte sense escriptura
    end
    S-->>C: Resultat només després del commit
```

## Proves i límits

Resultats i fonts exactes: [evidència del 27/10](../../05-proves-i-evidencies/UC-081/2026-10-27/README.md).
El control negatiu amb el servei i repositori del HEAD inicial produeix
37 PASS / 4 FAIL; la implementació corregida passa els 41 escenaris amb PDO
simulat. El mateix fitxer de tests s'executa també amb MySQL real.

DOCUMENTAT i IMPLEMENTAT localment en branca. PROVAT segons l'evidència,
no implica integració a main del nou delta, validació del hosting o desplegament.
Rols efectius, SLA/assignació automàtica, notificacions operatives, retenció,
detectors addicionals i E2E DEV/PRE continuen separats i pendents quan pertoqui.
No s'inventa una política per a aquests punts ni s'activa el recovery.
