# UC-088 — Reconciliació d'abast després d'aclariments funcionals (16/10/2026)

> **DECISIÓ FUNCIONAL VIGENT DE 20/10/2026 — [DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01](../../../00-control/01-governanca/DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01.md):** un mateix `IDPAG` pot incloure diverses compres, però **cada pas de pagament** correspon a **un únic receptor fiscal** informat a la pantalla acordada de facturació. **Receptors diferents ⇒ pagaments separats/fraccionats per receptor**, cadascun amb identitat Redsys/UUID_PAYMENT pròpia; conservar el mateix vincle comercial `IDPAG` quan el model ho permet. **SUPERADA PARCIALMENT** la fila històrica «dos receptors, un CHARGE» i totes les frases de més avall que la repetien. No cal una revisió manual del personal; és el checkout qui recull les dades de facturació. El nombre de factures per pagament encara depèn de cobertura i legalitat, i no pot barrejar receptors. El codi fiscal existent **no ha estat declarat integrat** per aquest acord i resta **PENDENT VALIDACIÓ FISCAL**. Decisió aprovada per la responsable, documentada a PR #961, pendent de merge.

> **ACTUALITZACIÓ DE PROPIETAT I NO-SOLAPAMENT (20/10/2026 · VIGENT):** la PR #1144 ha quedat **TANCADA SENSE MERGE** perquè #1099@30fb112ae7b93ad27c3da09e822980688d232770 ja és propietària de `sif/src/Service/SharedSingleRecipientWorkerBoundary.php`. El blob propietari `441af643f3fb78c0615cee60d1497c89588fa754` NO és idèntic al blob més restrictiu `4ad5a0d5d8c81117d559cb15e72971ac31a4100f` de la PR arxivada. No s'ha traslladat aquest guard de forma competidora, perquè #1099 conserva explícitament un tractament GRUP històric diferent de PACK. **Prova reproduïda sobre el blob exacte #1099, PHP8.4.24:** `items:null` i `items[*].inscription:null` són acceptats; `items:string` retorna 422; un `billing` injectat a PACK retorna 409; el mateix camp a GRUP és acceptat intencionadament segons el contracte històric pendent de contrast. El defecte de nul·litat, fitxer, escenaris i dependència s'han registrat al [comentari del front propietari #1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099#issuecomment-6286328281). Els **195 PASS** del guard independent #1144 són únicament sobre aquell blob arxivat, **NO** sobre #1099. `#932`/`#961` continuen **DRAFT**, el multireceptor N factures noves/1 CHARGE no és executable i la decisió de com confirmar el receptor per matrícula segueix **PENDENT DE DECISIÓ**, amb **PENDENT VALIDACIÓ FISCAL** per als supòsits. **SUPERADA PARCIALMENT** qualsevol indicació anterior que #1144 pogués promocionar-se directament. Cap merge, flags, DDL, FTP ni desplegament.


