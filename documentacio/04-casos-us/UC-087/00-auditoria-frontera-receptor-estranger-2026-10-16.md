# UC-087 · Auditoria de frontera del receptor estranger — 2026-10-16

> **REVALIDACIÓ POSTERIOR 16/10/2026 · SUPERADA PARCIALMENT PER [01-contracte NIF/IDOtro](01-contracte-identificacio-nif-idotro-2026-10-16.md).** Aquesta fitxa conserva la primera auditoria i el primer guard NIF-only com a antecedent, però **ja no és l'estat executable més recent de la PR #942**. La revisió posterior separa país del tipus de document, prepara mapatge XSD `NIF/IDOtro`, accepta NIF espanyol explícit amb domicili estranger i manté l'emissió `IDOtro` OFF. Els canvis PAY/SIF sobre `CourseBillingConfirmation` i `CourseBillingConfirmationPolicy` s'han **retirat** de #942 per no competir amb #945 (UC-128); el seu preflight continua pendent a #945. Les frases següents sobre «tots els no-ES bloquejats» i «mapper no modificat» reflecteixen un tall antic, **SUPERAT**. Proves actuals: 20/20 guard pur PASS local; mapper només lint local, XSD integrat NO EXECUTAT.

**Estat: PARCIAL · guard defensiu en branca, NO-GO per a identificació estrangera real.** La revisió estàtica inclou codi executable defensiu additiu, sense homologar IDOtro ni acreditar E2E. L'auditoria NO és una activació. No s'ha aprovat cap matriu fiscal internacional. La decisió funcional sobre camps del receptor i Espanya per defecte consta a [DEC-UC087-DADES-FACTURACIO-2026-10-16-01](../../../00-control/01-governanca/DEC-UC087-DADES-FACTURACIO-2026-10-16.md) i només és vigent en aquesta branca fins al merge.

## Tall i fonts verificades
- `main` inicial: `e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7`; revalidació posterior del `main`: `ef5b841bb1c6ae5a734bf4e6fd6fdaed95e86be1`. **La PR #942 encara parteix de la base antiga**; no es declara rebase.
- La branca no pot substituir `sif/src/Aeat/FiscalMapper.php` del `main` nou: blob actual `a57f89381445739618ade33587e5ef0b9ec21def`, amb precisió monetària exacta que no consta en el blob antic de la base `9eeb87a74590af24df8d2ff5b486a3977e57cae1`. No s'ha modificat el mapper ni restaurat el càlcul antic.
- `AGENTS.md` blob `c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3`; registre i protocol decisions vigents consultats.
- Fitxa històrica `documentacio-pendent-validacio/06-fitxes-funcionals/uc-087.md` blob `dfad87e353e3d399e1d238cbb88c736f3441d921`.
- Disseny/UML històric `documentacio-pendent-validacio/07-uml-integrat/uc-087-validar-receptor-estranger-dades-incompletes.md` blob `b39308740b3fcaf423392663ca4de32e73f4ff83`.
- Runtime `InvoicePayloadValidator.php` blob `5d479ef1f3f91b3196929bfc97da7c1eb5bd94be`, `LegacyCourseInvoicePayloadBuilder.php` blob `10860401d8b69f34e3bdc526838ac576e79b6f3c`, `InvoiceRepository.php` blob `a376bde31c6cbc6075d25fbfd3fd0ece0fcf828a`, `InvoiceService.php` blob `c3fa418373b14752b1ad90b1e86c2776dfcd6127`.
- Consulta de PR amb «UC-087» sense coincidències; això **no prova** absència de PR amb un títol diferent. PR #856 sobre frontera fiscal multi-receptor: no modificar-ne fitxers ni confondre els problemes.

## Contracte vigent i límits revalidats

