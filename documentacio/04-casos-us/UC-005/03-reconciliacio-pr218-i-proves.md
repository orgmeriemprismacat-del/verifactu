# UC-005 · Reconciliació PR #218, proves i portes d'integració

> **Actualització posterior al tall original (09/10/2026):** la PR [#329](https://github.com/orgmeriemprismacat-del/verifactu/pull/329) s'ha fusionat a `main` (merge `10c2e42ec0089e4acffe1a8b24fa1a18a5ccbd09`). Els guards purs `FiscalRectificationTypeCompatibility`, `FiscalCorrectionSourceGuard` i `FiscalCorrectionSourceFingerprint` i els seus tests ja existeixen a `sif/`. **No estan cablejats** al classificador UC-074, al resolver transaccional ni al worker AEAT. Runner unitari amb fitxers byte-idèntics: **19/19 PASS local** (PHP 8.4.24); CI GitHub **NO VERIFICADA** (`failure`, `steps=[]`), MySQL/E2E/PRE i producció NO VERIFICATS. El contingut històric de sota descriu el tall anterior de `main`, no un estat de producció posterior. Evidència: [lot fiscal 1](04-lot-guards-fiscals-2026-10-09.md).


**Base fixa d'aquest lot:** main@21aca531d32c93044fe031e9efe6ccf58bcc6b9e.  
**Origen candidat:** PR #218, audit/uc-005-gaps-2026-10-08@e6d16eb4383e01e738e0bd1897eab4c500f4e022.  
**Data:** 2026-10-09.  
**Objectiu d'aquest PR petit:** registrar font de veritat i desbloquejar extracció selectiva sense tocar codi compartit concurrent.

## 1. PR preexistents i integració: evidència

| PR | Situació GitHub contrastada | Decisió |
|---|---|---|
| #131 UC-005 inicial | merged=true; paquet core + UI + proves històriques | NO replicar ni modificar històric |
| #189 àlies rectificativa | merged=true; 4 fitxers | NO cherry-pick, ja integrada |
| #191 relacions UI /alumnes/factura/ | merged=true; navegació original↔R i JS preview/confirm | Reutilitzar amb UC-007 |
| #218 gaps tècnics + UC-074 + docs | open; mergeable=false; 84 fitxers, base antiga | NO fusionar en bloc; extreure lots netament |

El compare de #218→main a l'inici d'aquesta auditoria va donar ahead_by=323 / behind_by=193 i merge base 8beb42d9582febcaacebf6aea1b50a69f8478c92. main ha continuat avançant posteriorment: la branca documental d'aquest lot neix a 21aca531d32c. Els comptadors de divergència són una fotografia de l'hora de consulta, NO una propietat permanent.

## 2. Matriu d'extracció i destinació (sense copiar a cegues)

| Lot i fitxer(s) candidat(s) PR #218 | Àmbit / consumidors | Decisió de reorganització | Gate |
|---|---|---|---|
| L1 FiscalCorrectionClassifier.php, FiscalCorrectionSourceGuard.php, FiscalCorrectionSourceFingerprint.php, FiscalRectificationTypeCompatibility.php, InternalFiscalCorrectionScopeResolver.php | sif/src/Service; UC-074 + UC-005 | mantenir a sif/ després de portar únicament canvis compatibles | proves unitàries + integració MySQL d'aprovació, entorn, policy i compatibilitat |
| L1 FiscalCorrectionDecisionResolver.php, FiscalCorrectionDecisionRepository.php, InvoiceReadRepository.php, RectificationCommandService.php, PayloadBuilder.php | sif/src i Repository compartits; UC-001/004/005/007/074 | diff semàntic entre MAIN i #218, aplicar només guards i tests necessaris | no trencar idempotència, PDF, altres UC, ni acceptar signatures noves incompletes |
| L2 classify-correction.php, rectify.php, query.php i config/sif.php | sif/public/api i configuració | conservar a sif/, revisar contractes HMAC, flags, rol d'aprovació separat, anti-replay i paths | proves HTTP negatives/positives, sense secrets |
| L3 RectificationSourceAeatSendGuard.php, FiscalQueueProcessor.php | sif/ worker AEAT, UC-009 | extreure en PR separada una vegada L1 integrat | originals ACCEPTED/ACCEPTED_WITH_ERRORS, divergent, REJECTED, stale i REVIEW |
| L4 VerifactuFiscalDocumentRenderer.php, XmlRenderer.php, QrRenderer.php, run-document-worker.php | sif/ workers i storage, UC-055/080 | integrar només després de l'auditoria de factories i workers existents; no duplicar | E2E PDF, XML fiscal, QR nivell M, SHA, storage privat, reintents |
| L5 sifRectificarFactura.php, sifClassificarCorreccioFiscal.php, SifRectificationInput.php, preflight-uc005-rectification.php | codi-drive/intranet-actual | NO modificar codi-drive; candidats selectius a intranet/ i intranet/ajax/alumnes/ | sessió, rols, CSRF, HMAC, mateixa ruta real, dependències UC-001/007 |
| L5 alumnes-factura.php, js/alumnes-factura.js | pàgina compartida UC-001/007, consulta i modals | NO traslladar fitxer sencer; verificar consumidor nou per apartat i eliminació de doble handler | prova pàgina real, JS, modal, versions, regressions UC-007 |
| L6 workflows i scripts preflight/verify-uc005-preproduction.php | .github/workflows, sif/scripts | rebase SEMÀNTIC sobre CI vigent; no copiar workflow que depengui de paths històrics | PHP CLI, MySQL8, runner i evidència per SHA |
| Docs #218 a documentacio/06-fitxes-funcionals/ i documentacio/07-uml-integrat/ | històric reubicat a documentacio-pendent-validacio/ a MAIN | NO recrear aquestes rutes com a veritat canònica; consolidar a documentacio/04-casos-us/UC-005/ | diagrames/mètodes/traçabilitat contrastats |
| Original/ qualsevol versió | memòria immutable | NO modificar, NO copiar completa | política original-immutability |
| intranet/SifInternalApiClient.php, SifAuthenticatedActor.php, SifLegacyInvoiceMutationGuard.php | compartits UC-001/002/005/007 | JA INTEGRATS: reutilitzar | contract tests UC-001 i UX/HTTP UC-005 |
| web/, intranet-alumne/, intranet-tutor/ | canals indirectes de consulta | cap fitxer a moure en aquest lot | només si es prova un consumidor necessari i s'assigna UC propietària |

**Bloqueig de la PR #218:** l'actualització global de codi-drive + ubicacions documentals antigues pot revertir o duplicar la reorganització; l'extracció s'ha de fer per patch selectiu en branques netes i amb relectura de MAIN just abans de cada canvi funcional.

## 3. Controls estàtics executats EN AQUEST TALL (no PHP)

Contrast amb lectura GitHub directa de blobs fixats a MAIN@21aca531 i PR218@e6d16eb.

| # | Control de font de codi | Resultat |
|---|---|---|
| S01 | original/ajax/anularFactura llegeix paràmetre GET | PASS |
| S02 | InvoiceService té transacció amb beforeCommit | PASS |
| S03 | RectificationRepository crea relació i marca original RECTIFIED | PASS |
| S04 | RectificationCommandService compara expectedFingerprint | PASS |
| S05 | API rectify.php limita a POST | PASS |
| S06 | guard i API requereixen classificació UC-074 | PASS |
| S07 | resolver MAIN encara no usa source_fingerprint | PASS (gap confirmat) |
| S08 | resolver PR218 sí fa servir source_fingerprint | PASS |
| S09 | PR218 té FiscalCorrectionClassifier.approveRectification() | PASS |
| S10 | PR218 té RectificationSourceAeatSendGuard.assertSendable() | PASS |
| S11 | proxy intranet candidat crida assertCsrf() | PASS |
| S12 | runner UC-005 enumera prova multiprocés de concurrència | PASS (presència, NO execució) |
| S13 | intranet/SifInternalApiClient.php i còpia codi-drive tenen el mateix blob SHA | PASS |

**Total real d'aquesta auditoria:** 13/13 comprovacions estàtiques sobre fitxers; 0 proves PHP executades; 0 MySQL; 0 peticions HTTP; 0 E2E; 0 desplegaments. Els PASS signifiquen que una asserció de text o SHA coincideix, no que el software funcioni.

SHA de fonts principals:
- InvoiceService MAIN 4aeade7dd04290d1cb8fd815e40679f7f05cb52d
- RectificationRepository MAIN cfde6630d028dbc3f78f826f9f94f1198c04ab39
- DecisionResolver MAIN 8aefb545e08f97e9ee0b82700abe2d17cd2c563d
- DecisionResolver PR218 fe20c2f90565b036e433e9f9ed54ce96cc13af32
- FiscalCorrectionClassifier PR218 361a5c17df62575ea628edc23cb969613bdddd01
- RectificationSourceAeatSendGuard PR218 99f072d244a9c0ecc4c733ccdeb85039a2ddcd75
- SifInternalApiClient MAIN i codi-drive 56ce9a61d20d6f667bad7fd7fc286db792379cc4

## 4. CI actual: afirmacions que es poden fer

- GitHub Actions del commit PR218@e6d16eb informen **conclusion=failure**, incloent workflow "UC-005 rectification checks" i workflows transversals; per tant el SHA final de la PR **NO té CI verda**.
- En el job 113419594696 del run 37808688117 es retorna **steps=[]**. L'intent de recuperar log ha respost 404 BlobNotFound. **No hi ha evidència suficient per atribuir la fallada a codi, credencials o infraestructura**.
- El resultat històric PR #131 de 34/34 i l'evidència prèvia declarada de concurrència no s'atribueixen a aquesta versió final.
- Sense logs no s'ha d'etiquetar el job com a "PHP tests failed", ni com a "infra failure confirmed"; mantenir "CI FAILED, causa NO VERIFICADA".

### Reproducció exigida de CI i PHP

1. Crear PR funcional petita des de main del moment, evitar imports de 84 fitxers.
2. php -l en els fitxers PHP alterats i test syntax de documentació/contracts.
3. MySQL 8 controlat: crear esquema net amb migracions i executar php sif/tests/run-uc005-tests.php amb DSN/usuari de prova.
4. Registrar versions PHP/MySQL, SHA del commit, valors de flags sense secrets, data, sortida completa PASS/FAIL i codi de sortida.
5. Execució multiprocés obligatòria, reús idempotent, conflicte de payload, rollback de callback terminal.
6. CI GitHub sobre el head exacte; si fallada sense steps/logs, registrar incident CI i usar proves locals amb distinció explícita, mai substituir E2E.
7. Portar guard UC-074/source AEAT només quan tests i regressions UC-001/004/007/009 siguin verificables.
8. PRE/TEST real: aprovació UC-074 → preview/confirm UC-005 → nova R + relació → AEAT ACCEPTED o equivalent evidenciat → PDF/XML/QR READY amb SHA i accés privat.

## 5. Matriu de casos negatius i criteris NO-GO

| Cas | Resultat obligatori | Evidència pendent |
|---|---|---|
| UC-074 sense event o NO APPROVED | rebutjar sense factura R | prova HTTP/BD |
| fingerprint de correcció alterat | conflicte sense mutació | unit + MySQL |
| source_fingerprint o policy_version obsolets | bloquejar preview/confirm | PR L1 + test |
| UC-074 d'un altre entorn/factura | bloquejar encara que correction sigui igual | PR L1 + MySQL |
| original REJECTED/no valid fiscal | no enviar AEAT; REVIEW auditable | PR L3 + worker real |
| F2/F3, R sobre R, R5 sense política acreditada | fail-closed UC-005 | PR L1 + test |
| múltiples desglossaments/recàrrec/ISP | no acceptar per mapper simple | casos fiscals aprovats |
| total zero, import >2 decimals, canvi de receptor en DIFERENCIES | bloquejar fins criteri validat | unit + fiscal |
| doble clic o dos workers simultanis | una sola R, mateix UUID i traça | test multiprocés MySQL |
| codi legacy GET anul·lació | cap bypass fiscal quan SIF activat | end-to-end intranet |
| UI flag disabled / rol no autoritzat / CSRF absent | no mostrar/emetre, 403/disabled | navegador/API |
| dades personals en fact_rels | visibilitat alumne/empresa coherent | prova de permisos per objecte |
| document worker sense storage/certificat/QR real | no reportar READY ni GO | test infra/documents |
| CI sense runner real | no declarar PROVAT ni VERIFICAT | reexecució/línies logs |

## 6. Condicions de lliurament i fusió

**Merge segur immediat:** únicament aquest paquet documental, si no entra en conflicte amb una altra UC i els enllaços/UML són coherents. És un lot independent de runtime, sense activació de flags, SQL ni desplegament.

**Merge funcional:** NOMÉS després d'analitzar diff MAIN vs #218 peça a peça, confirmar API/BD, proves PHP/MySQL efectives i CI. Si el mateix fitxer està en una PR activa UC-001/004/007/009, no aplicar patch concurrent fins contrastar el seu head i propietat del component.

**Acceptació final UC-005:** implementació i documentació vigents, diagrames traçats a codi, tests/CI/BD, proves reals preproducció AEAT/document, permisos objecte i constància de release. Fins aleshores **NO-GO productiu**.
