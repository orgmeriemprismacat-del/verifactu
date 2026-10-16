# UC-016b · Revisió funcional parcial · 16/10/2026

**Treure participant després d'emetre** · [Portada](README.md) · [Fitxa existent](../../06-fitxes-funcionals/uc-016b.md)

## 1. Identificació i estat

**DESENVOLUPAT:** tall local `5693958af0e6f79311f35b75797d9f0b5db231cd`. Revisió de frontera i contrast estàtic selectiu, sense auditoria exhaustiva de totes les pàgines/accions. ORIGINAL i ACTUAL PRODUCCIÓ no s’han contrastat en aquesta passada.

## 2. Fitxa funcional

**Continuació detallada de flux:** El servei de retirada calcula un pla a partir de participant, imports atribuïts i política explícita; el pont canònic prepara decisió compatible; la retirada acadèmica, el corrector i el retorn requereixen executors i evidències separats.

**Correcció directa:** 14 revisions d’afirmacions a la [fitxa existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-016b.md), amb IDs i fonts preservats; [registre abans/després](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

Hi ha planificador i pont canònic de retirada. La baixa d'un membre no concedeix per si sola devolució de tota la factura ni autoritza a refer el preu dels altres.

L’observació anterior precisa l’abast actual i preval sobre qualsevol afirmació històrica incompatible en aquest punt. La [fitxa original](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-016b.md) conserva actors, pre/postcondicions, entrades/sortides, regles, fluxos/errors, dades, comunicacions i decisions amb els seus IDs. Les altres afirmacions «CONFIRMAT» no queden revalidades automàticament: són requisits/antecedents del seu tall.

## 3. UML existent i contrast de components

[Contrast de flux i UML actualitzat in situ](../../../documentacio-pendent-validacio/07-uml-integrat/uc-016b-treure-participant-grup-emes.md). Flux i límits corregits al document existent; diagrames complets per acció encara pendents.

| Tipus | Peça conservada | Abast d’aquesta passada |
| --- | --- | --- |
| Casos d’ús | [Document existent](../../07-uml-integrat/uc-016b-treure-participant-grup-emes.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Classes | [Document existent](../../07-uml-integrat/uc-016b-treure-participant-grup-emes.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Seqüència | [Document existent](../../07-uml-integrat/uc-016b-treure-participant-grup-emes.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Activitats | No localitzat específicament a l’índex; cerca manual pendent | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Estats | No localitzat específicament a l’índex; cerca manual pendent | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Components | No localitzat específicament a l’índex; cerca manual pendent | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |

**Components localitzats al tall** (taula de contrast, no equivalència automàtica entre una classe conceptual i el seu substitut):

| Component / font | Signatures localitzades |
| --- | --- |
| [GroupParticipantRemovalDecisionService](../../../sif/src/Service/GroupParticipantRemovalDecisionService.php#L7) | `plan()` |
| [GroupParticipantRemovalCanonicalBridge](../../../sif/src/Service/GroupParticipantRemovalCanonicalBridge.php#L8) | `buildDecision()` |

Una classe present nega una afirmació d’absència absoluta, però no prova integració, permisos de tots els callers o execució completa. Les fletxes i classes FINAL continuen essent disseny quan no hi ha correspondència acreditada.

## 4. Traçabilitat, proves i evidències

[Registre de decisions](../../../00-control/01-governanca/registre-decisions.md) · [Protocol UC](../../../00-control/04-auditories/protocol-auditoria-i-reorganitzacio-per-uc-2026-10-09.md) · [Evidència de la passada](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json)

**Proves executades en aquesta passada (pures/offline):**

- [`php sif/tests/run-uc016-removal-plan-pure.php`](../../../sif/tests/run-uc016-removal-plan-pure.php): **5 PASS**, exit 0; pur/offline; sense BD real ni serveis externs.

Resultat limitat al runner i les fixtures; no cobreix tot el criteri d’acceptació següent. MySQL, HTTP, concurrència real i E2E no executats. Els resultats antics conserven el seu tall.

La cerca limitada de PR no ha retornat un títol amb aquest ID exacte. Això **no prova absència de treball en altres branques o PR transversals**; reconsulta necessària abans de programar.


**PR relacionades per cas pare o dependència transversal** (no atribueixen integració o proves al tall local):

- [#976 · integration(UC-016): unificar GRUP #862/#882, #872, #899, #964 i #858](https://github.com/orgmeriemprismacat-del/verifactu/pull/976).
- [#872 · fix(UC-016): precisió fiscal GRUP i consolidació auditada sense solapaments](https://github.com/orgmeriemprismacat-del/verifactu/pull/872).

## 5. Pendents i criteri de tancament

Retirar un membre d'una factura compartida i comprovar import atribuït, política de repreu i preservació dels altres membres.

Aquest criteri és una prova d’acceptació proposada, **no un resultat PASS**. Cal completar inventari per pàgina/apartat, permisos efectius, fonts de dades/SQL, errors i recuperació, fiscalitat quan pertoqui, comunicacions, privacitat i concurrència amb evidència reproduïble. Es mantenen les decisions pendents de la fitxa, sense aprovar regles noves.

## 6. Documents conservats

Les fitxes i diagrames romanen a les ubicacions existents; només s’afegeix nota de vigència en els punts d’entrada. Els hashes anteriors i actuals són a l’evidència estructurada. No es creen fitxes ni UML buits duplicats.

**Estat de lliurament:** DOCUMENTAT parcial · IMPLEMENTAT només el que es referencia al codi · PROVAT parcialment amb runner pur/offline · VERIFICAT estàtic acotat · DESPLEGAT no acreditat.

