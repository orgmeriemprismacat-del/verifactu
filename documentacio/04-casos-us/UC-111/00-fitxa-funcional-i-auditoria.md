# UC-111 — Fitxa funcional i auditoria sobre codi real

**Data:** 09/10/2026 · **Base Git:** `main@3b50a7b5bbc08c70bb552cd4af3856e1ed1c2078`. 
**Objecte:** verificar documentalment el dret promocional futur de docent novell vinculat a JASOM, no aplicar un descompte al mateix JASOM.
**Resultat:** documentat i implementat parcialment; tests històrics disponibles; CI del tall actual en fallada; desplegament **NO VERIFICAT**. Cap acceptació final.

## Actors i permisos

- **Sol·licitant / alumne:** declara condició de docent novell en la matrícula JASOM i aporta evidència de titulació; no pot aprovar-se ni crear-se un dret.
- **Secretaria autoritzada:** consulta documentació i decideix aprovar/denegar; `codi-drive/intranet-actual/ajax/alumnes/sendMsgValidatProfessorNovell.php` comprova sessió, same-origin, CSRF, rol d'edició i requestId abans de projectar al SIF (línies 21–110, blob `98c90c8f`).
- **SIF:** verifica import/factures/cobraments/identitat i crea o reutilitza una única concessió després del commit de pagament; no confon aprovació amb pagament.
- **Treballador intern / operador:** processos d'enviament, conciliació i revisions, subjectes a configuració, identitat, evidència i controls específics. Els adaptadors externs i el desplegament no s'han acreditat.
- **Consulta intranet:** només lectura per personal amb context d'alumne i controls del handler; mai lliura token ni ciphertext al navegador.

## Precondicions, flux principal i invariants

1. Alta JASOM del participant real, amb opció docent novell i preu/fiscalitat autoritatius; identificar la inscripció legacy `inscripcions.ID`, amb fila `recent_titulat.ID_INSC`. El staging desenvolupat és `NovicePromotionEnrollmentStager::stage()` (`sif/src/Service/NovicePromotionEnrollmentStager.php`, línies 28–198, blob `e922a0f4`): obre `PENDING_VALIDATION` i **no** valida prova documental.
2. Recepció privada, verificació i retenció de document de titulació. El servei SIF `NovicePromotionEvidenceService::store()` (línies 28–146, blob `47544cff`) està implementat; la connexió a l'upload web legacy resta **NO VERIFICADA / PENDENT**.
3. Secretaria registra `recent_titulat.VALIDAT` (0 pendent, 1 aprovat, 2 denegat) via intranet; projecta al SIF amb `NovicePromotionSecretaryDecisionProjector::projectDecision()` (`sif/src/Service/NovicePromotionSecretaryDecisionProjector.php`, blob `4d560e66`). Si la persistència legacy té èxit però falla SIF, no s'ha de comunicar èxit complet: `NovicePromotionDecisionReconciler::run()` reconcilia exclusivament decisions explícites 1/2 (línies 23–137, blob `b71841b3`).
4. JASOM es factura/cobra per canal econòmic autoritzat. No equivalen a cobrament: matrícula, ordre Redsys pendent, acceptació del títol, factura merament creada ni callback duplicat.
5. Només amb aprovació `VALIDATED`, participant concordant i import real conciliat es crida `NovicePromotionGrantService::issueForOperation()` (`sif/src/Service/NovicePromotionGrantService.php`, línies 30–200+, blob `370dc6fc`). Cal factura emesa, totes les factures origen pagades i imports coherents. Una segona petició retorna dret existent; segona matrícula JASOM mateixa persona no crea dret nou.
6. `NovicePromotionCodePreparationService::prepare()` prepara codi segur després de validar el dret, amb outbox i gestió separada de lliurament; `NovicePromotionStudentSummaryService::byIdentity()` és lectura de saldo/historial, no acció financera.
7. Consum parcial, traspassos, baixes, derivats i devolució conserven la traçabilitat promocional; l'execució end-to-end de connectors de producció és **NO VERIFICADA**.

