# Pla transversal: devolució econòmica ≠ rectificació fiscal · modalitats S/I

> **Port selectiu històric (11/10/2026).** Aquest document prové de la PR #496 i reflecteix el seu tall d'auditoria. No certifica la classificació legal dels casos ni les proves, migracions o desplegament actuals; les matrius i decisions més recents de `main` prevalen en cas de divergència.


**Tall:** 10/10/2026 · repositori `orgmeriemprismacat-del/verifactu`.  
**Objectiu:** convertir els buits descoberts en contractes de negoci, proves i decisions documentals per UC-002/005/006/012/013/016/020/024/026/027/028/029/071/072/073/074/075/076/089/090/093/094/095/103/104/105/108/109/111/118/119/127 i variants.  
**Estat:** especificació i auditoria de peces contrastades; **NO equival a implementació end-to-end ni a validació de l'entitat/AEAT**. Doc complementari del [cribratge de 142 UC](matriu-transversal-142-uc-impacte-fiscal-2026-10-10.md).

## 1. Tres eixos independents (no usar-los com a sinònims)

1. **Dret a la contraprestació/prestació (causa jurídica i comercial):** què es deu, què s'ha prestat, què ha quedat sense efecte i quin és el preu final vàlid.
2. **Factura i registre fiscal:** document immutable ja emès, receptor, emissor, desglossament, tipus F1/R1/R3/R4, línies, data d'operació, proves AEAT. La seva rectificació respon a causes del RD 1619/2012 art. 15 i, si escau, art. 80 LIVA.
3. **Tresoreria, saldos i pagaments:** cobrament efectiu, devolució bancària/Redsys, càrrec duplicat, saldo, deute i compensació; s'ha de justificar amb `payment_transaction`, `payment_allocation`, moviment per inscripció i evidència externa. **Una devolució no crea automàticament una R. Una R no crea automàticament un REFUND.**

Cap decisor no ha de deduir la decisió fiscal de `REFUND > 0`, `PAGAT=0`, estat acadèmic `BAIXA`, balanç positiu ni de la sola paraula «impagament». Separar també **anul·lació registral AEAT** i **subsanació tècnica**, que no són simples R per import.

## 2. Matriu de situacions reals de PrisMa i proves esperades

*Les classificacions fiscals són **candidates a verificar per fiscalista** segons la naturalesa real de l'operació; no són codis R automàtics.*

