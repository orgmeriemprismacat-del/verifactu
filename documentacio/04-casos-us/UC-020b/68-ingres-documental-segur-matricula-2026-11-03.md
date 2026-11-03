# UC020b/UC116 — Ingrés documental vinculat a la matrícula original (03/11/2026)

## Resum

**Baseline de codi:** `main@b15ac4346d0d2decf946454bcbb537510b9dc9fc`.
**Branca:** `uc020b-proof-on-original-operation-20261103`.
**Autorització:** [DEC-UC020B-PROVA-DOCUMENTAL-MATRICULA-2026-11-03-01](../../../00-control/01-governanca/DEC-UC020B-PROVA-DOCUMENTAL-MATRICULA-2026-11-03-01.md). No és un GO de hosting.

Aquest lot recupera **només per als descomptes documentals 5–8** la selecció del document acreditatiu al formulari WEB. Carnet Jove (2) conserva exclusivament el SOAP; USOC és un altre circuit. Cap document és un rebut de pagament.

### Passos del circuit

1. `WEB`: formulari carrega PDF, JPG o PNG màxim 2 MiB quan el *flag*
   de pujada i els flags de matrícula/staging WEB són explícitament `1`.
   La modalitat anterior, sense pujada, conserva el missatge «contacta amb
   Secretaria» sense selector de fitxer.
2. La matrícula WEB amb `IDPAG` canònic es desa i l'operació SIF
   `INSCRIPCIO` queda en `PENDING_VALIDATION`; encara no hi ha plaça,
   pagament ni factura. El navegador conserva el token opac de la
   sol·licitud que genera `uc107-request.js`, idempotent per les mateixes
   dades del formulari.
3. El POST multipart `/ajax/uc020b-submeter-justificant.php` comprova
   origen AJAX, host DEV, 2,4 MB de request, 2 MiB de fitxer, MIME
   detectat pels bytes, token de 256 bits, rebut WEB, antiguitat màxima
   de 24 hores, matrícula pendent, import sense pagament i IDPAG.
   Cap nom de fitxer va a la BD ni es copia a un directori HTTP.
4. El client WEB→PAY fa *restaging* idempotent del rebut si cal,
   signa el nou `create_pending_uc020b` mitjançant el client HMAC
   existent i envia `id_insc`, `idpag` i el hash de l'original.
5. PAY comprova el mateix hash en la instantània SIF i en el rebut
   WEB per connexió **només lectura**; `SensitiveDiscountPendingEnrollmentGuard`
   manté el lock, i `SensitiveDiscountPendingReceiptIntegrity`
   comprova clau acadèmica i import. El registre canònic
   `SensitiveDiscountCaseRegistrationService` crea/recupera
   `discount_validation.PENDING` **sobre la mateixa operació INSCRIPCIO**.
   No insereix una segona `UC116_DOC`.
6. Amb la política privada d'actor/rol i el flag DEV autoritzats,
   el bridge crea un *grant* d'un sol tipus: `SUBMIT_EVIDENCE`, temporal
   i revocable, per al canal d'ingrés WEB d'aquell expedient. No
   atorga mai `READ_EVIDENCE`, `DECIDE_DISCOUNT`, permisos econòmics
   ni grants de Secretaria. Una revocació/caducitat bloqueja el reintent.
7. El client UC116 `/api/discount-evidence/manage.php` custodia
   els bytes fora de DocumentRoot, amb MIME/hash i estat `READY`.
   WEB mostra «Document rebut per revisar» **només** després de
   comprovar l'estat i el hash de contingut. En qualsevol error,
   conserva «matrícula pendent», sense confirmar càrrega ni habilitar pagament.
8. Secretaria conserva la revisió i projecció canòniques,
   els seus permisos per expedient i la supressió als tres mesos de la
   resolució. Cap resultat d'acceptació crea un cobrament automàtic.

### Canvis de codi

| Àrea | Fitxer |
|---|---|
| WEB formulari | `web/app/InscripcioCurs.php` |
| WEB controlador navegador | `web/public/js1619773569/mostrarInscripcions.min.js` |
| WEB mòdul pujada | `web/public/js1619773569/uc020b-upload.js` (nou) |
| WEB endpoint | `web/public/ajax/uc020b-submeter-justificant.php` (nou) |
| PAY entrada signada | `sif/public/api/discount-evidence/enrollment.php` |
| PAY cua de revisió autoritzada | `sif/public/api/discount-evidence/queue.php` (UC116_DOC i UC020b INSCRIPCIO, sempre amb READ_EVIDENCE revocable) |
| PAY grants administratius | `sif/public/api/discount-evidence/grants.php` (API HMAC dedicada, actor/rol propietari) |
| INTRANET administració | `intranet/administrar-descomptes-sensibles.php`, `intranet/ajax/alumnes/manageSensitiveDiscountGrants.php`, `intranet/SifInternalUc020bGrantAdminClient.php` (sense SSH) |
| PAY cas original | `sif/src/Service/Uc020bEnrollmentEvidenceBridge.php` (nou) |
| Publicació física | `sif/config/pay-domain-deployment.json` |
| Proves | `web/tests/uc020b_proof_upload_contract.test.cjs` i `sif/tests/run-uc020b-enrollment-evidence-gates-pure.php` |

