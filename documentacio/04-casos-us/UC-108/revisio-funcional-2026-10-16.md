# UC-108 · Revisió funcional parcial · 16/10/2026

**Registrar un tastet o repte gratuït com a operació no facturable** · [Portada](README.md) · [Fitxa existent](00-auditoria-i-fitxa-2026-10-09.md)

## 1. Identificació i estat

**DESENVOLUPAT:** tall local `5693958af0e6f79311f35b75797d9f0b5db231cd`. Revisió de frontera i contrast estàtic selectiu, sense auditoria exhaustiva de totes les pàgines/accions. ORIGINAL i ACTUAL PRODUCCIÓ no s’han contrastat en aquesta passada.

## 2. Fitxa funcional

**Continuació detallada de flux:** InscripcioTastet prepara la superfície gratuïta; alta, confirmació, mailing i matrícula són etapes separades dels handlers WEB. La lectura d'aquesta classe no acredita tota l'atomicitat d'alta ni integració Moodle.

**Correcció directa:** flux aclarit a la fitxa específica, sense forçar IDs de plantilla a la [fitxa existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-108.md), amb IDs i fonts preservats; [registre abans/després](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

L'alta gratuïta no genera factura ni cobrament; consentiment, confirmació i matrícula continuen essent estats diferenciats. Les PR de recuperació i bloqueig d'altes no es donen per integrades.

L’observació anterior precisa l’abast actual i preval sobre qualsevol afirmació històrica incompatible en aquest punt. La [fitxa original](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-108.md) conserva actors, pre/postcondicions, entrades/sortides, regles, fluxos/errors, dades, comunicacions i decisions amb els seus IDs. Les altres afirmacions «CONFIRMAT» no queden revalidades automàticament: són requisits/antecedents del seu tall.

## 3. UML existent i contrast de components

[Contrast de flux i UML actualitzat in situ](../../../documentacio-pendent-validacio/07-uml-integrat/uc-108-implementacio-hardening-2026-09-29.md). Flux i límits corregits al document existent; diagrames complets per acció encara pendents.

| Tipus | Peça conservada | Abast d’aquesta passada |
| --- | --- | --- |
| Casos d’ús | [Document existent](13-prova-integrada-cinc-classes-2026-10-10.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Classes | [Document existent](01-uml-actual-final-reconciliats.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Seqüència | [Document existent](01-uml-actual-final-reconciliats.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Activitats | [Document existent](01-uml-actual-final-reconciliats.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Estats | No localitzat específicament a l’índex; cerca manual pendent | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Components | No localitzat específicament a l’índex; cerca manual pendent | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |

**Components localitzats al tall** (taula de contrast, no equivalència automàtica entre una classe conceptual i el seu substitut):

| Component / font | Signatures localitzades |
| --- | --- |
| [InscripcioTastet](../../../web/InscripcioTastet.php#L3) | `mostrar()`, `mostrarSelect()` |

Una classe present nega una afirmació d’absència absoluta, però no prova integració, permisos de tots els callers o execució completa. Les fletxes i classes FINAL continuen essent disseny quan no hi ha correspondència acreditada.

## 4. Traçabilitat, proves i evidències

[Registre de decisions](../../../00-control/01-governanca/registre-decisions.md) · [Protocol UC](../../../00-control/04-auditories/protocol-auditoria-i-reorganitzacio-per-uc-2026-10-09.md) · [Evidència de la passada](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json)

**Proves de negoci:** NO EXECUTADES en aquesta passada. Els tests i resultats antics es conserven al seu SHA i no s’atribueixen a aquest tall. Identificar un test pel nom tampoc demostra cobertura.

**Dependències localitzades a la cerca de PR obertes** (títol/descricció consultats; canvis no incorporats aquí, sense certificació de CI o merge):

- [#910 · fix(UC-108): impedir reintents cecs del POST de tastets](https://github.com/orgmeriemprismacat-del/verifactu/pull/910).
- [#869 · \[UC-108\] Consolidar confirmació segura i recuperació, sense habilitar altes](https://github.com/orgmeriemprismacat-del/verifactu/pull/869).

## 5. Pendents i criteri de tancament

Simular timeout del POST i reprendre sense alta, mailing ni matrícula duplicats.

Aquest criteri és una prova d’acceptació proposada, **no un resultat PASS**. Cal completar inventari per pàgina/apartat, permisos efectius, fonts de dades/SQL, errors i recuperació, fiscalitat quan pertoqui, comunicacions, privacitat i concurrència amb evidència reproduïble. Es mantenen les decisions pendents de la fitxa, sense aprovar regles noves.

## 6. Documents conservats

Les fitxes i diagrames romanen a les ubicacions existents; només s’afegeix nota de vigència en els punts d’entrada. Els hashes anteriors i actuals són a l’evidència estructurada. No es creen fitxes ni UML buits duplicats.

**Estat de lliurament:** DOCUMENTAT parcial · IMPLEMENTAT només el que es referencia al codi · PROVAT no reexecutat · VERIFICAT estàtic acotat · DESPLEGAT no acreditat.

