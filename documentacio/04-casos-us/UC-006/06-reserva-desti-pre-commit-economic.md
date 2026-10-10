# UC-006 · Reserva acadèmica del destí prèvia a l'efecte econòmic

**Revisió 09/10/2026 · Codi candidat a [PR #361](https://github.com/orgmeriemprismacat-del/verifactu/pull/361), apilada sobre [#312](https://github.com/orgmeriemprismacat-del/verifactu/pull/312) i [#217](https://github.com/orgmeriemprismacat-del/verifactu/pull/217). No és codi integrat a `main` ni desplegat.** Test PHP/MySQL, transaccions E2E/PRE i producció: **NO VERIFICATS**.

## 1. Risc que resol la candidata

A #217, `codi-drive/intranet-actual/ajax/alumnes/realitzarCanviCurs_CanviCurs.php` (blob original de contrast `9230ed71caee0e2a307fa32394cc0c250dede2c6`) crea una inscripció destí inactiva amb `[SIF_EVENT:uuid]` abans de traspassar diners. Però `CourseChangeEconomicExecutionService::execute()` permetia que `course_change_event.TARGET_ENROLLMENT_ID` fos `NULL` i acceptava directament el `target_enrollment_id` de la petició. Aquest camp només quedava fixat al passar a `ACADEMIC_PENDING`, **després** dels moviments econòmics.

Això és diferent del problema de factura aliena cobert per #312: un UUID de factura correctament atribuït no demostra, per si sol, que el target acadèmic sigui el mateix que s'ha reservat.

## 2. Contracte candidat funcional

| Fase | Actor i lloc | Requisit | Efecte admès | Efecte prohibit |
|---|---|---|---|---|
| Confirmar | Intranet → SIF `confirm` | preview/fingerprint i rol | Event `FISCAL_PENDING` o `ECONOMIC_PENDING` / `ACADEMIC_PENDING`, moviments `PLANNED` | Mou­re diners o tocar Moodle |
| Crear o recuperar destí | Intranet, BD web | lock `SIF_CC_PROJ:UUID`, marca `[SIF_EVENT:UUID]` única | Una matrícula amb estat acadèmic inactiu i pagament inicial zero | Finalitzar origen abans de commit econòmic |
| Validar destí | `assertLegacyCourseChangeTargetReservation` a la intranet | ID, any/mes/curs, DNI, import total, `INSCRIT=0`, `INSC CURS=0`, marcador de l'event | Atestació del backend de confiança | Prendre un `target_id` de la petició del navegador |
| Fixar destí | Intranet → SIF `target_reserve` HMAC | event pendent, rol, origen/curs coherents, target diferent, cap altre event actiu per ID | `TARGET_ENROLLMENT_ID` immutabilitzat en transacció i `ACADEMIC/RESERVED` auditada | Retarget, reserva d'event fiscal encara pendent, target actiu |
| Executar economia | SIF `economic_complete` | target SIF ja persistent i idèntic al de la petició | Reconciliació i moviment reals `PLANNED→COMMITTED` | Qualsevol transfer/refund/crèdit sense bind |
| Finalitzar acadèmic | Intranet/Moodle + SIF `academic_complete` | target fixat i coincident, `ACADEMIC_PENDING` | Projecció camps legacy i tancament del canvi | Activació amb target no reservat, fins i tot si no hi ha fons |

La candidata **no afegeix migració**: utilitza `course_change_event.TARGET_ENROLLMENT_ID` existent i les fases existents. Per al primer registre, reserva amb `SELECT ... FOR UPDATE` del mateix event, bloqueig per ID de matrícula, exclusió de qualsevol event actiu de destí i `UPDATE TARGET_ENROLLMENT_ID` condicional, tot a la transacció SIF. El retry amb el mateix ID retorna `idempotency_reused=true` sense una fase duplicada; un ID alternatiu es rebutja amb 409.

## 3. Seqüència ACTUAL de la candidata (no producció)

```mermaid
sequenceDiagram
    actor O as Operador
    participant W as Intranet backend
    participant L as BD matricules
    participant S as SIF course change API
    participant F as Ledger SIF
    participant M as Moodle
    O->>W: POST canvi de curs + CSRF
    W->>S: confirm (HMAC)
    S-->>W: UUID_EVENT / ECONOMIC_PENDING o ACADEMIC_PENDING
    W->>L: GET_LOCK(SIF_CC_PROJ:UUID)
    W->>L: trobar o crear matricula desti inactiva
    W->>L: verificar any/mes/curs/DNI/total/estat/marcador
    W->>S: target_reserve (HMAC, source + target)
    S->>S: lock event + ID target + exclusio altres events
    S->>S: persistir TARGET_ENROLLMENT_ID + fase RESERVED
    S-->>W: target fixat / idempotent
    W->>L: RELEASE_LOCK
    alt ECONOMIC_PENDING
      W->>S: economic_complete (target)
      S->>S: requerir target ja fixat i coincident
      S->>F: moviments canonics amb rollback
      S-->>W: ACADEMIC_PENDING
    end
    W->>L: projectar economia legacy i estat academic
    W->>M: finalitzar Moodle segons adaptador
    W->>S: academic_complete (target)
    S->>S: verificar target fixat i coincident
    S-->>W: COMPLETED
```

## 4. Superfícies afectades (PR #361)

- `sif/src/Service/CourseChangeCommandService.php`: nova acció `reserveTarget()`, transacció i guarda addicional a `completeAcademic()`.
- `sif/src/Service/CourseChangeEconomicExecutionService.php`: bloqueja economia sense reserva SIF o amb ID diferent.
- `sif/public/api/course-changes/manage.php`: nova ruta d'acció `target_reserve` sota l'autenticació HMAC existent.
- `codi-drive/intranet-actual/SifInternalApiClient.php`: client de reserva `reserveCourseChangeTarget()`.
- `codi-drive/intranet-actual/ajax/alumnes/realitzarCanviCurs_CanviCurs.php`: verificació de BD acadèmica i handshake abans d'executar economia.
- `sif/tests/Integration/CourseChangeCommandServiceTest.php`: nous tests i reserva prèvia en els tests econòmics/academics preexistents.
- `sif/tests/Integration/LegacyPrismaStudentCourseChangeBoundaryTest.php`: prova textual de l'ordre de fases i de la lectura de camps de matrícula.

**No moure aquests PHP de `codi-drive` directament a `intranet/`** fins a inventariar includes, altres escriptors acadèmics, compatibilitat amb #223 i nous assets. `original/` immutable; `sif/` no es duplica ni es desplaça.

## 5. Proves afegides al catàleg

| Prova | Comprovació verificable | Estat |
|---|---|---|
| T006-33 | `economic_complete` sense `target_reserve` retorna 409 sense transferències ni canvis de fons | Test d'integració escrit; **NO EXECUTAT** |
| T006-34 | Primer bind 99 guarda target i `ACADEMIC/RESERVED`; retry idèntic reutilitza, sense fase duplicada; retarget 100 → 409 | Test d'integració escrit; **NO EXECUTAT** |
| T006-35 | Reserves amb curs/origen/estat acadèmic inconsistent → 409; validació de fila inactiva, DNI, import i marcador a l'adaptador legacy | Prova SIF escrita i comprovació estàtica d'adaptador; E2E **PENDENT** |
| T006-36 | Event `ACADEMIC_PENDING` sense economia tampoc no pot fer `academic_complete` abans de reservar target | Test d'integració escrit; **NO EXECUTAT** |
| T006-37 | Dos events pendents competidors amb el mateix `target_id`: només un el pot reservar; el segon manté `NULL` | Test funcional escrit (seqüencial); prova de **concurrència real** PENDENT |
| T006-38 | Error de xarxa després de crear fila inactiva i abans/després de reservar a SIF; repetir petició, comprovar una sola fila i cap efecte econòmic duplicat; escriptors legacy competidors | E2E PRE i injecció de fallada **PENDENTS** |

## 6. Limitacions de confiança i decisions NO-GO

1. **Frontera SIF ↔ BD web**: el SIF no pot consultar directament la BD de matrícules. El resultat de les comprovacions de l'adaptador es transmet com una petició HMAC d'un backend autoritzat. El SIF valida origen, rol, estat de l'event, curs, ID de source i invariants locals; **no confirma de manera independent la fila legacy**. No descriure aquesta atestació com a prova bancària/fiscal o com a verificació criptogràfica independent de la BD web.
2. **Race amb altres writers**: el `GET_LOCK` per event protegeix fluxos que comparteixen aquesta clau; un altre writer legacy podria modificar la fila sense respectar-lo. Cal revisar permisos i els altres endpoints, provar TOCTOU i implementar una reserva immutable a nivell BD/adapter si la infraestructura ho exigeix.
3. **Locks inter-BD**: no hi ha transacció distribuïda entre BD web, SIF i Moodle. Si la reserva SIF falla, la projecció legacy queda inactiva i es recupera per retry; cal provar-ne idempotència i incidències.
4. **Deadlocks MySQL**: la reserva de target bloqueja event i clau de matrícula. Provar ordre de locks i dues sessions amb origen/destí creuats, retry segur.
5. **Altres P1 pendents**: procedència i verificació de refund Redsys, evidència UC-074/UC-005, writer `A TORNAR`, flags i desplegament PRE. No queda certificat cap dels anteriors perquè existeixi aquesta PR.
6. **Estat final**: #361, #312 i #217 han de romandre sense merge a `main` fins a tests MySQL/CI/PRE, revisió de les altres UC i validació de la política d'atribució. Aquesta fitxa és documental, no un sign-off.