**Aclariment funcional aprovat el 16/10/2026:** la responsable identifica DNI, nom fiscal, direcció, població, província i estat/país fiscal com a dades del receptor, amb **Espanya preseleccionada per defecte**. Per tant, la mera preselecció `ES` **no és un defecte**. Cal permetre canviar el país i respectar el valor declarat, sense assumir que un passaport estranger equival a NIF espanyol. El CP és una recomanació de dada d'adreça encara pendent de confirmació com a camp funcional addicional; el tipus d'identificador necessita correspondència tècnica AEAT segons el cas. El correu no és requisit fiscal general, encara que un consumidor de notificacions pugui necessitar-lo.

El principi de la fitxa és **no emetre si la identitat del receptor és ambigua o fiscalment insuficient**. La matriu de jurisdicció/tipus de document, l'evidència exigible, els permisos d'esmena i els estats de revisió estan pendents de decisió i validació fiscal; el diagrama històric és **disseny**, no una implementació. No assumir que DNI/passaport d'un participant és l'identificador de l'entitat pagadora, ni que el pagador sempre és el receptor fiscal. Per a errors coneguts després d'emetre, preservar el snapshot i derivar a UC-093/UC-074, sense UPDATE fiscal antic.

**Camí de codi inspeccionat** (no E2E):
1. `LegacyCourseInvoicePayloadBuilder` usa `confirmed_billing` quan hi és; si no, construeix dades des de la inscripció. La funció `billing()` posa `country='ES'` si no arriba país (línia 142), coherent amb el valor inicial acordat. `confirmedBilling()` exigeix `country`, `cp` i `email` entre altres camps; els dos darrers no es poden tractar automàticament com a requisits legals generals de facturació. Cal comprovar la procedència del país quan és diferent d'ES i l'ús real del correu als consumidors de notificacions.
2. `InvoicePayloadValidator::validate()` només exigeix `billing.name` i `billing.nif` de tipus string no buit (línies 58–67 del tall). No demostra país, tipus d'identificador ni autoritat del receptor.
3. `InvoiceRepository` desa `BILLING_PAIS` i aplica `'ES'` per defecte si el payload no du país (línia 211). El valor `ES` per defecte és legítim com a criteri funcional inicial; el risc no és el default, sinó confondre'l amb validació documental del país o sobreescriure una elecció estrangera.
4. `InvoiceService` té comprovacions addicionals de `confirmed_billing` i clau fiscal comercial (línies 248–250, 388–398), però no se n'ha acreditat aplicació universal a totes les rutes d'emissió.
5. Si hi ha intenció Redsys existent, cal conservar el seu snapshot i DS_ORDER; si existeix un cobrament real sense identitat fiscal validada, conciliació econòmica separada, mai factura ni devolució fictícies. Aquestes són **postcondicions exigides**, no un resultat E2E verificat.

## Classificació de fitxers

| Element | Classificació en aquest tall | Motiu |
| --- | --- | --- |
| `sif/src/Service/InvoicePayloadValidator.php` | Ja consolidat **com a validador bàsic**, UC-087 incompleta | La presència de nom/NIF no valida jurisdicció/tipus. Canvi productiu condicionat a decisió fiscal. |
| `sif/src/Service/LegacyCourseInvoicePayloadBuilder.php` | Ja consolidat parcialment; **revisió d'integració pendent** | Default ES acordat; revisar procedència de país estranger, obligatorietat de CP/email al camí confirmat i consumidors abans de canviar-lo. |
| `sif/src/Repository/InvoiceRepository.php` | Ja consolidat com a persistència; **revisió de cobertura pendent** | Default ES no és defecte per si mateix; verificar que no sobreescriu un país informat i preservar immutabilitat. |
| `sif/src/Service/InvoiceService.php` | Ja consolidat parcialment; **abast pendent de determinar** | Confirmació fiscal comercial no equival a validació per país en totes les rutes. |
| `documentacio-pendent-validacio/06-fitxes-funcionals/uc-087.md` | Històric conservat, **substituït com a estat actual per aquesta auditoria parcial**, no promocionat íntegrament | Conté requisits transversals no comprovats. |
| `documentacio-pendent-validacio/07-uml-integrat/uc-087-validar-receptor-estranger-dades-incompletes.md` | Històric conservat; **pendent de revalidació** | Disseny expressament bloquejant, no runtime. |
| Rutes equivalents `codi-drive/` i `original/` | **Pendent de determinar fitxer a fitxer** | Inventari de referència llegat, no candidat a còpia automàtica. Cap promoció sense prova de dependències i secrets. |