| Escenari | Economia/cobraments | Factura/rectificació fiscal | UC i prova específica |
|---|---|---|---|
| Reserva no facturada i curs cancel·lat | Cancel·lar reserva; tornar bestreta si realment rebuda | Si mai no s'ha emès factura fiscal i no existeix altra obligació, cap R; comprovar si hi ha factura d'avançament | 106/107/115/127; 0 registres R artificials |
| Factura anticipada, **mai cobrada**, servei cancel·lat | Refund=0 i deute extingit | Rectificació de l'operació facturada si queda sense efecte, encara que no hi hagi diners a tornar | 004/027/072; no confondre net_paid=0 amb NO_FISCAL_EFFECT |
| Factura emesa i servei íntegre prestat, alumne deixa de pagar | Deute, reclamació i possible incobrable | NO R3 automàtica; condicions legals específiques art. 80.Cuatro i règim fiscal de la prestació | 012/024/095/096; denegar R3 sense expedient |
| Factura emesa 120 €, pagada, preu definitiu passa a 100 € | Tornar 20 € o crear saldo segons elecció i obligació | R per disminució: I −20 € o S 100 € **final**, subjecte a desglossament original | 005/006/020/073/090/094; coherència `final - original=-20` |
| Factura emesa 120 €, pagada 120 €, devolució per **càrrec duplicat de 120 €** | Refund de l'excés, referenciat al cobrament duplicat | Cap R si prestació i factura de 120 € continuen correctes | 002/003/006/051/104; 1 factura, 2 càrrecs, 1 refund |
| Factura emesa i es retorna **tot el preu perquè el servei no es presta** | Refund total si pagat; si no pagat, cancel·lació del pendent | Rectificació de l'operació, normalment I negatiu o S amb final 0, segons causa; no és anul·lació registral automàtica | 027/028/072/127; invoice vs cash independent |
| Curs començat, devolució només d'una part | Refund o saldo parcial | Determinar part de servei realment facturada/prestada; R només per la reducció final justificada | 026/027/072; evitar refund==base rectificada si no coincideix |
| Baixa amb **quota/retenció de gestió** | Tornar part i retenir part | Determinar si la quantitat retinguda remunera una prestació real; conservar/rectificar línies adequadament, no base=refund | 027/072/073/094; desglossament per conceptes |
| Alumne passa curs A→B, mateix import | Reassignació del cobrament | Si la prestació facturada canvia jurídicament, cal decisió sobre correcció/noves factures encara amb delta 0 | 026/071/089; no concloure «cap R» per zero euros |
| Alumne passa A→B amb suplement | Reassignació de fons i cobrament d'excés | Determinar rectificació d'A i emissió de B segons operacions reals; no limitar-se a una R pel delta | 026/071/094; evitar facturar doble |
| Alumne passa A→B amb devolució | Retorn de diferència o saldo | Tractament fiscal d'A/B independent del moviment de diners | 026/071/028; dos ledgers coherent |
| Descompte obtingut **abans** de la factura | Cap refund per descompte de preu ja congelat | F1 inicial pel preu validat | 020/020a–d/111/112/116; freeze correcte |
| Descompte aprovat **després** d'emetre | Refund, saldo o crèdit posterior | Si realment redueix preu anterior, R per diferència o S final; no reescriure `factura` | 020/073/090/110/111/117; causa i import |
| Sobrepagament o repartiment erroni entre inscrits | Compensació, reassignació o refund de cobraments | Cap R si cap factura/composició/receptor/preu canvia | 006/016/021/104/105; atribució ledger per `ID_INSC` |
| Factura de grup, un participant cancel·la | Determinar part individual i retorn/compensació | Cal congelar línia i atribució exacta del participant abans de rectificar; prohibir R sobre tot el grup per un sol alumne | 016/016a/016b/088/091/118; multi-line/parts |
| Pack: se suprimeix una formació després de facturar | Refund/saldo segons política | Desglossar canvi per components, possible rectificació parcial i canvi de base/servei | 015/027/122/127; variants multiconcepte |
| USOC: paguen alumne i entitat | Poden existir dos pagadors/moviments | **Dues factures/emissors/destinataris** si són dues operacions facturades; una R per cada factura afectada, no una R global d'una inscripció | 013/019a/019b/027/072; 2 roots i atribució |
| Regal/codi bescanvi, caducitat, anul·lació | Refund o dret futur segons condicions | Determinar moment d'operació facturable i eventual rectificació, no deduir fiscalitat de bescanvi | 017/018/018a/119; origen i receptor |
| Factura emesa amb receptor equivocat | No és necessària una sortida bancària per si sola | Correcció fiscal R4/procediment pertinent; no editar document emès | 041/070/087/093; dades i NIF origen |
| Rectificar concepte sense canviar import | 0 € de refund | Revisió jurídica de correcció de requisits; possible R4 amb S i import final; el builder actual rebutja quantitat zero en I | 005/089/093/120; `S` amb total final inalterat |
| Rectificar una R anterior errònia | Delta econòmic només si canvia el dret | AEAT preveu exemples R4 sobre R (S/I); bloqueig actual a `FiscalRectificationTypeCompatibility` fins política segura | 005/074; cadena de R, sense cicles |
| Dues rectificacions successives d'una mateixa F1 | 0/1/varis moviments segons casos | Evitar que S i I barrejades produeixin import acumulat incorrecte o R duplicades | 005/007/074; construir **estat fiscal efectiu** a partir de la cadena |
| AEAT rebutja registre d'alta | Cap refund per rebuig tècnic | Subsanació segons estat real, no emissió d'una R comercial per defecte | 009/030/031/075/076/077; zero R indegudes |
| Factura històrica NO_VERIFACTU | Economia legacy separada | No simular una alta VERIFACTU antiga ni rectificació automàtica UC-005 sense política migratòria | 011/082/097; prova d'origen |
| Formació exempta d'IVA, reducció preu | Refund/credit independent | Rectificativa fiscal **també pot ser necessària**, amb exempció adequada, base amb signe final/diferencial i quota 0; no inventar IVA 21 % | 005/006/027/072; `EXEMPT/E1` segons causa aprovada |
| Compra de botiga SL vs formació associació | Moviments entre subjectes separats | Emissor/règim/identificador fiscal autoritatiu, no barrejar en una R ni copiar exempció | 097/098; custòdia multiemissor |

### Nota sobre impostos i exempcions

Que un curs estigui fiscalment exempt **no elimina** l'obligació de rectificar una factura quan el document/contraprestació canvia en un dels supòsits previstos, però sí canvia completament el desglossament. Una R3 de crèdit incobrable és una figura d'**IVA repercutit** amb requisits estrictes: l'estat de morositat de l'alumnat **no autoritza** per si mateix aquesta via.

