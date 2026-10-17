# UC-069 — Llista de verificacions ajornades fins a la pujada del codi

> **SEGUIMENT TRASLLADAT A GITHUB ISSUE (18/10/2026):** aquesta checklist es conserva com a fotografia documental del tall antic, però el **registre de treball vigent i l'estat de les verificacions són a [l'issue #1134](https://github.com/orgmeriemprismacat-del/verifactu/issues/1134)**. No duplicar tasques ni marcar el contingut històric com a proves fetes. Implementació UC-069 consolidada en una candidata encara no fusionada. 

**Registre:** 18/10/2026. **Decisió operativa de la responsable:** deixar anotades les proves i reprendre-les quan comuniqui que ha pujat el codi a l'entorn corresponent. No intentar ara operacions que requereixen el desplegament/hosting. **Cap activació, merge, migració, FTP ni deploy autoritzat per aquest document.**

**Referència tècnica:** PR [#1125](https://github.com/orgmeriemprismacat-del/verifactu/pull/1125), branca `integration/uc069-unified-on-main-20261017`, HEAD de la candidata a l'hora del registre `547369a82d7c545b14b82125986d81af1a7eb912`; `main` consultat `dcc8e9ebe39fe9284de4cdaab741a9121389e89f`. Reconsultar-los quan es reprengui la verificació. Afecta la UC-069 i només el camí UC-004 INTRANET → SIF i dependències estrictes.

## Què està fet i què NO

- **IMPLEMENTAT A BRANCA / NO INTEGRAT A MAIN:** receptor V2, confirmació fiscal explícita, sessió/actor i client HMAC, relectura autoritativa/fingerprint, emissor amb gate central, persistència de `billing_profile_history` + `sif_audit_event`, replays fail-closed, UI/JS i tests.
- **PASS estàtic auditat anteriorment:** 23/23 sobre 17 fonts GitHub; registre [2026-10-17-uc069-pr1125-23-comprovacions-estatiques.json](2026-10-17-uc069-pr1125-23-comprovacions-estatiques.json). No són proves natives d'aplicació ni proves de servidor.
- **NO EXECUTAT / AJORNAT EXPRESSAMENT EN AQUESTA ETAPA:** suite nativa completa, MySQL real, sessions i seguretat HTTP reals, document/PDF/QR/AEAT, concurrència/replay i proves DEV/PRE. **No classificar com a FAIL funcional ni com a PASS.**
- Els runners `--quick` i `--all` són **offline** i tècnicament poden executar-se amb un checkout complet i PHP/Node, sense haver de desplegar-los al hosting. Es deixen ajornats per organització i disponibilitat de l'entorn fins al moment que la responsable indiqui que es reprenen.
- **DRAFT / NO-GO d'activació:** 6 HTTP 503 incondicionals a INTRANET, 1 HTTP 503 a l'API SIF, i via mutadora històrica HTTP 410. La pujada de fitxers **NO** autoritza eliminar els 503 ni activar flags.

## Quan la responsable confirmi que el codi és pujat

### Fase A — Evidència de paquet i proves sense mutació fiscal

- [ ] Anotar **data, entorn (DEV/PRE), SHA exacte desplegat** per WEB, INTRANET i PAY/SIF, i manifest real del paquet; no assimilar `main` o una PR a un hosting.
- [ ] Comprovar el manifest PAY del front **#976**: encara hi manquen sis fitxers UC069. Sense completar-lo, no donar per íntegre el paquet SIF: `InvoiceBeforePaymentFiscalConfirmationRepository.php`, `InvoiceBeforePaymentEvidenceSchemaPreflight.php`, `InvoiceBeforePaymentFiscalConfirmation.php`, `InvoiceBeforePaymentFiscalConsentGate.php`, `InvoiceBeforePaymentProvinceInput.php`, `InvoiceBeforePaymentRecipientInput.php`.
- [ ] Executar en un checkout complet del SHA corresponent, amb PHP i Node configurats, i guardar els logs:
  `bash sif/scripts/run-uc069-offline.sh --quick`
  `bash sif/scripts/run-uc069-offline.sh --all`
  Inclou els dobles PDO sense connexió real. Diferenciar failures de codi de jobs Actions amb `steps=[]`.
- [ ] Executar proves **no mutadores** de frontera HTTP sobre el codi desplegat: sis rutes INTRANET i API SIF continuen en **503**, la URL mutadora llegat en **410**, els headers i la configuració de la ruta són coherents. No obrir endpoints per fer un smoke.

### Fase B — Només en entorn aïllat i quan s'autoritzi explícitament l'activació

- [ ] Comprovar sessió/CSRF, permisos de l'operador, rol i actor signats, HMAC del client intern, no acceptació del context V2 pel contracte V1 i refusar objectes JSON `{"0":11}` com a selecció.
- [ ] Comprovar preview amb dades d'inscripció, entitat, imports i classificació **recalculats pel servidor**; consentiment JSON `true` literal, país/document declarats; per ES CP, província i procedència confirmada. Fingerprint modificat o acceptació caducada = relectura/409 i nova confirmació, sense cap emissió duplicada.
- [ ] Verificar el preflight de l'esquema fiscal i permisos **només lectura primer**; abans de qualsevol transacció real, confirmar amb la responsable que el DEV/TEST està aïllat i que l'esquema i les migracions ja han estat validats. No aplicar SQL en aquesta tasca.
- [ ] Amb dades sintètiques i transaccions autoritzades: `issueInvoice`, `billing_profile_history` versió 1 i exactament un `sif_audit_event` en el mateix commit; el writer buit, l'auditoria absent/duplicada i un replay d'UUID antic sense evidència han de fallar tancats; doble sessió, locks, idempotència i rollback sense duplicats.
- [ ] Verificar que un error de PDF/job o recuperació documental conserva el mateix UUID de factura, amb permisos de descàrrega, custòdia i QR; coordinar amb el front **#928**. No executar la prova de crash PDF en BD compartida, expressament ajornada.
- [ ] Només en fase de verificació fiscal autoritzada: XML/XSD/AEAT i, quan correspongui al recorregut, notificacions/SMTP i pagaments posteriors UC-002/003. No realitzar enviaments reals sense autorització específica.

### Dependències que mantenen límits propis

- **#942 UC-087:** NIF/IDOtro, tipus 07 i criteris de receptor estranger pendents de qualificació fiscal; IDOtro OFF.
- **#945 UC-128 / WEB-PAY:** confirmadors i dades fiscals. Normalització postal avançada **AJORNADA EXPRESSAMENT**.
- **#856 multireceptor:** N factures / 1 CHARGE amb política fiscal i executor pendents. No assimilar-lo a la UC-069 monoreceptor.
- **#976 paquet PAY** i **#928 documents**: propietaris dels respectius canvis; no crear implementacions competidores.

## Tancament de la verificació quan es reprengui

Registrar per cada comprovació **entorn, versió/commit executat, ordre o petició, resultat PASS/FAIL/NO EXECUTAT, log redaccionat, defecte i PR correctora**. Diferenciar (1) codi candidat, (2) codi integrat a main, (3) codi realment pujat, (4) verificació efectiva i (5) activació/desplegament productiu. La UC només serà **VERIFICADA** quan hi hagi proves aplicables executades i evidències; aquest ajornament no declara ni PASS ni GO.

**Acció següent quan la responsable digui «ja he pujat el codi»:** recuperar aquesta llista, contrastar el SHA real, començar per la fase A i identificar quines condicions permeten passar a la fase B sense tocar producció ni activar res automàticament.
