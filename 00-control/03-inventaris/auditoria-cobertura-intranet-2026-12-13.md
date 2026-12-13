# Auditoria de cobertura de la intranet — 13/12/2026

**Font:** main `e087b897b329ecec5bf5c972782d4028f562fac5`, arbres Git originals, codi-drive i intranet/app. Complement de l'[inventari viu](inventari-funcional-intranet.md). Cens estàtic de noms i referències; no s'han executat ni llegit semànticament tots els controladors. No canvia cap decisió, no certifica paritat ni autoritza desplegament.

## 1. Cobertura de pantalles

| Font | PHP de pantalla/entrada | Amb referència de nom a inventari | Sense referència de nom |
| --- | ---: | ---: | ---: |
| original/intranet (arrel, noms lowercase kebab; excloses classes/llibreries) | 67 | 67 | 0 |
| intranet/app/pages | 58 | 58 | 0 |
| codi-drive/intranet-actual (arrel, mateix criteri) | 73 | 70 | 3 |

Fitxers de codi-drive sense correspondència de nom: [alumnes-genera-entitat-prova.php](../../codi-drive/intranet-actual/alumnes-genera-entitat-prova.php), [preflight-sif-registres-aeat-menu.php](../../codi-drive/intranet-actual/preflight-sif-registres-aeat-menu.php), [preflight-sif-verifactu-menu.php](../../codi-drive/intranet-actual/preflight-sif-verifactu-menu.php). El primer és una variant de prova per contrastar amb AL-018; els preflight són eines tècniques de menú SIF, no noves pantalles; verificar ús i no restaurar-los com a ruta operativa. Cap fitxer s'ha declarat retirat. Original sense referència: cap. Main sense referència: cap.

## 2. Cens de fitxers AJAX PHP (no equival a nombre de funcionalitats)

| Arbre | Fitxers PHP |
| --- | ---: |
| original/intranet/ajax | 208 |
| codi-drive/intranet-actual/ajax | 229 |
| intranet/app/ajax | 91 |
| Unió de rutes relatives diferents | 295 |

- 93 rutes tenen una referència de fitxer explícita en almenys una fila; 202 tenen assignació nominal provisional per nom/família o, en un cas, per la crida al mètode PHP; 0 queden sense cap assignació preliminar. Totes les rutes censades figuren a continuació. La presència al mateix path no prova compatibilitat ni seguretat; l'absència pot correspondre a substitut amb altre nom, no necessàriament funcionalitat absent.
- Els fitxers amb sufix de data, prova o còpia s'han censat sense promoure'ls com a funcionalitats independents. Abans d'implementar, contrastar JS consumidor, codi, schema, ACL, resposta, efectes, templates, cron i canvis de nom. Els IDs suggerits NO són prova de paritat.
- No s'inclouen secrets, dades de BD, tokens ni exports reals. `original/` immutable; codi-drive és referència.
- Assignació addicional contrastada: `inici/heGeneratFitxerValroacionsEnse.php` crida `generatFitxerValoracionsEnse()`; relacionat amb CUR-026. La semàntica i paritat del mètode encara no s'han verificat.

