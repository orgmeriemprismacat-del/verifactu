# UC-088 · Revisió funcional parcial · 16/10/2026

**Decidir agrupació i línies d'una factura multiconcepte** · [Portada](README.md) · [Fitxa existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-088.md)

## 1. Identificació i estat

**DESENVOLUPAT:** tall local `5693958af0e6f79311f35b75797d9f0b5db231cd`. Revisió de frontera i contrast estàtic selectiu, sense auditoria exhaustiva de totes les pàgines/accions. ORIGINAL i ACTUAL PRODUCCIÓ no s’han contrastat en aquesta passada.

## 2. Fitxa funcional

**Continuació detallada de flux:** El bridge compartit valida context congelat i delega settlement d'un rebut; el nucli rellegeix cobertura/fons i registra un CHARGE amb assignacions; N línies no acrediten executor de N factures noves multireceptor.

**Correcció directa:** 14 revisions d’afirmacions a la [fitxa existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-088.md), amb IDs i fonts preservats; [registre abans/després](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

Un rebut compartit i N línies no acrediten emissió de N factures per receptors diferents. Les PR multireceptor i projector de documents són dependències obertes, amb política encara per integrar.

L’observació anterior precisa l’abast actual i preval sobre qualsevol afirmació històrica incompatible en aquest punt. La [fitxa original](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-088.md) conserva actors, pre/postcondicions, entrades/sortides, regles, fluxos/errors, dades, comunicacions i decisions amb els seus IDs. Les altres afirmacions «CONFIRMAT» no queden revalidades automàticament: són requisits/antecedents del seu tall.

## 3. UML existent i contrast de components

[Contrast de flux i UML actualitzat in situ](../../../documentacio-pendent-validacio/07-uml-integrat/uc-088-decidir-agrupacio-linies-factura-multiconcepte.md). Flux i límits corregits al document existent; diagrames complets per acció encara pendents.

| Tipus | Peça conservada | Abast d’aquesta passada |
| --- | --- | --- |
| Casos d’ús | [Document existent](../../../documentacio-pendent-validacio/07-uml-integrat/uc-088-decidir-agrupacio-linies-factura-multiconcepte.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Classes | [Document existent](../../../documentacio-pendent-validacio/07-uml-integrat/uc-088-decidir-agrupacio-linies-factura-multiconcepte.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Seqüència | [Document existent](../../../documentacio-pendent-validacio/07-uml-integrat/uc-088-decidir-agrupacio-linies-factura-multiconcepte.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Activitats | No localitzat específicament a l’índex; cerca manual pendent | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Estats | No localitzat específicament a l’índex; cerca manual pendent | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Components | No localitzat específicament a l’índex; cerca manual pendent | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |

**Components localitzats al tall** (taula de contrast, no equivalència automàtica entre una classe conceptual i el seu substitut):

| Component / font | Signatures localitzades |
| --- | --- |
| [SharedReceiptWorkerBridge](../../../sif/src/Service/SharedReceiptWorkerBridge.php#L14) | `settle()` |
| [InvoiceRepository](../../../sif/src/Repository/InvoiceRepository.php#L13) | `findByIdempotencyKey()`, `statusProjection()`, `lockChainState()`, `createInvoiceGraph()` |

Una classe present nega una afirmació d’absència absoluta, però no prova integració, permisos de tots els callers o execució completa. Les fletxes i classes FINAL continuen essent disseny quan no hi ha correspondència acreditada.

## 4. Traçabilitat, proves i evidències

[Registre de decisions](../../../00-control/01-governanca/registre-decisions.md) · [Protocol UC](../../../00-control/04-auditories/protocol-auditoria-i-reorganitzacio-per-uc-2026-10-09.md) · [Evidència de la passada](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json)

**Proves de negoci:** NO EXECUTADES en aquesta passada. Els tests i resultats antics es conserven al seu SHA i no s’atribueixen a aquest tall. Identificar un test pel nom tampoc demostra cobertura.

**Dependències localitzades a la cerca de PR obertes** (títol/descricció consultats; canvis no incorporats aquí, sense certificació de CI o merge):

- [#962 · fix(UC-088): fail-closed del worker davant receptors fiscals múltiples explícits](https://github.com/orgmeriemprismacat-del/verifactu/pull/962).
- [#932 · test/docs(UC-088): consolidar contracte multiconcepte i límits multireceptor (NO-GO)](https://github.com/orgmeriemprismacat-del/verifactu/pull/932).
- [#961 · docs(UC-088): aprovar cobrament multireceptor i aparcar amics/llibres](https://github.com/orgmeriemprismacat-del/verifactu/pull/961).
- [#948 · \[APARCADA\] fix(UC-088): reserva IDPAG persistent a l'alta WEB de dues inscripcions](https://github.com/orgmeriemprismacat-del/verifactu/pull/948).

## 5. Pendents i criteri de tancament

Provar un rebut de 200 i dues cobertures de 100 sense crear dos CHARGE ni ocultar documents darrere d'un UUID escalar.

Aquest criteri és una prova d’acceptació proposada, **no un resultat PASS**. Cal completar inventari per pàgina/apartat, permisos efectius, fonts de dades/SQL, errors i recuperació, fiscalitat quan pertoqui, comunicacions, privacitat i concurrència amb evidència reproduïble. Es mantenen les decisions pendents de la fitxa, sense aprovar regles noves.

## 6. Documents conservats

Les fitxes i diagrames romanen a les ubicacions existents; només s’afegeix nota de vigència en els punts d’entrada. Els hashes anteriors i actuals són a l’evidència estructurada. No es creen fitxes ni UML buits duplicats.

**Estat de lliurament:** DOCUMENTAT parcial · IMPLEMENTAT només el que es referencia al codi · PROVAT no reexecutat · VERIFICAT estàtic acotat · DESPLEGAT no acreditat.

