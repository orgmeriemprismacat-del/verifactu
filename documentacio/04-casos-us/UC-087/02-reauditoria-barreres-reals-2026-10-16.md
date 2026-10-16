# UC-087 · Reauditoria independent i regressió de barreres d'emissió

**16/10/2026 · PARCIAL / NO-GO.** Aquest lot afegeix prova executable i evidència a la candidata existent #942; no crea una implementació competidora. No merge, rebase, desplegament, FTP, migració, dades reals ni activació de flags.

## Baselines i autoritat

- Main inspeccionat: `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`.
- Candidata #942 inspeccionada: `93b0c7a362c98765cf94039ba7b025e217933d10`, branca `audit/uc087-foreign-recipient-boundary-20261016`, OPEN/DRAFT, no fusionada.
- Ancestre comú: `e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7`. Comparació GitHub #942 → main: main té 257 commits exclusius i #942 57; no és una candidata reconciliada amb main actual.
- Consultats AGENTS.md, README de projecte/documentació/SIF, registre, protocol de decisions, plantilla de PR, fitxa i UML UC-087 històrics i dossiers de #942.
- [Decisió funcional en branca](../../../00-control/01-governanca/DEC-UC087-DADES-FACTURACIO-2026-10-16.md): ES preseleccionat i modificable; país del domicili independent del document. La captura condicional i admissibilitat fiscal de 02..06 no es donen per aprovades. 07 continua fora del contracte d'aquest lot. **PENDENT VALIDACIÓ FISCAL.**
- Dependències llegides per HEAD i paths: #945 `a972af8c962757cefe7fb9c64ea16b4cda598467`, #944 `a428a0ba8a3e5f80c48869791b2dfed68bb4225b`, #856 `87fd02d5ba85e4db67459a2e6a4fd2c4fe4347a8`, #852 `0ea489d3a2e9fb3e01a5a84c448eacc77bfa6506`, #885 `a86de5f8436742b72bc2bca6dce276a74a80317f`, #880 `bbceb557cb9e16bd15a85731f5d789eb27d10fbc`. Aquests talls no afirmen integració ni estat futur.

**SUPERADA PARCIALMENT PER aquesta evidència** la limitació dels dossiers 00/01 segons la qual el guard només s'ha executat amb excepció simulada i la paritat de país només contra un extracte. Ara s'executen les classes reals i l'XSD íntegre. Les afirmacions sobre XML/mapper no executats i NO-GO es mantenen; no esborrem els antecedents.

## Recorregut real i límits

1. PAY `web/pagina_confirmar_facturacio_automatic.php` usa `CourseBillingConfirmation::confirm/requireConfirmed`: CSRF, token, nonce i sessió. La normalització actual fixa una llista de camps; elimina separadors i aplica uppercase al document. No captura ni retorna id_type/id_country.
2. POST HMAC `sif/public/api/redsys/course-intent.php`, rol PAYMENT_CHANNEL → `RedsysCoursePaymentIntentService::createForPayCheckout` → `CourseBillingConfirmationPolicy::normalize` → confirmed_billing a snapshot d'intenció. Els reintents comparen el snapshot congelat; no poden canviar-ne el receptor sota el mateix DS_ORDER.
3. `RedsysCourseInvoiceService::issueFromIntentSnapshot/issueReceiptSettlement` → `LegacyCourseInvoicePayloadBuilder`, que preserva confirmed_billing complet quan arriba; després construeix payload amb notificació validada. Segons cobertura, crida issueInvoice o issueCourseInstallmentInvoice.
4. `InvoiceService` valida abans de la transacció; el repositori congela amb FiscalSnapshotFactory i RegistrationSnapshot abans d'insertInvoice. Després crea factura/línies, registre/control, cadena, cua AEAT i relacions; outbox WEB condicionat al seu flag existent. No s'ha executat aquesta transacció MySQL.
5. A #942, les tres barreres rebutgen identificació ambigua/incompatible; IDOtro amb gate OFF retorna 409. FiscalMapper usa NIF o IDOtro i preserva els canvis de precisió del main revisat: el diff amb main només modifica identificació del destinatari.
6. Documents: VerifactuFiscalPdfRenderer consumeix el billing congelat; la línia d'identificador no afegeix etiqueta NIF. Això no prova PDF/QR internacional. Document jobs i notificacions són consumidors posteriors del circuit, no efectes del guard pur. Cap SMTP o generació de PDF executats.
7. Errors/recuperació: dades incompatibles → 422; IDOtro no habilitat → 409. El RedsysCallbackWorker canònic deriva aquests errors funcionals a INCIDENT; errors tècnics poden passar a RETRY fins al límit. Aquesta recuperació s'ha inspeccionat, no executat amb BD. Cal conservar la prova bancària i reconciliar; no crear refunds, canviar DS_ORDER ni alterar factura emesa. Correcció postemissió → UC-074/093.

