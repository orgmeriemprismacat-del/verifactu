# UC-111 A111-02 — Reconciliació WEB→PAY/portal de titulació (#1044)

**Data:** 18/10/2026. **Main inicial contrastat:** `055e37d75ff5981290f998a5560f0a9eaeb0a670`, arbre `fae4e2dcb34cc0ab80114215ecdd69e0aa6edf77`. Antic HEAD #1044 `5bf03ad1a4b0586a5c824ff8a548d0dacb1d99e5`, preservat a `archive/uc111-pr1044-before-reconcile-5bf03ad-20261018`. Aquesta revalidació només treballa UC-111 i la dependència d'identitat UC-106. Cap merge, DDL, FTP, flag o desplegament.

**Revalidació de main concurrent:** `59e0ef56ade92a3cc46469a287441e8de6736ce9` (arbre `5dd8e8278b72d985a7e49a999ab66c78ed303130`). 26 commits d'altres fronts després del primer tall; comparació Git dels paths de #1044 sense solapaments (no es dedueix de l'avanç de main que l'antic portal estigui desplegat). El commit candidat es crea sobre aquest main actual, sense importar una base obsoleta.

## Governança: decisió de titular vigent i correcció obligada

DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02 és **ACORDADA i integrada** a main, i **SUPERA** la proposta anterior de vincle manual `uc106_campus_enrollment_binding/VERIFIED`. El titular del portal correspon automàticament a la matrícula quan el **username de Moodle autenticat i canònic** coincideix literalment amb `WEB.inscripcions.USUARI`; no s'usa `Moodle.user.id` ni s'exigeix intervenció de Secretaria. La classe històrica `Uc106VerifiedCampusAccess` continua a main sota el mateix nom per compatibilitat, però el seu mètode `assertBoundEnrollment()` ja implementa aquesta regla mitjançant SQL preparat i postcomparació literal. **No restaurar** el mòdul de vincle manual.

La font #1044 anterior, tot i disposar del pont privat, exigia en el seu preflight `Uc111PortalEvidenceAdmission::assertInnoDb()` l'existència d'**una taula obsoleta** `uc106_campus_enrollment_binding`, fet que impediria la pujada en un WEB correctament configurat segons la decisió vigent. **Corregit** a les úniques taules necessàries en aquesta frontera: `inscripcions` + `recent_titulat`, amb InnoDB i consulta propietari UC106 automàtica en transacció. La prova estructural `web/tests/uc111_portal_evidence_contract.cjs` comprova que no s'exigeixi la taula antiga. La pàgina d'alumne descriu la correspondència automàtica, sense prometre una verificació manual.

## Segon defecte de codi corregit dins de la PR propietària

`web/inc/SifNovicePrivateEvidenceClient.php` referenciava `$max` a `postValidatedPayload()` sense definir-lo dins d'aquell mètode. El control final de mida de la petició fallava abans de fer el transport dels bytes, inclús quan les dues entrades havien validat la mida. **Corregit** passant el màxim enter ja validat com a paràmetre obligatori des de `submitAuthorizedUpload` i `submitVerifiedPortalBytes`, tornant-lo a limitar defensivament a 1–5 MiB. El client comprova ara també el retorn de `curl_setopt_array()`: una configuració TLS/transport no aplicada bloqueja la petició abans de `curl_exec()`. El test estructural comprova les dues crides i aquesta guarda.

## Fitxers i procedència

Tots els **16 fitxers de #1044** eren inexistents sota els mateixos paths al main revisat. Es conserven les versions originals de les dues fitxes, el portal JS/PHP, l'endpoint WEB intern signat, el receptor PAY, el servei d'ingrés i els clients, i els tests originals; s'adapten **cinc** fitxers dins del mateix front:
- `web/inc/SifNovicePrivateEvidenceClient.php`: màxim explícit, error cURL fail-closed.
- `web/inc/Uc111PortalEvidenceAdmission.php`: retirar taula manual obsoleta.
- `web/tests/uc111_portal_evidence_contract.cjs`: contracte actual + regressions dels dos defectes.
- `web/ajax/uc111PortalEvidenceInternal.php`: comentari de propietari automàtic, sense canviar el lock ni l'endpoint.
- `intranet-alumne/titulacio-docent-novell.php`: text de titular del campus canònic.

La regla contractual es preserva: portal autenticat i CSRF `sesskey` → identificador JASOM canònic → WEB valida propietat de `inscripcions.USUARI` i `recent_titulat.VALIDAT=0` sota transacció → WEB→PAY HMAC mateix entorn i rols separats → PAY rellegeix WEB + SIF `discount_validation` pendent/participant, comprovant DNI fiscal només des del servidor → `NovicePromotionEvidenceIngress` valida MIME, hash, límits/retenció i `NovicePromotionEvidenceService` guarda bytes en custòdia privada. A cada fallada, no retornar dades personals ni reintentar un POST d'efecte incert a cegues. No acceptar la via pública legacy, que #878 posa en quarantena.

## Dependències sense donar per integrades

- **#965** ha de proveir `NovicePromotionEvidenceMimeGuard` i storage immutable; **#878** bloqueja l'upload públic vell.
- **#1109/#1018** han de crear l'alta i operació JASOM staged, **abans** de pujar evidència; no es creen matrícules ni concessions des del justificant.
- **#915** porta Secretaria en dues fases; no enviar SMTP ni decidir automàticament des del portal.
- `Uc106VerifiedCampusAccess` a main és la versió de **titular automàtic** ja integrada, no la proposta de vincles manuals. Revalidar compatibilitat del portal per SHA després de la integració dels fronts.
- Cal instal·lar un directori privat real fora DocumentRoot, variables HMAC/rols i retenció, i esquema InnoDB existent. No aplicar DDL ni flags en aquesta tasca.

## Proves i estat d'aquest nou HEAD

**Revisió estàtica:** 16 noms comprovats absents a main, procedència exacta de 11 fonts, cinc adaptacions amb substitucions ancorades i declaració del contracte DEC-UC106, comprovació visual del client `$max` i fail-closed cURL. El test `web/tests/uc111_portal_evidence_contract.cjs` queda actualitzat, però **no s'ha executat nativament sobre el HEAD reconciliat**.

**NO EXECUTAT:** PHP lint de tots els files nous, proves pur WEB/PAY/portal (reexecutar offline per SHA nou), DB MySQL real, HTTP HMAC, sessions Moodle, permisos, uploads navegador, filesystem, antivirus, SMTP, Redsys, AEAT, E2E o hosting. Els PASS informats en la PR històrica són de l'antic HEAD; no es transfereixen com a evidència actual.

**Estat separat:** DOCUMENTAT i IMPLEMENTAT **EN BRANCA**; PROVAT nou HEAD = revisió estàtica, no test natiu; VERIFICAT E2E = NO; DESPLEGAT = NO. **UC-111 no acabada** i cap merge sense autorització.