La divergència amb el llegat no equival a error. Aquest lot **sí modifica codi productiu de validació a la PR**, però no genera factures noves ni activa canals: impedeix representar a l'AEAT com a NIF un destinatari que no pot classificar amb les dades actuals. És una protecció transitòria, no una solució per a la facturació estrangera.


## Consolidació executable defensiva publicada en PR #942 (16/10/2026)

### Defecte amb causa verificable

El backend PAY i WEB normalitzaven el camp fiscal `nif` amb **5–20** caràcters alfanumèrics i qualsevol `country` ISO de dues lletres; `InvoicePayloadValidator` només requeria nom/identificador no buits. Però el mapper canònic oficial `sif/src/Aeat/FiscalMapper.php` omple `Destinatarios.IDDestinatario.NIF` **sempre**, i el seu validador `nif()` exigeix exactament **9 caràcters alfanumèrics**. Ni el país estranger ni el tipus de document són classificats en `IDOtro`/`IDType`; l'acceptació del formulari no demostrava una factura AEAT representable. Pot aparèixer un error tardà després de la confirmació de Redsys o un document estranger de nou caràcters falsament etiquetat NIF. No s'ha reproduït un cobrament bancari real; és un defecte de contracte i ordre de validació.

### Fitxers nous o adaptats (sense solapament de PR)

| Fitxer | Estat | Contracte i procedència |
|---|---|---|
| `sif/src/Service/FiscalRecipientIdentificationBoundary.php` | **Nou/adaptat** | Guard pur: ES per defecte si falta el camp; country explícit invàlid o no-ES → 422; NIF no representable a 9 caràcters → 422. **No valida lletra/control de NIF ni identitat jurídica.** |
| `web/inc/CourseBillingConfirmation.php` | **Adaptat** | Validació PAY abans de crear `confirmed_billing`/intenció. Consumit també pels fluxos PACK/GRUP/REGAL. |
| `sif/src/Service/CourseBillingConfirmationPolicy.php` | **Adaptat** | Segona frontera al SIF després de verificar la comanda signada, abans de Redsys. |
| `sif/src/Service/InvoicePayloadValidator.php` | **Adaptat** | F1/R1/R3/R4: control abans de començar la persistència fiscal. F2 conserva la seva política particular. |
| `sif/src/Aeat/FiscalSnapshotFactory.php` | **Adaptat** | Revalidació de perfil complet abans de congelar la factura fiscal. |
| `sif/src/Aeat/RegistrationSnapshot.php` | **Adaptat** | Defensa a la vora oficial de l'XML AEAT, sense alterar el mapper ni la cadena. |
| `sif/tests/run-uc087-recipient-no-db.php` | **Nou** | 15 escenaris de regressió integrats WEB/PAY/SIF (no DB), pendents d'executar amb el checkout complet. |
| `.github/workflows/uc087-recipient-no-db.yml` | **Nou** | PHP lint + runner focalitzat; sense dades de producció. |
| `sif/src/Aeat/FiscalMapper.php` | **Ja consolidat a main, no modificat** | Mapper actual NIF-only, amb millores monetàries posteriors que cal preservar. |
| `sif/src/Repository/InvoiceRepository.php` i `sif/src/Service/LegacyCourseInvoicePayloadBuilder.php` | **Ja consolidats amb altres canvis a main; no promocionats** | Reben instantània validada, no crear segon writer ni reescriure el fallback ES aprovat. |