| Ruta relativa | Original | Codi-drive | Main | IDs relacionats (directes o provisionals) | Evidència |
| --- | --- | --- | --- | --- | --- |
| `actualitzarDesplegableMenu.php` | [Sí](../../original/intranet/ajax/actualitzarDesplegableMenu.php) | [Sí](../../codi-drive/intranet-actual/ajax/actualitzarDesplegableMenu.php) | — | ACC-002 | Assignació nominal provisional |
| `alumnes/actualitzaEditaEntitat.php` | [Sí](../../original/intranet/ajax/alumnes/actualitzaEditaEntitat.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/actualitzaEditaEntitat.php) | — | AL-018 | Referència directa |
| `alumnes/afegirObservacio.php` | [Sí](../../original/intranet/ajax/alumnes/afegirObservacio.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/afegirObservacio.php) | — | AL-005 | Referència directa |
| `alumnes/amagarObservacio.php` | [Sí](../../original/intranet/ajax/alumnes/amagarObservacio.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/amagarObservacio.php) | — | AL-005 | Referència directa |
| `alumnes/analitzarFitxerTPV.php` | [Sí](../../original/intranet/ajax/alumnes/analitzarFitxerTPV.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/analitzarFitxerTPV.php) | — | FAC-001, FAC-055 | Referència directa |
| `alumnes/analitzarFitxerTPV_2025-03-10.php` | — | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/analitzarFitxerTPV_2025-03-10.php) | — | FAC-001, FAC-055 | Assignació nominal provisional |
| `alumnes/analitzarFitxerTPV_2025-05-19_20-22.php` | — | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/analitzarFitxerTPV_2025-05-19_20-22.php) | — | FAC-001, FAC-055 | Assignació nominal provisional |
| `alumnes/analitzarFitxerTPV_2025-07-07_09-24.php` | — | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/analitzarFitxerTPV_2025-07-07_09-24.php) | — | FAC-001, FAC-055 | Assignació nominal provisional |
| `alumnes/anularFactura_Factures.php` | [Sí](../../original/intranet/ajax/alumnes/anularFactura_Factures.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/anularFactura_Factures.php) | [Sí](../../intranet/app/ajax/alumnes/anularFactura_Factures.php) | FAC-008, FAC-032 | Referència directa |
| `alumnes/buscarAnysDisponibles_modalCanviCurs.php` | [Sí](../../original/intranet/ajax/alumnes/buscarAnysDisponibles_modalCanviCurs.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/buscarAnysDisponibles_modalCanviCurs.php) | — | AL-010 | Assignació nominal provisional |
| `alumnes/buscarCursosDisponibles_modalCanviCurs.php` | [Sí](../../original/intranet/ajax/alumnes/buscarCursosDisponibles_modalCanviCurs.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/buscarCursosDisponibles_modalCanviCurs.php) | — | AL-010 | Assignació nominal provisional |
| `alumnes/buscarInfomacioPagament.php` | [Sí](../../original/intranet/ajax/alumnes/buscarInfomacioPagament.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/buscarInfomacioPagament.php) | [Sí](../../intranet/app/ajax/alumnes/buscarInfomacioPagament.php) | AL-008 | Referència directa |
| `alumnes/buscarMesosDisponibles_modalCanviCurs.php` | [Sí](../../original/intranet/ajax/alumnes/buscarMesosDisponibles_modalCanviCurs.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/buscarMesosDisponibles_modalCanviCurs.php) | — | AL-010 | Assignació nominal provisional |
| `alumnes/buscarPreuAPagar_modalCanviCurs.php` | [Sí](../../original/intranet/ajax/alumnes/buscarPreuAPagar_modalCanviCurs.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/buscarPreuAPagar_modalCanviCurs.php) | — | AL-010 | Referència directa |
| `alumnes/buscarPreuAPagar_modalCanviCurs_.php` | [Sí](../../original/intranet/ajax/alumnes/buscarPreuAPagar_modalCanviCurs_.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/buscarPreuAPagar_modalCanviCurs_.php) | — | AL-010 | Assignació nominal provisional |
| `alumnes/calcularDespesesGestio_modalCanviCurs.php` | [Sí](../../original/intranet/ajax/alumnes/calcularDespesesGestio_modalCanviCurs.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/calcularDespesesGestio_modalCanviCurs.php) | — | AL-010 | Referència directa |
| `alumnes/calcularTextData.php` | [Sí](../../original/intranet/ajax/alumnes/calcularTextData.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/calcularTextData.php) | — | AL-028 | Assignació nominal provisional |
| `alumnes/compensarSaldo.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/compensarSaldo.php) | FAC-020 | Referència directa |
| `alumnes/confirmacioBaixaSif_DonarBaixa.php` | — | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/confirmacioBaixaSif_DonarBaixa.php) | [Sí](../../intranet/app/ajax/alumnes/confirmacioBaixaSif_DonarBaixa.php) | AL-012 | Referència directa |
| `alumnes/confirmacioBaixa_DonarBaixa.php` | [Sí](../../original/intranet/ajax/alumnes/confirmacioBaixa_DonarBaixa.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/confirmacioBaixa_DonarBaixa.php) | — | AL-012 | Referència directa |
| `alumnes/consultaUsuari.php` | [Sí](../../original/intranet/ajax/alumnes/consultaUsuari.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/consultaUsuari.php) | — | AL-002 | Assignació nominal provisional |
| `alumnes/consultaUsuarisFacturaRelacionada.php` | [Sí](../../original/intranet/ajax/alumnes/consultaUsuarisFacturaRelacionada.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/consultaUsuarisFacturaRelacionada.php) | [Sí](../../intranet/app/ajax/alumnes/consultaUsuarisFacturaRelacionada.php) | AL-002 | Assignació nominal provisional |
| `alumnes/descarregaFactura.php` | [Sí](../../original/intranet/ajax/alumnes/descarregaFactura.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/descarregaFactura.php) | [Sí](../../intranet/app/ajax/alumnes/descarregaFactura.php) | FAC-005, FAC-014 | Referència directa |
| `alumnes/descarregaFacturaProforma.php` | [Sí](../../original/intranet/ajax/alumnes/descarregaFacturaProforma.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/descarregaFacturaProforma.php) | — | FAC-006 | Referència directa |
| `alumnes/discountValidationQueue.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/discountValidationQueue.php) | AL-013 | Referència directa |
| `alumnes/efectuarPagament.php` | [Sí](../../original/intranet/ajax/alumnes/efectuarPagament.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/efectuarPagament.php) | [Sí](../../intranet/app/ajax/alumnes/efectuarPagament.php) | FAC-002 | Referència directa |
| `alumnes/eliminarArxiu.php` | [Sí](../../original/intranet/ajax/alumnes/eliminarArxiu.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/eliminarArxiu.php) | — | FAC-055, FAC-001 | Referència directa |
| `alumnes/generaEntitats.php` | [Sí](../../original/intranet/ajax/alumnes/generaEntitats.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/generaEntitats.php) | — | AL-018 | Referència directa |
| `alumnes/generaEntitatsProva.php` | [Sí](../../original/intranet/ajax/alumnes/generaEntitatsProva.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/generaEntitatsProva.php) | — | AL-018 | Assignació nominal provisional |
| `alumnes/generaFacturaElectronica_Factures.php` | [Sí](../../original/intranet/ajax/alumnes/generaFacturaElectronica_Factures.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/generaFacturaElectronica_Factures.php) | [Sí](../../intranet/app/ajax/alumnes/generaFacturaElectronica_Factures.php) | FAC-007 | Referència directa |
| `alumnes/guardarDadesFactura_Factures.php` | [Sí](../../original/intranet/ajax/alumnes/guardarDadesFactura_Factures.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/guardarDadesFactura_Factures.php) | [Sí](../../intranet/app/ajax/alumnes/guardarDadesFactura_Factures.php) | FAC-007, FAC-029, FAC-032 | Referència directa |
| `alumnes/guardarDadesPagament_ConsultaInformacio.php` | [Sí](../../original/intranet/ajax/alumnes/guardarDadesPagament_ConsultaInformacio.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/guardarDadesPagament_ConsultaInformacio.php) | [Sí](../../intranet/app/ajax/alumnes/guardarDadesPagament_ConsultaInformacio.php) | AL-009, AL-035 | Referència directa |
| `alumnes/guardarDadesPersonals.php` | [Sí](../../original/intranet/ajax/alumnes/guardarDadesPersonals.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/guardarDadesPersonals.php) | — | AL-003, AL-004 | Referència directa |
| `alumnes/guardarDadesPersonals_ConsultaInformacio.php` | [Sí](../../original/intranet/ajax/alumnes/guardarDadesPersonals_ConsultaInformacio.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/guardarDadesPersonals_ConsultaInformacio.php) | — | AL-003, AL-004 | Referència directa |
| `alumnes/guardarEnviarDadesPagament_ConsultaInformacio.php` | [Sí](../../original/intranet/ajax/alumnes/guardarEnviarDadesPagament_ConsultaInformacio.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/guardarEnviarDadesPagament_ConsultaInformacio.php) | [Sí](../../intranet/app/ajax/alumnes/guardarEnviarDadesPagament_ConsultaInformacio.php) | AL-009, AL-035 | Referència directa |
| `alumnes/manageSensitiveDiscountEvidence.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/manageSensitiveDiscountEvidence.php) | AL-013, AL-016 | Assignació nominal provisional |
| `alumnes/manageSensitiveDiscountGrants.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/manageSensitiveDiscountGrants.php) | AL-013, AL-016 | Assignació nominal provisional |
| `alumnes/mostraDadesFacturaElectronica_Factures.php` | [Sí](../../original/intranet/ajax/alumnes/mostraDadesFacturaElectronica_Factures.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/mostraDadesFacturaElectronica_Factures.php) | — | FAC-007 | Assignació nominal provisional |
| `alumnes/mostraInscripcionsFacturaElectronica_Factures.php` | [Sí](../../original/intranet/ajax/alumnes/mostraInscripcionsFacturaElectronica_Factures.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/mostraInscripcionsFacturaElectronica_Factures.php) | — | FAC-007 | Assignació nominal provisional |
| `alumnes/mostraModalConsultaCertificat.php` | [Sí](../../original/intranet/ajax/alumnes/mostraModalConsultaCertificat.php) | — | — | AL-007, AL-026 | Referència directa |
| `alumnes/mostraModalConsultaFactura.php` | [Sí](../../original/intranet/ajax/alumnes/mostraModalConsultaFactura.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/mostraModalConsultaFactura.php) | — | FAC-004 | Assignació nominal provisional |
| `alumnes/mostraModalConsultaInformacio.php` | [Sí](../../original/intranet/ajax/alumnes/mostraModalConsultaInformacio.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/mostraModalConsultaInformacio.php) | — | AL-002 | Referència directa |
| `alumnes/mostraModalConsultaInformacio_Factures.php` | [Sí](../../original/intranet/ajax/alumnes/mostraModalConsultaInformacio_Factures.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/mostraModalConsultaInformacio_Factures.php) | [Sí](../../intranet/app/ajax/alumnes/mostraModalConsultaInformacio_Factures.php) | FAC-029, FAC-032 | Assignació nominal provisional |
| `alumnes/mostraModalDonarBaixa.php` | [Sí](../../original/intranet/ajax/alumnes/mostraModalDonarBaixa.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/mostraModalDonarBaixa.php) | — | AL-012, AL-039 | Referència directa |
| `alumnes/mostraModalPrevFactura_Factures.php` | [Sí](../../original/intranet/ajax/alumnes/mostraModalPrevFactura_Factures.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/mostraModalPrevFactura_Factures.php) | [Sí](../../intranet/app/ajax/alumnes/mostraModalPrevFactura_Factures.php) | FAC-029, FAC-032 | Assignació nominal provisional |
| `alumnes/mostraPrevFacturaProforma_Factures.php` | [Sí](../../original/intranet/ajax/alumnes/mostraPrevFacturaProforma_Factures.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/mostraPrevFacturaProforma_Factures.php) | — | FAC-006 | Referència directa |
| `alumnes/mostraPrevFactura_Factures.php` | [Sí](../../original/intranet/ajax/alumnes/mostraPrevFactura_Factures.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/mostraPrevFactura_Factures.php) | — | FAC-029, FAC-032 | Assignació nominal provisional |
| `alumnes/mostrarCertificat.php` | [Sí](../../original/intranet/ajax/alumnes/mostrarCertificat.php) | — | — | AL-007, AL-026 | Referència directa |
| `alumnes/mostrarInformacioInscripcio_generaFactura.php` | [Sí](../../original/intranet/ajax/alumnes/mostrarInformacioInscripcio_generaFactura.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/mostrarInformacioInscripcio_generaFactura.php) | [Sí](../../intranet/app/ajax/alumnes/mostrarInformacioInscripcio_generaFactura.php) | FAC-009, FAC-037 | Assignació nominal provisional |
| `alumnes/mostrarInformacioUsuari.php` | [Sí](../../original/intranet/ajax/alumnes/mostrarInformacioUsuari.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/mostrarInformacioUsuari.php) | — | AL-002 | Referència directa |
| `alumnes/mostrarModalAnulaFactura_Factures.php` | [Sí](../../original/intranet/ajax/alumnes/mostrarModalAnulaFactura_Factures.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/mostrarModalAnulaFactura_Factures.php) | — | FAC-008, FAC-032 | Referència directa |
| `alumnes/mostrarModalCanviCurs.php` | [Sí](../../original/intranet/ajax/alumnes/mostrarModalCanviCurs.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/mostrarModalCanviCurs.php) | — | AL-010 | Referència directa |
| `alumnes/mostrarModalConfPag.php` | [Sí](../../original/intranet/ajax/alumnes/mostrarModalConfPag.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/mostrarModalConfPag.php) | — | FAC-002 | Assignació nominal provisional |
| `alumnes/mostrarModalEditaEntitat_Entitats.php` | [Sí](../../original/intranet/ajax/alumnes/mostrarModalEditaEntitat_Entitats.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/mostrarModalEditaEntitat_Entitats.php) | — | AL-018 | Assignació nominal provisional |
| `alumnes/mostrarModalInfoPag.php` | [Sí](../../original/intranet/ajax/alumnes/mostrarModalInfoPag.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/mostrarModalInfoPag.php) | [Sí](../../intranet/app/ajax/alumnes/mostrarModalInfoPag.php) | AL-008 | Referència directa |
| `alumnes/mostrarObservacions.php` | [Sí](../../original/intranet/ajax/alumnes/mostrarObservacions.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/mostrarObservacions.php) | — | AL-005 | Referència directa |
| `alumnes/mostrarPromocioDocentNovell.php` | — | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/mostrarPromocioDocentNovell.php) | [Sí](../../intranet/app/ajax/alumnes/mostrarPromocioDocentNovell.php) | AL-015 | Assignació nominal provisional |
| `alumnes/mostrarTaulaUsuaris.php` | [Sí](../../original/intranet/ajax/alumnes/mostrarTaulaUsuaris.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/mostrarTaulaUsuaris.php) | — | AL-001 | Referència directa |
| `alumnes/mostrarTaulaUsuaris2.php` | [Sí](../../original/intranet/ajax/alumnes/mostrarTaulaUsuaris2.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/mostrarTaulaUsuaris2.php) | [Sí](../../intranet/app/ajax/alumnes/mostrarTaulaUsuaris2.php) | AL-001 | Referència directa |
| `alumnes/mostrarTotesFacturesUsuari_Factures.php` | [Sí](../../original/intranet/ajax/alumnes/mostrarTotesFacturesUsuari_Factures.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/mostrarTotesFacturesUsuari_Factures.php) | [Sí](../../intranet/app/ajax/alumnes/mostrarTotesFacturesUsuari_Factures.php) | FAC-004 | Referència directa |
| `alumnes/novicePaymentAccess.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/novicePaymentAccess.php) | AL-015 | Assignació nominal provisional |
| `alumnes/projectSensitiveDiscountPrice.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/projectSensitiveDiscountPrice.php) | AL-013, AL-016 | Assignació nominal provisional |
| `alumnes/realitzarCanviCurs_CanviCurs.php` | [Sí](../../original/intranet/ajax/alumnes/realitzarCanviCurs_CanviCurs.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/realitzarCanviCurs_CanviCurs.php) | — | AL-011 | Referència directa |
| `alumnes/requestSensitiveDiscountCase.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/requestSensitiveDiscountCase.php) | AL-013, AL-016 | Assignació nominal provisional |
| `alumnes/reviewNoviceQualification.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/reviewNoviceQualification.php) | AL-015 | Referència directa |
| `alumnes/saveObservacionsInscripcio.php` | [Sí](../../original/intranet/ajax/alumnes/saveObservacionsInscripcio.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/saveObservacionsInscripcio.php) | — | AL-006 | Referència directa |
| `alumnes/searchUserByAny.php` | [Sí](../../original/intranet/ajax/alumnes/searchUserByAny.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/searchUserByAny.php) | — | AL-001 | Assignació nominal provisional |
| `alumnes/searchUserByCert.php` | [Sí](../../original/intranet/ajax/alumnes/searchUserByCert.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/searchUserByCert.php) | — | AL-001 | Assignació nominal provisional |
| `alumnes/searchUserByCognoms.php` | [Sí](../../original/intranet/ajax/alumnes/searchUserByCognoms.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/searchUserByCognoms.php) | — | AL-001 | Assignació nominal provisional |
| `alumnes/searchUserByComHaPagat.php` | [Sí](../../original/intranet/ajax/alumnes/searchUserByComHaPagat.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/searchUserByComHaPagat.php) | — | AL-027, AL-001 | Referència directa |
| `alumnes/searchUserByComent.php` | [Sí](../../original/intranet/ajax/alumnes/searchUserByComent.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/searchUserByComent.php) | — | AL-001 | Assignació nominal provisional |
| `alumnes/searchUserByCurs.php` | [Sí](../../original/intranet/ajax/alumnes/searchUserByCurs.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/searchUserByCurs.php) | — | AL-001 | Assignació nominal provisional |
| `alumnes/searchUserByDataBaixa.php` | [Sí](../../original/intranet/ajax/alumnes/searchUserByDataBaixa.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/searchUserByDataBaixa.php) | — | AL-001 | Assignació nominal provisional |
| `alumnes/searchUserByDni.php` | [Sí](../../original/intranet/ajax/alumnes/searchUserByDni.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/searchUserByDni.php) | — | AL-001 | Assignació nominal provisional |
| `alumnes/searchUserByEmail.php` | [Sí](../../original/intranet/ajax/alumnes/searchUserByEmail.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/searchUserByEmail.php) | — | AL-001 | Assignació nominal provisional |
| `alumnes/searchUserByInsc.php` | [Sí](../../original/intranet/ajax/alumnes/searchUserByInsc.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/searchUserByInsc.php) | — | AL-001 | Assignació nominal provisional |
| `alumnes/searchUserByMes.php` | [Sí](../../original/intranet/ajax/alumnes/searchUserByMes.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/searchUserByMes.php) | — | AL-001 | Assignació nominal provisional |
| `alumnes/searchUserByNom.php` | [Sí](../../original/intranet/ajax/alumnes/searchUserByNom.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/searchUserByNom.php) | — | AL-001 | Assignació nominal provisional |
| `alumnes/searchUserByObs.php` | [Sí](../../original/intranet/ajax/alumnes/searchUserByObs.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/searchUserByObs.php) | — | AL-001 | Assignació nominal provisional |
| `alumnes/searchUserByObsPag.php` | [Sí](../../original/intranet/ajax/alumnes/searchUserByObsPag.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/searchUserByObsPag.php) | — | AL-001 | Assignació nominal provisional |
| `alumnes/searchUserByPerenne.php` | [Sí](../../original/intranet/ajax/alumnes/searchUserByPerenne.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/searchUserByPerenne.php) | — | AL-001 | Assignació nominal provisional |
| `alumnes/searchUserByPerfil.php` | [Sí](../../original/intranet/ajax/alumnes/searchUserByPerfil.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/searchUserByPerfil.php) | — | AL-001 | Assignació nominal provisional |
| `alumnes/searchUserByPoble.php` | [Sí](../../original/intranet/ajax/alumnes/searchUserByPoble.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/searchUserByPoble.php) | — | AL-001 | Assignació nominal provisional |
| `alumnes/searchUserByRecl.php` | [Sí](../../original/intranet/ajax/alumnes/searchUserByRecl.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/searchUserByRecl.php) | — | AL-001 | Assignació nominal provisional |
| `alumnes/searchUserByTel.php` | [Sí](../../original/intranet/ajax/alumnes/searchUserByTel.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/searchUserByTel.php) | — | AL-001 | Assignació nominal provisional |
| `alumnes/sendMsgAvisAlumneCursSuperat.php` | [Sí](../../original/intranet/ajax/alumnes/sendMsgAvisAlumneCursSuperat.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/sendMsgAvisAlumneCursSuperat.php) | — | CUR-019 | Assignació nominal provisional |
| `alumnes/sendMsgAvisCertificat.php` | [Sí](../../original/intranet/ajax/alumnes/sendMsgAvisCertificat.php) | — | — | AL-007, AL-026 | Assignació nominal provisional |
| `alumnes/sendMsgAvisCorreuDiferentBDCampus.php` | [Sí](../../original/intranet/ajax/alumnes/sendMsgAvisCorreuDiferentBDCampus.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/sendMsgAvisCorreuDiferentBDCampus.php) | — | CUR-016 | Assignació nominal provisional |
| `alumnes/sendMsgAvisCursosPendents.php` | [Sí](../../original/intranet/ajax/alumnes/sendMsgAvisCursosPendents.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/sendMsgAvisCursosPendents.php) | — | CUR-012 | Assignació nominal provisional |
| `alumnes/sendMsgAvisCursosPendentsTots.php` | [Sí](../../original/intranet/ajax/alumnes/sendMsgAvisCursosPendentsTots.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/sendMsgAvisCursosPendentsTots.php) | — | CUR-013 | Assignació nominal provisional |
| `alumnes/sendMsgAvisFotoPerfilCampus.php` | [Sí](../../original/intranet/ajax/alumnes/sendMsgAvisFotoPerfilCampus.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/sendMsgAvisFotoPerfilCampus.php) | — | CUR-017 | Assignació nominal provisional |
| `alumnes/sendMsgAvisTutorCursNoSuperat.php` | [Sí](../../original/intranet/ajax/alumnes/sendMsgAvisTutorCursNoSuperat.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/sendMsgAvisTutorCursNoSuperat.php) | — | CUR-019 | Assignació nominal provisional |
| `alumnes/sendMsgAvisTutorCursSuperat.php` | [Sí](../../original/intranet/ajax/alumnes/sendMsgAvisTutorCursSuperat.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/sendMsgAvisTutorCursSuperat.php) | — | CUR-019 | Assignació nominal provisional |
| `alumnes/sendMsgValidatCurosDescomptes.php` | [Sí](../../original/intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/sendMsgValidatCurosDescomptes.php) | [Sí](../../intranet/app/ajax/alumnes/sendMsgValidatCurosDescomptes.php) | AL-013, AL-016 | Referència directa |
| `alumnes/sendMsgValidatProfessorNovell.php` | [Sí](../../original/intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php) | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/sendMsgValidatProfessorNovell.php) | [Sí](../../intranet/app/ajax/alumnes/sendMsgValidatProfessorNovell.php) | AL-013, AL-015 | Referència directa |
| `alumnes/sifBaixa.php` | — | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/sifBaixa.php) | [Sí](../../intranet/app/ajax/alumnes/sifBaixa.php) | AL-012 | Assignació nominal provisional |
| `alumnes/sifCanviCursPreview.php` | — | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/sifCanviCursPreview.php) | [Sí](../../intranet/app/ajax/alumnes/sifCanviCursPreview.php) | AL-010 | Assignació nominal provisional |
| `alumnes/sifCasFiscal.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/sifCasFiscal.php) | FAC-015 | Assignació nominal provisional |
| `alumnes/sifCobramentCompartit.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/sifCobramentCompartit.php) | FAC-016 | Referència directa |
| `alumnes/sifCobramentCompartitContext.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/sifCobramentCompartitContext.php) | FAC-016 | Assignació nominal provisional |
| `alumnes/sifCrearSaldo.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/sifCrearSaldo.php) | FAC-019 | Referència directa |
| `alumnes/sifDocument.php` | — | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/sifDocument.php) | [Sí](../../intranet/app/ajax/alumnes/sifDocument.php) | FAC-005 | Referència directa |
| `alumnes/sifDocumentsHistorics.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/sifDocumentsHistorics.php) | FAC-005, FAC-014 | Assignació nominal provisional |
| `alumnes/sifFacturaAbansPagar.php` | — | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/sifFacturaAbansPagar.php) | [Sí](../../intranet/app/ajax/alumnes/sifFacturaAbansPagar.php) | FAC-009, FAC-037 | Referència directa |
| `alumnes/sifFacturaAbansPagarDocument.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/sifFacturaAbansPagarDocument.php) | FAC-009, FAC-037 | Assignació nominal provisional |
| `alumnes/sifFacturaAbansPagarEntitats.php` | — | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/sifFacturaAbansPagarEntitats.php) | [Sí](../../intranet/app/ajax/alumnes/sifFacturaAbansPagarEntitats.php) | FAC-009, FAC-037 | Assignació nominal provisional |
| `alumnes/sifFacturaAbansPagarToken.php` | — | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/sifFacturaAbansPagarToken.php) | [Sí](../../intranet/app/ajax/alumnes/sifFacturaAbansPagarToken.php) | FAC-009, FAC-037 | Assignació nominal provisional |
| `alumnes/sifFactures.php` | — | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/sifFactures.php) | [Sí](../../intranet/app/ajax/alumnes/sifFactures.php) | FAC-004 | Referència directa |
| `alumnes/sifRectificarFactura.php` | — | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/sifRectificarFactura.php) | [Sí](../../intranet/app/ajax/alumnes/sifRectificarFactura.php) | FAC-008 | Referència directa |
| `alumnes/sifRecuperacioPagamentV1.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/sifRecuperacioPagamentV1.php) | FAC-017 | Assignació nominal provisional |
| `alumnes/sifRefundRegistration.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/sifRefundRegistration.php) | FAC-018 | Referència directa |
| `alumnes/sifSituacioEconomica.php` | — | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/sifSituacioEconomica.php) | [Sí](../../intranet/app/ajax/alumnes/sifSituacioEconomica.php) | AL-008 | Referència directa |
| `alumnes/sifTractamentFactura.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/sifTractamentFactura.php) | FAC-015 | Assignació nominal provisional |
| `alumnes/sifTractamentFacturaAccio.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/sifTractamentFacturaAccio.php) | FAC-015 | Referència directa |
| `alumnes/sifUc049InvoiceCancel.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/sifUc049InvoiceCancel.php) | FAC-013 | Assignació nominal provisional |
| `alumnes/sifUc049InvoicePreview.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/sifUc049InvoicePreview.php) | FAC-013 | Assignació nominal provisional |
| `alumnes/sifUc049InvoiceSend.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/sifUc049InvoiceSend.php) | FAC-013 | Referència directa |
| `alumnes/sifUc049InvoiceStatus.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/sifUc049InvoiceStatus.php) | FAC-013 | Assignació nominal provisional |
| `alumnes/sifUc049QaCancel.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/sifUc049QaCancel.php) | FAC-013 | Assignació nominal provisional |
| `alumnes/sifUc049QaPreview.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/sifUc049QaPreview.php) | FAC-013 | Assignació nominal provisional |
| `alumnes/sifUc049QaSend.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/sifUc049QaSend.php) | FAC-013 | Assignació nominal provisional |
| `alumnes/sifUc049QaStatus.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/sifUc049QaStatus.php) | FAC-013 | Assignació nominal provisional |
| `alumnes/sifUsoc.php` | — | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/sifUsoc.php) | [Sí](../../intranet/app/ajax/alumnes/sifUsoc.php) | AL-022 | Referència directa |
| `alumnes/sifUsocLifecyclePreview.php` | — | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/sifUsocLifecyclePreview.php) | — | AL-023 | Referència directa |
| `alumnes/uc002ModalConsulta.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/uc002ModalConsulta.php) | AL-002 | Referència directa |
| `alumnes/uc002ObservacionsPagament.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/uc002ObservacionsPagament.php) | AL-009 | Referència directa |
| `alumnes/uc023BillingEntityPreview.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/uc023BillingEntityPreview.php) | FAC-003 | Assignació nominal provisional |
| `alumnes/uc023FirstManualSettlement.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/uc023FirstManualSettlement.php) | FAC-003 | Referència directa |
| `alumnes/uc023FiscalApproval.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/uc023FiscalApproval.php) | FAC-003 | Assignació nominal provisional |
| `alumnes/uc023HumanBankReview.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/uc023HumanBankReview.php) | FAC-003 | Assignació nominal provisional |
| `alumnes/uc023ScopePreview.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/uc023ScopePreview.php) | FAC-003 | Assignació nominal provisional |
| `alumnes/uc030-revisio-capcal.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/uc030-revisio-capcal.php) | SIF-007 | Assignació nominal provisional |
| `alumnes/uc075-registre-anullacio.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/uc075-registre-anullacio.php) | SIF-008 | Assignació nominal provisional |
| `alumnes/uc076-invoice-selection.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/uc076-invoice-selection.php) | SIF-009 | Assignació nominal provisional |
| `alumnes/uc076-registre-subsanacio.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/uc076-registre-subsanacio.php) | SIF-009 | Assignació nominal provisional |
| `alumnes/uc111NoviceQueue.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/uc111NoviceQueue.php) | AL-015 | Referència directa |
| `alumnes/uc116ResumDescompte.php` | — | — | [Sí](../../intranet/app/ajax/alumnes/uc116ResumDescompte.php) | AL-017 | Referència directa |
| `alumnes/usocFinancament.php` | — | [Sí](../../codi-drive/intranet-actual/ajax/alumnes/usocFinancament.php) | [Sí](../../intranet/app/ajax/alumnes/usocFinancament.php) | AL-022 | Assignació nominal provisional |
| `comprovarContrassenyesRealitzarCanviContrassenya.php` | [Sí](../../original/intranet/ajax/comprovarContrassenyesRealitzarCanviContrassenya.php) | [Sí](../../codi-drive/intranet-actual/ajax/comprovarContrassenyesRealitzarCanviContrassenya.php) | — | ACC-005 | Referència directa |
| `consultaMenuLateralDesplegat.php` | [Sí](../../original/intranet/ajax/consultaMenuLateralDesplegat.php) | [Sí](../../codi-drive/intranet-actual/ajax/consultaMenuLateralDesplegat.php) | — | ACC-002 | Assignació nominal provisional |
| `consultaRolsEdicio.php` | [Sí](../../original/intranet/ajax/consultaRolsEdicio.php) | [Sí](../../codi-drive/intranet-actual/ajax/consultaRolsEdicio.php) | — | ACC-006, ACC-007 | Assignació nominal provisional |
| `consultaRolsUsuari.php` | [Sí](../../original/intranet/ajax/consultaRolsUsuari.php) | [Sí](../../codi-drive/intranet-actual/ajax/consultaRolsUsuari.php) | — | ACC-004 | Assignació nominal provisional |
| `cursos/Info.php` | [Sí](../../original/intranet/ajax/cursos/Info.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/Info.php) | — | CUR-002 | Assignació nominal provisional |
| `cursos/_analitzarFitxerAddEdicions.php` | — | [Sí](../../codi-drive/intranet-actual/ajax/cursos/_analitzarFitxerAddEdicions.php) | — | CUR-029 | Assignació nominal provisional |
| `cursos/analitzarFitxerAddEdicions.php` | [Sí](../../original/intranet/ajax/cursos/analitzarFitxerAddEdicions.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/analitzarFitxerAddEdicions.php) | — | CUR-029 | Referència directa |
| `cursos/analitzarFitxerAddEdicions_2025-03-21.php` | — | [Sí](../../codi-drive/intranet-actual/ajax/cursos/analitzarFitxerAddEdicions_2025-03-21.php) | — | CUR-029 | Assignació nominal provisional |
| `cursos/analitzarFitxerAddEdicions_2025-03-21_21-56.php` | — | [Sí](../../codi-drive/intranet-actual/ajax/cursos/analitzarFitxerAddEdicions_2025-03-21_21-56.php) | — | CUR-029 | Assignació nominal provisional |
| `cursos/analitzarFitxerAddEdicions_2025-04-16.php` | — | [Sí](../../codi-drive/intranet-actual/ajax/cursos/analitzarFitxerAddEdicions_2025-04-16.php) | — | CUR-029 | Assignació nominal provisional |
| `cursos/assignarTutorCurs.php` | [Sí](../../original/intranet/ajax/cursos/assignarTutorCurs.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/assignarTutorCurs.php) | — | CUR-014, TUT-004 | Assignació nominal provisional |
| `cursos/buscarAlumnesCorreuDiferentBDiCampus.php` | [Sí](../../original/intranet/ajax/cursos/buscarAlumnesCorreuDiferentBDiCampus.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/buscarAlumnesCorreuDiferentBDiCampus.php) | — | CUR-016 | Assignació nominal provisional |
| `cursos/buscarAlumnesCorreuFotoPerfil.php` | [Sí](../../original/intranet/ajax/cursos/buscarAlumnesCorreuFotoPerfil.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/buscarAlumnesCorreuFotoPerfil.php) | — | CUR-017 | Assignació nominal provisional |
| `cursos/buscarAlumnesCursNoSuperat.php` | [Sí](../../original/intranet/ajax/cursos/buscarAlumnesCursNoSuperat.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/buscarAlumnesCursNoSuperat.php) | — | CUR-019 | Assignació nominal provisional |
| `cursos/buscarAlumnesCursSuperat.php` | [Sí](../../original/intranet/ajax/cursos/buscarAlumnesCursSuperat.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/buscarAlumnesCursSuperat.php) | — | CUR-019 | Assignació nominal provisional |
| `cursos/buscarAlumnesCursSuperatCursAula.php` | [Sí](../../original/intranet/ajax/cursos/buscarAlumnesCursSuperatCursAula.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/buscarAlumnesCursSuperatCursAula.php) | — | CUR-020 | Assignació nominal provisional |
| `cursos/buscarAlumnesEnviarCertficat.php` | [Sí](../../original/intranet/ajax/cursos/buscarAlumnesEnviarCertficat.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/buscarAlumnesEnviarCertficat.php) | — | CUR-021 | Assignació nominal provisional |
| `cursos/buscarAlumnesEnviarCertficatCurs.php` | [Sí](../../original/intranet/ajax/cursos/buscarAlumnesEnviarCertficatCurs.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/buscarAlumnesEnviarCertficatCurs.php) | — | CUR-021 | Assignació nominal provisional |
| `cursos/buscarCursos.php` | [Sí](../../original/intranet/ajax/cursos/buscarCursos.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/buscarCursos.php) | — | CUR-002 | Assignació nominal provisional |
| `cursos/buscarCursosNoHanComencat.php` | [Sí](../../original/intranet/ajax/cursos/buscarCursosNoHanComencat.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/buscarCursosNoHanComencat.php) | — | CUR-010 | Assignació nominal provisional |
| `cursos/buscarCursosOberts.php` | [Sí](../../original/intranet/ajax/cursos/buscarCursosOberts.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/buscarCursosOberts.php) | — | CUR-009 | Assignació nominal provisional |
| `cursos/buscarUrlIdApartatFuncio.php` | [Sí](../../original/intranet/ajax/cursos/buscarUrlIdApartatFuncio.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/buscarUrlIdApartatFuncio.php) | — | ACC-002 | Assignació nominal provisional |
| `cursos/consultaCurs.php` | [Sí](../../original/intranet/ajax/cursos/consultaCurs.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/consultaCurs.php) | — | CUR-002 | Assignació nominal provisional |
| `cursos/desarCanvisDadesAulaEdicio.php` | [Sí](../../original/intranet/ajax/cursos/desarCanvisDadesAulaEdicio.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/desarCanvisDadesAulaEdicio.php) | — | CUR-005 | Assignació nominal provisional |
| `cursos/desarCanvisDadesEdicio.php` | [Sí](../../original/intranet/ajax/cursos/desarCanvisDadesEdicio.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/desarCanvisDadesEdicio.php) | — | CUR-005 | Assignació nominal provisional |
| `cursos/desarCanvisEstatEnviarMsg.php` | [Sí](../../original/intranet/ajax/cursos/desarCanvisEstatEnviarMsg.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/desarCanvisEstatEnviarMsg.php) | — | CUR-010 | Assignació nominal provisional |
| `cursos/inserirCurs.php` | [Sí](../../original/intranet/ajax/cursos/inserirCurs.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/inserirCurs.php) | — | CUR-001 | Assignació nominal provisional |
| `cursos/inserirNumTramit.php` | [Sí](../../original/intranet/ajax/cursos/inserirNumTramit.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/inserirNumTramit.php) | — | CUR-030 | Referència directa |
| `cursos/insertComunicate_AulesObertes.php` | [Sí](../../original/intranet/ajax/cursos/insertComunicate_AulesObertes.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/insertComunicate_AulesObertes.php) | — | COM-002 | Assignació nominal provisional |
| `cursos/insertComunicate_Certificat.php` | [Sí](../../original/intranet/ajax/cursos/insertComunicate_Certificat.php) | — | — | COM-003 | Assignació nominal provisional |
| `cursos/insertComunicate_IA.php` | [Sí](../../original/intranet/ajax/cursos/insertComunicate_IA.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/insertComunicate_IA.php) | — | COM-004 | Assignació nominal provisional |
| `cursos/insertComunicate_OberturaAules.php` | [Sí](../../original/intranet/ajax/cursos/insertComunicate_OberturaAules.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/insertComunicate_OberturaAules.php) | — | COM-002 | Assignació nominal provisional |
| `cursos/insertComunicate_PuntComencar.php` | [Sí](../../original/intranet/ajax/cursos/insertComunicate_PuntComencar.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/insertComunicate_PuntComencar.php) | — | COM-001 | Assignació nominal provisional |
| `cursos/insertComunicate_ServeiAtencio.php` | [Sí](../../original/intranet/ajax/cursos/insertComunicate_ServeiAtencio.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/insertComunicate_ServeiAtencio.php) | — | COM-006 | Assignació nominal provisional |
| `cursos/insertComunicate_Tancament.php` | [Sí](../../original/intranet/ajax/cursos/insertComunicate_Tancament.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/insertComunicate_Tancament.php) | — | COM-007 | Assignació nominal provisional |
| `cursos/marcaInscripcioNoSuperat.php` | [Sí](../../original/intranet/ajax/cursos/marcaInscripcioNoSuperat.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/marcaInscripcioNoSuperat.php) | — | CUR-019 | Assignació nominal provisional |
| `cursos/marcaInscripcioSuperat.php` | [Sí](../../original/intranet/ajax/cursos/marcaInscripcioSuperat.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/marcaInscripcioSuperat.php) | — | CUR-019 | Assignació nominal provisional |
| `cursos/mostraTaulaEdicionsCursosOrderBy.php` | [Sí](../../original/intranet/ajax/cursos/mostraTaulaEdicionsCursosOrderBy.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/mostraTaulaEdicionsCursosOrderBy.php) | — | CUR-006 | Assignació nominal provisional |
| `cursos/mostrarInfoEdicioCurs.php` | [Sí](../../original/intranet/ajax/cursos/mostrarInfoEdicioCurs.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/mostrarInfoEdicioCurs.php) | — | CUR-006 | Assignació nominal provisional |
| `cursos/mostrarLlistatCursos.php` | [Sí](../../original/intranet/ajax/cursos/mostrarLlistatCursos.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/mostrarLlistatCursos.php) | — | CUR-002 | Assignació nominal provisional |
| `cursos/mostrarModalConsultaAlumnes.php` | [Sí](../../original/intranet/ajax/cursos/mostrarModalConsultaAlumnes.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/mostrarModalConsultaAlumnes.php) | — | CUR-028 | Referència directa |
| `cursos/showMeContainerComunicateAulesObertes.php` | [Sí](../../original/intranet/ajax/cursos/showMeContainerComunicateAulesObertes.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/showMeContainerComunicateAulesObertes.php) | — | COM-002 | Assignació nominal provisional |
| `cursos/showMeContainerComunicateCertificat.php` | [Sí](../../original/intranet/ajax/cursos/showMeContainerComunicateCertificat.php) | — | — | COM-003 | Assignació nominal provisional |
| `cursos/showMeContainerComunicateIA.php` | [Sí](../../original/intranet/ajax/cursos/showMeContainerComunicateIA.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/showMeContainerComunicateIA.php) | — | COM-004 | Assignació nominal provisional |
| `cursos/showMeContainerComunicateOberturaAules.php` | [Sí](../../original/intranet/ajax/cursos/showMeContainerComunicateOberturaAules.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/showMeContainerComunicateOberturaAules.php) | — | COM-002 | Assignació nominal provisional |
| `cursos/showMeContainerComunicatePuntComencar.php` | [Sí](../../original/intranet/ajax/cursos/showMeContainerComunicatePuntComencar.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/showMeContainerComunicatePuntComencar.php) | — | COM-001 | Assignació nominal provisional |
| `cursos/showMeContainerComunicateServeiAtencio.php` | [Sí](../../original/intranet/ajax/cursos/showMeContainerComunicateServeiAtencio.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/showMeContainerComunicateServeiAtencio.php) | — | COM-006 | Assignació nominal provisional |
| `cursos/showMeContainerComunicateTancament.php` | [Sí](../../original/intranet/ajax/cursos/showMeContainerComunicateTancament.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/showMeContainerComunicateTancament.php) | — | COM-007 | Assignació nominal provisional |
| `cursos/showMeTableComunicateAulesObertes.php` | [Sí](../../original/intranet/ajax/cursos/showMeTableComunicateAulesObertes.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/showMeTableComunicateAulesObertes.php) | — | COM-002 | Assignació nominal provisional |
| `cursos/showMeTableComunicateCertificat.php` | [Sí](../../original/intranet/ajax/cursos/showMeTableComunicateCertificat.php) | — | — | COM-003 | Assignació nominal provisional |
| `cursos/showMeTableComunicateIA.php` | [Sí](../../original/intranet/ajax/cursos/showMeTableComunicateIA.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/showMeTableComunicateIA.php) | — | COM-004 | Assignació nominal provisional |
| `cursos/showMeTableComunicateOberturaAules.php` | [Sí](../../original/intranet/ajax/cursos/showMeTableComunicateOberturaAules.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/showMeTableComunicateOberturaAules.php) | — | COM-002 | Assignació nominal provisional |
| `cursos/showMeTableComunicatePuntComencar.php` | [Sí](../../original/intranet/ajax/cursos/showMeTableComunicatePuntComencar.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/showMeTableComunicatePuntComencar.php) | — | COM-001 | Assignació nominal provisional |
| `cursos/showMeTableComunicateServeiAtencio.php` | [Sí](../../original/intranet/ajax/cursos/showMeTableComunicateServeiAtencio.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/showMeTableComunicateServeiAtencio.php) | — | COM-006 | Assignació nominal provisional |
| `cursos/showMeTableComunicateTancament.php` | [Sí](../../original/intranet/ajax/cursos/showMeTableComunicateTancament.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/showMeTableComunicateTancament.php) | — | COM-007 | Assignació nominal provisional |
| `cursos/updateCanvisForumsPreguntesRespostes.php` | [Sí](../../original/intranet/ajax/cursos/updateCanvisForumsPreguntesRespostes.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/updateCanvisForumsPreguntesRespostes.php) | — | CUR-018 | Assignació nominal provisional |
| `cursos/viewModalComunicate.php` | [Sí](../../original/intranet/ajax/cursos/viewModalComunicate.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/viewModalComunicate.php) | — | COM-001, COM-002, COM-003, COM-004, COM-005, COM-006, COM-007 | Assignació nominal provisional |
| `cursos/viewModalComunicate_AulesObertes.php` | [Sí](../../original/intranet/ajax/cursos/viewModalComunicate_AulesObertes.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/viewModalComunicate_AulesObertes.php) | — | COM-002 | Assignació nominal provisional |
| `cursos/viewModalComunicate_Certificat.php` | [Sí](../../original/intranet/ajax/cursos/viewModalComunicate_Certificat.php) | — | — | COM-003 | Assignació nominal provisional |
| `cursos/viewModalComunicate_IA.php` | [Sí](../../original/intranet/ajax/cursos/viewModalComunicate_IA.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/viewModalComunicate_IA.php) | — | COM-004 | Assignació nominal provisional |
| `cursos/viewModalComunicate_OberturaAules.php` | [Sí](../../original/intranet/ajax/cursos/viewModalComunicate_OberturaAules.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/viewModalComunicate_OberturaAules.php) | — | COM-002 | Assignació nominal provisional |
| `cursos/viewModalComunicate_PuntComencar.php` | [Sí](../../original/intranet/ajax/cursos/viewModalComunicate_PuntComencar.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/viewModalComunicate_PuntComencar.php) | — | COM-001 | Assignació nominal provisional |
| `cursos/viewModalComunicate_ServeiAtencio.php` | [Sí](../../original/intranet/ajax/cursos/viewModalComunicate_ServeiAtencio.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/viewModalComunicate_ServeiAtencio.php) | — | COM-006 | Assignació nominal provisional |
| `cursos/viewModalComunicate_Tancament.php` | [Sí](../../original/intranet/ajax/cursos/viewModalComunicate_Tancament.php) | [Sí](../../codi-drive/intranet-actual/ajax/cursos/viewModalComunicate_Tancament.php) | — | COM-007 | Assignació nominal provisional |
| `dades/comprovarNombreAlumnes.php` | [Sí](../../original/intranet/ajax/dades/comprovarNombreAlumnes.php) | [Sí](../../codi-drive/intranet-actual/ajax/dades/comprovarNombreAlumnes.php) | — | DAT-001 | Referència directa |
| `developer/addElement.php` | [Sí](../../original/intranet/ajax/developer/addElement.php) | [Sí](../../codi-drive/intranet-actual/ajax/developer/addElement.php) | — | CAL-007 | Referència directa |
| `developer/addElementDev.php` | [Sí](../../original/intranet/ajax/developer/addElementDev.php) | [Sí](../../codi-drive/intranet-actual/ajax/developer/addElementDev.php) | — | CAL-002, CAL-007 | Assignació nominal provisional |
| `developer/addElementMailing.php` | [Sí](../../original/intranet/ajax/developer/addElementMailing.php) | [Sí](../../codi-drive/intranet-actual/ajax/developer/addElementMailing.php) | — | CAL-004, CAL-007 | Assignació nominal provisional |
| `developer/addElementMrkt.php` | [Sí](../../original/intranet/ajax/developer/addElementMrkt.php) | [Sí](../../codi-drive/intranet-actual/ajax/developer/addElementMrkt.php) | — | CAL-003, CAL-007 | Assignació nominal provisional |
| `developer/addElementXS.php` | [Sí](../../original/intranet/ajax/developer/addElementXS.php) | [Sí](../../codi-drive/intranet-actual/ajax/developer/addElementXS.php) | — | CAL-005, CAL-007 | Assignació nominal provisional |
| `developer/addUrl.php` | [Sí](../../original/intranet/ajax/developer/addUrl.php) | [Sí](../../codi-drive/intranet-actual/ajax/developer/addUrl.php) | — | CAL-007 | Referència directa |
| `developer/checkCalendar.php` | [Sí](../../original/intranet/ajax/developer/checkCalendar.php) | [Sí](../../codi-drive/intranet-actual/ajax/developer/checkCalendar.php) | — | CAL-007 | Referència directa |
| `developer/insertPublicacio_Xarxes_Mensual.php` | [Sí](../../original/intranet/ajax/developer/insertPublicacio_Xarxes_Mensual.php) | [Sí](../../codi-drive/intranet-actual/ajax/developer/insertPublicacio_Xarxes_Mensual.php) | — | CAL-006 | Referència directa |
| `developer/updAulaDataBloqueig.php` | [Sí](../../original/intranet/ajax/developer/updAulaDataBloqueig.php) | [Sí](../../codi-drive/intranet-actual/ajax/developer/updAulaDataBloqueig.php) | — | CAL-009 | Referència directa |
| `developer/updAulaProva.php` | [Sí](../../original/intranet/ajax/developer/updAulaProva.php) | [Sí](../../codi-drive/intranet-actual/ajax/developer/updAulaProva.php) | — | CAL-009 | Assignació nominal provisional |
| `developer/updAulaProva_2026-07-28_21-22.php` | — | [Sí](../../codi-drive/intranet-actual/ajax/developer/updAulaProva_2026-07-28_21-22.php) | — | CAL-009 | Assignació nominal provisional |
| `developer/viewContainer_Xarxes_Mensual.php` | [Sí](../../original/intranet/ajax/developer/viewContainer_Xarxes_Mensual.php) | [Sí](../../codi-drive/intranet-actual/ajax/developer/viewContainer_Xarxes_Mensual.php) | — | CAL-006 | Assignació nominal provisional |
| `enviarCertificatProva.php` | [Sí](../../original/intranet/ajax/enviarCertificatProva.php) | — | — | AL-007, AL-026 | Assignació nominal provisional |
| `facturacio/buscarRegistresBaixesSegonaSetmana.php` | [Sí](../../original/intranet/ajax/facturacio/buscarRegistresBaixesSegonaSetmana.php) | [Sí](../../codi-drive/intranet-actual/ajax/facturacio/buscarRegistresBaixesSegonaSetmana.php) | — | FAC-024 | Assignació nominal provisional |
| `facturacio/buscarRegistresReclamacio.php` | [Sí](../../original/intranet/ajax/facturacio/buscarRegistresReclamacio.php) | [Sí](../../codi-drive/intranet-actual/ajax/facturacio/buscarRegistresReclamacio.php) | — | FAC-025 | Assignació nominal provisional |
| `facturacio/buscarRegistresRecordatorisPagament.php` | [Sí](../../original/intranet/ajax/facturacio/buscarRegistresRecordatorisPagament.php) | [Sí](../../codi-drive/intranet-actual/ajax/facturacio/buscarRegistresRecordatorisPagament.php) | — | FAC-026 | Assignació nominal provisional |
| `facturacio/registerClaimPaymentSif.php` | — | [Sí](../../codi-drive/intranet-actual/ajax/facturacio/registerClaimPaymentSif.php) | — | FAC-025 | Assignació nominal provisional |
| `facturacio/saveMoneyClaim.php` | [Sí](../../original/intranet/ajax/facturacio/saveMoneyClaim.php) | [Sí](../../codi-drive/intranet-actual/ajax/facturacio/saveMoneyClaim.php) | — | FAC-025 | Assignació nominal provisional |
| `facturacio/showMePeopleAlumnCertClaimPayDefaulter.php` | [Sí](../../original/intranet/ajax/facturacio/showMePeopleAlumnCertClaimPayDefaulter.php) | [Sí](../../codi-drive/intranet-actual/ajax/facturacio/showMePeopleAlumnCertClaimPayDefaulter.php) | — | FAC-028 | Assignació nominal provisional |
| `facturacio/showMePeopleAlumnNoCertClaimPayDefaulter.php` | [Sí](../../original/intranet/ajax/facturacio/showMePeopleAlumnNoCertClaimPayDefaulter.php) | [Sí](../../codi-drive/intranet-actual/ajax/facturacio/showMePeopleAlumnNoCertClaimPayDefaulter.php) | — | FAC-028 | Assignació nominal provisional |
| `facturacio/showMePeopleEntityClaimPayDefaulter.php` | [Sí](../../original/intranet/ajax/facturacio/showMePeopleEntityClaimPayDefaulter.php) | [Sí](../../codi-drive/intranet-actual/ajax/facturacio/showMePeopleEntityClaimPayDefaulter.php) | — | FAC-028 | Assignació nominal provisional |
| `facturacio/showMePeopleLastClaimPay.php` | [Sí](../../original/intranet/ajax/facturacio/showMePeopleLastClaimPay.php) | [Sí](../../codi-drive/intranet-actual/ajax/facturacio/showMePeopleLastClaimPay.php) | — | FAC-027 | Assignació nominal provisional |
| `facturacio/sifBloquejarEnllacPagament.php` | — | — | [Sí](../../intranet/app/ajax/facturacio/sifBloquejarEnllacPagament.php) | FAC-021 | Referència directa |
| `facturacio/sifPagadorEscola.php` | — | — | [Sí](../../intranet/app/ajax/facturacio/sifPagadorEscola.php) | FAC-022 | Referència directa |
| `facturacio/updAlumnCertClaimPayDefaulter.php` | [Sí](../../original/intranet/ajax/facturacio/updAlumnCertClaimPayDefaulter.php) | [Sí](../../codi-drive/intranet-actual/ajax/facturacio/updAlumnCertClaimPayDefaulter.php) | — | FAC-028 | Assignació nominal provisional |
| `facturacio/updAlumnNoCertClaimPayDefaulter.php` | [Sí](../../original/intranet/ajax/facturacio/updAlumnNoCertClaimPayDefaulter.php) | [Sí](../../codi-drive/intranet-actual/ajax/facturacio/updAlumnNoCertClaimPayDefaulter.php) | — | FAC-028 | Assignació nominal provisional |
| `facturacio/updDadesBaixesSegonaSetmana.php` | [Sí](../../original/intranet/ajax/facturacio/updDadesBaixesSegonaSetmana.php) | [Sí](../../codi-drive/intranet-actual/ajax/facturacio/updDadesBaixesSegonaSetmana.php) | — | FAC-024 | Assignació nominal provisional |
| `facturacio/updDadesPrimeraReclamacio.php` | [Sí](../../original/intranet/ajax/facturacio/updDadesPrimeraReclamacio.php) | [Sí](../../codi-drive/intranet-actual/ajax/facturacio/updDadesPrimeraReclamacio.php) | — | FAC-025 | Assignació nominal provisional |
| `facturacio/updDadesRecordatoriPagament.php` | [Sí](../../original/intranet/ajax/facturacio/updDadesRecordatoriPagament.php) | [Sí](../../codi-drive/intranet-actual/ajax/facturacio/updDadesRecordatoriPagament.php) | — | FAC-026 | Assignació nominal provisional |
| `facturacio/updEntityClaimPayDefaulter.php` | [Sí](../../original/intranet/ajax/facturacio/updEntityClaimPayDefaulter.php) | [Sí](../../codi-drive/intranet-actual/ajax/facturacio/updEntityClaimPayDefaulter.php) | — | FAC-028 | Assignació nominal provisional |
| `facturacio/updLastClaimPay.php` | [Sí](../../original/intranet/ajax/facturacio/updLastClaimPay.php) | [Sí](../../codi-drive/intranet-actual/ajax/facturacio/updLastClaimPay.php) | — | FAC-027 | Assignació nominal provisional |
| `facturacio/updLastClaimPay_2025-03-29.php` | — | [Sí](../../codi-drive/intranet-actual/ajax/facturacio/updLastClaimPay_2025-03-29.php) | — | FAC-027 | Assignació nominal provisional |
| `facturacio/viewModalResp.php` | [Sí](../../original/intranet/ajax/facturacio/viewModalResp.php) | [Sí](../../codi-drive/intranet-actual/ajax/facturacio/viewModalResp.php) | — | FAC-025, FAC-027, FAC-028 | Assignació nominal provisional |
| `getAllCalendarsGoogle.php` | [Sí](../../original/intranet/ajax/getAllCalendarsGoogle.php) | [Sí](../../codi-drive/intranet-actual/ajax/getAllCalendarsGoogle.php) | — | CAL-008 | Referència directa |
| `inici/actualitzaCertificatInscripcions.php` | [Sí](../../original/intranet/ajax/inici/actualitzaCertificatInscripcions.php) | — | — | AL-031, CUR-021 | Assignació nominal provisional |
| `inici/actualitzaCursSuperat.php` | [Sí](../../original/intranet/ajax/inici/actualitzaCursSuperat.php) | [Sí](../../codi-drive/intranet-actual/ajax/inici/actualitzaCursSuperat.php) | — | CUR-025 | Assignació nominal provisional |
| `inici/actualitzaDadesPersonals.php` | [Sí](../../original/intranet/ajax/inici/actualitzaDadesPersonals.php) | [Sí](../../codi-drive/intranet-actual/ajax/inici/actualitzaDadesPersonals.php) | — | AL-004, AL-003 | Referència directa |
| `inici/actualitzaDataBloqueig.php` | [Sí](../../original/intranet/ajax/inici/actualitzaDataBloqueig.php) | [Sí](../../codi-drive/intranet-actual/ajax/inici/actualitzaDataBloqueig.php) | — | CUR-024 | Assignació nominal provisional |
| `inici/actualitzaDataBloqueig_2026-07-29.php` | — | [Sí](../../codi-drive/intranet-actual/ajax/inici/actualitzaDataBloqueig_2026-07-29.php) | — | CUR-024 | Assignació nominal provisional |
| `inici/actualitzaDataValoracio.php` | [Sí](../../original/intranet/ajax/inici/actualitzaDataValoracio.php) | [Sí](../../codi-drive/intranet-actual/ajax/inici/actualitzaDataValoracio.php) | — | CUR-026 | Assignació nominal provisional |
| `inici/actualitzaDataValoracioFISS.php` | [Sí](../../original/intranet/ajax/inici/actualitzaDataValoracioFISS.php) | [Sí](../../codi-drive/intranet-actual/ajax/inici/actualitzaDataValoracioFISS.php) | — | CUR-027 | Assignació nominal provisional |
| `inici/buscarUrlIdApartatFuncio.php` | [Sí](../../original/intranet/ajax/inici/buscarUrlIdApartatFuncio.php) | [Sí](../../codi-drive/intranet-actual/ajax/inici/buscarUrlIdApartatFuncio.php) | — | ACC-003 | Assignació nominal provisional |
| `inici/crearFitxerAO.php` | [Sí](../../original/intranet/ajax/inici/crearFitxerAO.php) | [Sí](../../codi-drive/intranet-actual/ajax/inici/crearFitxerAO.php) | — | CUR-022 | Referència directa |
| `inici/crearFitxerPujadaInscripcions.php` | [Sí](../../original/intranet/ajax/inici/crearFitxerPujadaInscripcions.php) | [Sí](../../codi-drive/intranet-actual/ajax/inici/crearFitxerPujadaInscripcions.php) | — | CUR-015 | Referència directa |
| `inici/descarregarFitxerAO.php` | — | [Sí](../../codi-drive/intranet-actual/ajax/inici/descarregarFitxerAO.php) | — | CUR-022 | Assignació nominal provisional |
| `inici/existeixCursFitxerGeneratEnse.php` | [Sí](../../original/intranet/ajax/inici/existeixCursFitxerGeneratEnse.php) | [Sí](../../codi-drive/intranet-actual/ajax/inici/existeixCursFitxerGeneratEnse.php) | — | CUR-026 | Assignació nominal provisional |
| `inici/heGeneratFitxerValoracionsFISS.php` | [Sí](../../original/intranet/ajax/inici/heGeneratFitxerValoracionsFISS.php) | [Sí](../../codi-drive/intranet-actual/ajax/inici/heGeneratFitxerValoracionsFISS.php) | — | CUR-027 | Assignació nominal provisional |
| `inici/heGeneratFitxerValroacionsEnse.php` | [Sí](../../original/intranet/ajax/inici/heGeneratFitxerValroacionsEnse.php) | [Sí](../../codi-drive/intranet-actual/ajax/inici/heGeneratFitxerValroacionsEnse.php) | — | CUR-026 | Crida PHP contrastada; paritat pendent |
| `inici/mostrarFuncionalitat.php` | [Sí](../../original/intranet/ajax/inici/mostrarFuncionalitat.php) | [Sí](../../codi-drive/intranet-actual/ajax/inici/mostrarFuncionalitat.php) | — | ACC-003 | Referència directa |
| `inici/mostrarModalEditaInscripcio.php` | [Sí](../../original/intranet/ajax/inici/mostrarModalEditaInscripcio.php) | [Sí](../../codi-drive/intranet-actual/ajax/inici/mostrarModalEditaInscripcio.php) | — | AL-004 | Referència directa |
| `inici/processarLotAO.php` | — | [Sí](../../codi-drive/intranet-actual/ajax/inici/processarLotAO.php) | — | CUR-022 | Assignació nominal provisional |
| `inici/pujarAulesObertes.php` | [Sí](../../original/intranet/ajax/inici/pujarAulesObertes.php) | [Sí](../../codi-drive/intranet-actual/ajax/inici/pujarAulesObertes.php) | — | CUR-022 | Referència directa |
| `inici/pujarInscripcions.php` | [Sí](../../original/intranet/ajax/inici/pujarInscripcions.php) | [Sí](../../codi-drive/intranet-actual/ajax/inici/pujarInscripcions.php) | — | CUR-015 | Referència directa |
| `iniciaSessio.php` | [Sí](../../original/intranet/ajax/iniciaSessio.php) | [Sí](../../codi-drive/intranet-actual/ajax/iniciaSessio.php) | — | ACC-001 | Referència directa |
| `menu.php` | — | — | [Sí](../../intranet/app/ajax/menu.php) | ACC-002 | Referència directa |
| `mostrarMain.php` | [Sí](../../original/intranet/ajax/mostrarMain.php) | [Sí](../../codi-drive/intranet-actual/ajax/mostrarMain.php) | [Sí](../../intranet/app/ajax/mostrarMain.php) | ACC-002 | Assignació nominal provisional |
| `mostrarMain_v5.php` | [Sí](../../original/intranet/ajax/mostrarMain_v5.php) | [Sí](../../codi-drive/intranet-actual/ajax/mostrarMain_v5.php) | — | ACC-002 | Referència directa |
| `mostrarModalCanviContrassenya.php` | [Sí](../../original/intranet/ajax/mostrarModalCanviContrassenya.php) | [Sí](../../codi-drive/intranet-actual/ajax/mostrarModalCanviContrassenya.php) | — | ACC-005 | Assignació nominal provisional |
| `mostrarSideBar.php` | [Sí](../../original/intranet/ajax/mostrarSideBar.php) | [Sí](../../codi-drive/intranet-actual/ajax/mostrarSideBar.php) | — | ACC-002 | Assignació nominal provisional |
| `mostrarSideBarMenu.php` | [Sí](../../original/intranet/ajax/mostrarSideBarMenu.php) | [Sí](../../codi-drive/intranet-actual/ajax/mostrarSideBarMenu.php) | — | ACC-002 | Assignació nominal provisional |
| `mostrarSideBarMenu_v5.php` | [Sí](../../original/intranet/ajax/mostrarSideBarMenu_v5.php) | [Sí](../../codi-drive/intranet-actual/ajax/mostrarSideBarMenu_v5.php) | — | ACC-002 | Referència directa |
| `mostrarSideBarUser.php` | [Sí](../../original/intranet/ajax/mostrarSideBarUser.php) | [Sí](../../codi-drive/intranet-actual/ajax/mostrarSideBarUser.php) | — | ACC-004 | Assignació nominal provisional |
| `notificacions.php` | — | — | [Sí](../../intranet/app/ajax/notificacions.php) | ACC-009, ACC-010 | Assignació nominal provisional |
| `sif/sifAeat.php` | — | [Sí](../../codi-drive/intranet-actual/ajax/sif/sifAeat.php) | [Sí](../../intranet/app/ajax/sif/sifAeat.php) | SIF-002 | Referència directa |
| `sif/sifFactRelations.php` | — | — | [Sí](../../intranet/app/ajax/sif/sifFactRelations.php) | FAC-004 | Assignació nominal provisional |
| `sif/sifFiscalAudit.php` | — | — | [Sí](../../intranet/app/ajax/sif/sifFiscalAudit.php) | SIF-003 | Referència directa |
| `sif/sifFiscalAuditGrant.php` | — | — | [Sí](../../intranet/app/ajax/sif/sifFiscalAuditGrant.php) | SIF-004 | Referència directa |
| `sif/sifIncidents.php` | — | [Sí](../../codi-drive/intranet-actual/ajax/sif/sifIncidents.php) | [Sí](../../intranet/app/ajax/sif/sifIncidents.php) | SIF-005 | Referència directa |
| `sif/sifPanelLaunch.php` | — | [Sí](../../codi-drive/intranet-actual/ajax/sif/sifPanelLaunch.php) | [Sí](../../intranet/app/ajax/sif/sifPanelLaunch.php) | SIF-001 | Assignació nominal provisional |
| `syncSifNotificacions.php` | — | — | [Sí](../../intranet/app/ajax/syncSifNotificacions.php) | ACC-009, ACC-010 | Assignació nominal provisional |
| `tutors/assignarTutorCurs.php` | [Sí](../../original/intranet/ajax/tutors/assignarTutorCurs.php) | [Sí](../../codi-drive/intranet-actual/ajax/tutors/assignarTutorCurs.php) | — | TUT-004 | Referència directa |
| `tutors/buscarCursosAssignarTutors.php` | [Sí](../../original/intranet/ajax/tutors/buscarCursosAssignarTutors.php) | [Sí](../../codi-drive/intranet-actual/ajax/tutors/buscarCursosAssignarTutors.php) | — | TUT-004 | Assignació nominal provisional |
| `tutors/buscarCursosConfirmarTutoritzacio.php` | [Sí](../../original/intranet/ajax/tutors/buscarCursosConfirmarTutoritzacio.php) | [Sí](../../codi-drive/intranet-actual/ajax/tutors/buscarCursosConfirmarTutoritzacio.php) | — | TUT-004 | Assignació nominal provisional |
| `tutors/buscarCursosPropostaTutoritzacio.php` | [Sí](../../original/intranet/ajax/tutors/buscarCursosPropostaTutoritzacio.php) | [Sí](../../codi-drive/intranet-actual/ajax/tutors/buscarCursosPropostaTutoritzacio.php) | — | TUT-003 | Assignació nominal provisional |
| `tutors/confirmarTutoritzacio.php` | [Sí](../../original/intranet/ajax/tutors/confirmarTutoritzacio.php) | [Sí](../../codi-drive/intranet-actual/ajax/tutors/confirmarTutoritzacio.php) | — | TUT-004 | Referència directa |
| `tutors/enviarMsgPropostaTutoritzacio.php` | [Sí](../../original/intranet/ajax/tutors/enviarMsgPropostaTutoritzacio.php) | [Sí](../../codi-drive/intranet-actual/ajax/tutors/enviarMsgPropostaTutoritzacio.php) | — | TUT-003 | Referència directa |
| `tutors/mostrarModalEscollirTutor.php` | [Sí](../../original/intranet/ajax/tutors/mostrarModalEscollirTutor.php) | [Sí](../../codi-drive/intranet-actual/ajax/tutors/mostrarModalEscollirTutor.php) | — | TUT-004 | Assignació nominal provisional |
| `tutors/mostrarModalTriaTutor.php` | [Sí](../../original/intranet/ajax/tutors/mostrarModalTriaTutor.php) | [Sí](../../codi-drive/intranet-actual/ajax/tutors/mostrarModalTriaTutor.php) | — | TUT-004 | Assignació nominal provisional |
| `tutors/sendMsgAvisCursosPendentsTots.php` | [Sí](../../original/intranet/ajax/tutors/sendMsgAvisCursosPendentsTots.php) | [Sí](../../codi-drive/intranet-actual/ajax/tutors/sendMsgAvisCursosPendentsTots.php) | — | CUR-013 | Assignació nominal provisional |
| `uc090-aprovar-descompte.php` | — | — | [Sí](../../intranet/app/ajax/uc090-aprovar-descompte.php) | DES-003 | Assignació nominal provisional |
| `uc090-autoritzar-pagador.php` | — | — | [Sí](../../intranet/app/ajax/uc090-autoritzar-pagador.php) | DES-005 | Assignació nominal provisional |
| `uc090-autoritzar-preu.php` | — | — | [Sí](../../intranet/app/ajax/uc090-autoritzar-preu.php) | DES-004 | Assignació nominal provisional |
| `uc090-correccio-fiscal.php` | — | — | [Sí](../../intranet/app/ajax/uc090-correccio-fiscal.php) | DES-011 | Assignació nominal provisional |
| `uc090-descompte-tarda.php` | — | — | [Sí](../../intranet/app/ajax/uc090-descompte-tarda.php) | DES-001 | Assignació nominal provisional |
| `uc090-justificant.php` | — | — | [Sí](../../intranet/app/ajax/uc090-justificant.php) | DES-002 | Assignació nominal provisional |
| `uc090-liquidacio-devolucio.php` | — | — | [Sí](../../intranet/app/ajax/uc090-liquidacio-devolucio.php) | DES-014 | Assignació nominal provisional |
| `uc090-liquidacio-saldo.php` | — | — | [Sí](../../intranet/app/ajax/uc090-liquidacio-saldo.php) | DES-016 | Assignació nominal provisional |
| `uc116-justificants.php` | — | — | [Sí](../../intranet/app/ajax/uc116-justificants.php) | AL-013, AL-016 | Assignació nominal provisional |
| `uc130/groups.php` | — | — | [Sí](../../intranet/app/ajax/uc130/groups.php) | AL-024 | Referència directa |
| `updatePasswordPerfil.php` | [Sí](../../original/intranet/ajax/updatePasswordPerfil.php) | [Sí](../../codi-drive/intranet-actual/ajax/updatePasswordPerfil.php) | — | ACC-005 | Referència directa |
| `web/buscarUrlPagina.php` | [Sí](../../original/intranet/ajax/web/buscarUrlPagina.php) | [Sí](../../codi-drive/intranet-actual/ajax/web/buscarUrlPagina.php) | — | WEB-001, WEB-003, WEB-005 | Assignació nominal provisional |
| `web/trobades-linia/avis-trobada.php` | [Sí](../../original/intranet/ajax/web/trobades-linia/avis-trobada.php) | [Sí](../../codi-drive/intranet-actual/ajax/web/trobades-linia/avis-trobada.php) | — | WEB-008 | Referència directa |

