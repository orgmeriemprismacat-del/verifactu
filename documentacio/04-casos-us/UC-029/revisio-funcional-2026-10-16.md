# UC-029 · Revisió funcional parcial · 16/10/2026

**Crear saldo** · [Portada](README.md) · [Fitxa existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-029.md)

## 1. Identificació i estat

**DESENVOLUPAT:** tall local `5693958af0e6f79311f35b75797d9f0b5db231cd`. Revisió de frontera i contrast estàtic selectiu, sense auditoria exhaustiva de totes les pàgines/accions. ORIGINAL i ACTUAL PRODUCCIÓ no s’han contrastat en aquesta passada.

## 2. Fitxa funcional

**Continuació detallada de flux:** CreditBalanceService valida creació, origen i identitat del saldo; quan hi ha inscripció origen relaciona el dret de fons; persisteix/reutilitza amb contracte idempotent, sense crear un ingrés nou.

**Correcció directa:** 11 revisions d’afirmacions a la [fitxa existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-029.md), amb IDs i fonts preservats; [registre abans/després](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

Crear saldo és constituir un dret amb origen i titular, no registrar diners nous. El llibre per inscripció ja té writer; la política de titularitat s'ha de verificar a cada caller.

L’observació anterior precisa l’abast actual i preval sobre qualsevol afirmació històrica incompatible en aquest punt. La [fitxa original](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-029.md) conserva actors, pre/postcondicions, entrades/sortides, regles, fluxos/errors, dades, comunicacions i decisions amb els seus IDs. Les altres afirmacions «CONFIRMAT» no queden revalidades automàticament: són requisits/antecedents del seu tall.

## 3. UML existent i contrast de components

[Contrast de flux i UML actualitzat in situ](../../../documentacio-pendent-validacio/07-uml-integrat/uc-029-crear-saldo.md). Flux i límits corregits al document existent; diagrames complets per acció encara pendents.

| Tipus | Peça conservada | Abast d’aquesta passada |
| --- | --- | --- |
| Casos d’ús | [Document existent](../../../documentacio-pendent-validacio/07-uml-integrat/uc-029-crear-saldo.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Classes | [Document existent](../../../documentacio-pendent-validacio/07-uml-integrat/uc-029-crear-saldo.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Seqüència | [Document existent](../../../documentacio-pendent-validacio/07-uml-integrat/uc-029-crear-saldo.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Activitats | No localitzat específicament a l’índex; cerca manual pendent | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Estats | No localitzat específicament a l’índex; cerca manual pendent | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Components | No localitzat específicament a l’índex; cerca manual pendent | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |

**Components localitzats al tall** (taula de contrast, no equivalència automàtica entre una classe conceptual i el seu substitut):

| Component / font | Signatures localitzades |
| --- | --- |
| [CreditBalanceService](../../../sif/src/Service/CreditBalanceService.php#L14) | `createCredit()`, `createCreditInTransaction()`, `applyCreditByUuid()`, `applyCreditByNumVisible()`, `applyCreditByUuidInTransaction()`, `applyCreditByNumVisibleInTransaction()` |
| [EnrollmentFundMovementRepository](../../../sif/src/Repository/EnrollmentFundMovementRepository.php#L8) | `invoiceHasEnrollmentCoverage()`, `findExternalAllocationsForPayment()`, `findFundAllocationsForInvoiceLine()`, `lockPayment()`, `findInvoiceLineForInscription()`, `insertOrReuseExternalAllocation()`, `insertOrReuseCompensationAllocation()`, `insertOrReuseCreditCompensationAllocation()` |

Una classe present nega una afirmació d’absència absoluta, però no prova integració, permisos de tots els callers o execució completa. Les fletxes i classes FINAL continuen essent disseny quan no hi ha correspondència acreditada.

## 4. Traçabilitat, proves i evidències

[Registre de decisions](../../../00-control/01-governanca/registre-decisions.md) · [Protocol UC](../../../00-control/04-auditories/protocol-auditoria-i-reorganitzacio-per-uc-2026-10-09.md) · [Evidència de la passada](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json)

**Proves de negoci:** NO EXECUTADES en aquesta passada. Els tests i resultats antics es conserven al seu SHA i no s’atribueixen a aquest tall. Identificar un test pel nom tampoc demostra cobertura.

La cerca limitada de PR no ha retornat un títol amb aquest ID exacte. Això **no prova absència de treball en altres branques o PR transversals**; reconsulta necessària abans de programar.


## 5. Pendents i criteri de tancament

Crear saldo amb origen insuficient i repetir la mateixa clau amb import diferent, exigint rollback o conflicte.

Aquest criteri és una prova d’acceptació proposada, **no un resultat PASS**. Cal completar inventari per pàgina/apartat, permisos efectius, fonts de dades/SQL, errors i recuperació, fiscalitat quan pertoqui, comunicacions, privacitat i concurrència amb evidència reproduïble. Es mantenen les decisions pendents de la fitxa, sense aprovar regles noves.

## 6. Documents conservats

Les fitxes i diagrames romanen a les ubicacions existents; només s’afegeix nota de vigència en els punts d’entrada. Els hashes anteriors i actuals són a l’evidència estructurada. No es creen fitxes ni UML buits duplicats.

**Estat de lliurament:** DOCUMENTAT parcial · IMPLEMENTAT només el que es referencia al codi · PROVAT no reexecutat · VERIFICAT estàtic acotat · DESPLEGAT no acreditat.