**Cobertura real:** impedeix casos evidentment no representables pel camp NIF del mapper oficial, però **no verifica la validesa de l'identificador ni detecta un document estranger de nou caràcters quan el país encara figura ES per defecte**. La classificació segueix pendent. **Limitació coneguda i important:** un resident a França/Portugal amb NIF espanyol vàlid també quedaria blocat temporalment amb `country !== ES`, perquè no existeix un tipus d'identificador verificat que permeti distingir-lo d'un identificador francès/portuguès de nou caràcters. No es pot convertir aquest guard provisional en una exclusió comercial definitiva. Cal classifier explícit i mapping oficial `NIF` **o** `IDOtro` després de revisió fiscal i del contracte de dades.

**Recuperació:** un país estranger declarat no se substitueix per ES. El checkout retorna una denegació abans del cobrament i exigeix revisió/classificació del receptor, mantenint intacta qualsevol intenció prèvia `DS_ORDER`. Si la factura ja existeix no es reescriu; UC-093/074. Una sol·licitud amb targeta ja cobrada necessita conciliació independent; aquest guard no genera refunds ni cobraments.

### Procedència del llegat i camps disponibles

- `original/web/pagina_confirmacio_inscripcio_automatic.php` i `codi-drive/web-actual/pagina_confirmacio_inscripcio_automatic.php`: blob **idèntic** `63dd6b3dba3c8ed887990d58cb54125cde05fa4c`; són pàgines legacy de confirmació, no control nou d'identificació AEAT. La pàgina canònica `web/pagina_confirmacio_inscripcio_automatic.php` és diferent (blob `8aeea6f0af50b9feb4aee144ffa38b9fc3bad77c`), no implica error.
- `original/web/ajax/mostrar_confirmacio_inscripcio_automatic.php` (blob `9aa1b11ac8fadbb0afe4a72e0559f5bb0fea4f27`), `codi-drive/web-actual/ajax/mostrar_confirmacio_inscripcio_automatic.php` (`86f6b39c855ea275095418c1ef9b597831f0b6c5`) i canonical `web/ajax/mostrar_confirmacio_inscripcio_automatic.php` (`8fce8ed2380a83fd7183d9394d97010fb4989670`) no són còpies a substituir per aquest cas.
- Les pàgines noves `web/pagina_confirmar_facturacio_automatic.php`, `_pack.php`, `_grup.php`, `_regal.php` i `web/inc/CourseBillingConfirmation.php` **no tenen homòleg equivalent de mateix camí** a `original/`/`codi-drive/`: són integració canònica nova, no fitxers pendents de promoció.
- Els esquemes versionats `web/database/bootstrap/web_dev_2026-10-10.sql` i `web/database/schema-candidates/web_dev_separated_candidate_2026-10-11.sql` **no contenen la columna `Pais` a `inscripcions`**. El formulari CURS preomple ES i permet editar-lo; el país estranger confirmat viu a la instantània PAY/SIF. No afegir `SELECT Pais` sense migració aprovada, ni inferir que la dada està persistida a WEB legacy.
- L'email i CP estan requerits en alguns circuits de confirmació existents. La seva obligatorietat com a requisit fiscal general no està aprovada; no s'han eliminat perquè notificacions, PDF, preflight i altres PRs en depenen.
- UC-069 i UC-128: PR **#944/#945 documentals en branca**, no regles runtime integrades. F-01 multi-receptor #856 també és un front diferent; no tocar polítiques PACK/GRUP en competència.

### Verificacions separades

- **PASS local (execució real PHP 8.4.24):** lint i **13/13** vectors sintètics del guard pur. Comparació de SHA de Git blob entre còpia local provada i fitxer publicat: `10263056decb6caf5126380fd0925bafe211be2d`. Aquest PASS no s'estén a la integració.
- **NO EXECUTAT:** runner integrat `sif/tests/run-uc087-recipient-no-db.php` en checkout complet, suite unitària SIF, MySQL, AJAX/web, Redsys i proves d'entorn.
- **FAIL infraestructura CI / PHP NO EXECUTAT:** workflow `UC087 fiscal recipient boundary no-DB`, run `38830609691`, job `116748277700`: `conclusion=failure` i `steps=[]`. No s'ha observat cap pas de lint ni de runner; no és ni PASS ni FAIL funcional.
- **NO EXECUTAT per decisió:** FTP, migracions, flags, SMTP, pagaments reals, PDF/QR, AEAT i DEV/PRE/PROD.