## 3. JS original: crides i pantalles per contrastar

L'arbre conté 82 fitxers .js. La llista següent inclou 65 candidats d'aplicació, filtrant noms habituals de llibreries/minificats; no és auditoria de dependències. Els 17 restants són fora d'aquest contrast nominal. Recuperar cada handler i contrastar-ne consumidors, modals, filtres, accions i permisos; els fitxers no referenciats encara requereixen revisió. No inferir implementació a main.

| JS original | IDs relacionats | Evidència |
| --- | --- | --- |
| [access.js](../../original/intranet/js/access.js) | REVISAR | Revisar ús i crides |
| [accessProvaCalendar.js](../../original/intranet/js/accessProvaCalendar.js) | REVISAR | Revisar ús i crides |
| [alumnes-editar-alumne.js](../../original/intranet/js/alumnes-editar-alumne.js) | REVISAR | Revisar ús i crides |
| [alumnes-factura.js](../../original/intranet/js/alumnes-factura.js) | FAC-004, FAC-013 | Nom de pantalla coincident; revisar accions |
| [alumnes-genera-entitat.js](../../original/intranet/js/alumnes-genera-entitat.js) | AL-018 | Nom de pantalla coincident; revisar accions |
| [alumnes-genera-factura-abans-pagar.js](../../original/intranet/js/alumnes-genera-factura-abans-pagar.js) | FAC-009 | Nom de pantalla coincident; revisar accions |
| [alumnes-mostrar-alumne.js](../../original/intranet/js/alumnes-mostrar-alumne.js) | AL-029, AL-001, AL-002, AL-011, AL-020 | Referència directa |
| [alumnes-pagaments.js](../../original/intranet/js/alumnes-pagaments.js) | FAC-001, FAC-002, FAC-003 | Nom de pantalla coincident; revisar accions |
| [alumnes-validar-descomptes.js](../../original/intranet/js/alumnes-validar-descomptes.js) | AL-013, AL-015 | Nom de pantalla coincident; revisar accions |
| [calendar.js](../../original/intranet/js/calendar.js) | CAL-001 | Referència directa |
| [curs-alta-modificar.js](../../original/intranet/js/curs-alta-modificar.js) | CUR-001 | Nom de pantalla coincident; revisar accions |
| [curs-mostrar-curs.js](../../original/intranet/js/curs-mostrar-curs.js) | CUR-002 | Nom de pantalla coincident; revisar accions |
| [cursos-afegir-modificar-edicions.js](../../original/intranet/js/cursos-afegir-modificar-edicions.js) | CUR-005 | Nom de pantalla coincident; revisar accions |
| [cursos-consulta-curs-campus.js](../../original/intranet/js/cursos-consulta-curs-campus.js) | CUR-008 | Nom de pantalla coincident; revisar accions |
| [cursos-consultar-cursos-mes.js](../../original/intranet/js/cursos-consultar-cursos-mes.js) | CUR-007 | Nom de pantalla coincident; revisar accions |
| [cursos-consultar-edicions-curs.js](../../original/intranet/js/cursos-consultar-edicions-curs.js) | CUR-006 | Nom de pantalla coincident; revisar accions |
| [cursos-cursos-oberts.js](../../original/intranet/js/cursos-cursos-oberts.js) | CUR-009 | Nom de pantalla coincident; revisar accions |
| [cursos-fi-cursos-canviar-forums-debat-simple.js](../../original/intranet/js/cursos-fi-cursos-canviar-forums-debat-simple.js) | CUR-018 | Nom de pantalla coincident; revisar accions |
| [cursos-fi-cursos-correu-comunicat-certificat.js](../../original/intranet/js/cursos-fi-cursos-correu-comunicat-certificat.js) | CUR-021 | Nom de pantalla coincident; revisar accions |
| [cursos-fi-cursos-curs-superat-no-superat-curs-aula.js](../../original/intranet/js/cursos-fi-cursos-curs-superat-no-superat-curs-aula.js) | CUR-020 | Nom de pantalla coincident; revisar accions |
| [cursos-fi-cursos-curs-superat-no-superat.js](../../original/intranet/js/cursos-fi-cursos-curs-superat-no-superat.js) | CUR-019 | Nom de pantalla coincident; revisar accions |
| [cursos-fi-cursos-pujar-aules-obertes.js](../../original/intranet/js/cursos-fi-cursos-pujar-aules-obertes.js) | CUR-022 | Nom de pantalla coincident; revisar accions |
| [cursos-fi-cursos-pujar-gtaf.js](../../original/intranet/js/cursos-fi-cursos-pujar-gtaf.js) | CUR-023 | Nom de pantalla coincident; revisar accions |
| [cursos-inici-cursos-comprovar-correus-diferents.js](../../original/intranet/js/cursos-inici-cursos-comprovar-correus-diferents.js) | CUR-016 | Nom de pantalla coincident; revisar accions |
| [cursos-inici-cursos-foto-perfil.js](../../original/intranet/js/cursos-inici-cursos-foto-perfil.js) | CUR-017 | Nom de pantalla coincident; revisar accions |
| [cursos-inici-cursos-pujar-alumnes.js](../../original/intranet/js/cursos-inici-cursos-pujar-alumnes.js) | CUR-015 | Nom de pantalla coincident; revisar accions |
| [cursos-nous.js](../../original/intranet/js/cursos-nous.js) | CUR-003 | Nom de pantalla coincident; revisar accions |
| [cursos-previ-inici-cursos-avisar-inici-cursos-pendents-tots.js](../../original/intranet/js/cursos-previ-inici-cursos-avisar-inici-cursos-pendents-tots.js) | CUR-013 | Nom de pantalla coincident; revisar accions |
| [cursos-previ-inici-cursos-avisar-inici-cursos-pendents.js](../../original/intranet/js/cursos-previ-inici-cursos-avisar-inici-cursos-pendents.js) | CUR-012 | Nom de pantalla coincident; revisar accions |
| [cursos-previ-inici-cursos-duplicats.js](../../original/intranet/js/cursos-previ-inici-cursos-duplicats.js) | CUR-011 | Nom de pantalla coincident; revisar accions |
| [cursos-previ-inici-cursos-estat-cursos.js](../../original/intranet/js/cursos-previ-inici-cursos-estat-cursos.js) | CUR-010 | Nom de pantalla coincident; revisar accions |
| [cursos-previ-inici-cursos-proposta-tutoritzacio.js](../../original/intranet/js/cursos-previ-inici-cursos-proposta-tutoritzacio.js) | CUR-014 | Nom de pantalla coincident; revisar accions |
| [cursos-ultimes-tasques-bloquejar-cursos.js](../../original/intranet/js/cursos-ultimes-tasques-bloquejar-cursos.js) | CUR-024 | Nom de pantalla coincident; revisar accions |
| [cursos-ultimes-tasques-curs-superat.js](../../original/intranet/js/cursos-ultimes-tasques-curs-superat.js) | CUR-025 | Nom de pantalla coincident; revisar accions |
| [cursos-ultimes-tasques-fer-informes-educacio.js](../../original/intranet/js/cursos-ultimes-tasques-fer-informes-educacio.js) | CUR-026 | Nom de pantalla coincident; revisar accions |
| [cursos-ultimes-tasques-fer-informes-fiss.js](../../original/intranet/js/cursos-ultimes-tasques-fer-informes-fiss.js) | CUR-027 | Nom de pantalla coincident; revisar accions |
| [dades-nombre-alumnes.js](../../original/intranet/js/dades-nombre-alumnes.js) | DAT-001 | Nom de pantalla coincident; revisar accions |
| [devolper-calendar.js](../../original/intranet/js/devolper-calendar.js) | CAL-002 | Nom de pantalla coincident; revisar accions |
| [facturacio-baixes-segona-setmana.js](../../original/intranet/js/facturacio-baixes-segona-setmana.js) | FAC-024 | Nom de pantalla coincident; revisar accions |
| [facturacio-comprovar-idpags.js](../../original/intranet/js/facturacio-comprovar-idpags.js) | FAC-023 | Nom de pantalla coincident; revisar accions |
| [facturacio-primera-reclamacio-pagament.js](../../original/intranet/js/facturacio-primera-reclamacio-pagament.js) | FAC-025 | Nom de pantalla coincident; revisar accions |
| [facturacio-reclamacio-final.js](../../original/intranet/js/facturacio-reclamacio-final.js) | FAC-027 | Nom de pantalla coincident; revisar accions |
| [facturacio-recordatori-pagament-final.js](../../original/intranet/js/facturacio-recordatori-pagament-final.js) | FAC-026 | Nom de pantalla coincident; revisar accions |
| [general.js](../../original/intranet/js/general.js) | REVISAR | Revisar ús i crides |
| [general_v5.js](../../original/intranet/js/general_v5.js) | REVISAR | Revisar ús i crides |
| [inici.js](../../original/intranet/js/inici.js) | ACC-003 | Nom de pantalla coincident; revisar accions |
| [mailing-calendar.js](../../original/intranet/js/mailing-calendar.js) | CAL-004 | Nom de pantalla coincident; revisar accions |
| [marqueting-calendar.js](../../original/intranet/js/marqueting-calendar.js) | CAL-003 | Nom de pantalla coincident; revisar accions |
| [perfil-edita.js](../../original/intranet/js/perfil-edita.js) | REVISAR | Revisar ús i crides |
| [perfil-info.js](../../original/intranet/js/perfil-info.js) | ACC-004 | Nom de pantalla coincident; revisar accions |
| [tutors-alta.js](../../original/intranet/js/tutors-alta.js) | TUT-002 | Referència directa |
| [tutors-confirmacio-tutoritzacio.js](../../original/intranet/js/tutors-confirmacio-tutoritzacio.js) | TUT-004 | Nom de pantalla coincident; revisar accions |
| [tutors-dades.js](../../original/intranet/js/tutors-dades.js) | TUT-001 | Nom de pantalla coincident; revisar accions |
| [tutors-proposta-tutoritzacio.js](../../original/intranet/js/tutors-proposta-tutoritzacio.js) | TUT-003 | Nom de pantalla coincident; revisar accions |
| [web-creacio-curs-imatges.js](../../original/intranet/js/web-creacio-curs-imatges.js) | WEB-002 | Nom de pantalla coincident; revisar accions |
| [web-creacio-curs-nou-curs.js](../../original/intranet/js/web-creacio-curs-nou-curs.js) | WEB-001 | Nom de pantalla coincident; revisar accions |
| [web-cursos-disponibles-imatges.js](../../original/intranet/js/web-cursos-disponibles-imatges.js) | WEB-004 | Nom de pantalla coincident; revisar accions |
| [web-cursos-disponibles-informacio.js](../../original/intranet/js/web-cursos-disponibles-informacio.js) | WEB-003 | Nom de pantalla coincident; revisar accions |
| [web-sliders-imatges.js](../../original/intranet/js/web-sliders-imatges.js) | WEB-006 | Nom de pantalla coincident; revisar accions |
| [web-sliders-informacio.js](../../original/intranet/js/web-sliders-informacio.js) | WEB-005 | Nom de pantalla coincident; revisar accions |
| [web-trobades-linia-avis-pre-trobada.js](../../original/intranet/js/web-trobades-linia-avis-pre-trobada.js) | WEB-008 | Nom de pantalla coincident; revisar accions |
| [web-trobades-linia-resum.js](../../original/intranet/js/web-trobades-linia-resum.js) | WEB-009 | Nom de pantalla coincident; revisar accions |
| [web-trobades-linia.js](../../original/intranet/js/web-trobades-linia.js) | WEB-007 | Nom de pantalla coincident; revisar accions |
| [xarxes-calendar.js](../../original/intranet/js/xarxes-calendar.js) | CAL-005 | Nom de pantalla coincident; revisar accions |
| [xarxes-mensual.js](../../original/intranet/js/xarxes-mensual.js) | CAL-006 | Nom de pantalla coincident; revisar accions |

