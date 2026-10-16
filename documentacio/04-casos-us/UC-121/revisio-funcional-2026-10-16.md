# UC-121 · Revisió funcional parcial · 16/10/2026

**Repreuar o renovar una reserva caducada abans del pagament** · [Portada](README.md) · [Fitxa existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-121.md)

## 1. Identificació i estat

**DESENVOLUPAT:** tall local `5693958af0e6f79311f35b75797d9f0b5db231cd`. Revisió de frontera i contrast estàtic selectiu, sense auditoria exhaustiva de totes les pàgines/accions. ORIGINAL i ACTUAL PRODUCCIÓ no s’han contrastat en aquesta passada.

## 2. Fitxa funcional

**Continuació detallada de flux:** resolve denega enllaç/operació vençuts segons comparació estricta menor; el callback usa venciment menor o igual per posar primera autorització en REVIEW. Cap d'aquests mètodes repreua i renova una reserva amb nova acceptació.

**Correcció directa:** 15 revisions d’afirmacions a la [fitxa existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-121.md), amb IDs i fonts preservats; [registre abans/després](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

resolve comprova venciment d'enllaç i operació; això no és repreuar i renovar una reserva amb nova acceptació. Un callback d'ingrés tardà necessita reconciliació diferenciada.

L’observació anterior precisa l’abast actual i preval sobre qualsevol afirmació històrica incompatible en aquest punt. La [fitxa original](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-121.md) conserva actors, pre/postcondicions, entrades/sortides, regles, fluxos/errors, dades, comunicacions i decisions amb els seus IDs. Les altres afirmacions «CONFIRMAT» no queden revalidades automàticament: són requisits/antecedents del seu tall.

## 3. UML existent i contrast de components

[Contrast de flux i UML actualitzat in situ](../../../documentacio-pendent-validacio/07-uml-integrat/uc-121-repreuar-renovar-reserva-caducada.md). Classes, seqüència i activitats del fragment DESENVOLUPAT reescrites; antecedent conservat desplegable.

| Tipus | Peça conservada | Abast d’aquesta passada |
| --- | --- | --- |
| Casos d’ús | [Document existent](../../../documentacio-pendent-validacio/07-uml-integrat/uc-121-repreuar-renovar-reserva-caducada.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Classes | [Classes · fragment local](04-classes-fragment-desenvolupat.md) | DESENVOLUPAT parcial contrastat; FINAL i resta de la peça pendents. |
| Seqüència | [Seqüència · fragment local](05-sequencia-fragment-desenvolupat.md) | DESENVOLUPAT parcial contrastat; FINAL i resta de la peça pendents. |
| Activitats | [Activitats · fragment local](06-activitats-fragment-desenvolupat.md) | DESENVOLUPAT parcial contrastat; FINAL i resta de la peça pendents. |
| Estats | No localitzat específicament a l’índex; cerca manual pendent | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Components | No localitzat específicament a l’índex; cerca manual pendent | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |

**Components localitzats al tall** (taula de contrast, no equivalència automàtica entre una classe conceptual i el seu substitut):

| Component / font | Signatures localitzades |
| --- | --- |
| [PaymentLinkService](../../../sif/src/Service/PaymentLinkService.php#L11) | `issue()`, `resolve()`, `revoke()` |
| [RedsysPaymentIntentService](../../../sif/src/Service/RedsysPaymentIntentService.php#L9) | `create()` |

Una classe present nega una afirmació d’absència absoluta, però no prova integració, permisos de tots els callers o execució completa. Les fletxes i classes FINAL continuen essent disseny quan no hi ha correspondència acreditada.

## 4. Traçabilitat, proves i evidències

[Registre de decisions](../../../00-control/01-governanca/registre-decisions.md) · [Protocol UC](../../../00-control/04-auditories/protocol-auditoria-i-reorganitzacio-per-uc-2026-10-09.md) · [Evidència de la passada](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json)

**Proves de negoci:** NO EXECUTADES en aquesta passada. Els tests i resultats antics es conserven al seu SHA i no s’atribueixen a aquest tall. Identificar un test pel nom tampoc demostra cobertura.

La cerca limitada de PR no ha retornat un títol amb aquest ID exacte. Això **no prova absència de treball en altres branques o PR transversals**; reconsulta necessària abans de programar.


## 5. Pendents i criteri de tancament

Caducar reserva, preparar nova oferta i provar ingrés tardà sobre l'antiga sense cobrar dues vegades.

Aquest criteri és una prova d’acceptació proposada, **no un resultat PASS**. Cal completar inventari per pàgina/apartat, permisos efectius, fonts de dades/SQL, errors i recuperació, fiscalitat quan pertoqui, comunicacions, privacitat i concurrència amb evidència reproduïble. Es mantenen les decisions pendents de la fitxa, sense aprovar regles noves.

## 6. Documents conservats

Les fitxes i diagrames romanen a les ubicacions existents; només s’afegeix nota de vigència en els punts d’entrada. Els hashes anteriors i actuals són a l’evidència estructurada. No es creen fitxes ni UML buits duplicats.

**Estat de lliurament:** DOCUMENTAT parcial · IMPLEMENTAT només el que es referencia al codi · PROVAT no reexecutat · VERIFICAT estàtic acotat · DESPLEGAT no acreditat.

