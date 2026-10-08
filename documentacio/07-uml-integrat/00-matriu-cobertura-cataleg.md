# Matriu completa de cobertura UML del catàleg SIF

**Base:** [142 fitxes originals](../06-fitxes-funcionals/README.md) i fitxes UML existents en aquesta branca. **Cobertura del catàleg vigent: 142/142 fitxes; cap identificador canònic sense fitxa.** Això **no** equival a afirmar que el catàleg inclou tots els comportaments dels canals, que s'han incorporat totes les descripcions i checklists d'origen o que les especificacions estan aprovades. L'estat original del catàleg és històric i pot diferir de les evidències PHP/SQL de cada fitxa.

## Revisió de casos absents i límit de cobertura — 21/09/2026

**Resultat delimitat.** El catàleg canònic continua format per **129 UC numèrics (01–129) + 13 variants amb sufix = 142 IDs**. Des del 29/09/2026 hi ha documents suplementaris de descomposició UC-111 a `06-fitxes-funcionals/` i `07-uml-integrat/`; **no són nous IDs** i, per tant, el recompte físic de fitxers ja no s'ha d'usar com a sinònim del recompte canònic 142. L'[auditoria estructural prèvia](00-auditoria-consistencia-142-fitxes.md) continua sent vàlida per als 142 identificadors, amb aquesta precisió.