### Bloquejos per fer UC-087 completa

1. Confirmar tractament fiscal/documental de NIF espanyol amb país de residència estranger versus identificador d'altre país i tipificació AEAT `IDOtro`, `IDType`, `CodigoPais`; cap homologació automàtica.
2. Determinar representació a snapshot immutable, base de dades i fulls reals; dissenyar camp condicional només per a estrangers si cal, sense carregar el formulari de tothom.
3. Distingir inscripció, cobrament i emissió: no exigir un pagament fictici; conciliar-ne de reals si hi ha dades fiscals pendents.
4. Provar els circuits efectius CURS, PACK, GRUP, REGAL, INTRANET, factura directa i rectificació amb testimonis i versions actuals; coordinar #944/#945/#856 i altres fronts.
5. Després de coordinar proves funcionals i fiscalitat, substituir el guard transitori per representació AEAT autèntica, sense fer un mass-merge del llegat.

**No integrat, no desplegat, no activat. UC-087 no està acabada.**


## Errors, recuperació i dependències
- Dades de receptor absents/contradictòries: permetre `ES` com a valor inicial en captura; si les dades efectives són incompatibles, requerir aclariment abans d'emetre, sense fabricar NIF ni sobreescriure un país estranger declarat.
- Reintent: no canviar un snapshot fiscal o ordre bancària congelada sota una mateixa clau idempotent.
- Canvi posterior a l'emissió: UC-093/074, conservant factura, registres, PDF i pagament originals.
- Receptor entitat, contacte, participant i pagador: separació d'identitats; depèn dels fluxos de confirmació UC-069 i de PACK/GRUP quan aplicables.
- `billing_profile_history`, audit/operational events, incidències, notificacions/outbox i AEAT són dependències documentades **sense writer/consumer UC-087 E2E acreditat** en aquesta revisió; no afirmar-ne absència definitiva.

## Proves i acceptació
**Revisió estàtica: PASS** per contrastar els fragments i blobs indicats; **proves pures del guard: 13 PASS** amb PHP 8.4.24 en còpia verificada per blob; **runner PHP integrat NO EXECUTAT**, GitHub Actions FAIL infraestructura sense passos executats. **MySQL, HTTP, Redsys, SMTP, PDF/QR, AEAT, concurrència, DEV/PRE/PROD: NO EXECUTAT**. No hi ha evidència de deploy.

Escenaris pendents per una suite executable: nou formulari amb ES preseleccionada; selecció explícita de país estranger conservada de punta a punta; passaport sense identificació tècnica suficient; país declarat estranger amb NIF textual; ES per defecte sense sobreescriptura d'una elecció; pagador empresa i participant estranger; contacte ≠ receptor fiscal; canvi després d'emetre; reintent amb DS_ORDER existent; callbacks amb ingrés i receptor pendent; concurrència de perfils.

**Bloquejos:** acordar matriu país/tipus (sense reobrir el valor inicial ES ja acordat) i resoldre si CP s'ha de fer explícit al formulari; definir ús del perfil versionat i autorització; traçar tots els productors/callsites, PR que els toquen i versions de `codi-drive/` abans de modificar runtime; proves de regressió i E2E. Cap merge, desplegament, FTP, migració o flag autoritzat.

**SUPERADA PARCIALMENT**: qualsevol lectura de la fitxa històrica que presumeixi l'existència d'un servei `ForeignRecipientValidationService` executable o que faci passar controls bàsics nom/NIF per homologació completa. Es preserven objectiu i antecedents.