**Postcondicions correctes:** si és elegible i està íntegrament pagat, un sol dret per titular i origen segons política; saldo i historial identificables, reserva/consum sense doble càrrec; si no hi ha pagament o validació, zero dret nou. Cap emissió fictícia ni compensació comptable automàtica.

## Alternatives i excepcions obligatòries

| Escenari | Comportament exigit / contrast |
| --- | --- |
| Docent no novell o curs diferent de JASOM | No entrar al circuit UC-111; staging valida programa/origen |
| Validació pendent | Gate de pagament novell tancat; reconciliador no inventa decisió |
| Rebuig documental | Denegació motivada; cap dret novell; contracte de pagament ordinari segons regles |
| Pagament parcial, anul·lat o no conciliat | No emetre dret ni preparar codi |
| Callback duplicat / reintent de concessió | Reutilitzar dret i codi; índex d'unicitat i transacció |
| Identitat divergent, segona matrícula o dades manipulades | Fallar tancat i registrar incidència, no concedir |
| Fallada legacy→SIF | Marcar projecció pendent; reconciliar només `VALIDAT=1/2` sense canviar decisió |
| Correu fallit / evidència privada fallida | Reintent del transport/custòdia, mai segona concessió |
| Traspàs, baixa, refund JASOM | No duplicar valor; review/rectificativa, freeze i recovery quan correspongui |

## Quatre estats — tall 09/10/2026

| Superfície | ORIGINAL immutable | ACTUAL PRODUCCIÓ | DESENVOLUPAT a main/codi-drive | FINAL objectiu |
| --- | --- | --- | --- | --- |
| Alta JASOM | `original/web/ajax/enviarInscripcio.php` (blob `f68126df`) | **NO VERIFICAT** | `codi-drive/web-actual/ajax/enviarInscripcio.php` (blob `8bbb14c7`); `NovicePromotionEnrollmentStager` a SIF | Un únic entrypoint validat i prova de relació matrícula→SIF |
| Upload titulació | `original/web/ajax/enviarImatgeSocRecentTitulat.php` (blob `5719ff2b`) | **NO VERIFICAT** | Còpia `codi-drive/web-actual/` **idèntica** (mateix blob); servei privat SIF existeix però sense bridge web verificat | Upload autenticat, política de fitxers, prova de titularitat i custòdia privada/retenció |
| Validació secretaria | `original/intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php` (blob `6a1697ea`): GET/acció legacy sense controls moderns acreditats | **NO VERIFICAT** | `codi-drive/intranet-actual/ajax/alumnes/sendMsgValidatProfessorNovell.php` (blob `98c90c8f`), projector HMAC i reconciliador SIF | Endpoint d'intranet amb autorització, traça i reintents validats desplegat només després de QA |
| Cobrament i dret | Historial `inscripcions`/`recent_titulat`/`promocions`; sense ledger canònic atribuïble només a ORIGINAL | **NO VERIFICAT** | `sif/src/Service/NovicePromotionGrantService.php` i migracions 000008+, codi segur i imports conciliats | Servei econòmic únic amb evidència real i criteris fiscals acordats |
| Consulta/Modifica alumne | `original/intranet/js/alumnes-mostrar-alumne.js` (blob `4f1a8d0b`) | **NO VERIFICAT** | `codi-drive/intranet-actual/js/alumnes-mostrar-alumne-uc111.js` (blob `787605d9`), endpoint lectura `mostrarPromocioDocentNovell.php` (blob `4651709d`) i read model SIF | Integració navegador+rol+CSRF comprovada i protecció de dades |
| Traspassos/baixes/refund | Sense evidència de la mateixa traçabilitat promocional al legacy | **NO VERIFICAT** | Serveis `NovicePromotion*Review/Transfer/Refund*` presents al SIF | Connectors de canvi/baixa, aprovació i fiscalitat verificats amb proves reals |

