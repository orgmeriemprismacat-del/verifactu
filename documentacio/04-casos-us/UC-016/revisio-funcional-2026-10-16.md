# UC-016 · Revisió funcional parcial · 16/10/2026

**Facturar grup** · [Portada](README.md) · [Fitxa existent](01-fitxa-tracabilitat-2026-10-09.md)

## 1. Identificació i estat

**DESENVOLUPAT:** tall local `5693958af0e6f79311f35b75797d9f0b5db231cd`. Revisió de frontera i contrast estàtic selectiu, sense auditoria exhaustiva de totes les pàgines/accions. ORIGINAL i ACTUAL PRODUCCIÓ no s’han contrastat en aquesta passada.

## 2. Fitxa funcional

**Continuació detallada de flux:** GroupInvoiceCommercialStager prepara obligació, participants i receptor; el servei d'intenció conserva el snapshot de grup; el rebut confirmat es distribueix segons cobertura i fons; el suport a receptors plurals continua separat de monoreceptor.

**Correcció directa:** 14 revisions d’afirmacions a la [fitxa existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-016.md), amb IDs i fonts preservats; [registre abans/després](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

Grup, pagador, responsable i receptor fiscal són identitats diferents. El suport monoreceptor local no acredita un executor de diverses factures noves per receptors diferents.

L’observació anterior precisa l’abast actual i preval sobre qualsevol afirmació històrica incompatible en aquest punt. La [fitxa original](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-016.md) conserva actors, pre/postcondicions, entrades/sortides, regles, fluxos/errors, dades, comunicacions i decisions amb els seus IDs. Les altres afirmacions «CONFIRMAT» no queden revalidades automàticament: són requisits/antecedents del seu tall.

## 3. UML existent i contrast de components

[Contrast de flux i UML actualitzat in situ](../../../documentacio-pendent-validacio/07-uml-integrat/uc-016-f118-group-commercial-staging-2026-10-08.md). Flux i límits corregits al document existent; diagrames complets per acció encara pendents.

| Tipus | Peça conservada | Abast d’aquesta passada |
| --- | --- | --- |
| Casos d’ús | [Document existent](02-uml-actual-final-2026-10-09.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Classes | [Document existent](02-uml-actual-final-2026-10-09.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Seqüència | [Document existent](02-uml-actual-final-2026-10-09.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Activitats | [Document existent](02-uml-actual-final-2026-10-09.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Estats | [Document existent](02-uml-actual-final-2026-10-09.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Components | No localitzat específicament a l’índex; cerca manual pendent | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |

**Components localitzats al tall** (taula de contrast, no equivalència automàtica entre una classe conceptual i el seu substitut):

| Component / font | Signatures localitzades |
| --- | --- |
| [GroupInvoiceCommercialStager](../../../sif/src/Service/GroupInvoiceCommercialStager.php#L13) | `stageAndEnrich()` |
| [RedsysGroupPaymentIntentService](../../../sif/src/Service/RedsysGroupPaymentIntentService.php#L11) | `create()` |

Una classe present nega una afirmació d’absència absoluta, però no prova integració, permisos de tots els callers o execució completa. Les fletxes i classes FINAL continuen essent disseny quan no hi ha correspondència acreditada.

## 4. Traçabilitat, proves i evidències

[Registre de decisions](../../../00-control/01-governanca/registre-decisions.md) · [Protocol UC](../../../00-control/04-auditories/protocol-auditoria-i-reorganitzacio-per-uc-2026-10-09.md) · [Evidència de la passada](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json)

**Proves de negoci:** NO EXECUTADES en aquesta passada. Els tests i resultats antics es conserven al seu SHA i no s’atribueixen a aquest tall. Identificar un test pel nom tampoc demostra cobertura.

**Dependències localitzades a la cerca de PR obertes** (títol/descricció consultats; canvis no incorporats aquí, sense certificació de CI o merge):

- [#976 · integration(UC-016): unificar GRUP #862/#882, #872, #899, #964 i #858](https://github.com/orgmeriemprismacat-del/verifactu/pull/976).
- [#862 · fix(P1 UC-016): productor outbox atòmic de rebut GRUP i preflight de contacte](https://github.com/orgmeriemprismacat-del/verifactu/pull/862).
- [#964 · fix(UC-016): cURL, cèntims i coherència de saldo GRUP abans de Redsys](https://github.com/orgmeriemprismacat-del/verifactu/pull/964).
- [#872 · fix(UC-016): precisió fiscal GRUP i consolidació auditada sense solapaments](https://github.com/orgmeriemprismacat-del/verifactu/pull/872).
- [#858 · docs(UC-016): regla de factura única SUPERADA i antecedent conservat](https://github.com/orgmeriemprismacat-del/verifactu/pull/858).

## 5. Pendents i criteri de tancament

Provar dues fraccions, factura prèvia i pagador diferent; rebutjar multireceptor no suportat abans del CHARGE.

Aquest criteri és una prova d’acceptació proposada, **no un resultat PASS**. Cal completar inventari per pàgina/apartat, permisos efectius, fonts de dades/SQL, errors i recuperació, fiscalitat quan pertoqui, comunicacions, privacitat i concurrència amb evidència reproduïble. Es mantenen les decisions pendents de la fitxa, sense aprovar regles noves.

## 6. Documents conservats

Les fitxes i diagrames romanen a les ubicacions existents; només s’afegeix nota de vigència en els punts d’entrada. Els hashes anteriors i actuals són a l’evidència estructurada. No es creen fitxes ni UML buits duplicats.

**Estat de lliurament:** DOCUMENTAT parcial · IMPLEMENTAT només el que es referencia al codi · PROVAT no reexecutat · VERIFICAT estàtic acotat · DESPLEGAT no acreditat.

