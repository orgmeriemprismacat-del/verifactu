# Noms de captures PNG del SIF — full per a secretaria

Aquest és l'**inventari de noms per fer captures**. Substitueix `{ID_PROVA}` per l'identificador que et doni informàtica (per exemple `SIF_DEV_UC015_PACK_INTEGRE_20261105_01`). Les dades personals, tokens o targetes s'han d'ocultar en la còpia `__anon.png` destinada a GitHub. No cal fer totes les captures en totes les proves: tria les de la [matriu d'escenaris](matriu-escenaris-operatius.csv).

## Preparació i versió

| Codi | Què es fotografia | Nom per desar |
|---|---|---|
| CFG01 | Pantalla del context de prova i entorn sense secrets | `{ID_PROVA}__CFG01__fitxa-prova-i-entorn__v01__anon.png` |
| CFG02 | Versions/commit efectius del hosting per domini; cap captura de secrets | `{ID_PROVA}__CFG02__versions-desplegades-web-pay-sif__v01__anon.png` |
| CFG04 | Flags i mode de prova, mai valors de credencials | `{ID_PROVA}__CFG04__flags-efectius-sanejats__v01__anon.png` |
| CFG10 | Modalitat fiscal configurada, sense inferir mode productiu | `{ID_PROVA}__CFG10__estat-mode-facturacio__v01__anon.png` |
## Inscripció web

| Codi | Què es fotografia | Nom per desar |
|---|---|---|
| WEB01 | Identificació del producte i URL sense tokens | `{ID_PROVA}__WEB01__fitxa-producte__v01__anon.png` |
| WEB02 | Elements reals inclosos al producte | `{ID_PROVA}__WEB02__composicio-i-edicions__v01__anon.png` |
| WEB03 | Import total i descomptes mostrats | `{ID_PROVA}__WEB03__preu-i-descomptes__v01__anon.png` |
| WEB04 | Camps de matrícula en prova amb dades anonimitzades | `{ID_PROVA}__WEB04__formulari-inscripcio__v01__anon.png` |
| WEB05 | Tipus/país del document seleccionat, sense número complet | `{ID_PROVA}__WEB05__document-i-pais-emissor__v01__anon.png` |
| WEB06 | Consentiments diferenciats i confirmació | `{ID_PROVA}__WEB06__consentiments-i-condicions__v01__anon.png` |
| WEB07 | Confirmació de la inscripció, no de cobrament | `{ID_PROVA}__WEB07__confirmacio-alta__v01__anon.png` |
| WEB08 | N matrícules corresponents a la mateixa operació | `{ID_PROVA}__WEB08__inscripcions-resultants__v01__anon.png` |
| WEB09 | Missatge de duplicació o reobertura segura | `{ID_PROVA}__WEB09__duplicate-alta-bloqueig__v01__anon.png` |
| WEB10 | No es crea un efecte econòmic per entrada invàlida | `{ID_PROVA}__WEB10__error-validacio-dades__v01__anon.png` |
| WEB11 | Distingir alumne/pagador/responsable | `{ID_PROVA}__WEB11__receptor-i-pagador-comercial__v01__anon.png` |
| WEB12 | Nombre participants i import | `{ID_PROVA}__WEB12__resum-grup-participants__v01__anon.png` |
| WEB13 | Composició final del PACK i total | `{ID_PROVA}__WEB13__resum-pack-integral__v01__anon.png` |
## Pagament i Redsys

| Codi | Què es fotografia | Nom per desar |
|---|---|---|
| PAY01 | Import pendent i producte | `{ID_PROVA}__PAY01__resum-abans-pagament__v01__anon.png` |
| PAY02 | Destinatari fiscal editable, dades anonimitzades | `{ID_PROVA}__PAY02__formulari-dades-fiscals__v01__anon.png` |
| PAY03 | Dades fiscals confirmades, encara sense cobrament | `{ID_PROVA}__PAY03__confirmacio-dades-fiscals__v01__anon.png` |
| PAY04 | Persona que declara pagar, diferent de receptor fiscal | `{ID_PROVA}__PAY04__pagador-declarat__v01__anon.png` |
| PAY05 | Import del rebut abans de Redsys | `{ID_PROVA}__PAY05__confirmacio-import-rebut__v01__anon.png` |
| PAY06 | Entorn TEST visible sense dades de targeta | `{ID_PROVA}__PAY06__pantalla-redsys-test__v01__anon.png` |
| PAY07 | Resultat del TPV de prova, no F1 ni registre SIF | `{ID_PROVA}__PAY07__resultat-redsys-test__v01__anon.png` |
| PAY08 | URLOK/URLKO no és confirmació fiscal | `{ID_PROVA}__PAY08__retorn-banc-pendent__v01__anon.png` |
| PAY09 | Estat SIF consultat sense nou càrrec | `{ID_PROVA}__PAY09__consulta-estat-rebut__v01__anon.png` |
| PAY10 | La mateixa operació permet consultar de nou sense segon cobrament | `{ID_PROVA}__PAY10__reconsulta-sense-repagament__v01__anon.png` |
| PAY14 | Denegació/reutilització visible d'un intent | `{ID_PROVA}__PAY14__resposta-prohibicio-doble-clic__v01__anon.png` |
| PAY15 | Selecció de línies d'un receptor, només quan variant habilitada | `{ID_PROVA}__PAY15__receptor-per-inscripcio__v01__anon.png` |
| PAY16 | Import d'una fracció (no oferir a alta web PACK) | `{ID_PROVA}__PAY16__pagament-parcial-import__v01__anon.png` |
| PAY17 | Cobrament imputat a factura preexistent | `{ID_PROVA}__PAY17__factura-previa-imputacio__v01__anon.png` |
## Integració SIF

| Codi | Què es fotografia | Nom per desar |
|---|---|---|
| SIF06 | Saldo projectat i consulta econòmica posterior al commit | `{ID_PROVA}__SIF06__saldo-i-projeccio-web__v01__anon.png` |
| SIF07 | Factura i enllaços a inscripcions/operacions | `{ID_PROVA}__SIF07__factures-vinculades__v01__anon.png` |
| SIF10 | Justificant bancari verificat i identificat, sense saldo fals | `{ID_PROVA}__SIF10__transferencia-verificacio-origen__v01__anon.png` |
| SIF11 | Confirmació explícita de passar pagaments | `{ID_PROVA}__SIF11__pagament-manual-validat__v01__anon.png` |
| SIF15 | REVIEW/RETRY/FAILED amb context i autoritat | `{ID_PROVA}__SIF15__estat-incidencia-sif__v01__anon.png` |
## Facturació fiscal

| Codi | Què es fotografia | Nom per desar |
|---|---|---|
| FIS01 | Emissor/receptor/import/IVA o exempció correctes | `{ID_PROVA}__FIS01__factura-dades-fiscals__v01__anon.png` |
| FIS08 | R vinculada a factura original | `{ID_PROVA}__FIS08__factura-rectificativa-origen__v01__anon.png` |
## AEAT

| Codi | Què es fotografia | Nom per desar |
|---|---|---|
| AEAT01 | Registre fiscal pendent de remetre | `{ID_PROVA}__AEAT01__cua-registre-pendent__v01__anon.png` |
| AEAT05 | Distingir estat net, amb errors i rebutjat | `{ID_PROVA}__AEAT05__estat-acceptat-errors-rebutjat__v01__anon.png` |
| AEAT08 | Estat/revisió/alerta i recuperació | `{ID_PROVA}__AEAT08__quarantena-error-remissio__v01__anon.png` |
| AEAT09 | Verificació/coteig per entorn autoritzat | `{ID_PROVA}__AEAT09__consulta-coteig-aeat__v01__anon.png` |
## Documents i correus

| Codi | Què es fotografia | Nom per desar |
|---|---|---|
| DOC02 | Original i R diferenciades | `{ID_PROVA}__DOC02__vista-pdf-rectificativa__v01__anon.png` |
| DOC03 | Lectura del QR amb URL i dades sanejades | `{ID_PROVA}__DOC03__qr-factura-lectura__v01__anon.png` |
| DOC06 | Accés autoritzat i estat real del document | `{ID_PROVA}__DOC06__consulta-document-intranet__v01__anon.png` |
| DOC07 | Avís d'inscripció a bústia de prova | `{ID_PROVA}__DOC07__email-alta-mock__v01__anon.png` |
| DOC08 | Avís econòmic a bústia de prova | `{ID_PROVA}__DOC08__email-cobrament-mock__v01__anon.png` |
| DOC10 | Autorització de descàrrega, no pública | `{ID_PROVA}__DOC10__descarrega-privada-autorizada__v01__anon.png` |
## Errors i recuperació

| Codi | Què es fotografia | Nom per desar |
|---|---|---|
| REC08 | Denegació a usuari sense permisos | `{ID_PROVA}__REC08__permisos-acces-document__v01__anon.png` |
| REC09 | Cap operació nova i no filtració de dades | `{ID_PROVA}__REC09__token-caducat-i-reconsulta__v01__anon.png` |
| REC11 | Incidència, decisió autoritzada i audit trail | `{ID_PROVA}__REC11__incident-registre-revisio__v01__anon.png` |
## Privadesa i accés

| Codi | Què es fotografia | Nom per desar |
|---|---|---|
| SEG01 | Captures anonimitzades i política de custòdia | `{ID_PROVA}__SEG01__privacitat-captures__v01__anon.png` |
| SEG02 | Permisos i denegació sense filtrar PII | `{ID_PROVA}__SEG02__accés-no-autorizat-denegat__v01__anon.png` |
| SEG07 | Consentiment/custòdia documental sense exposar el fitxer | `{ID_PROVA}__SEG07__consentiment-dades-sensitive__v01__anon.png` |

## Exemple complet UC-015 — PACK

La [guia del PACK, PR #1571](https://github.com/orgmeriemprismacat-del/verifactu/pull/1571) conserva els seus codis històrics E01–E14 / T01–T11 / F01–F14. **No renumerar-los.** Les captures concretes per a aquesta prova serien:

| Pas | Nom concret de l'arxiu de la captura |
|---|---|
| E01 | `SIF_DEV_UC015_PACK_INTEGRE_20261105_01__E01__fitxa-pack__v01__anon.png` |
| E02 | `SIF_DEV_UC015_PACK_INTEGRE_20261105_01__E02__composicio-cursos-edicions__v01__anon.png` |
| E03 | `SIF_DEV_UC015_PACK_INTEGRE_20261105_01__E03__formulari-alumne__v01__anon.png` |
| E04 | `SIF_DEV_UC015_PACK_INTEGRE_20261105_01__E04__preu-i-enviar-dades__v01__anon.png` |
| E05 | `SIF_DEV_UC015_PACK_INTEGRE_20261105_01__E05__confirmacio-alta-pack__v01__anon.png` |
| E06 | `SIF_DEV_UC015_PACK_INTEGRE_20261105_01__E06__resum-pagament-pack__v01__anon.png` |
| E07 | `SIF_DEV_UC015_PACK_INTEGRE_20261105_01__E07__confirmar-dades-facturacio-formulari__v01__anon.png` |
| E08 | `SIF_DEV_UC015_PACK_INTEGRE_20261105_01__E08__dades-fiscals-confirmades__v01__anon.png` |
| E09 | `SIF_DEV_UC015_PACK_INTEGRE_20261105_01__E09__confirmo-pagament-import__v01__anon.png` |
| E10 | `SIF_DEV_UC015_PACK_INTEGRE_20261105_01__E10__redsys-test-resultat__v01__anon.png` |
| E11 | `SIF_DEV_UC015_PACK_INTEGRE_20261105_01__E11__estat-rebut-sif__v01__anon.png` |
| E12 | `SIF_DEV_UC015_PACK_INTEGRE_20261105_01__E12__correus-prova__v01__anon.png` |
| E13 | `SIF_DEV_UC015_PACK_INTEGRE_20261105_01__E13__inscripcions-pdf-qr__v01__anon.png` |
| F04 | `SIF_DEV_UC015_PACK_INTEGRE_20261105_01__F04__factura-numero-serie-fiscalitat__v01__anon.png` |

E14 és **l'acta**, no una fotografia. Les proves de SIF que són CSV/JSON/TXT/XML/PDF es documenten amb el seu format propi al [catàleg complet](cataleg-global-evidencies.csv) i al [llistat UC-015](UC015-noms-evidencies.csv). Un screenshot no substitueix els registres originals de facturació, la huella fiscal o la resposta AEAT.
