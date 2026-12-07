# UC-019 / UC-019a / UC-019b — imports exactes al constructor i worker de factura

**Auditoria i implementació:** 16/10/2026. **main inicial revisat:** 23d37db9ceb5b919fd9349ee1aee0c7cf9de0c0c. **Abast:** exactitud monetària de les dues fronteres de facturació USOC que no estan assignades a cap PR competidora. Sense modificar original/ o codi-drive/, sense merge, DDL, FTP, desplegament, canvis de flags ni dades/correus reals.

## Regla vigent i procedència

Consultats AGENTS.md, registre i protocol de decisions, README de sif/web/intranet, les decisions DEC-USOC-JASOM-SALDOS-2026-10-15-01, DEC-UC019-DESCOMPTE-CONVENI-2026-10-16-01 i DEC-USOC-TARIFA-DESCOMPTES-2026-10-16-01, dossier UC-019 i les PR obertes. No es pren cap decisió nova ni s'altera el tractament fiscal, que és **PENDENT VALIDACIÓ FISCAL** quan pertoqui.

* **Afiliació ordinària:** AFFILIATE_DISCOUNT. L'alumne paga el preu total descomptat; per la mera afiliació no es crea obligació d'USOC.
* **Curs finançat USOC:** ENTITY_FINANCING i inscripció validada. El pressupost WEB immutable fixa **preu base − descompte comercial = preu contractual = 10,00 € alumne + resta entitat**. El descompte no és un pagament fictici de l'entitat i no es descompta de nou a les factures de les dues parts.
* **UC-019** és la validació d'afiliació; **UC-019a** factura/cobra la part d'alumne i **UC-019b** factura la de l'entitat sense donar-la per cobrada. Les fitxes funcionals històriques d'aquests tres casos no són una prova del flux executable.

La font històrica de WEB amb GET/anticipi-preu-usoc no és font fiable del descompte contractual. Els blocs #900, #938 i #985 **ja consten MERGED** en main: model comercial, quote i tariff WEB. Les classes fiscals analitzades pertanyen al SIF canònic; no existeix una còpia equivalent que es pugui promocionar literalment des de codi-drive. Les divergències respecte al codi antic són intencionades. No s'activa cap via fiscal legacy.

## Defecte reproduït

1. **Constructor de payloads:** sif/src/Service/LegacyUsocInvoicePayloadBuilder.php (blob de main **29409be27f3d93e92cecc4e1c7b477fc6707c5f8**) feia number_format((float),2) en money(), comprovava (float) en positiveMoney i feia suma/resta de preus amb float. Amb dades externes o congelades de més de dos decimals o notació exponencial, els decimals es podien arrodonir i alterar l'import abans del validador fiscal.
2. **Worker USOC Redsys:** sif/src/Service/RedsysUsocInvoiceService.php (blob **94351474c1be722a4e543c622d738d935e6870a1**) normalitzava import d'entitat, pagament alumne, notificació i EXPECTED_AMOUNT amb number_format((float),2). Un import diferent o de precisió no autoritzada podia comparar igual després de l'arrodoniment. La frontera del worker ha de rebutjar-lo **abans d'emetre** o d'assignar una intenció a una operació.

El runner del constructor, executat per primer cop sobre el candidat, va trobar una via encara insegura: el camp discount_amount de la quote es convertia a string abans de validar-se. Aquest defecte del candidat es va corregir i els tests es van repetir sobre el blob publicat definitiu.

## Codi implementat i límits

**Constructor**: blob candidat **227eaf3d2fe39ad38819a43f47c300cee6940bf6**. Substitueix els float per DecimalAmount::cents/format/normalize del SIF existent, rebutja imports PHP float, decimals de precisió excessiva i notació científica; evita sumes/restes binàries, valida base − descompte = net i conserva l'import net individual de cada factura. La via de compatibilitat sense quote explícita roman subjecta als guards del stager i del servei d'intencions; aquesta correcció no l'activa com a circuit econòmic independent.

**Worker**: blob **e77d1d08562d088d4f3dd1a40d77266234e7f0a0**. Normalitza de manera exacta els imports del callback i de la quote, transmet cèntims precisos al cas econòmic i conserva l'import de l'entitat sense arrodonir. La nova funció privada assertMatchingIntentMoney comprova en cèntims exactes el total fiscal i EXPECTED_AMOUNT de la intenció, amb moneda EUR; un valor malformat o diferent retorna conflicte 409. La verificació es fa abans d'attachIntent; no substitueix la comprovació de signatura Redsys ni la futura correcció d'identitat de #991.

