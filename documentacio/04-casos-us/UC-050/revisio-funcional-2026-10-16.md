# UC-050 · Revisió funcional parcial · 16/10/2026

**Crear, consultar, desactivar o caducar un enllaç de pagament** · [Portada](README.md) · [Fitxa existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-050.md)

## 1. Identificació i estat

**DESENVOLUPAT:** tall local `5693958af0e6f79311f35b75797d9f0b5db231cd`. Revisió de frontera i contrast estàtic selectiu, sense auditoria exhaustiva de totes les pàgines/accions. ORIGINAL i ACTUAL PRODUCCIÓ no s’han contrastat en aquesta passada.

## 2. Fitxa funcional

**Continuació detallada de flux:** issue genera token aleatori, desa hash i import contra operació pagable; resolve bloqueja token i operació, comprova estat/venciment/divisa/límit net i marca accés; revoke canvia estat. Cap mètode crea CHARGE o intenció TPV directament.

**Correcció directa:** 19 revisions d’afirmacions a la [fitxa existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-050.md), amb IDs i fonts preservats; [registre abans/després](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

issue, resolve i revoke ja existeixen; resolve valida estat, caducitat, operació, divisa i import. L'enllaç autoritza inici de pagament, no acredita cobrament.

L’observació anterior precisa l’abast actual i preval sobre qualsevol afirmació històrica incompatible en aquest punt. La [fitxa original](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-050.md) conserva actors, pre/postcondicions, entrades/sortides, regles, fluxos/errors, dades, comunicacions i decisions amb els seus IDs. Les altres afirmacions «CONFIRMAT» no queden revalidades automàticament: són requisits/antecedents del seu tall.

## 3. UML existent i contrast de components

[Contrast de flux i UML actualitzat in situ](../../../documentacio-pendent-validacio/07-uml-integrat/uc-050-cicle-enllac-pagament.md). Classes, seqüència i activitats del fragment DESENVOLUPAT reescrites; antecedent conservat desplegable.

| Tipus | Peça conservada | Abast d’aquesta passada |
| --- | --- | --- |
| Casos d’ús | [Document existent](../../../documentacio-pendent-validacio/07-uml-integrat/uc-050-cicle-enllac-pagament.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Classes | [Classes · fragment local](04-classes-fragment-desenvolupat.md) | DESENVOLUPAT parcial contrastat; FINAL i resta de la peça pendents. |
| Seqüència | [Seqüència · fragment local](05-sequencia-fragment-desenvolupat.md) | DESENVOLUPAT parcial contrastat; FINAL i resta de la peça pendents. |
| Activitats | [Activitats · fragment local](06-activitats-fragment-desenvolupat.md) | DESENVOLUPAT parcial contrastat; FINAL i resta de la peça pendents. |
| Estats | No localitzat específicament a l’índex; cerca manual pendent | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Components | No localitzat específicament a l’índex; cerca manual pendent | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |

**Components localitzats al tall** (taula de contrast, no equivalència automàtica entre una classe conceptual i el seu substitut):

| Component / font | Signatures localitzades |
| --- | --- |
| [PaymentLinkService](../../../sif/src/Service/PaymentLinkService.php#L11) | `issue()`, `resolve()`, `revoke()` |

Una classe present nega una afirmació d’absència absoluta, però no prova integració, permisos de tots els callers o execució completa. Les fletxes i classes FINAL continuen essent disseny quan no hi ha correspondència acreditada.

## 4. Traçabilitat, proves i evidències

[Registre de decisions](../../../00-control/01-governanca/registre-decisions.md) · [Protocol UC](../../../00-control/04-auditories/protocol-auditoria-i-reorganitzacio-per-uc-2026-10-09.md) · [Evidència de la passada](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json)

**Proves executades en aquesta passada (pures/offline):**

- [`php sif/tests/run-payment-link-exact-money-no-db.php`](../../../sif/tests/run-payment-link-exact-money-no-db.php): **4 PASS**, exit 0; pur/offline; sense BD real ni serveis externs.

Resultat limitat al runner i les fixtures; no cobreix tot el criteri d’acceptació següent. MySQL, HTTP, concurrència real i E2E no executats. Els resultats antics conserven el seu tall.

La cerca limitada de PR no ha retornat un títol amb aquest ID exacte. Això **no prova absència de treball en altres branques o PR transversals**; reconsulta necessària abans de programar.


## 5. Pendents i criteri de tancament

Resoldre token caducat/revocat i operació no pagable; comprovar bloqueig i no crear intenció o CHARGE.

Aquest criteri és una prova d’acceptació proposada, **no un resultat PASS**. Cal completar inventari per pàgina/apartat, permisos efectius, fonts de dades/SQL, errors i recuperació, fiscalitat quan pertoqui, comunicacions, privacitat i concurrència amb evidència reproduïble. Es mantenen les decisions pendents de la fitxa, sense aprovar regles noves.

## 6. Documents conservats

Les fitxes i diagrames romanen a les ubicacions existents; només s’afegeix nota de vigència en els punts d’entrada. Els hashes anteriors i actuals són a l’evidència estructurada. No es creen fitxes ni UML buits duplicats.

**Estat de lliurament:** DOCUMENTAT parcial · IMPLEMENTAT només el que es referencia al codi · PROVAT parcialment amb runner pur/offline · VERIFICAT estàtic acotat · DESPLEGAT no acreditat.