> **REVALIDACIÓ SELECTIVA 20/10/2026 — VIGENT.** Base actual de consolidació `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. #1099@30fb112ae7b93ad27c3da09e822980688d232770 conserva en BRANCA els deltes de #1164/#1174 (sense executor N F1/1 CHARGE), i #1144@e4cd5e1ddaf5e1ee527af46a0b01ef894c3ee23f porta la defensa addicional del worker. Aquest dossier no pressuposa integrada una PR oberta, ni una classificació fiscal no aprovada. Els estats de #838, #862, #962 i altres PR ja integrades s'han de consultar sobre el SHA actual; els baselines antics d'aquest dossier són HISTÒRIC / SUPERATS PARCIALMENT pel tall present. DEC-UC088 permet un sol CHARGE amb N factures legítimes però la captura/confirmació per matrícula és **PENDENT DECISIÓ DE PRODUCTE** i el tractament fiscal **PENDENT VALIDACIÓ FISCAL**. No reactivar amics (#948 aparcada), ni venda de llibres (històrica). Reconciliació de documentació/tests, NO execució d'E2E, MySQL, Redsys, AEAT, PDF/QR, SMTP o hosting. Sense merge, DDL, FTP ni flags.


> **ADDENDA VIGENT — revalidació 19/10/2026 sobre `main@2e896a69ed75921cf65d157b1264f8590341eec5`.** Aquesta fitxa és un antecedent versionat: qualsevol afirmació inferior que digui «només a #838», «#862 no integrat» o «#962 només en branca» queda **SUPERADA PARCIALMENT** per les integracions ja verificades a main: #806 (planner PACK), #838 (WEB.fact_rels), #835 (curs), #862 (notificació GRUP) i #962 (guard del worker i projecció de múltiples documents). Les decisions de negoci UC-088/UC-098 ja consten al registre canònic de main per #1065; **no es restaura el registre antic de #961**. El front integrador **#1099@cc51988576d526605fc10dde8fe0c9c515742c47 és DRAFT**, no és main: conté exactament els blobs de #1164 (planner/runner NIF) i #1174 (UUID_PAYMENT/runner), més desenvolupament F-01 de #856; #1144 continua independent DRAFT per als àlies del worker. #932 i #961 continuen sense merge en aquest tall. L'executor fiscal atòmic **N F1 noves/1 CHARGE és ABSENT/NO ACREDITAT**, amb receptor fiscal per inscripció i validació fiscal pendents. **NO-GO UC-088**; els tests PHP/MySQL/Redsys/PDF/QR/AEAT/SMTP/HTTP/entorn no s'han executat en aquesta reconciliació; les evidències de commits previs no s'extrapolen. Sense merge, flags, FTP, DDL o deploy.


**Tall revisat:** `main@ef5b841bb1c6ae5a734bf4e6fd6fdaed95e86be1`. **Estat: documentació d'abast aprovat en branca; UC-088 PARCIAL / NO-GO.**  
**Decisions versionades:** [DEC-UC088 / UC098 del 16/10](../../../00-control/01-governanca/DECISIONS-UC088-PERIMETRE-MULTIRECEPTOR-2026-10-16.md).  
**Històric conservat:** `documentacio-pendent-validacio/06-fitxes-funcionals/uc-088.md`, UML `07-uml-integrat/uc-088-decidir-agrupacio-linies-factura-multiconcepte.md`, i fitxa `uc-098.md`; no promocionar-les literalment. **Dossier #932:** encara només a PR, [fitxer del lot](https://github.com/orgmeriemprismacat-del/verifactu/pull/932), no fusionat.

## Què resol

D'una compra amb un o diversos conceptes comercials, determinar **per emissor i receptor fiscal acreditats** quan els conceptes poden compartir factura amb diverses línies i quan exigeixen **diverses factures**, amb traçabilitat completa a inscripcions, imports, cobrament i documents. Ni `IDPAG`, ni `DS_ORDER`, ni el nombre de moviments bancaris defineixen la quantitat de factures. No confondre persona que paga, alumne, responsable de grup, titular de fons ni receptor fiscal.

### Variants que mantenim en l'abast actiu

| Variant | Resultat funcional aprovat | Límits |
| --- | --- | --- |
| Compra de diversos cursos amb **mateix receptor i emissor** | Factura amb N conceptes quan el tractament legal ho permeti; línies i descomptes exactes | El builder de diverses línies no justifica per si mateix el règim fiscal |
| PACK o GRUP amb receptor fiscal acreditat comú | Factura compartida possible amb N línies per inscripció/participant, sense exposar dades alienes | No és obligatori emetre tota la compra al primer cobrament; seguir `DEC-FRAC` |
| **Un IDPAG amb compres de receptors fiscals diferents** | Dos pagaments diferenciats per receptor fiscal (p. ex. 100 € + 100 €), cadascun amb la seva confirmació fiscal i UUID_PAYMENT; no un CHARGE comú a receptors diferents | El fraccionament conserva el vincle IDPAG i les assignacions de cobertura; pendent compatibilitat amb el model de dades i validació fiscal |
| Pagament parcial d'una compra multiconcepte | Reutilitzar cobertura fiscal anterior; nova factura només quan correspon per part descoberta | Cap doble emissió, cap import inventat o imputació a línia de descompte |
| Factura prèvia abans de cobrar | Relacionar cobraments posteriors amb factura emesa | No tornar a emetre només perquè s'ha cobrat |

### Variants aparcades o històriques

- **Descompte d'amics:** activitat comercial futura no decidida. Variant **APARCADA** a petició expressa de la responsable, sense bloquejar UC-088 general. **[PR #948](https://github.com/orgmeriemprismacat-del/verifactu/pull/948)** resta en esborrany i en espera de reactivació; no merge/activació, no esborrar el codi ni l'històric.
- **Botiga de llibres / UC-098:** existia sota **una societat diferent** i **ja no es venen llibres**. La venda combinada nova curs+llibre no és part dels requisits operatius actuals i **no s'ha de construir per tancar UC-088**. Conservar documents històrics i frontera jurídica. No donar UC-098 per implementada o fiscalment validada.
- Aquest canvi de perímetre **no** autoritza presumir que mai no hi haurà altres conceptes no formatius; qualsevol nova família de producte requereix classificació explícita quan aparegui.

## Recorregut que l'executor haurà de garantir

1. **Entrada (WEB/INTRANET/PAY):** id d'operació/IDPAG i inscripcions, línies comercials congelades (import inicial, descompte, net i tipus de servei), pagador declarat i **receptor fiscal verificat per cada component**; cap import o receptor del POST del navegador és autoritat final.
2. **Preflight fiscal/seguretat:** validar identitat de l'emissor i receptor, permisos, estat de cada servei, règim fiscal per línia, necessitats de factura abans de cobrament, factures prèvies i cobertura real; refusar mapes de receptors desconeguts o incoherents.
3. **Partició i numeració:** agrupar únicament línies legalment compatibles; quan hi hagi dos receptors reals, preparar **dos snapshots de factura independents**, claus idempotents i relacions origen→línia; numeració i registre AEAT per cada factura real segons la frontera SIF.
4. **Cobrament:** confirmar un únic moviment econòmic real (un CHARGE per notificació/transferència legítima) i escriure les N assignacions que sumen exactament els cèntims rebuts, vinculant factura, línia, inscripció i titularitat econòmica on correspongui; no repetir l'ingrés per cada factura.
5. **Persistència i recuperació:** `factura`, `factura_linia`, `factura_registres`, `fiscal_queue`, `payment_transaction`, `payment_allocation`, `operation_line_invoice_link` i `SIF.fact_rels`; la projecció `WEB.fact_rels` va després del commit des de l'outbox SIF. Reintents idempotents; si el sincronitzador WEB/PDF/AEAT/SMTP falla després de confirmar, reintentar el procés pertinent **sense tornar a facturar ni cobrar**.
6. **Notificacions i visibilitat:** enviar la informació i els documents només als destinataris autoritzats; els alumnes no obtenen la factura de conjunt d'un tercer per ser participants.

**Errors i alternatives:** 409/REVIEW si receptor no acreditat, mapes contradictoris, cobertura prèvia no conciliada, consentiment fiscal alterat o dependència atòmica absent; 422 per imports/cèntims invàlids o exempció fiscal sense causa; cap degradació a factura amb receptor equivocat. Una notificació bancària confirmada però pendent de classificar es conserva per reconciliació, no es perd ni es processa com a cobrament nou.

## Matriu de codi/PR al tall

| Peça | Estat contrastat | Acció d'aquest lot |
| --- | --- | --- |
| `InvoicePayloadValidator::assertLineTotalsMatchHeader` | **A MAIN**; totals d'import base/descompte/base imposable/IVA/net reconciliats en cèntims | Reutilitzar; la carència antiga és **SUPERADA PARCIALMENT** |
| `LegacyPackInvoicePayloadBuilder`, `LegacyGroupInvoicePayloadBuilder` | Existència de N línies en `main`; precisió/variants pendent segons PR #872 | No tocar implementacions reservades |
| `ConfirmedReceiptInvoiceRoutingPolicy`, `SharedReceiptDistributionCoordinator` | **A MAIN**, polítiques pures; bloqueig de receptors plurals no executables | No confondre amb orquestrador N factures |
| `web.fact_rels` writer | **PR #838 FUSIONADA a main**, merge `9539fa74eddb3e400434df3e6d68ed56f3698fe5` | Integració de codi ≠ deploy/migració/verificació d'entorn |
| `#856` guard PACK multi-receptor congelat | **PR DRAFT NO FUSIONADA**, sense productor autoritzat ni executor | Dependència, no duplicar |
| `#932` dossier, runner i workflow multiconcepte | **PR DRAFT NO FUSIONADA** | Aquest document és additiu i no el substitueix |
| `#948` `DescompteAmic.php` + test | **PR DRAFT NO FUSIONADA** i **APARCADA** funcionalment | Cap desenvolupament addicional d'amics |
| Executor fiscal **N F1 noves / 1 CHARGE** | **NO ACREDITAT** a main ni #856 | Bloqueig real UC-088 multireceptor; dissenyar/implementar dins del front propietari |
| Llibres / societat diferent (UC-098) | **HISTÒRIC; VENDA ACTUAL INACTIVA** segons confirmació | Conservar antecedent, no construir nova venda |