L'abast executat és la frontera fiscal compartida i el seu enllaç estàtic al circuit CURS. No s'estén l'evidència a variants PACK/GRUP/REGAL ni a tots els callers HTTP/CLI.

## Consolidació i procedència

| Fitxer/grup necessari | Classificació i resultat |
|---|---|
| InvoiceService, InvoiceRepository, LegacyCourseInvoicePayloadBuilder | Ja consolidats a main com a orquestració/persistència; no implementen per si sols UC-087. No es substitueixen. |
| FiscalMapper, FiscalSnapshotFactory, RegistrationSnapshot, InvoicePayloadValidator | Adaptats a #942 / pendents d'integració; comparats amb main actual. No equivalen a codi integrat. |
| FiscalRecipientIdentificationBoundary, AeatRecipientCountryCatalog | Nous a #942 / pendents d'integració, sense homòlegs als arbres complets original/codi-drive revisats. |
| CourseBillingConfirmation i CourseBillingConfirmationPolicy | Ja consolidats per al circuit existent; adaptació internacional pendent del front #945. No editats. |
| ManualRectificationPayloadBuilder | Ja consolidat per la via existent; adaptació de lectura d'identificació congelada pendent de determinar amb #880. No editat per solapament. |
| Nou runner issuance-boundaries i workflow focal | Adaptació de proves sobre les classes reals de #942, sense nou writer o servei paral·lel. |
| Fitxa/UML històrics | Conservats, substituïts només quant a estat executat per aquest dossier; no promocionats íntegrament. |

Comparació real de llegat: `original/web/pagina_confirmacio_inscripcio_automatic.php` i `codi-drive/web-actual/pagina_confirmacio_inscripcio_automatic.php` tenen blob idèntic `63dd6b3dba3c8ed887990d58cb54125cde05fa4c`; canònic `web/pagina_confirmacio_inscripcio_automatic.php` és `8aeea6f0af50b9feb4aee144ffa38b9fc3bad77c`. La divergència reflecteix la nova frontera PAY, no és motiu de restauració. Arbres de referència complets, no truncats: codi-drive `162bed8e8165308b0efb216d61ef85427d1901dd`, original `88256cafd8caa77869db0f1d8ff15809bf6543a0`; cap dels noms dels set components fiscals revisats hi té equivalent. No hi ha un fitxer legacy identificat que calgui promocionar per cobrir aquesta classificació.

## Defectes i dependències no duplicades