## 3. Contracte tècnic de rectificativa S vs I

Per cada document fiscal d'origen, persistir snapshot d'emissor/receptor, data operació, línies i desglossaments, causa legal, referència explícita, estat AEAT, decisions versionades i imports en **cèntims**.

| Mode | Representació del payload | Invariant econòmic-fiscal |
|---|---|---|
| `SUBSTITUCIO` → `S` | `corrected_final_base`, `corrected_final_vat`, `corrected_final_total` més `original_*_amounts` | (delta = final - estat\_efectiu\_previ). En el registre AEAT S/opció 1 es trameten **imports finals**, no el delta |
| `DIFERENCIES` → `I` | `delta_base`, `delta_vat`, `delta_total` signats | (final = estat\_efectiu\_previ + delta). **No** omplir `ImporteRectificacion` |
| No rectificació | Decisió immutable `NO_FISCAL_EFFECT` amb causa i proves, sense `invoice_type` R | Prohibir passar una classificació `RECTIFICATION` com si fos prova de no-impacte |

**P0:** contracte públic actual `amount` és ambigu (pot ser total final o delta) i `ManualRectificationPayloadBuilder` crea **una sola línia**, encara que la factura inicial sigui multiconcepte. No copiar el valor d'un pagament, refund ni saldo a aquest camp sense un classificador fiscal explícit.

**No declarar suport per S/opció 2** (una F1 negativa i una R substitutiva) mentre l'orquestrador no emeti **dos documents i registres coherents**, amb numeració, cadena, efectes, idempotència i auditoria. Fer servir únicament S/opció 1 o I sota prova.

**P0 de cadena:** si una factura ja té R, calcular l'**estat fiscal efectiu** de tota la família: imports originals, R per diferències, substitucions i eventual R sobre R. El fet que la fila `factura` original tingui `ESTAT_FACTURA=RECTIFIED` no dona per sí sol l'import fiscal vigent. No sumar imports finals de S com si fossin moviments I.

## 4. Mòduls contrastats i buits concrets