| Font contrastada | Resultat de la revisió | Què no demostra |
| --- | --- | --- |
| [Catàleg mestre](../04-estat-final/33-casos-us-sif.md) | 142 identificadors reconeguts. UC-86 estava descrit a l'apartat 27 però no apareixia com a fila del quadre UC-69–UC-85; **s'ha afegit la fila UC-86** conservant-ne la secció detallada. | Que totes les activitats que executa el llegat hagin estat descobertes. |
| [Matriu R2](../../00-control/cobertura-casos-r2.md) | Document històric de **118 files: UC-01–UC-105 + 13 variants**; ara porta avís explícit. | Que UC-106–UC-129 faltin: consten al catàleg i tenen fitxa. |
| [Auditoria de 185 targetes mare](../04-estat-final/39-auditoria-fitxes-funcionals.md) | La reconciliació existent classifica **145 + 10 + 30** targetes dels tres taulers i assigna a cadascuna un cas o classificació de metadades. | No acredita haver transcrit i contrastat **claim a claim** totes les descripcions i els **36 elements de checklist** ni les versions vives del Trello. |
| [Matriu de 192 pantalles/estats](../03-canvis-pendents/12-matriu-pantalles-abans-despres.md) | S'han identificat les **192 files**, cadascuna amb les quatre fases Trello. Hi ha variants clarament cobertes pel catàleg (p. ex. retorn, Redsys tardà, factura de grup, URL caducada). | La matriu de pantalla **no té columna UC/variant i prova vinculada per fila**. No es pot donar per certificada la traçabilitat dels 192 comportaments ni convertir-los en 192 UC independents. |
| [Auditoria de punts d'entrada i buits](../04-estat-final/40-auditoria-buits-fitxes-codi-bd.md) i [matriu 41](../04-estat-final/41-matriu-superficie-executable-casos.md) | UC-106–129 van néixer precisament dels fluxos que no cobrien els títols inicials. | Les còpies de codi, rutes/hosts/crons actius a producció i tots els fluxos de les set carpetes no estan acreditats com a revisats individualment contra el runtime. |

### Punts que encara poden justificar un UC nou o una variant pròpia

- **Gestió integral de sol·licituds sobre dades personals.** L'[auditoria de buits, apartat 14](../04-estat-final/40-auditoria-buits-fitxes-codi-bd.md) observa que el llegat anuncia diversos drets al peu dels correus però no acredita una gestió integral executable. [UC-120](uc-120-canvi-dades-personals-propagacio.md) cobreix la rectificació/propagació de dades i tracta part de la supressió; [UC-116](uc-116-custodiar-evidencies-descompte.md) cobreix la retenció de justificants. **Pendent de decidir** si l'abast real del projecte exigeix un procés autònom de sol·licitud, acreditació del sol·licitant, revisió per destí, resposta, restriccions de conservació i prova de tancament. **No s'ha assignat UC-130** sense aquesta decisió i evidència de la font.
- **Variants d'oferta i d'accés acadèmic encara no comprovades una per una.** L'[auditoria 40, apartat 5](../04-estat-final/40-auditoria-buits-fitxes-codi-bd.md) deixa pendents les variants de curs CDD/acreditació, `cursEsRepte`, edicions especials i totes les regles reals de `TIPUS_DESC/VALID_DESC`. Pot ser que quedin dins [UC-14](uc-014-comprar-curs-redsys.md), [UC-108](uc-108-tastet-repte-gratuit.md), [UC-114](uc-114-versionar-producte-edicio.md) i [UC-20b](uc-020b-aplicar-descompte-sensible.md), però cal comprovar **per variant** actor, entrada, regla, persistència, resultat econòmic/fiscal i prova abans d'afirmar-ne la cobertura o crear casos duplicats.
- **Punts d'entrada productius i codi històric.** La [matriu 41](../04-estat-final/41-matriu-superficie-executable-casos.md) requereix correspondència **ruta activa → cas/variant → efecte/escriptura → substitut SIF → prova de tall**. Una fitxa existent no demostra que tots els AJAX, crons, pantalles i versions antigues estiguin mapejats. Qualsevol comportament actiu que no tingui aquesta correspondència s'ha de registrar com a **candidat de cas/variant pendent d'inventariar**, no etiquetar-lo `CLOSED`.
- **Xat pont i fonts originals no contrastades exhaustivament.** L'[inventari del xat antic](../../00-control/informacio-a-recuperar-del-xat-antic.md) i l'[auditoria 39](../04-estat-final/39-auditoria-fitxes-funcionals.md) reconeixen que no s'ha llegit/contrastat el JSONL complet contra les 142 fitxes. En aquesta passada no s'ha pogut recuperar íntegrament el fitxer original des dels arxius de la conversa. **La manca d'un cas al catàleg no es pot descartar definitivament** fins a reconciliar decisions i excepcions d'aquella font.

### Criteri per tancar l'auditoria de completitud

Per a cadascuna de les 185 targetes mare i les 192 pantalles/estats, conservar referència d'origen, comportament/claim, **UC o variant**, precondicions, resultat, impacte fiscal/econòmic, punt d'entrada actiu i prova d'acceptació, o bé justificació explícita de classificació com a metadada/UI sense cas propi. Contrastar també el xat original i les branques executables rellevants. **Fins a completar aquesta correspondència no es pot afirmar «no falta cap cas d'ús».** Això és una limitació de cobertura funcional, diferent del fet —verificat— que no falta cap fitxa dels 142 IDs que ja formen el catàleg.

## Cobertura per domini

| Domini del catàleg | Total | Revisats | Pendents |
| --- | ---: | ---: | ---: |
| facturació i registre fiscal | 33 | 33 | 0 |
| pagaments i conciliació | 30 | 30 | 0 |
| documents, accés i comunicacions | 11 | 11 | 0 |
| governança i operació | 29 | 29 | 0 |
| integració SIF | 1 | 1 | 0 |
| venda i descomptes | 7 | 7 | 0 |
| canvis posteriors | 2 | 2 | 0 |
| gestió operativa | 2 | 2 | 0 |
| circuit adjacent de col·laboradors | 2 | 2 | 0 |
| casuística recuperada | 1 | 1 | 0 |
| operació comercial i inscripció | 7 | 7 | 0 |
| cicle de vida comercial, acadèmic i documental | 12 | 12 | 0 |
| consentiment, identitat i coherència entre sistemes | 5 | 5 | 0 |

## Relació de tots els casos

| ID | Denominació del catàleg | Estat original | Fitxa original | Fitxa UML revisada |
| --- | --- | --- | --- | --- |
| UC-01 | Emetre o reutilitzar factura | `[BASE]` | [uc-001.md](../06-fitxes-funcionals/uc-001.md) | [Fitxa i diagrames](uc-001-emetre-o-reutilitzar-factura.md) |
| UC-02 | Registrar pagament sobre factura | `[BASE]` | [uc-002.md](../06-fitxes-funcionals/uc-002.md) | [Fitxa i diagrames](uc-002-registrar-cobrament-factura.md) |
| UC-03 | Processar cobrament Redsys asíncron | `[ASYNC]` | [uc-003.md](../06-fitxes-funcionals/uc-003.md) | [Fitxa i diagrames](uc-003-processar-cobrament-redsys-asincron.md) |
| UC-04 | Emetre factura abans de cobrar | `[PARCIAL · BACKEND SIF + PIPELINE DOCUMENTAL IMPLEMENTATS · E2E/PREPROD PENDENTS]` | [uc-004.md](../06-fitxes-funcionals/uc-004.md) | [Fitxa i diagrames](uc-004-emetre-factura-abans-cobrar.md) · [Auditoria](uc-004-auditoria-tracabilitat-mancances.md) · [Inventari](uc-004-inventari-artefactes.md) |
| UC-05 | Crear rectificativa | `[PARCIAL]` | [uc-005.md](../06-fitxes-funcionals/uc-005.md) | [Fitxa i diagrames](uc-005-rectificar-factura.md) |
| UC-06 | Registrar devolució, saldo o compensació | `[PARCIAL]` | [uc-006.md](../06-fitxes-funcionals/uc-006.md) | [Fitxa i diagrames](uc-006-devolucio-saldo-compensacio.md) |
| UC-07 | Consultar factura, estat i document | `[DISSENY]` | [uc-007.md](../06-fitxes-funcionals/uc-007.md) | [Fitxa i diagrames](uc-007-consultar-factura-estat-document.md) |
| UC-08 | Gestionar incidència | `[PARCIAL]` | [uc-008.md](../06-fitxes-funcionals/uc-008.md) | [Fitxa i diagrames](uc-008-gestionar-incidencia-sif.md) |
| UC-09 | Remetre registre a AEAT | `[DISSENY]` | [uc-009.md](../06-fitxes-funcionals/uc-009.md) | [Fitxa i diagrames](uc-009-remetre-registre-aeat.md) |
| UC-10 | Gestionar configuració i versió | `[DISSENY]` | [uc-010.md](../06-fitxes-funcionals/uc-010.md) | [Fitxa i diagrames](uc-010-gestionar-configuracio-versio.md) |
| UC-11 | Importar factura històrica | `[BASE]` | [uc-011.md](../06-fitxes-funcionals/uc-011.md) | [Fitxa i diagrames](uc-011-importar-factura-historica.md) |
| UC-12 | Gestionar el cicle de morositat i reclamació | `[PARCIAL]` | [uc-012.md](../06-fitxes-funcionals/uc-012.md) | [Fitxa i diagrames](uc-012-morositat-reclamacio.md) |
| UC-13 | Orquestrar la doble facturació USOC | `[PARCIAL]` | [uc-013.md](../06-fitxes-funcionals/uc-013.md) | [Fitxa i diagrames](uc-013-orquestrar-doble-facturacio-usoc.md) |
| UC-14 | Comprar curs normal per Redsys | `[AUDITORIA + IMPLEMENTACIÓ TANCADES · PR118 · GATE SELECTIU PR153 · VECTOR REDSYS/BOUNDARIES PR149 · ACCEPTACIÓ PREPROD/CUTOVER PENDENT]` | [uc-014.md](../06-fitxes-funcionals/uc-014.md) | [UML](uc-014-comprar-curs-redsys.md) · [classes A/F](uc-014-classes-actual-final.md) · [seqüències A/F](uc-014-sequencies-actual-final.md) · [activitats](uc-014-activitats-pagines-redsys-actual-final.md) · [auditoria 02/10](uc-014-auditoria-tracabilitat-2026-10-02.md) · [inventari PHP/JS](uc-014-inventari-codi-php-js-actual-final-2026-10-02.md) · [reconciliació CI 04/10](uc-014-reconciliacio-ci-main-2026-10-04.md) |
| UC-14a | Comprar taller | `[PARCIAL]` | [uc-014a.md](../06-fitxes-funcionals/uc-014a.md) | [Fitxa i diagrames](uc-014a-comprar-taller.md) |
| UC-14b | Comprar jornada | `[PARCIAL]` | [uc-014b.md](../06-fitxes-funcionals/uc-014b.md) | [Fitxa i diagrames](uc-014b-comprar-jornada.md) |
| UC-15 | Comprar pack | `[AUDITORIA REOBERTA PARCIALMENT 08/10 · NUCLI IMPLEMENTAT · SEC-015-01 PR171 VERIFICAT 121/0 SELECTIU + 1305/0 GLOBAL · SEC-015-02+03+04+05+06+07 PR216 DRAFT IMPLEMENTATS · LEGACY EXACT HASH ALLOWLIST/CUTOVER PENDENT · IDENTITAT PACK SERVER-SIDE · COOKIES CAPABILITY ENDPOINT-SCOPED · CONFIRMACIÓ ID_INSC→IDPAG EXPLÍCITA · RESPOSTA INTENCIÓ SIF RECONCILIADA · WORKER DS_ORDER IMPLEMENTAT · CI BLOQUEJADA ABANS DE RUNNER (#235) · ACCEPTACIÓ REDSYS/PREPROD + DELIVERY UC58 PENDENTS]` | [uc-015.md](../06-fitxes-funcionals/uc-015.md) | [UML](uc-015-comprar-pack.md) · [classes A/F](uc-015-classes-actual-final.md) · [seqüències A/F](uc-015-sequencies-actual-final.md) · [activitats + PK-A04b/PK-A04c](uc-015-activitats-pagines-pack-actual-final.md) · [inventari PHP/JS](uc-015-inventari-codi-php-js-actual-final-2026-10-04.md) · [reauditoria vigent 08/10](uc-015-reauditoria-main-2026-10-08.md) · [reconciliació històrica 04/10](uc-015-reconciliacio-main-2026-10-04.md) |
| UC-16 | Facturar grup | `[BASE/ASYNC/PARCIAL]` | [uc-016.md](../06-fitxes-funcionals/uc-016.md) | [Fitxa i diagrames](uc-016-facturar-grup.md) |
| UC-16a | Afegir participant després d'emetre | `[DISSENY]` | [uc-016a.md](../06-fitxes-funcionals/uc-016a.md) | [Fitxa i diagrames](uc-016a-afegir-participant-grup-emes.md) |
| UC-16b | Treure participant després d'emetre | `[DISSENY]` | [uc-016b.md](../06-fitxes-funcionals/uc-016b.md) | [Fitxa i diagrames](uc-016b-treure-participant-grup-emes.md) |
| UC-17 | Comprar regal | `[BASE/ASYNC/PARCIAL]` | [uc-017.md](../06-fitxes-funcionals/uc-017.md) | [Fitxa i diagrames](uc-017-comprar-regal.md) |
| UC-18 | Bescanviar regal | `[DISSENY]` | [uc-018.md](../06-fitxes-funcionals/uc-018.md) | [Fitxa i diagrames](uc-018-bescanviar-regal.md) |
| UC-18a | Gestionar regal caducat o duplicat | `[DISSENY]` | [uc-018a.md](../06-fitxes-funcionals/uc-018a.md) | [Fitxa i diagrames](uc-018a-regal-caducat-duplicat.md) |
| UC-19 | Validar afiliació USOC | `[DISSENY]` | [uc-019.md](../06-fitxes-funcionals/uc-019.md) | [Fitxa i diagrames](uc-019-validar-afiliacio-usoc.md) |
| UC-19a | Facturar part de l'alumne USOC | `[BASE/ASYNC/PARCIAL]` | [uc-019a.md](../06-fitxes-funcionals/uc-019a.md) | [Fitxa i diagrames](uc-019a-facturar-part-alumne-usoc.md) |
| UC-19b | Facturar diferència a USOC | `[BASE/PARCIAL]` | [uc-019b.md](../06-fitxes-funcionals/uc-019b.md) | [Fitxa i diagrames](uc-019b-facturar-part-entitat-usoc.md) |
| UC-20 | Aplicar Alumne PrisMa | `[AUDIT_CLOSED_REVALIDATED_04-10/HARDENING_RETRY_IMPLEMENTAT/CI_HEAD_PENDENT/ROLLOUT_PENDENT]` | [uc-020.md](../06-fitxes-funcionals/uc-020.md) | [UML integrat](uc-020-aplicar-alumne-prisma.md) · [classes A/F](uc-020-classes-actual-final.md) · [seqüències A/F](uc-020-sequencies-actual-final.md) · [activitats P01–P06](uc-020-activitats-pagines-actual-final.md) · [auditoria](uc-020-auditoria-tracabilitat-2026-09-29.md) · [matriu AP](uc-020-matriu-proves-ap-01-84.md) · [CI](uc-020-evidencia-ci-2026-10-03.md) · [revalidació 04/10](uc-020-revalidacio-2026-10-04.md) |
| UC-20a | Validar Carnet Jove | `[DISSENY]` | [uc-020a.md](../06-fitxes-funcionals/uc-020a.md) | [Fitxa i diagrames](uc-020a-validar-carnet-jove.md) |
| UC-20b | Aplicar descompte sensible | `[DISSENY]` | [uc-020b.md](../06-fitxes-funcionals/uc-020b.md) | [Fitxa i diagrames](uc-020b-aplicar-descompte-sensible.md) |
| UC-20c | Aplicar promoció temporal | `[PARCIAL]` | [uc-020c.md](../06-fitxes-funcionals/uc-020c.md) | [Fitxa i diagrames](uc-020c-aplicar-promocio-temporal.md) |
| UC-20d | Aplicar codi promocional | `[PARCIAL]` | [uc-020d.md](../06-fitxes-funcionals/uc-020d.md) | [Fitxa i diagrames](uc-020d-aplicar-codi-promocional.md) |
| UC-21 | Empresa/responsable paga inscripcions | `[PARCIAL]` | [uc-021.md](../06-fitxes-funcionals/uc-021.md) | [Fitxa i diagrames](uc-021-empresa-responsable-paga-inscripcions.md) |
| UC-22 | Registrar transferència | `[BASE/PARCIAL]` | [uc-022.md](../06-fitxes-funcionals/uc-022.md) | [Fitxa i diagrames](uc-022-registrar-transferencia.md) |
| UC-23 | Registrar fracció | `[BASE/PARCIAL]` | [uc-023.md](../06-fitxes-funcionals/uc-023.md) | [Fitxa i diagrames](uc-023-registrar-fraccio.md) |
| UC-24 | Registrar cobrament de reclamació | `[BASE/PARCIAL]` | [uc-024.md](../06-fitxes-funcionals/uc-024.md) | [Fitxa i diagrames](uc-024-registrar-cobrament-reclamacio.md) |
| UC-25 | Analitzar fitxer TPV | `[DISSENY]` | [uc-025.md](../06-fitxes-funcionals/uc-025.md) | [Fitxa i diagrames](uc-025-analitzar-fitxer-tpv.md) |
| UC-25a | Comprovar IDPAG duplicats | `[DISSENY]` | [uc-025a.md](../06-fitxes-funcionals/uc-025a.md) | [Fitxa i diagrames](uc-025a-comprovar-idpag-duplicats.md) |
| UC-26 | Canviar de curs | `[DISSENY/PARCIAL]` | [uc-026.md](../06-fitxes-funcionals/uc-026.md) | [Fitxa i diagrames](uc-026-canviar-de-curs.md) |
| UC-27 | Donar de baixa | `[DISSENY/PARCIAL]` | [uc-027.md](../06-fitxes-funcionals/uc-027.md) | [Fitxa i diagrames](uc-027-donar-de-baixa.md) |
| UC-28 | Registrar devolució | `[BASE/PARCIAL]` | [uc-028.md](../06-fitxes-funcionals/uc-028.md) | [Fitxa i diagrames](uc-028-registrar-devolucio.md) |
| UC-29 | Crear saldo | `[BASE/PARCIAL]` | [uc-029.md](../06-fitxes-funcionals/uc-029.md) | [Fitxa i diagrames](uc-029-crear-saldo.md) |
| UC-29a | Aplicar compensació | `[BASE/PARCIAL]` | [uc-029a.md](../06-fitxes-funcionals/uc-029a.md) | [Fitxa i diagrames](uc-029a-aplicar-compensacio.md) |
| UC-30 | Anul·lar registre improcedent | `[DISSENY]` | [uc-030.md](../06-fitxes-funcionals/uc-030.md) | [Fitxa i diagrames](uc-030-anul-lar-registre-improcedent.md) |
| UC-31 | Subsanar registre | `[DISSENY]` | [uc-031.md](../06-fitxes-funcionals/uc-031.md) | [Fitxa i diagrames](uc-031-subsanar-registre.md) |
| UC-32 | Marcar o desmarcar factura electrònica | `[DISSENY]` | [uc-032.md](../06-fitxes-funcionals/uc-032.md) | [Fitxa i diagrames](uc-032-marcar-factura-electronica.md) |
| UC-33 | Desactivar URL de pagament | `[DISSENY]` | [uc-033.md](../06-fitxes-funcionals/uc-033.md) | [Fitxa i diagrames](uc-033-desactivar-url-pagament.md) |
| UC-34 | Consultar dashboard | `[DISSENY]` | [uc-034.md](../06-fitxes-funcionals/uc-034.md) | [Fitxa i diagrames](uc-034-consultar-dashboard-sif.md) |
| UC-35 | Consultar registre, cadena i estat AEAT | `[DISSENY]` | [uc-035.md](../06-fitxes-funcionals/uc-035.md) | [Fitxa i diagrames](uc-035-consultar-registre-cadena-estat-aeat.md) |
| UC-36 | Generar/consultar PDF, QR o XML | `[PARCIAL]` | [uc-036.md](../06-fitxes-funcionals/uc-036.md) | [Fitxa i diagrames](uc-036-generar-consultar-documents.md) |
| UC-37 | Exportar període fiscal | `[DISSENY]` | [uc-037.md](../06-fitxes-funcionals/uc-037.md) | [Fitxa i diagrames](uc-037-exportar-periode-fiscal.md) |
| UC-38 | Configurar SIF i certificat | `[DISSENY]` | [uc-038.md](../06-fitxes-funcionals/uc-038.md) | [Fitxa i diagrames](uc-038-configurar-sif-certificat.md) |
| UC-39 | Executar proves i go/no-go | `[BASE/PARCIAL]` | [uc-039.md](../06-fitxes-funcionals/uc-039.md) | [Fitxa i diagrames](uc-039-proves-gate-go-no-go.md) |
| UC-40 | Fer backup i restauració | `[DISSENY]` | [uc-040.md](../06-fitxes-funcionals/uc-040.md) | [Fitxa i diagrames](uc-040-backup-restauracio.md) |
| UC-41 | Crear o editar entitat/responsable | `[DISSENY]` | [uc-041.md](../06-fitxes-funcionals/uc-041.md) | [Fitxa i diagrames](uc-041-crear-editar-entitat-responsable.md) |
| UC-42 | Consultar/modificar alumne | `[PARCIAL]` | [uc-042.md](../06-fitxes-funcionals/uc-042.md) | [Fitxa i diagrames](uc-042-consultar-modificar-alumne.md) · [Auditoria 29/09](02-auditoria-completitud-uc-042-2026-09-29.md) |
| UC-43 | Gestionar notificacions i recordatoris | `[DISSENY]` | [uc-043.md](../06-fitxes-funcionals/uc-043.md) | [Fitxa i diagrames](uc-043-gestionar-notificacions-recordatoris.md) |
| UC-44 | Consultar i mantenir `fact_rels` i origen legacy | `[BASE/PARCIAL]` | [uc-044.md](../06-fitxes-funcionals/uc-044.md) | [Fitxa i diagrames](uc-044-consultar-mantenir-fact-rels-origen-legacy.md) |
| UC-45 | Activar auditor temporal | `[DISSENY]` | [uc-045.md](../06-fitxes-funcionals/uc-045.md) | [Fitxa i diagrames](uc-045-activar-auditor-temporal.md) |
| UC-46 | Activar versió i declaració responsable | `[DISSENY]` | [uc-046.md](../06-fitxes-funcionals/uc-046.md) | [Fitxa i diagrames](uc-046-activar-versio-declaracio-responsable.md) |
| UC-47 | Sincronitzar l'estat mínim cap al llegat després del commit SIF | `[BASE/PARCIAL]` | [uc-047.md](../06-fitxes-funcionals/uc-047.md) | [Fitxa i diagrames](uc-047-sincronitzar-estat-cap-llegat.md) |
| UC-48 | Crear o consultar una proforma no fiscal | `[LEGACY/DISSENY]` | [uc-048.md](../06-fitxes-funcionals/uc-048.md) | [Fitxa i diagrames](uc-048-proforma-no-fiscal.md) |
| UC-49 | Enviar factura, document o avis per correu | `[LEGACY/DISSENY]` | [uc-049.md](../06-fitxes-funcionals/uc-049.md) | [Fitxa i diagrames](uc-049-enviar-factura-document-avis-correu.md) |
| UC-50 | Crear, consultar, desactivar o caducar un enllaç de pagament | `[DISSENY]` | [uc-050.md](../06-fitxes-funcionals/uc-050.md) | [Fitxa i diagrames](uc-050-cicle-enllac-pagament.md) |
| UC-51 | Tractar callback Redsys denegat, tardà, duplicat o contradictori | `[ASYNC]` | [uc-051.md](../06-fitxes-funcionals/uc-051.md) | [Fitxa i diagrames](uc-051-callback-redsys-anomal.md) |
| UC-52 | Operar la cua Redsys | `[ASYNC/PARCIAL]` | [uc-052.md](../06-fitxes-funcionals/uc-052.md) | [Fitxa i diagrames](uc-052-operar-cua-redsys.md) |
| UC-53 | Detectar i resoldre divergències SIF-llegat | `[DISSENY]` | [uc-053.md](../06-fitxes-funcionals/uc-053.md) | [Fitxa i diagrames](uc-053-detectar-resoldre-divergencies.md) |
| UC-54 | Operar la cua fiscal i tractar la resposta AEAT | `[DISSENY]` | [uc-054.md](../06-fitxes-funcionals/uc-054.md) | [Fitxa i diagrames](uc-054-operar-cua-fiscal-respostes.md) |
| UC-55 | Generar, reintentar i custodiar documents fiscals | `[PARCIAL/DISSENY]` | [uc-055.md](../06-fitxes-funcionals/uc-055.md) | [Fitxa i diagrames](uc-055-custodiar-reintentar-documents.md) |
| UC-56 | Cercar i assignar un cobrament | `[PARCIAL]` | [uc-056.md](../06-fitxes-funcionals/uc-056.md) | [Fitxa i diagrames](uc-056-cercar-assignar-cobrament.md) |
| UC-57 | Mantenir i optimitzar la BD SIF | `[DISSENY]` | [uc-057.md](../06-fitxes-funcionals/uc-057.md) | [Fitxa i diagrames](uc-057-mantenir-optimitzar-bd-sif.md) |
| UC-58 | Gestionar l'outbox de notificacions | `[DISSENY]` | [uc-058.md](../06-fitxes-funcionals/uc-058.md) | [Fitxa i diagrames](uc-058-gestionar-outbox-notificacions.md) |
| UC-59 | Concedir, caducar i revocar accés auditor | `[DISSENY]` | [uc-059.md](../06-fitxes-funcionals/uc-059.md) | [Fitxa i diagrames](uc-059-concedir-caducar-revocar-acces-auditor.md) |
| UC-60 | Monitorar salut, cues, documents, backups i versió activa | `[DISSENY]` | [uc-060.md](../06-fitxes-funcionals/uc-060.md) | [Fitxa i diagrames](uc-060-monitorar-salut-cues-documents-backups-versio.md) |
| UC-61 | Consultar un import pendent i obtenir un enllaç de pagament | `[LEGACY/OBJECTIU]` | [uc-061.md](../06-fitxes-funcionals/uc-061.md) | [Fitxa i diagrames](uc-061-consultar-pendent-obtenir-enllac.md) |
| UC-62 | Iniciar factura o cobrament des de la intranet | `[LEGACY/DISSENY]` | [uc-062.md](../06-fitxes-funcionals/uc-062.md) | [Fitxa i diagrames](uc-062-iniciar-factura-cobrament-intranet.md) |
| UC-63 | Crear la intenció Redsys des de l'ecommerce | `[ASYNC/PARCIAL]` | [uc-063.md](../06-fitxes-funcionals/uc-063.md) | [Fitxa i diagrames](uc-063-crear-intencio-redsys.md) |
| UC-64 | Reconciliar la candidata amb el codi actual | `[CONTROL/PENDENT]` | [uc-064.md](../06-fitxes-funcionals/uc-064.md) | [Fitxa i diagrames](uc-064-reconciliar-candidata-codi-actual.md) |
| UC-65 | Presentar una factura o rebut de col·laborador | `[LEGACY/ADJACENT]` | [uc-065.md](../06-fitxes-funcionals/uc-065.md) | [Fitxa i diagrames](uc-065-presentar-factura-rebut-collaborador.md) |
| UC-66 | Consultar i gestionar cobraments d'un col·laborador | `[LEGACY/ADJACENT]` | [uc-066.md](../06-fitxes-funcionals/uc-066.md) | [Fitxa i diagrames](uc-066-gestionar-cobraments-collaborador.md) |
| UC-67 | Externalitzar i rotar secrets de pagament | `[PENDENT/BLOQUEJANT]` | [uc-067.md](../06-fitxes-funcionals/uc-067.md) | [Fitxa i diagrames](uc-067-externalitzar-rotar-secrets-pagament.md) |
| UC-68 | Retirar callbacks i escriptures fiscals llegades | `[DISSENY]` | [uc-068.md](../06-fitxes-funcionals/uc-068.md) | [Fitxa i diagrames](uc-068-retirar-callbacks-escriptures-fiscals-llegades.md) |
| UC-69 | Confirmar i congelar dades fiscals | `[DISSENY/PARCIAL]` | [uc-069.md](../06-fitxes-funcionals/uc-069.md) | [Fitxa i diagrames](uc-069-confirmar-congelar-dades-fiscals.md) |
| UC-70 | Modificar dades mestres després d'emetre | `[DISSENY]` | [uc-070.md](../06-fitxes-funcionals/uc-070.md) | [Fitxa i diagrames](uc-070-modificar-dades-mestres-despres-emetre.md) |
| UC-71 | Registrar un canvi de curs complet | `[PARCIAL_IMPLEMENTAT]` | [uc-071.md](../06-fitxes-funcionals/uc-071.md) | [Fitxa i diagrames](uc-071-registrar-canvi-curs-complet.md) · [Implementació UI/preview 29/09](03-implementacio-interficie-canvi-curs-2026-09-29.md) |
| UC-72 | Registrar baixa i decisió econòmica | `[DISSENY/PARCIAL]` | [uc-072.md](../06-fitxes-funcionals/uc-072.md) | [Fitxa i diagrames](uc-072-registrar-baixa-decisio-economica.md) |
| UC-73 | Documentar un ajust, descompte o despesa | `[DISSENY]` | [uc-073.md](../06-fitxes-funcionals/uc-073.md) | [Fitxa i diagrames](uc-073-documentar-ajust-descompte-despesa.md) |
| UC-74 | Classificar una correcció fiscal | `[DISSENY/BLOQUEJANT]` | [uc-074.md](../06-fitxes-funcionals/uc-074.md) | [Fitxa i diagrames](uc-074-classificar-correccio-fiscal.md) |
| UC-75 | Crear un registre d'anul·lació | `[DISSENY/BLOQUEJANT]` | [uc-075.md](../06-fitxes-funcionals/uc-075.md) | [Fitxa i diagrames](uc-075-crear-registre-anullacio.md) |
| UC-76 | Crear un registre de subsanació | `[DISSENY/BLOQUEJANT]` | [uc-076.md](../06-fitxes-funcionals/uc-076.md) | [Fitxa i diagrames](uc-076-crear-registre-subsanacio.md) |
| UC-77 | Operar enviament AEAT, retry i dead-letter | `[DISSENY/BLOQUEJANT]` | [uc-077.md](../06-fitxes-funcionals/uc-077.md) | [Fitxa i diagrames](uc-077-operar-enviament-aeat-retry-dead-letter.md) |
| UC-78 | Generar i custodiar PDF, QR i XML | `[PARCIAL/DISSENY]` | [uc-078.md](../06-fitxes-funcionals/uc-078.md) | [Fitxa i diagrames](uc-078-generar-custodiar-pdf-qr-xml.md) |
| UC-79 | Enviar una comunicació fiscal auditable | `[DISSENY]` | [uc-079.md](../06-fitxes-funcionals/uc-079.md) | [Fitxa i diagrames](uc-079-comunicacio-fiscal-auditable.md) |
| UC-80 | Servir i registrar accés a document fiscal | `[DISSENY]` | [uc-080.md](../06-fitxes-funcionals/uc-080.md) | [Fitxa i diagrames](uc-080-servir-registrar-acces-document-fiscal.md) |
| UC-81 | Gestionar el cicle complet d'una incidència | `[PARCIAL/DISSENY]` | [uc-081.md](../06-fitxes-funcionals/uc-081.md) | [Fitxa i diagrames](uc-081-cicle-complet-incidencia.md) |
| UC-82 | Reconciliar SIF amb la BD llegada | `[DISSENY]` | [uc-082.md](../06-fitxes-funcionals/uc-082.md) | [Fitxa i diagrames](uc-082-reconciliar-sif-bd-llegada.md) |
| UC-83 | Registrar i activar versió i declaració | `[DISSENY/BLOQUEJANT]` | [uc-083.md](../06-fitxes-funcionals/uc-083.md) | [Fitxa i diagrames](uc-083-registrar-activar-versio-declaracio.md) |
| UC-84 | Crear un paquet fiscal d'auditoria | `[DISSENY]` | [uc-084.md](../06-fitxes-funcionals/uc-084.md) | [Fitxa i diagrames](uc-084-crear-paquet-fiscal-auditoria.md) |
| UC-85 | Executar backup, restauració i reconciliació | `[DISSENY/BLOQUEJANT]` | [uc-085.md](../06-fitxes-funcionals/uc-085.md) | [Fitxa i diagrames](uc-085-backup-restauracio-reconciliacio.md) |
| UC-86 | Registrar qualsevol acció sobre un pagament | [DISSENY/BLOQUEJANT] | [uc-086.md](../06-fitxes-funcionals/uc-086.md) | [Fitxa i diagrames](uc-086-auditar-accio-pagament.md) |
| UC-87 | Validar receptor estranger o amb dades fiscals incompletes | `[DISSENY/BLOQUEJANT]` | [uc-087.md](../06-fitxes-funcionals/uc-087.md) | [Fitxa i diagrames](uc-087-validar-receptor-estranger-dades-incompletes.md) |
| UC-88 | Decidir agrupació i línies d'una factura multiconcepte | `[DISSENY/PARCIAL]` | [uc-088.md](../06-fitxes-funcionals/uc-088.md) | [Fitxa i diagrames](uc-088-decidir-agrupacio-linies-factura-multiconcepte.md) |
| UC-89 | Canviar concepte després del cobrament o emissió | `[DISSENY/BLOQUEJANT]` | [uc-089.md](../06-fitxes-funcionals/uc-089.md) | [Fitxa i diagrames](uc-089-canviar-concepte-despres-cobrament-emissio.md) |
| UC-90 | Resoldre un descompte validat després de la compra | `[DISSENY/BLOQUEJANT]` | [uc-090.md](../06-fitxes-funcionals/uc-090.md) | [Fitxa i diagrames](uc-090-descompte-validat-despres-compra.md) |
| UC-91 | Aplicar descompte de grup per trams | `[DISSENY/PARCIAL]` | [uc-091.md](../06-fitxes-funcionals/uc-091.md) | [Fitxa i diagrames](uc-091-descompte-grup-per-trams.md) |
| UC-92 | Registrar venda manual des d'intranet o telèfon | `[DISSENY/PARCIAL]` | [uc-092.md](../06-fitxes-funcionals/uc-092.md) | [Fitxa i diagrames](uc-092-registrar-venda-manual-intranet-telefon.md) |
| UC-93 | Canviar el receptor fiscal sol·licitat després d'una compra particular | `[DISSENY/BLOQUEJANT]` | [uc-093.md](../06-fitxes-funcionals/uc-093.md) | [Fitxa i diagrames](uc-093-canviar-receptor-fiscal-despres-compra-particular.md) |
| UC-94 | Ajustar manualment l'import a pagar amb justificació | `[DISSENY/BLOQUEJANT]` | [uc-094.md](../06-fitxes-funcionals/uc-094.md) | [Fitxa i diagrames](uc-094-ajustar-manualment-import-pagar-justificacio.md) |
| UC-95 | Gestionar estat acadèmic amb deute pendent | `[DISSENY]` | [uc-095.md](../06-fitxes-funcionals/uc-095.md) | [Fitxa i diagrames](uc-095-estat-academic-deute-pendent.md) |
| UC-96 | Concedir una pròrroga de pagament fins a la segona setmana | `[DISSENY]` | [uc-096.md](../06-fitxes-funcionals/uc-096.md) | [Fitxa i diagrames](uc-096-prorroga-pagament-segona-setmana.md) |
| UC-97 | Consultar històric barrejat Associació/SL | `[DISSENY/BLOQUEJANT]` | [uc-097.md](../06-fitxes-funcionals/uc-097.md) | [Fitxa i diagrames](uc-097-consultar-historic-associacio-sl.md) |
| UC-98 | Classificar el circuit fiscal de botiga de llibres/SL | `[PENDENT/BLOQUEJANT]` | [uc-098.md](../06-fitxes-funcionals/uc-098.md) | [Fitxa i diagrames](uc-098-classificar-circuit-fiscal-botiga-llibres-sl.md) |
| UC-99 | Limitar la intranet de tutors a un circuit no fiscal | `[DISSENY/PENDENT]` | [uc-099.md](../06-fitxes-funcionals/uc-099.md) | [Fitxa i diagrames](uc-099-limitar-intranet-tutors-no-fiscal.md) |
| UC-100 | Registrar una operació informativa o no facturable | `[DISSENY]` | [uc-100.md](../06-fitxes-funcionals/uc-100.md) | [Fitxa i diagrames](uc-100-registrar-operacio-informativa-no-facturable.md) |
| UC-101 | Operar domini, TLS i separació d'entorns de `pay.prisma.cat` | `[PARCIAL/BLOQUEJANT]` | [uc-101.md](../06-fitxes-funcionals/uc-101.md) | [Fitxa i diagrames](uc-101-domini-tls-separacio-entorns-pay-prisma.md) |
| UC-102 | Autoritzar l'accés de l'alumne sense rol d'intranet | `[DISSENY/BLOQUEJANT]` | [uc-102.md](../06-fitxes-funcionals/uc-102.md) | [Fitxa i diagrames](uc-102-autoritzar-acces-alumne-sense-rol-intranet.md) |
| UC-103 | Delegar anul·lació o canvi de pagament web al SIF | `[DISSENY/BLOQUEJANT]` | [uc-103.md](../06-fitxes-funcionals/uc-103.md) | [Fitxa i diagrames](uc-103-delegar-canvi-anullacio-pagament-web-sif.md) |
| UC-104 | Gestionar un excés de cobrament | `[DISSENY/BLOQUEJANT]` | [uc-104.md](../06-fitxes-funcionals/uc-104.md) | [Fitxa i diagrames](uc-104-gestionar-exces-cobrament.md) |
| UC-105 | Reassignar o repartir un pagament | `[DISSENY/BLOQUEJANT]` | [uc-105.md](../06-fitxes-funcionals/uc-105.md) | [Fitxa i diagrames](uc-105-reassignar-repartir-pagament.md) |
| UC-106 | Crear una reserva o inscripció abans del pagament | `[LEGACY/DISSENY/BLOQUEJANT]` | [uc-106.md](../06-fitxes-funcionals/uc-106.md) | [Fitxa i diagrames](uc-106-crear-reserva-abans-pagament.md) |
| UC-107 | Detectar una inscripció duplicada i evitar efectes econòmics dobles | `[LEGACY/DISSENY/BLOQUEJANT]` | [uc-107.md](../06-fitxes-funcionals/uc-107.md) | [Fitxa i diagrames](uc-107-detectar-inscripcio-duplicada.md) |
| UC-108 | Inscriure's a un tastet o repte gratuït | `[LEGACY/DISSENY][AUDITAT DOC 29/09]` | [uc-108.md](../06-fitxes-funcionals/uc-108.md) | [UML general](uc-108-tastet-repte-gratuit.md) · [activitats](uc-108-activitats-pagines-tastets-actual-final.md) · [classes](uc-108-classes-actual-final.md) · [seqüències](uc-108-sequencies-actual-final.md) · [auditoria](uc-108-auditoria-tracabilitat-2026-09-29.md) |
| UC-109 | Registrar una inscripció a curs subvencionat sense cobrament individual | `[LEGACY/PENDENT/BLOQUEJANT]` | [uc-109.md](../06-fitxes-funcionals/uc-109.md) | [Fitxa i diagrames](uc-109-inscripcio-curs-subvencionat.md) |
| UC-110 | Gestionar el descompte d'amics amb dues inscripcions i un pagador | `[LEGACY/DISSENY/BLOQUEJANT]` | [uc-110.md](../06-fitxes-funcionals/uc-110.md) | [Fitxa i diagrames](uc-110-descompte-amics-dues-inscripcions.md) |
| UC-111 | Validar docent novell i generar un dret de descompte futur | `[LEGACY/DISSENY/BLOQUEJANT]` | [uc-111.md](../06-fitxes-funcionals/uc-111.md) · [accions](../06-fitxes-funcionals/uc-111-accions.md) | [integrat](uc-111-docent-novell-dret-futur.md) · [casos](uc-111-casos-us-actual-final.md) · [classes](uc-111-classes-actual-final.md) · [seqüències](uc-111-sequencies-actual-final.md) · [activitats](uc-111-activitats-actual-final.md) · [dades/estats](uc-111-dades-estats-actual-final.md) · [1:1 per acció](uc-111-diagrames-per-accio.md) · [traçabilitat](uc-111-tracabilitat-implementacio.md) |
| UC-112 | Congelar preu, descompte, places i classificació fiscal abans del TPV | `[LEGACY/DISSENY/BLOQUEJANT]` | [uc-112.md](../06-fitxes-funcionals/uc-112.md) | [Fitxa i diagrames](uc-112-congelar-snapshot-abans-tpv.md) |
| UC-113 | Importar o crear inscripcions manualment o en lot sense inventar cobrament | `[LEGACY/DISSENY/BLOQUEJANT]` | [uc-113.md](../06-fitxes-funcionals/uc-113.md) | [Fitxa i diagrames](uc-113-importar-inscripcions-manualment-lot.md) |
| UC-114 | Versionar canvis de producte o edició amb operacions obertes | `[LEGACY/DISSENY/BLOQUEJANT]` | [uc-114.md](../06-fitxes-funcionals/uc-114.md) | [Fitxa i diagrames](uc-114-versionar-producte-edicio.md) |
| UC-115 | Reservar i alliberar places amb aforament, caducitat i concurrència | `[LEGACY/DISSENY/BLOQUEJANT]` | [uc-115.md](../06-fitxes-funcionals/uc-115.md) | [Fitxa i diagrames](uc-115-reservar-alliberar-places.md) |
| UC-116 | Custodiar i revisar evidències sensibles de descompte | `[LEGACY/DISSENY/BLOQUEJANT]` | [uc-116.md](../06-fitxes-funcionals/uc-116.md) | [Fitxa i diagrames](uc-116-custodiar-evidencies-descompte.md) |
| UC-117 | Gestionar el cicle de vida d'un codi promocional o dret futur | `[LEGACY/DISSENY/BLOQUEJANT]` | [uc-117.md](../06-fitxes-funcionals/uc-117.md) | [Fitxa i diagrames](uc-117-cicle-vida-codi-dret-futur.md) |
| UC-118 | Gestionar un grup abans d'emetre o cobrar | `[LEGACY/DISSENY/BLOQUEJANT]` | [uc-118.md](../06-fitxes-funcionals/uc-118.md) | [Fitxa i diagrames](uc-118-gestionar-grup-abans-facturar.md) |
| UC-119 | Gestionar el cicle complet d'un regal o codi de bescanvi | `[LEGACY/DISSENY/BLOQUEJANT]` | [uc-119.md](../06-fitxes-funcionals/uc-119.md) | [Fitxa i diagrames](uc-119-cicle-complet-regal.md) |
| UC-120 | Tramitar una sol·licitud de canvi de dades personals i la seva propagació | `[LEGACY/DISSENY/BLOQUEJANT]` | [uc-120.md](../06-fitxes-funcionals/uc-120.md) | [Fitxa i diagrames](uc-120-canvi-dades-personals-propagacio.md) |
| UC-121 | Repreuar o renovar una reserva caducada abans del pagament | `[DISSENY/BLOQUEJANT]` | [uc-121.md](../06-fitxes-funcionals/uc-121.md) | [Fitxa i diagrames](uc-121-repreuar-renovar-reserva-caducada.md) |
| UC-122 | Gestionar la composició d'un pack i la indisponibilitat d'un component | `[LEGACY/DISSENY/BLOQUEJANT]` | [uc-122.md](../06-fitxes-funcionals/uc-122.md) | [Fitxa i diagrames](uc-122-composicio-pack-component-indisponible.md) |
| UC-123 | Generar i lliurar una factura electrònica en format i canal acordats | `[LEGACY/DISSENY/BLOQUEJANT]` | [uc-123.md](../06-fitxes-funcionals/uc-123.md) | [Fitxa i diagrames](uc-123-lliurar-factura-electronica.md) |
| UC-124 | Reconciliar accés acadèmic i certificat amb baixa, deute i pagador de grup | `[LEGACY/DISSENY/BLOQUEJANT]` | [uc-124.md](../06-fitxes-funcionals/uc-124.md) | [Fitxa i diagrames](uc-124-reconciliar-acces-certificat-baixa-deute.md) |
| UC-125 | Gestionar consentiment de comunicacions separat de la inscripció | `[LEGACY/DISSENY/BLOQUEJANT]` | [uc-125.md](../06-fitxes-funcionals/uc-125.md) | [Fitxa i diagrames](uc-125-consentiment-comunicacions-separat.md) |
| UC-126 | Resoldre identitat i dades de contacte en conflicte entre sistemes | `[LEGACY/DISSENY/BLOQUEJANT]` | [uc-126.md](../06-fitxes-funcionals/uc-126.md) | [Fitxa i diagrames](uc-126-identitat-contacte-conflicte-sistemes.md) |
| UC-127 | Canviar l'estat d'una edició i resoldre totes les operacions afectades | `[LEGACY/DISSENY/BLOQUEJANT]` | [uc-127.md](../06-fitxes-funcionals/uc-127.md) | [Fitxa i diagrames](uc-127-canvi-estat-edicio-operacions-afectades.md) |
| UC-128 | Validar i normalitzar adreça, codi postal i població abans de congelar dades fiscals | `[LEGACY/DISSENY/BLOQUEJANT]` | [uc-128.md](../06-fitxes-funcionals/uc-128.md) | [Fitxa i diagrames](uc-128-normalitzar-adreca-cp-poblacio-abans-factura.md) |
| UC-129 | Reconciliar inscripcions, usuaris, cursos i matrícules entre Prisma i Moodle | `[LEGACY/DISSENY/BLOQUEJANT]` | [uc-129.md](../06-fitxes-funcionals/uc-129.md) | [Fitxa i diagrames](uc-129-reconciliar-prisma-moodle-matricules.md) |

## Significat de «revisat»

Cada fitxa específica descriu un flux propi, casos d'ús PlantUML, classes i seqüència Mermaid, i distingeix PHP existent, esquema SQL definit, servei absent o disseny pendent. **142/142 és cobertura de fitxes documentals, no certificació d'implementació ni de conformitat.** No s'han acreditat per aquest recompte la restauració real, la classificació fiscal de la botiga/SL, la verificació del servidor `pay.prisma.cat`, l'autorització completa de les API, el contracte productiu AEAT ni la cobertura quantitativa completa d'`enrollment_fund_movement` per a tots els UC. Per UC-014 ordinari, aquesta traça ja està implementada i verificada amb `EXTERNAL_ALLOCATION`; això no implica cobertura automàtica de packs, grups, canvis de curs o altres variants. [Índex](README.md) · [Classes generals](00-model-classes-general.md) · [Traça econòmica](00-revisio-moviments-inscripcions.md).