**Inventari:** aquests dos serveis són **ADAPTATS en aquesta branca**; DecimalAmount, UsocFundedCourseAmounts i UsocCommercialStager són **JA CONSOLIDATS** a main, sense canvis aquí; UsocIntentSnapshotValidator és **PENDENT DE PROMOCIÓ** per #991; UsocEntityInvoiceService i UsocFinancingCaseRepository són **EN FRONT ALIÈ** #867; la pantalla i validació de secretaria són **EN FRONT ALIÈ** #1004, amb 503 al main. L'API d'intents genèrica correspon a #968. No s'han modificat els seus fitxers.

## Traça del recorregut, errors i recuperació

1. La WEB desa inscripció diferenciada i quote congelada i conserva IDPAG.
2. PAY reconstrueix la classificació, la quote i el snapshot autoritatiu abans de la intenció USOC; si manquen quote/model, falla tancat.
3. Redsys retorna notificació amb ordre i imports validats; el worker verifica el snapshot, construeix el payload individual, el stager compara contra la quote aprovada i ara comprova l'import de la intenció en **cèntims exactes**, sense arrodoniments.
4. InvoiceService registra, quan tots els guards ho permeten, la factura/cobrament reals d'alumne i les relacions; el cas USOC enllaça la factura alumne.
5. La segona part, UC-019b, exigeix cas i factura alumne exactes, facturació a l'entitat sense CHARGE implícit i cobrament posterior només sobre evidència bancària independent.
6. Import malformat o discrepant abans d'emetre → 409/422 segons frontera, cap emissió fiscal. Si existeix un DS_ORDER cobrat, una factura parcial, o falla la quote després del cobrament, **NO repetir el càrrec ni anul·lar deute automàticament**: registrar incidència i reconciliar l'evidència històrica. La decisió postcobrament d'entitat i la recuperació fiscal continuen als fronts corresponents.

## Proves executades (no confondre amb CI ni E2E)

PHP CLI 8.4.24, autoloader real i fitxers de producció **amb blob Git idèntic** a la branca. Dependències de prova reals: DecimalAmount blob 1cc97a4125df109da1f73664fc5b4e9bc3f22dd9, SifException 666b776e462322f5112b52908a178e026cc979, FiscalYearResolver 74970ea0cb520aefefc75c4e6d9ccca82ad98172, RedsysIntentHandler 8052621891c92d1f6aebcebbb13fdb7cffdc3b0d.

- php -l dels dos serveis i els dos runners: **4 PASS**.
- php sif/tests/run-uc019-invoice-money-boundary-pure.php, blob **4ccede30c380c6aa911e96938d9cbffa43dda64f**: **34 PASS / 0 FAIL**; prova construcció de payload de les dues parts, comptabilització del descompte una sola vegada, afilació ordinària, dades invàlides i cèntims exactes. Runner contra la classe real, sense DB.
- php sif/tests/run-uc019-redsys-exact-money-pure.php, blob **afb54322b2e4ecc4f6fa9422a116e23681fe410f**: **59 PASS / 0 FAIL**; Reflection sobre els mètodes privats de la classe real, amb identificació de ruta, import bancari, import entitat, vinculació d'intenció i divisa. No s'ha fet cap cobrament ni crida externa.
- Reexecució en el mateix arbre dels altres quatre runners UC-019 de PR #1025/#1033: 50 + 23 + 12 + 15 PASS.
- **Total de sis runners independents:** 193 PASS / 0 FAIL en local, amb 4 lints nous i els lints dels quatre PHP previs, no una suite integral E2E.

**NO EXECUTAT (proves d'entorn ajornades):** MySQL 8/InnoDB i dues connexions, l'API HMAC/session/rol/CSRF, notificacions reals Redsys/sandbox, CI funcional, outbox/SMTP, factura fiscal completa, PDF/QR/AEAT, navegador WEB/PAY/INTRA i DEV/PRE/PROD. Cal comparar DDL amb l'esquema físic abans de qualsevol aplicació. Cap secret ni dades reals al runner.

## Dependències i criteri de completitud

- #1004: secretaria, sortida de 503, rol, decisió, outbox, correu i enllaç de checkout.
- #991: identitat exacta i vigència de snapshot, separada dels guards d'import d'aquest lot.
- #867: precisió de cas i emissió d'entitat, reconciliació després d'expiració/revocació.
- #906/#907: retries de secretaria i lector WEB; #963/#996: denegació amb alternativa AP/documentació; #968: intenció genèrica; #708: històric terms i evidència d'afiliació.
- #1025 i #1033: dos lots nous independents sense merge, necessaris per a tarifa i per a vinculació exacta de factura alumne/empremta.
- Factures, destinataris i descomptes del conveni: **PENDENT VALIDACIÓ FISCAL** quan correspongui.

Estat: **DOCUMENTAT + IMPLEMENTAT EN BRANCA + PROVAT LOCALMENT**, no integrat a main, no verificat al hosting ni desplegat. **UC-019 GLOBAL CONTINUA PARCIAL / NO-GO** fins a integrar de forma coordinada les dependències i executar les proves d'entorn ajornades.
