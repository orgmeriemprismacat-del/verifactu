# UC-020 · Revisió funcional parcial · 16/10/2026

**Aplicar Alumne PrisMa** · [Portada](README.md) · [Fitxa existent](README-abans-format-v1-2026-10-16.md)

## 1. Identificació i estat

**DESENVOLUPAT:** tall local `5693958af0e6f79311f35b75797d9f0b5db231cd`. Revisió de frontera i contrast estàtic selectiu, sense auditoria exhaustiva de totes les pàgines/accions. ORIGINAL i ACTUAL PRODUCCIÓ no s’han contrastat en aquesta passada.

## 2. Fitxa funcional

**Continuació detallada de flux:** La policy avalua historial d'Alumne PrisMa; el checkout prepara oferta i intenció amb preu autoritatiu; els canvis de tarifa/fallback necessiten conservar versió i estat de validació; les PR de denegació no s'incorporen per citar-les.

**Correcció directa:** 5 revisions d’afirmacions a la [fitxa existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-020.md), amb IDs i fonts preservats; [registre abans/després](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

Elegibilitat Alumne PrisMa i oferta congelada són anteriors al cobrament. El fallback després de denegar un altre descompte té PR oberta i no es pot donar per integrat.

L’observació anterior precisa l’abast actual i preval sobre qualsevol afirmació històrica incompatible en aquest punt. La [fitxa original](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-020.md) conserva actors, pre/postcondicions, entrades/sortides, regles, fluxos/errors, dades, comunicacions i decisions amb els seus IDs. Les altres afirmacions «CONFIRMAT» no queden revalidades automàticament: són requisits/antecedents del seu tall.

## 3. UML existent i contrast de components

[Contrast de flux i UML actualitzat in situ](../../../documentacio-pendent-validacio/07-uml-integrat/uc-020-aplicar-alumne-prisma.md). Flux i límits corregits al document existent; diagrames complets per acció encara pendents.

| Tipus | Peça conservada | Abast d’aquesta passada |
| --- | --- | --- |
| Casos d’ús | [Document existent](../../../documentacio-pendent-validacio/07-uml-integrat/uc-020-aplicar-alumne-prisma.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Classes | [Document existent](uc-020-classes-actual-final.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Seqüència | [Document existent](uc-020-sequencies-actual-final.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Activitats | [Document existent](uc-020-activitats-pagines-actual-final.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Estats | [Document existent](../../../documentacio-pendent-validacio/07-uml-integrat/uc-020-aplicar-alumne-prisma.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Components | [Document existent](uc-020-classes-actual-final.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |

**Components localitzats al tall** (taula de contrast, no equivalència automàtica entre una classe conceptual i el seu substitut):

| Component / font | Signatures localitzades |
| --- | --- |
| [PrismaStudentCourseCheckoutService](../../../sif/src/Service/PrismaStudentCourseCheckoutService.php#L28) | `stageAndCreateIntent()` |
| [PrismaStudentDiscountPolicy](../../../sif/src/Domain/PrismaStudentDiscountPolicy.php#L13) | `evaluate()` |

Una classe present nega una afirmació d’absència absoluta, però no prova integració, permisos de tots els callers o execució completa. Les fletxes i classes FINAL continuen essent disseny quan no hi ha correspondència acreditada.

## 4. Traçabilitat, proves i evidències

[Registre de decisions](../../../00-control/01-governanca/registre-decisions.md) · [Protocol UC](../../../00-control/04-auditories/protocol-auditoria-i-reorganitzacio-per-uc-2026-10-09.md) · [Evidència de la passada](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json)

**Proves de negoci:** NO EXECUTADES en aquesta passada. Els tests i resultats antics es conserven al seu SHA i no s’atribueixen a aquest tall. Identificar un test pel nom tampoc demostra cobertura.

**Dependències localitzades a la cerca de PR obertes** (títol/descricció consultats; canvis no incorporats aquí, sense certificació de CI o merge):

- [#963 · fix(UC-020): fallback automàtic Alumne PrisMa després de denegació](https://github.com/orgmeriemprismacat-del/verifactu/pull/963).
- [#940 · docs(UC-020/020a-d): tall estàtic verificat, barrera P05 i dependències](https://github.com/orgmeriemprismacat-del/verifactu/pull/940).

## 5. Pendents i criteri de tancament

Denegar un descompte incompatible i verificar tarifa resultant, consentiment i nou enllaç sense alterar la compra anterior.

Aquest criteri és una prova d’acceptació proposada, **no un resultat PASS**. Cal completar inventari per pàgina/apartat, permisos efectius, fonts de dades/SQL, errors i recuperació, fiscalitat quan pertoqui, comunicacions, privacitat i concurrència amb evidència reproduïble. Es mantenen les decisions pendents de la fitxa, sense aprovar regles noves.

## 6. Documents conservats

Les fitxes i diagrames romanen a les ubicacions existents; només s’afegeix nota de vigència en els punts d’entrada. Els hashes anteriors i actuals són a l’evidència estructurada. No es creen fitxes ni UML buits duplicats.

**Estat de lliurament:** DOCUMENTAT parcial · IMPLEMENTAT només el que es referencia al codi · PROVAT no reexecutat · VERIFICAT estàtic acotat · DESPLEGAT no acreditat.

