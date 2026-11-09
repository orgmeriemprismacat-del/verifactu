# UC-020b / UC-116 · Diagnòstic privat del rebuig preautenticació a PAY-DEV

**Data:** 09/11/2026. **Abast:** només l'entrada existent `sif/public/api/discount-evidence/enrollment.php`, sense canviar política, dades, credencials, permisos o resposta pública.

## Evidència de l'incident

- WEB-DEV retorna `UC020B_EVIDENCE_NOT_CONFIRMED` amb `phase=UC116_CASE` i `diagnostic=UC116_INTERNAL_REQUEST_REJECTED` després d'haver verificat matrícula, rebut i staging original. Referències de WEB aportades: `ab6cf29f8e6aae67` i `70dc484eea64bb8e`.
- La responsable confirma que el runtime UC116 ja està configurat. No proposar tornar a omplir-lo a cegues.
- `sif_dev.internal_api_request` té 12 registres de `/api/discount-sensitive/stage-pending.php` i cap de `/api/discount-evidence/enrollment.php` a la consulta aportada.
- El GET de `/api/discount-evidence/enrollment.php` retorna el JSON `{"ok":false,"error":"Method not allowed"}`; la ruta GET hi és, però això no certifica el resultat d'un POST signat.
- `InternalApiAuthenticator::authenticate()` només crea `internal_api_request` **després** de verificar key ID, rellotge, nonce, actor, rols i HMAC. Absència de journal no prova que PAY no hagi rebut el POST.

## Solució d'observabilitat de baix privilegi

1. Marcadors de fase literals: `REQUEST_BODY`, `SIF_RUNTIME`, `UC116_ROLE_POLICY`, `UC116_AUTH_CONFIG`, `SIF_DATABASE`, `HMAC_AUTHENTICATION`, `ACTOR_AUTHORITY`, `PAYLOAD_VALIDATION`, `UC020B_FEATURE_GATES`, `UC020B_INTAKE_POLICY`, `WEB_READONLY_DATABASE`, `UC020B_CASE_REGISTRATION` i `UC116_LEGACY_ENROLLMENT`.
2. Només quan el vhost és `pay-dev.prisma.cat`, el `catch` emet `X-Prisma-UC116-Reference` (aleatori, 16 hex) i una línia al **log privat**:
   `UC116_ENROLLMENT_FAILURE ref=<16 hex> phase=<FASE_FIXA> reason=<CODI_CONTROLAT> http=<ESTAT>`.
3. `Uc116EnrollmentFailureDiagnostic::reason()` només reconeix missatges exactes coneguts o les classes d'excepció i l'estat; rebutja qualsevol altre text lliure. Mai registra peticions, capçaleres, HMAC, identificadors de matrícula, noms, DNI, SQL, fitxers, traça o passwords.
4. Les respostes públiques continuen sent `{"ok":false,"error":"UC116_ENROLLMENT_REJECTED"}` amb el mateix HTTP que abans; no revela errors de signatura o autoritzacions a clients no autenticats. GET continua 405. Rols, grants, idempotència, no-pagament i custòdia es conserven.

## Validació i ús

- Prova pura sense BD: `php sif/tests/run-uc116-enrollment-failure-diagnostic-pure.php`; comprova codis controlats, no divulgació de missatges arbitraris i que les barreres existents del PHP estan intactes.
- Fer `php -l` dels PHP canviats abans de desplegar.
- Després de desplegar a `pay-dev/htdocs/public/api/discount-evidence/enrollment.php` i `pay-dev/htdocs/src/Http/Uc116EnrollmentFailureDiagnostic.php` (al mateix arbre canònic que `sif/src`), no repetir una alta de matrícula. Abans de reintentar el justificant, consultar l'estat actual en `sif_dev.discount_validation` / `discount_evidence` amb accés autoritzat, per no duplicar efectes parcials.
- Un únic reintent controlat amb **la matrícula i el token original**, si continua vàlid i correspon, permetrà llegir la línia `UC116_ENROLLMENT_FAILURE` del log Apache/PHP de **PAY-DEV**. Compartir només `phase`, `reason`, `http` i `ref`, mai capçaleres ni document.
- Si no hi ha línia al log privat després del desplegament, verificar que l'executable correcte s'ha desplegat, logs de PHP-FPM i encaminament Apache abans de cap canvi de credentials.
- El registre WEB limita les pujades pendents a 24 h des de la creació. Si el rebut ha caducat, no modificar el límit ni crear una matrícula nova sense procés de recuperació autoritzat.

**Estat:** implementació en branca GitHub, **no verificada al hosting**, sense autorització de PRE/PROD, pagament, fiscalitat o concessió de permisos. Decisions existents preservades: `DEC-UC020B-PROVA-DOCUMENTAL-MATRICULA-2026-11-03-01`, `DEC-UC020B-CATALEG-UNIFICAT-CUSTODIA-2026-11-02-01` i `DEC-UC020B-VALIDACIO-SENSE-REACCEPTACIO-2026-10-26-03`.
