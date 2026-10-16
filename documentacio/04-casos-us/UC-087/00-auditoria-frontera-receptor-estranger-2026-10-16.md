# UC-087 · Auditoria de frontera del receptor estranger — 2026-10-16

**Estat: PARCIAL / NO-GO funcional i fiscal.** Aquesta és una revisió estàtica acotada; no acredita un flux executable complet ni entorn. No s'ha aprovat cap matriu fiscal internacional. La decisió funcional sobre camps del receptor i Espanya per defecte consta a [DEC-UC087-DADES-FACTURACIO-2026-10-16-01](../../../00-control/01-governanca/DEC-UC087-DADES-FACTURACIO-2026-10-16.md) i només és vigent en aquesta branca fins al merge.

## Tall i fonts verificades
- `main`: `e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7` (ref consultada).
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

La divergència amb el llegat no equival a error. Aquest lot no modifica codi productiu: una validació estricta de país/tipus sense contracte fiscal aprovat podria bloquejar factures correctes o admetre incorrectes.

## Errors, recuperació i dependències
- Dades de receptor absents/contradictòries: permetre `ES` com a valor inicial en captura; si les dades efectives són incompatibles, requerir aclariment abans d'emetre, sense fabricar NIF ni sobreescriure un país estranger declarat.
- Reintent: no canviar un snapshot fiscal o ordre bancària congelada sota una mateixa clau idempotent.
- Canvi posterior a l'emissió: UC-093/074, conservant factura, registres, PDF i pagament originals.
- Receptor entitat, contacte, participant i pagador: separació d'identitats; depèn dels fluxos de confirmació UC-069 i de PACK/GRUP quan aplicables.
- `billing_profile_history`, audit/operational events, incidències, notificacions/outbox i AEAT són dependències documentades **sense writer/consumer UC-087 E2E acreditat** en aquesta revisió; no afirmar-ne absència definitiva.

## Proves i acceptació
**Revisió estàtica: PASS** per confirmar els fragments i blobs indicats. **Proves PHP automàtiques: NO EXECUTAT**. **MySQL, HTTP, Redsys, SMTP, PDF/QR, AEAT, concurrència, DEV/PRE/PROD: NO EXECUTAT**. No hi ha evidència de deploy.

Escenaris pendents per una suite executable: nou formulari amb ES preseleccionada; selecció explícita de país estranger conservada de punta a punta; passaport sense identificació tècnica suficient; país declarat estranger amb NIF textual; ES per defecte sense sobreescriptura d'una elecció; pagador empresa i participant estranger; contacte ≠ receptor fiscal; canvi després d'emetre; reintent amb DS_ORDER existent; callbacks amb ingrés i receptor pendent; concurrència de perfils.

**Bloquejos:** acordar matriu país/tipus (sense reobrir el valor inicial ES ja acordat) i resoldre si CP s'ha de fer explícit al formulari; definir ús del perfil versionat i autorització; traçar tots els productors/callsites, PR que els toquen i versions de `codi-drive/` abans de modificar runtime; proves de regressió i E2E. Cap merge, desplegament, FTP, migració o flag autoritzat.

**SUPERADA PARCIALMENT**: qualsevol lectura de la fitxa històrica que presumeixi l'existència d'un servei `ForeignRecipientValidationService` executable o que faci passar controls bàsics nom/NIF per homologació completa. Es preserven objectiu i antecedents.
