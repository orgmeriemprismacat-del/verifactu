# UC-020b · Pont idempotent i HMAC de matrícula provisional WEB a SIF

**Data:** 17/10/2026. **Abast:** PR #973 DRAFT; cap desplegament/merge/migració. **Main referència:** `489c2bcff4a1dae1b95c369c171e817f199a1142`.

## Trajecte implementat

1. `web/ajax/requestSensitiveDiscountPendingEnrollment.php` confirma primer la transacció InnoDB WEB que guarda una inscripció provisional (`VALID_DESC=0`, `IDPAG=0`, `PAGAMENT=0`) i un rebut opac SHA. Només si `WEB_UC020B_SIF_STAGE_DEV_ENABLED=1` intenta fer el pas servidor-servidor després del commit; una fallada de transport **no desfà fictíciament** WEB i deixa la resposta en `PENDING_SIF`, amb el mateix `requestToken` reutilitzable.
2. `web/inc/UC020bWebStageClient.php`: client HMAC per `https://pay-dev.prisma.cat/api/discount-sensitive/stage-pending.php`. El body signat només conté `action=stage`, `id_insc` i SHA-256 del requestToken; no DNI, correu, nom, motiu, categoria ni import aportats pel navegador. Actor/rols/credencials són exclusivament configuració de backend. Nonce UUIDv4 diferent a cada HTTP retry, però la clau de negoci WEB és la mateixa.
3. `sif/public/api/discount-sensitive/stage-pending.php`: ruta POST interna, `SIF_ENV=development` i `SIF_UC020B_WEB_STAGE_DEV_ENABLED=1`, HMAC `InternalApiAuthenticator` abans de llegir WEB, JSON estricte, errors genèrics. Rebutja qualsevol sol·licitud no signada o enviada a l'entorn equivocat.
4. `SensitiveDiscountPendingCommercialStager` obre connexió de només lectura WEB i connexió de SIF. Verifica exactament esquemes `web_dev` i `sif_dev`, InnoDB del rebut/matrícula, el mateix hash de petició, el curs, l'edició, `TIPUS_DESC` permès, `VALID_DESC=0`, diners `PAGAMENT=0`, `IDPAG=0`, `USUARI=0`, dades i imports coherents. Manté `WEB.inscripcions FOR SHARE` i `WEB.uc020b_pending_enrollment_request FOR SHARE` durant la transacció SIF, amb una exclusió per matrícula (`GET_LOCK`) en SIF.
5. Al SIF crea una única `commercial_operation` amb `SOURCE_TYPE=INSCRIPCIO`, `SOURCE_ID=ID_INSC`, `SOURCE_CHANNEL=WEB`, import brut/descompte/net exactes, `STATUS` i `CLASSIFICATION` configurats explícitament al servidor, i `PRICE_SNAPSHOT_JSON` amb hashes de WEB; `TAX_SNAPSHOT_JSON` només declara `fiscal_authorized=false` i classificació pendent, **mai una exempció o un IVA inventats**. També crea/reutilitza `commercial_operation_party` amb `PARTY_KEY=INSCRIPCIO:ID_INSC` i rol de beneficiari configurat. Tot sota transacció SIF i idempotència estable per `ID_INSC`.
6. El client WEB només retorna a l'alumne un estat `SIF_OPERATION_STAGED` o `PENDING_SIF`, i `sifOperationStaged:bool`. **Mai retorna les credencials HMAC, UUID d'operació, dades privades, ni afirma que s'ha aprovat una evidència o un pagament.**

## Polítiques obligatòries

`sif/config/uc020b-stage.php`: sense valors per defecte ni categories obertes. Requereix `SIF_UC020B_WEB_STAGE_DEV_ENABLED`, rols de servei, mapa de categories a cursos, codi d'operació, classificació, motiu de classificació, estat pendent i rol de beneficiari, tots **aprovats i configurats al servidor**. El costat WEB necessita flag independent `WEB_UC020B_SIF_STAGE_DEV_ENABLED`, URL PAY-DEV, actor/rols de servei i credencial HMAC. Sense tot això el circuit continua fallant tancat. No s'han establert cap d'aquests valors.

**No es crea automàticament `discount_validation.PENDING` ni cap `uc020b_operation_request_grant` o `discount_evidence_access_grant`.** La creació del cas sensible exigeix encara l'actor amb permís d'operació i les regles aprovades del productor SIF `SensitiveDiscountCaseIntakeAuthority`; la revisió/prova requereix els grants de #958/#972. Aquesta frontera de permisos és deliberada per evitar que una petició WEB pública concedeixi drets documentals o fiscals.

## Idempotència i errors

El rebut WEB té unicitat per requestToken hash, matrícula i academic key; el SIF fa servir `IDEMPOTENCY_KEY=UC020B|WEB_PENDING|ID_INSC:n` i comprova qualsevol operació existent pel mateix `SOURCE_TYPE`/`SOURCE_ID`. El replay revalida el snapshot monetari/quotació i la persona; no crea una segona operació ni beneficiari. Error de COMMIT a SIF: 409 i reconciliació del mateix rebut; error del COMMIT WEB de la lectura després que SIF hagi persistit: no s'infereix rollback SIF. GET_LOCK incert: conflicte, no èxit.

## Proves i evidència

**Ja executat d'aquest lot:** `web/tests/uc020b_pending_enrollment_writer_fakepdo.php` **39 PASS / 0 FAIL**, 3 lints PHP (writer WEB, endpoint i runner), amb FakePDO. **Nous runners preparats per a execució al checkout complet:** `sif/tests/run-uc020b-web-commercial-stager-fakepdo.php` (operacions SIF/WEB i reintents) i `web/tests/uc020b_web_stage_hmac_pure.php` (signatura/camps/hosts). Encara **no executats**, i no s'atribueixen PASS. La suite agregada conté ara 26 runners i falla davant fitxers absents.

**No s'ha provat:** MySQL real, actors/grants i configuració de hosting, HMAC amb PAY remot, navegació del formulari, concurrència multiprocés, SMTP/Redsys/AEAT/PDF/E2E. Cap DDL, flag o servidor modificats.

## GO funcional encara prohibit

Pendents: decidir les regles comercials i fiscals, crear el cas `PENDING` amb grant explícit després de staging, integrar UC-116 i validació de l'evidència, bloqueig de pagaments de totes les vies (#996), reconfirmació i factura fiscalment classificada. El pont prepara una **operació SIF no fiscal**, no una factura ni un cobrament. **UC-020b segueix parcial**.