**SUPERADA PER** `DEC-INT-PACK-GRUP-2026-10-12-01`: antiga regla general de factura única per pagament/IDPAG de #240 i fitxes anteriors. No confondre «superada» amb prohibició de factura compartida.

## Decisió que queda per concretar

**PENDENT DE DECISIÓ DE PRODUCTE:** en una mateixa compra de dues persones, com s'identifica i confirma el **receptor fiscal de cadascuna** abans del cobrament? Opcions candidates: dades de cada inscripció, confirmació fiscal separada en el checkout, o regla per a empresa/tercer pagador. No decidir automàticament que receptor és alumne o pagador. La validesa legal dels supòsits requereix **PENDENT VALIDACIÓ FISCAL**.

## Proves pendents i GO/NO-GO

- Cas positiu: un pagament real de 200 € a 2 receptors, 2 factures de 100 €, un CHARGE, N assignacions; cap duplicat amb replay; prova de concurrència i rollback total en error abans de commit.
- Altres: receptor comú N línies, factura preexistent, fraccionament i rebut mixt, descomptes exactes, imports no representables, canvi de destinatari, document multi-participant no visible a tercers, recuperació postcommit WEB/PDF/QR/AEAT/SMTP.
- **Revisió documental de main i estat de PR:** realitzada per aquesta decisió. **PHP/Node/MySQL/HTTP/REDSYS/SMTP/AEAT/PRE:** **NO EXECUTAT**, no reobrir proves d'entorn ajornades expressament.

**DOCUMENTAT:** en aquesta PR fins a merge. **IMPLEMENTACIÓ MULTIRECEPTOR:** parcial/absent en executor; **PROVAT:** no acreditat; **DESPLEGAT:** no. Sense merge, FTP, migració de BD ni activació de flags.