### Configuració obligatòria (desactivada de fàbrica)

| Entorn | Paràmetres que cal configurar i habilitar gradualment |
|---|---|
| WEB-DEV | `WEB_UC020B_PENDING_ENROLLMENT_DEV_ENABLED=0`, `WEB_UC020B_SIF_STAGE_DEV_ENABLED=0`, `WEB_UC020B_EVIDENCE_UPLOAD_DEV_ENABLED=0` |
| WEB→PAY | `WEB_UC020B_SIF_STAGE_URL`, `SIF_INTERNAL_API_KEY_ID`, `SIF_INTERNAL_API_SECRET` i credencials específiques `WEB_UC116_SIF_*` del client UC116, concordants amb PAY |
| PAY-DEV | `SIF_UC020B_WEB_STAGE_DEV_ENABLED=0`, `SIF_UC020B_INTAKE_DEV_ENABLED=0`, `SIF_UC020B_ENROLLMENT_EVIDENCE_DEV_ENABLED=0` |
| PAY política documental | `SIF_UC020B_INTAKE_REQUEST_ROLES_JSON` ha d'incloure explícitament el rol signat d'ingrés WEB; `SIF_UC020B_INTAKE_PENDING_STATES_JSON=["PENDING_VALIDATION"]`, `SIF_UC020B_INTAKE_BENEFICIARY_ROLES_JSON` i `SIF_UC020B_INTAKE_RULES_JSON` amb regles aprovades per 5–8 i productes vigents |
| PAY UC116 | `SIF_UC116_ENROLLMENT_ACTOR`, `SIF_UC116_ENROLLMENT_ROLE`, `SIF_UC116_SUBMIT_GRANT_TTL` (300–604800 segons codi), `SIF_UC116_ROLES_BY_ACTION_JSON` amb `SUBMIT_EVIDENCE` per al rol WEB, `SIF_UC116_PRIVATE_ROOT` fora del DocumentRoot |
| INTRANET | Rols reals de Secretaria, `SIF_UC020B_SECRETARIA_DEV_ENABLED`, `SIF_UC020B_SECRETARIA_ACTION_ROLES_JSON` i grants revocables per cas per a lectura, decisió i projecció |

**Important:** els valors d'actor i rol de l'UC116 s'han de
concordar entre WEB i PAY segons el contracte signat. No escriure
secrets reals a GitHub. Cap variable WEB és carregada automàticament
pel loader privat SIF, que només incorpora `SIF_*`.


### Permisos administratius sense SSH

S'ha preparat una pantalla **separada i estrictament limitada a l'actor propietari**,
`intranet/administrar-descomptes-sensibles.php`:

- Presenta, en una llista privada de màxim **30 expedients recents**,
  les matrícules pendents amb document `READY`; no exposa noms, DNI,
  categoria documental ni fitxers. Amb el `ID_INSC` també pot localitzar
  un expedient `discount_validation` de la mateixa operació `INSCRIPCIO`;
  només retorna UUID, estat i si hi ha document en custòdia.
- Permet concedir o revocar `READ_EVIDENCE` i `DECIDE_DISCOUNT`, i
  les **set accions de projecció de preu** (inspect, bind-approved-amount,
  prepare, acknowledge, complete, reconcile i reconcile-notification)
  exclusivament quan existeix la seva equivalència `UC020B_*`
  autoritzada a `SIF_UC020B_PROJECTION_ROLES_JSON` i
  `SIF_UC020B_PROJECTION_GRANT_CODES_JSON`. Els grants de projecció
  requereixen un expedient ja resolt; la política SIF revalida actor,
  rol i grant a cada operació. Cap concessió desbloqueja el cobrament
  per si sola. Tot ho executa `DiscountEvidenceGrantAdminService`
  amb caducitat explícita i rol individual.
- Requereix sessió Intranet amb credencials i rols contrastats contra
  `intra_dev.usuaris`, CSRF, comparació amb
  `SIF_UC116_GRANT_ADMIN_ACTOR` i rol
  `SIF_UC020B_GRANT_ADMIN_ROLE`.