| Defecte | Fitxer/prova | Propietari/dependència |
|---|---|---|
| La captura descarta tipus/país documental i transforma passaports; un NIF espanyol amb domicili FR no pot conservar id_type=NIF | CourseBillingConfirmation::normalize, CourseBillingConfirmationPolicy; inspecció de whitelist i normalització. Error 422 al guard sense tipus | #945, integrar contracte i preflight abans Redsys; no editar els seus paths |
| Rectificació reconstrueix receptor des de BILLING_* sense id_type/id_country | ManualRectificationPayloadBuilder::billing, main blob `c914d23d1d310454fb4a61c2e7c47fbcc0009478`. Invocació local amb Reflection: FR + 12345678Z → id_type absent → guard real 422 | #880 toca exactament aquest fitxer. Recuperació autoritativa del snapshot i política de correcció pendents amb el front; no inferir tipus del domicili |
| Workflow vell no declara mbstring explícitament, mapper el necessita | FiscalMapper::textLength usa mb_strlen; runtime local sense mbstring s'atura abans del primer cas mapper | Propietari #942; no fals PASS de mapper. Nou workflow de barreres declara mbstring; no modifica el workflow anterior |
| NIF només passa filtre de forma; país/document no resol règim IVA | Guard i mapper | Validació documental/fiscal pendent, cap nova política aprovada |

## Proves executades

PHP CLI **8.3.6**, classes reals selectives baixades per API i verificades byte a byte amb els blobs; no checkout complet ni instal·lació d'entorn.

| Prova | Resultat |
|---|---|
| run-uc087-recipient-no-db.php | **22/22 PASS**, SifException real |
| run-uc087-country-xsd-no-db.php | **9/9 PASS**, XSD íntegre `4f1dff055944561b500db64d4a31921ae15a31d4` |
| Nou run-uc087-issuance-boundaries-no-db.php | **27 PASS**: F1/R1/R3/R4, snapshot real, quatre errors a registre abans de qualsevol prepare PDO, identitat immutable |
| Sintaxi PHP local selectiva | **18 fitxers PASS**, inclòs el nou runner |
| Control negatiu del nou runner amb classes main | **FAIL esperat**: accepta F1 amb domicili FR sense tipus. Confirma que el test distingeix main de #942 |
| Probe de rectificació + guard real | **GAP REPRODUÏT / 422**, no és una regressió resolta |
| run-uc087-aeat-mapper-no-db.php | **BLOQUEJAT infraestructura local**: mb_strlen absent, 0 casos completats. DOM també absent. No es classifica com a FAIL funcional ni PASS XML |

Total positiu de tres runners: **58 PASS**. PDO només és un tripwire que llança error en qualsevol prepare; **no** simula una transacció superada. L'escenari vàlid valida i congela però no registra ni escriu a BD. Les proves de rebuig de R1/R3/R4 no acrediten el seu circuit nominal complet. Els canvis d'environment són locals al procés de test, restaurats en finally; no configuren un entorn real.

Reproducció en checkout #942 amb aquest lot:
```sh
php sif/tests/run-uc087-recipient-no-db.php
php sif/tests/run-uc087-country-xsd-no-db.php
php sif/tests/run-uc087-issuance-boundaries-no-db.php
php sif/tests/run-uc087-aeat-mapper-no-db.php
```
L'últim requereix mbstring/DOM i tots els recursos AEAT/manifest. El nou workflow executa les 27 barreres en PHP 8.2/8.4; només existeix com a configuració fins que CI acrediti passos executats.

## Pendent per donar-la per completada

Captura condicional/classificació i preflight (#945); perfil fiscal versionat i confirmació d'operador (#944/#852); lectura immutable i rectificatives (#880); validació robusta NIF i admissibilitat fiscal per document/país; XML complet i regressions del mapper; reconciliació de #942 amb main i altres callers. No inferir elegibilitat fiscal del fet de passar XSD.

**NO EXECUTAT / entorn posterior:** MySQL8, rollback/concurrència real, HTTP HMAC/CSRF, Redsys, snapshot/replay entre canals, esquema real i longituds, factures directes/rectificatives nominals, PDF/QR, SMTP, AEAT, DEV/PRE/PROD. Respectades les verificacions d'entorn diferides. Flag internacional mantingut OFF; cap migració necessària s'aplica en aquest lot.

**UC-087 NO ACABADA.** Codi defensiu en candidata, prova parcial acreditada, ús internacional i entorn NO-GO.
