# UC-002/UC-023 · Pont read-only matrícula WEB → operació SIF

**24/10/2026.** Integració del recorregut de consulta, encara sense habilitar cap registre de pagaments.

## Fonts de veritat i implementació
1. `alumnes-pagaments.js`: només després d'una lectura SIF `read_integrity=true` de CURS envia un esdeveniment **local d'interfície** amb les inscripcions `installment_enrollment_ids`. Aquest esdeveniment **NO** és font d'autoritat per al servidor.
2. Formulari UC-023: selector de matrícula procedent de la consulta anterior. Canviar-la invalida la confirmació bancària i fiscal del draft. El botó `Comprovar matrícula i cobertura al SIF` executa **només** una consulta; no hi ha submit de diners.
3. `uc023ScopePreview.php` d'Intranet: **503 predispatch incondicional**. Darrere del guard, torna a validar sessió, ACL d'edició, origen, CSRF i el JSON, recupera `inscripcions.IDPAG` via `Uc023WebEnrollmentIdpagReader` amb SELECT preparat a WEB i envia al SIF signadament només `id_insc`, `idpag`, `amount`.
4. `SifInternalApiClient::resolveUc023EnrollmentScope` reutilitza el transport HMAC canònic i la nova acció `RESOLVE_ENROLLMENT` de l'endpoint SIF `uc023-frozen-scope.php`, també **503 predispatch**. El SIF cerca una operació `CURS_PAYMENT` única amb `SOURCE_ID` complet exacte per a aquesta matrícula+IDPAG, valida import i cobertura existent i torna a rellegir la seva identitat.
5. El pont Intranet rebutja respostes SIF que no retornin `HTTP 200`, les mateixes IDs, import exacte normalitzat, UUID vàlid i tots els indicadors explícits `read_only=true`, `consistent_snapshot=false`, `requires_locked_revalidation=true`, `billing_snapshot_confirmed=false`, `payment_authorized=false`, `invoice_issuance_authorized=false`.
6. `uc023-scope-preview.js` presenta només l'estat observat de la F1, i invalida la lectura en canviar la matrícula, l'import o la lectura d'inscripcions. No lliura cap UUID_OPERATION des del navegador, no fa `registerPayment` o `issueInvoice`, ni connecta el checkbox fiscal amb SIF.

## Regressions
- `uc023-web-idpag-reader-pure.php`: fake mysqli, matrícula duplicada/inexistent o IDPAG invàlid.
- `uc023-web-sif-scope-composition-test.php`: comprovacions estàtiques de les barreres hard-503, el cablejat HMAC, l'ACL/CSRF i la no-mutació.
- `uc023-passar-pagaments-form-no-browser.test.cjs`: el canvi de matrícula invalida les confirmacions del draft.
- `run-uc023-commercial-scope-readonly-no-db.php`: casos purs ja incorporats del lector SIF.

**Estat de proves:** escrites però **no executades** en aquest tall. L'acceptació PHP/Node completa, MySQL8, concurrència i HTTP s'ha ajornat expressament fins a la validació conjunta de UC-002/023/047/058 (#1239).

## Pendents d'implementació i activació
Aquest pont **no resol encara el fingerprint del receptor fiscal confirmat pel servidor** i no crea la comanda idempotent terminal que registrarà la verificació humana/primera F1. Cal la confirmació autoritzada de les dades fiscals (incloses entitats/altres dades), la relectura amb locks a SIF abans de F1/CHARGE i la connexió del consumidor `PassarPagamentsUc023ConsumerAdapter` a la pantalla, sense reutilitzar getters monetaris antics.

Sense modificar `503/410`, flags OFF, SQL/DDL executat, notificacions SMTP, AEAT, FTP ni desplegament. No declarar implementades completament les quatre UC per aquest pont read-only. Decisió `DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01` vigent.