- Utilitza un **HMAC administratiu independent**: `SIF_UC020B_GRANT_ADMIN_KEY_ID`
  i `SIF_UC020B_GRANT_ADMIN_SECRET`, que han d'estar en el runtime
  privat tant d'Intranet com de PAY. A PAY s'exigeix que aquesta
  clau sigui diferent de `SIF_INTERNAL_API_SECRET` que utilitza WEB.
- Aquest canal només existeix a DEV i està desactivat de fàbrica:
  `SIF_UC020B_GRANT_ADMIN_WEB_DEV_ENABLED=0` i
  `SIF_UC116_GRANT_ADMIN_ENABLED=0`. En PAY també exigeix `sif_dev`.

La concessió no es crea pel simple fet de ser usuari de Secretaria:
requereix una petició administrativa autenticada i queda
lligada a un UUID d'expedient existent i un actor concret. La
revocació és independent de la caducitat dels documents.
**No s'ha configurat cap usuari/rol real ni executat cap acció.**

### Revocació del permís de pujada WEB

La responsable també pot **revocar** un grant d'ingrés `SUBMIT_EVIDENCE`
creat pel pont original, sense necessitat d'accedir a MySQL/SSH. L'API
administrativa admet `SUBMIT_EVIDENCE` **només** amb acció `revoke`.
`Uc020bUploadGrantRevoker` comprova que el grant correspon a un expedient
`INSCRIPCIO` original i que `GRANTED_BY='UC020B_ENROLLMENT_BRIDGE'`.
Mai crea ni reactiva un grant de pujada; el pont també rebutja qualsevol
reintent d'un grant revocat o caducat. La UI manté desactivat el botó
«Concedir accés» quan la modalitat és pujada WEB.

### Inspeccions SQL de només lectura

- `web/database/diagnostics/web_dev_uc020b_preflight_readonly_2026_11_03.sql`
- `sif/database/diagnostics/sif_dev_uc020b_preflight_readonly_2026_11_03.sql`

Són consultes de `information_schema` per confirmar noms,
engines InnoDB, columnes i índexs sense escriure ni exposar
documents o dades d'alumnes. Executar al gestor SQL en cada esquema
separadament. **No són migracions ni acrediten permisos del hosting.**

### Pendents per a declaració operativa

- Executar **PHP lint i totes les suites dirigides** sobre el commit
  final, incloent FakePDO, tests de l'UC116 antiga i les noves proves.
- MySQL 8 real: migracions, FKs, engines, PDO read-only,
  IDPAG amb dues connexions, locks i COMMIT/retry incert.
- Provar contrasenyes/roles reals, HMAC/nonce/CSRF/TLS, pujada i
  digest de PDF/PNG/JPEG amb bytes sintètics.
- Administració dels grants de Secretaria: l'aplicació ara té una
  pantalla propietària restringida sense SSH, però encara cal
  instal·lar-la, configurar la clau HMAC administrativa segregada,
  verificar el rol actual i provar concessió, revocació i expiració.
- La cua SIF inclou també les validacions UC020b sobre INSCRIPCIO
  quan el personal ja té el grant revocable READ_EVIDENCE. El backend
  continua ocultant els expedients a persones sense grant.
- Confirmar que Secretaria pot localitzar el cas originat des de WEB i
  obtenir els seus permisos per expedient, previsualitzar/baixar/decidir,
  reclassificar AP/ordinària sense reacceptació, projectar i notificar.
- Provar purga al tercer mes UTC (dia homòleg o últim dia) i els
  controls de cobrament banc/Redsys/WEB/Intranet/factura/AEAT.
- Una revisió de codi o una PR fusionada no demostra que PAY/WEB
  estiguin desplegats. **No activar flags ni emprar documents reals
  fins a autorització i evidència del preflight.**


### Per a la revisió final de la PR

Els nous tests de contracte es poden executar amb Node:
```sh
node web/tests/uc020b_proof_upload_contract.test.cjs
node web/tests/uc020b_pending_receipt_truthfulness.test.cjs
node web/tests/uc020b_owner_grants_contract.test.cjs
```
El test PHP pur de gates és:
```sh
php sif/tests/run-uc020b-enrollment-evidence-gates-pure.php
```
**No equiparar proves estàtiques amb tests reals de transaccions.**
Les proves Node de contracte han estat contrastades en el context
amb els fitxers exactes de la branca; encara no existeix evidència
de desplegament i cap paràmetre s'ha activat.

**Estat:** DOCUMENTAT i CODI CANDIDAT; validació MySQL/HTTP, grants
reals i desplegament NO EXECUTATS. `NO-GO` a l'ús real.