## 4. Control de completitud pendent

- [Conciliació de catàleg aportat el 13/12](conciliacio-apartats-funcionalitats-2026-12-13.md): 115/115 apartats i 44/44 registres de funcionalitats (25 ID_FUNCIO), +25 files de seguiment. Pendent confirmar entorn, URL completes, ROLS i ACL efectives i comparar export read-only de PROD original, DEV i PRE, sense secrets o dades personals.
- Auditar semàntica de cada endpoint i mètode PHP/JS: plantilla original, triggers UI, SQL, dependències i efectes (inclòs Moodle, SMTP, cron, importacions/exportacions), i substituir les assignacions nominals per correspondències verificades.
- Reconciliar PR simultànies amb els IDs compartits, especialment ACC-011 i FAC-044; evitar duplicats de files i no degradar proves o canvis de branca. No considerar cap DRAFT com a codi integrat.
- Provar l'aplicació real a DEV/PRE per permisos i recorregut. Verificar manifest i runtime; no confirmar completesa funcional ni PROD a partir de noms de fitxer.

**Conclusió:** totes les pàgines PHP seleccionades, rutes del cens AJAX i registres del catàleg aportat es poden rastrejar nominalment. La completesa semàntica, l'ús de rutes de BD sense codi i l'ACL efectiva continuen oberts. L'annex de BD identifica les omissions del cens basat només en fitxers.