### Pàgines, formularis i accions

- **Web / ecommerce:** matrícula JASOM `ajax/enviarInscripcio.php`, upload `ajax/enviarImatgeSocRecentTitulat.php`, bescanvi/descompte posterior compartit amb UC-020d.
- **Secretaria:** pàgina `alumnes-validar-descomptes.php`; botons Sí/No gestionats per `js/alumnes-validar-descomptes.js` (acció docent novell línies 109–125), endpoint `ajax/alumnes/sendMsgValidatProfessorNovell.php` (POST).
- **Consulta/Modifica alumne:** mòdul JS específic `js/alumnes-mostrar-alumne-uc111.js` (funcions `renderRight`, `loadPromotion`, línies 68–159) → `ajax/alumnes/mostrarPromocioDocentNovell.php` (POST+CSRF) → `NovicePromotionStudentSummaryService::byIdentity()`.
- **API interna:** `sif/public/api/novice-promotion/manage.php` POST HMAC, rols `manage_roles`, acció `project_decision`, `request_id`, amb lectura legacy i projecció SIF (línies 17–92).
- **Operació:** `sif/scripts/reconcile-novice-decisions.php` només `SIF_ENV=test` i `sif_test*` al tall revisat; `sif/scripts/preflight-novice-promotion.php` és read-only.

## Dades, regles i dependències

- Legacy: `inscripcions`, `recent_titulat`, `promocions`. Cap còpia és prova de la versió desplegada.
- SIF: `commercial_operation`, `commercial_operation_party`, `discount_validation`, `discount_evidence`, `commercial_entitlement`, `commercial_entitlement_event`, `novice_promotion_grant`, `novice_promotion_code_outbox`, `novice_promotion_application`, `novice_promotion_derived_balance`, `novice_promotion_application_transfer`, `factura`, `fact_rels`, `payment_transaction`, `payment_allocation`.
- Migracions UC-111 presents, incloent `2026_09_22_000008_add_novice_promotion_grant.sql`, `2026_09_30_000031_harden_novice_evidence_storage.sql`. **Aplicació a PROD no verificada.**
- UC compartides: cobrament/facturació, Redsys, UC-020d (descompte al destí), Consulta/Modifica alumne (UC-042), canvis de curs i baixes. Reutilitzar components, no duplicar-los.

**Decisions expressament obertes:** justificants legacy, clau/transport privat, política fiscal de dret versus crèdit, lligam dels connectors operatius i validació del desplegament. Vegeu [GAPs](03-proves-evidencies-i-bloquejos.md).

## Actualització 15/10/2026 — saldo nominatiu sense codi obligatori

Decisió funcional registrada a `DEC-USOC-JASOM-SALDOS-2026-10-15-01`:

- l'aprovació de secretaria no crea saldo disponible;
- el saldo promocional es concedeix només després que JASOM estigui íntegrament
  cobrat i conciliat;
- una concessió única manté import original, disponible i caducitat;
- el saldo es pot consumir parcialment en compres futures;
- el codi promocional deixa de ser requisit d'UX: el titular autenticat pot reservar
  el seu únic dret promocional per identitat;
- el camí de codi es conserva temporalment per compatibilitat, però el consum per
  titular no exigeix `DELIVERY_STATUS=SENT`;
- `StudentBalanceSummaryService` prepara la lectura conjunta de saldo monetari
  i promocional, conservant-ne el desglossament i sense exposar UUID/NIF.

La validació de secretaria candidata substitueix el writer legacy amb SMTP per
`LegacyNoviceDecisionWriter`, i el SIF registra els checkpoints
`REQUESTED -> LEGACY_COMMITTED -> SIF_PROJECTED` abans de retornar èxit.
Les notificacions continuen desacoblades; cap correu prematur forma part del commit
de la decisió.
