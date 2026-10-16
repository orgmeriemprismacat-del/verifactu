# UC-001 · Revisió funcional parcial · 16/10/2026

**Emetre o reutilitzar factura** · [Portada](README.md) · [Fitxa existent](00-fitxa-i-estat-2026-10-09.md)

## 1. Identificació i estat

**DESENVOLUPAT:** tall local `5693958af0e6f79311f35b75797d9f0b5db231cd`. Revisió de frontera i contrast estàtic selectiu, sense auditoria exhaustiva de totes les pàgines/accions. ORIGINAL i ACTUAL PRODUCCIÓ no s’han contrastat en aquesta passada.

## 2. Fitxa funcional

**Continuació detallada de flux:** InvoiceService valida el payload; dins TransactionRunner bloqueja orígens, cerca reús i comprova cobertura; reserva número i cadena només en emissió nova; crea graf, pagament inicial si existeix, job PDF i auditoria abans de retornar projeccions separades.

**Correcció directa:** 14 revisions d’afirmacions a la [fitxa existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-001.md), amb IDs i fonts preservats; [registre abans/després](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

Emissió i reús són responsabilitat del nucli; document, cobrament i acceptació AEAT tenen estats separats. La fitxa no pot presentar la disponibilitat del PDF com a condició equivalent a factura emesa.

L’observació anterior precisa l’abast actual i preval sobre qualsevol afirmació històrica incompatible en aquest punt. La [fitxa original](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-001.md) conserva actors, pre/postcondicions, entrades/sortides, regles, fluxos/errors, dades, comunicacions i decisions amb els seus IDs. Les altres afirmacions «CONFIRMAT» no queden revalidades automàticament: són requisits/antecedents del seu tall.

## 3. UML existent i contrast de components

[Contrast de flux i UML actualitzat in situ](../../../documentacio-pendent-validacio/07-uml-integrat/uc-001-emetre-o-reutilitzar-factura.md). Flux i límits corregits al document existent; diagrames complets per acció encara pendents.

| Tipus | Peça conservada | Abast d’aquesta passada |
| --- | --- | --- |
| Casos d’ús | [Document existent](02-uml-actual-desenvolupat-i-final.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Classes | [Document existent](02-uml-actual-desenvolupat-i-final.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Seqüència | [Document existent](02-uml-actual-desenvolupat-i-final.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Activitats | [Document existent](02-uml-actual-desenvolupat-i-final.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Estats | [Document existent](02-uml-actual-desenvolupat-i-final.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Components | [Document existent](02-uml-actual-desenvolupat-i-final.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |

**Components localitzats al tall** (taula de contrast, no equivalència automàtica entre una classe conceptual i el seu substitut):

| Component / font | Signatures localitzades |
| --- | --- |
| [InvoiceService](../../../sif/src/Service/InvoiceService.php#L27) | `issueInvoice()`, `issueCourseInstallmentInvoice()`, `settleSharedConfirmedReceipt()` |
| [InvoiceRepository](../../../sif/src/Repository/InvoiceRepository.php#L13) | `findByIdempotencyKey()`, `statusProjection()`, `lockChainState()`, `createInvoiceGraph()` |

Una classe present nega una afirmació d’absència absoluta, però no prova integració, permisos de tots els callers o execució completa. Les fletxes i classes FINAL continuen essent disseny quan no hi ha correspondència acreditada.

## 4. Traçabilitat, proves i evidències

[Registre de decisions](../../../00-control/01-governanca/registre-decisions.md) · [Protocol UC](../../../00-control/04-auditories/protocol-auditoria-i-reorganitzacio-per-uc-2026-10-09.md) · [Evidència de la passada](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json)

**Proves de negoci:** NO EXECUTADES en aquesta passada. Els tests i resultats antics es conserven al seu SHA i no s’atribueixen a aquest tall. Identificar un test pel nom tampoc demostra cobertura.

**Dependències localitzades a la cerca de PR obertes** (títol/descricció consultats; canvis no incorporats aquí, sense certificació de CI o merge):

- [#939 · integration(UC-001): fiscal boundary, document reader and staged historical UI](https://github.com/orgmeriemprismacat-del/verifactu/pull/939).
- [#879 · fix(UC-001): tancar la via genèrica de rectificació i consolidar auditoria](https://github.com/orgmeriemprismacat-del/verifactu/pull/879).
- [#936 · fix(UC-001): client documental IPv6 TEST i límit cURL sense recuperar legacy](https://github.com/orgmeriemprismacat-del/verifactu/pull/936).

## 5. Pendents i criteri de tancament

Reintentar una emissió amb la mateixa clau i payload canviat; comprovar conflicte i absència de segon número, registre o cobrament.

Aquest criteri és una prova d’acceptació proposada, **no un resultat PASS**. Cal completar inventari per pàgina/apartat, permisos efectius, fonts de dades/SQL, errors i recuperació, fiscalitat quan pertoqui, comunicacions, privacitat i concurrència amb evidència reproduïble. Es mantenen les decisions pendents de la fitxa, sense aprovar regles noves.

## 6. Documents conservats

Les fitxes i diagrames romanen a les ubicacions existents; només s’afegeix nota de vigència en els punts d’entrada. Els hashes anteriors i actuals són a l’evidència estructurada. No es creen fitxes ni UML buits duplicats.

**Estat de lliurament:** DOCUMENTAT parcial · IMPLEMENTAT només el que es referencia al codi · PROVAT no reexecutat · VERIFICAT estàtic acotat · DESPLEGAT no acreditat.