| Mòdul actual | Protecció existent | Buit |
|---|---|---|
| `ManualRefundService` + `ManualRefundPayloadBuilder` | `REFUND` vinculat a factura, moviment i possible ledger | No decideixen si base/receptor/concepte facturat ha canviat: **cap R automàtica** i tampoc obligació fiscal orquestrada en aquest servei |
| `EnrollmentCancellationDecisionValidator` | Decisions econòmiques i fiscals separades; no permet `REFUND` fins confirmar retorn extern | Les opcions de resolució fiscal són massa genèriques per a les casuístiques de baixes, serveis parcials o import retingut |
| `EnrollmentCancellationExecutionService::assertFiscalEvidence` | Per `RECTIFICATION_COMPLETED` comprova la relació R→original; per `NO_FISCAL_EFFECT` comprova esdeveniment UC-074 de la mateixa factura | **P0:** no comprova base final, motiu/relació amb la baixa, ni que el changeset realment decideixi `NO_FISCAL_EFFECT` |
| `FiscalCorrectionClassifier` (PR #500) | Decideix/guarda explícitament `RECTIFICATION`, `invoice_type`, `rectification_mode` i source fingerprint | No implementa una decisió `NO_FISCAL_EFFECT` pròpia; no fer servir l'event de R com a comprovant de no efecte |
| `ManualRectificationPayloadBuilder` | S/I, import original de S, identitat original, motiu i IVA | **P0:** un camp `amount` per tots dos modes; sense validador final/delta, 1 línia, data operació no propagada |
| `FiscalSnapshotFactory` + `Aeat/FiscalMapper` | Una font immutable i mapping AEAT amb camps S/I | El mapper no pot deduir si l'import introduït representa `final` o `delta`; `FechaOperacion` només si el payload el porta |
| `FiscalRectificationTypeCompatibility` | Bloqueig de R5 i R d'origen desconegut | Bloc general R→R actual incompatible amb exemples AEAT; cal política concreta sense obrir bypass |
| `CourseChangeCommandService` | `RECTIFY_*` passa a `PENDING_UC074` | Orquestració econòmica i fiscal de l'operació completa A→B encara no tancada; una diferència de preu no és necessàriament el tractament fiscal complet |
| `EnrollmentCancellationSnapshotService` | Distingir roots, R, deute i fons per inscripció; restringir atribució compartida | No ofereix una valoració fiscal acumulada de totes les R/S/I per l'operació, ni cobertura multireceptor USOC com un sol tràmit |

## 5. Contracte FINAL de l'orquestrador proposat

```text
Canvi de negoci / baixa / descompte / incidència / refund
   ↓
Captura immutable d'operació, contracte, emissor i factures existents
   ↓
Calcula EFECTE EN CONTRAPRESTACIÓ (independent del flux bancari)
   ↓
UC-074 classifica acció fiscal:
   · NO_FISCAL_EFFECT (amb evidència i fingerprint sota lock)
   · ISSUE_F1 (si operació real nova)
   · RECTIFICATION (R1/R3/R4, S/I, causa, original, imports)
   · CANCELLATION_RECORD o SUBSANATION (quan legalment escau)
   · REVIEW_REQUIRED
   ↓
Valida línies, impostos, dates, destinatari, import fiscal vigent
   ↓
Emissió / registre fiscal idempotents (si correspon)
   ↓
En paral·lel lògic, resolució econòmica:
   · REFUND confirmat i registrat (sense duplicats)
   · saldo/crèdit/compensació
   · cobrament o deute
   · sense moviment
   ↓
Reconciliació conjunta per operació + prova documental
   ↓
Fase acadèmica/comunicacions només quan les portes requerides
estiguin resoltes o consti un estat de revisió manual aprovat
```

No executar moviment extern de Redsys, Moodle ni AEAT dins d'una transacció SQL com si fos reversible. Usar esdeveniment durador, outbox, retries/idempotència i conciliació; no considerar `POST` reeixit sinònim de devolució bancària real o alta AEAT acceptada.

## 6. P0 / P1 i criteri de tancament

**P0 (abans d'activar UC-005 / UC-027 / UC-072):**

1. Denegar una decisió `NO_FISCAL_EFFECT` quan l'esdeveniment UC-074 real contingui `decision=RECTIFICATION`. Preparat a PR separada d'UC-027, sense editar #500.
2. Productor legítim de `NO_FISCAL_EFFECT` (motius, evidència del servei/preu immutable, fingerprint original validat al moment d'executar, entorn i actor), i tests per causa.
3. En `RECTIFICATION_COMPLETED`, demostrar **equivalència material**: R vinculada, causa de la baixa, receptor/emissor, import i desglose correctes, estats i referències; no només FK. Proves de «R existent però no resol la baixa» amb resposta 409.
4. Contracte monetari explícit `S-final` vs `I-delta` en UC-074/UC-005, amb vectors AEAT, data d'operació original i materialització immutable.
5. Multilínia/multitipus/participants (pack, grup, USOC) i cadena de rectificatives; qualsevol ambigüitat a `REVIEW_REQUIRED` en lloc d'una R pel total global.
6. Reconciliació entre `payment_transaction`, `payment_allocation`, `enrollment_fund_movement`, factura + R, amb correlació d'operació i proves de retries.

**P1:** gestió de factura prèvia no cobrada, compensacions entre cursos/emissors, descomptes posteriors, R4 descriptiva sense delta, R-sobre-R i documents notificats. Matriu de tots els vectors amb prova unitaria/integració MySQL controlada/E2E/AEAT i pàgina + apartat de cada UC.

## 7. Ordre de fusió sense duplicar feina

- **PR #500**: productor UC-074 estricte; no reproduir els seus canvis d'endpoint/lock.
- **PR #502**: guard worker, apilada sobre #500.
- **PR #503**: adaptador intranet, flag OFF.
- **PR #510**: exclou R2/R5 a emissió.
- **PR #496**: auditora fiscal documental i vectors S/I.
- **Nou lot UC-027**: tancar el bypass `NO_FISCAL_EFFECT` de la baixa abans de qualsevol activació; el classificador NO_FISCAL_EFFECT encara s'ha de construir.

Les bases de dades `sif_dev/sif_test/sif_pre/factures`, `intra_dev/intra_pre/intranet_prisma` i `web_dev/web_pre/gestio` no s'han consultat. Cap fitxer `codi-drive`/`original` ha estat mogut sense proves d'equivalència.

## Fonts

- RD 1619/2012, art. 15: https://www.boe.es/eli/es/rd/2012/11/30/1619/con
- FAQ AEAT procediments facturació: https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/procedimientos-facturacion.html
- AEAT manual IVA 2026, modificació base: https://sede.agenciatributaria.gob.es/Sede/ayuda/manuales-videos-folletos/manuales-practicos/manual-iva-2026/capitulo-04-sujetos-pasivos-repercusion-impositivo/importe-sobre-que-se-aplica-bi/entregas-bienes-prestaciones-servicios/modificacion-base-imponible.html

**Prohibició de falsa conformitat:** aquests escenaris són criteris d'acceptació pendents, no proves executades, ni validació del tractament fiscal concret de cap client.
