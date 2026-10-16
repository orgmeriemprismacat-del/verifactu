# UC-006 · Revisió funcional parcial · 16/10/2026

**Registrar devolució, saldo o compensació** · [Portada](README.md) · [Fitxa existent](01-fitxa-funcional-i-tracabilitat.md)

## 1. Identificació i estat

**DESENVOLUPAT:** tall local `5693958af0e6f79311f35b75797d9f0b5db231cd`. Revisió de frontera i contrast estàtic selectiu, sense auditoria exhaustiva de totes les pàgines/accions. ORIGINAL i ACTUAL PRODUCCIÓ no s’han contrastat en aquesta passada.

## 2. Fitxa funcional

**Continuació detallada de flux:** Els coordinadors de baixa/canvi resolen estat i decisió; els executors econòmics invoquen devolució, saldo o compensació segons el pla i la procedència dels fons; la fase acadèmica requereix resultat autoritzat, no només pla PLANNED.

**Correcció directa:** flux aclarit a la fitxa específica, sense forçar IDs de plantilla a la [fitxa existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-006.md), amb IDs i fonts preservats; [registre abans/després](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

Els executors econòmics de canvi i baixa ja són al codi local. Queden superades les negacions generals de la seva existència; això no acredita ingrés o devolució bancaris ni tota la cadena acadèmica.

L’observació anterior precisa l’abast actual i preval sobre qualsevol afirmació històrica incompatible en aquest punt. La [fitxa original](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-006.md) conserva actors, pre/postcondicions, entrades/sortides, regles, fluxos/errors, dades, comunicacions i decisions amb els seus IDs. Les altres afirmacions «CONFIRMAT» no queden revalidades automàticament: són requisits/antecedents del seu tall.

## 3. UML existent i contrast de components

[Contrast de flux i UML actualitzat in situ](../../../documentacio-pendent-validacio/07-uml-integrat/uc-006-devolucio-saldo-compensacio.md). Flux i límits corregits al document existent; diagrames complets per acció encara pendents.

| Tipus | Peça conservada | Abast d’aquesta passada |
| --- | --- | --- |
| Casos d’ús | [Document existent](02-uml-actual-main-i-final-candidat.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Classes | [Document existent](02-uml-actual-main-i-final-candidat.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Seqüència | [Document existent](02-uml-actual-main-i-final-candidat.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Activitats | [Document existent](02-uml-actual-main-i-final-candidat.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Estats | [Document existent](02-uml-actual-main-i-final-candidat.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Components | [Document existent](02-uml-actual-main-i-final-candidat.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |

**Components localitzats al tall** (taula de contrast, no equivalència automàtica entre una classe conceptual i el seu substitut):

| Component / font | Signatures localitzades |
| --- | --- |
| [CourseChangeEconomicExecutionService](../../../sif/src/Service/CourseChangeEconomicExecutionService.php#L10) | `execute()` |
| [EnrollmentCancellationExecutionService](../../../sif/src/Service/EnrollmentCancellationExecutionService.php#L14) | `execute()` |

Una classe present nega una afirmació d’absència absoluta, però no prova integració, permisos de tots els callers o execució completa. Les fletxes i classes FINAL continuen essent disseny quan no hi ha correspondència acreditada.

## 4. Traçabilitat, proves i evidències

[Registre de decisions](../../../00-control/01-governanca/registre-decisions.md) · [Protocol UC](../../../00-control/04-auditories/protocol-auditoria-i-reorganitzacio-per-uc-2026-10-09.md) · [Evidència de la passada](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json)

**Proves de negoci:** NO EXECUTADES en aquesta passada. Els tests i resultats antics es conserven al seu SHA i no s’atribueixen a aquest tall. Identificar un test pel nom tampoc demostra cobertura.

**Dependències localitzades a la cerca de PR obertes** (títol/descricció consultats; canvis no incorporats aquí, sense certificació de CI o merge):

- [#852 · feat(F-03/UC-006): assumpció escolar atòmica, revocació i administració (NO-GO)](https://github.com/orgmeriemprismacat-del/verifactu/pull/852).
- [#905 · fix(UC-006): tallar REFUND Redsys sense evidència autoritativa en baixes](https://github.com/orgmeriemprismacat-del/verifactu/pull/905).

## 5. Pendents i criteri de tancament

Fer fallar la materialització econòmica i comprovar que el cas no es presenta com a complet ni habilita la fase acadèmica.

Aquest criteri és una prova d’acceptació proposada, **no un resultat PASS**. Cal completar inventari per pàgina/apartat, permisos efectius, fonts de dades/SQL, errors i recuperació, fiscalitat quan pertoqui, comunicacions, privacitat i concurrència amb evidència reproduïble. Es mantenen les decisions pendents de la fitxa, sense aprovar regles noves.

## 6. Documents conservats

Les fitxes i diagrames romanen a les ubicacions existents; només s’afegeix nota de vigència en els punts d’entrada. Els hashes anteriors i actuals són a l’evidència estructurada. No es creen fitxes ni UML buits duplicats.

**Estat de lliurament:** DOCUMENTAT parcial · IMPLEMENTAT només el que es referencia al codi · PROVAT no reexecutat · VERIFICAT estàtic acotat · DESPLEGAT no acreditat.

