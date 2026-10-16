# UC-007 · Revisió funcional parcial · 16/10/2026

**Consultar factura, estat i document** · [Portada](README.md) · [Fitxa existent](00-fitxa-quatre-estats-i-inventari.md)

## 1. Identificació i estat

**DESENVOLUPAT:** tall local `5693958af0e6f79311f35b75797d9f0b5db231cd`. Revisió de frontera i contrast estàtic selectiu, sense auditoria exhaustiva de totes les pàgines/accions. ORIGINAL i ACTUAL PRODUCCIÓ no s’han contrastat en aquesta passada.

## 2. Fitxa funcional

**Continuació detallada de flux:** InvoiceQueryService valida criteris, consulta factura i relacions resoltes, aplica canView i project; search filtra cada candidat; els bytes d'un document es demanen separadament a InvoiceDocumentAccessService.

**Correcció directa:** 6 revisions d’afirmacions a la [fitxa existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-007.md), amb IDs i fonts preservats; [registre abans/després](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

Consulta de dades i lliurament de bytes són permisos i operacions diferents. Una relació fact_rels no concedeix automàticament accés a tots els participants d'una factura compartida.

L’observació anterior precisa l’abast actual i preval sobre qualsevol afirmació històrica incompatible en aquest punt. La [fitxa original](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-007.md) conserva actors, pre/postcondicions, entrades/sortides, regles, fluxos/errors, dades, comunicacions i decisions amb els seus IDs. Les altres afirmacions «CONFIRMAT» no queden revalidades automàticament: són requisits/antecedents del seu tall.

## 3. UML existent i contrast de components

[Contrast de flux i UML actualitzat in situ](../../../documentacio-pendent-validacio/07-uml-integrat/uc-007-consultar-factura-estat-document.md). Flux i límits corregits al document existent; diagrames complets per acció encara pendents.

| Tipus | Peça conservada | Abast d’aquesta passada |
| --- | --- | --- |
| Casos d’ús | [Document existent](01-uml-i-tracabilitat.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Classes | [Document existent](01-uml-i-tracabilitat.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Seqüència | [Document existent](01-uml-i-tracabilitat.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Activitats | [Document existent](01-uml-i-tracabilitat.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Estats | [Document existent](01-uml-i-tracabilitat.md) | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |
| Components | No localitzat específicament a l’índex; cerca manual pendent | Contingut complet i vistes DESENVOLUPAT/FINAL pendents de revalidació detallada. |

**Components localitzats al tall** (taula de contrast, no equivalència automàtica entre una classe conceptual i el seu substitut):

| Component / font | Signatures localitzades |
| --- | --- |
| [InvoiceQueryService](../../../sif/src/Service/InvoiceQueryService.php#L9) | `view()`, `search()` |
| [InvoiceDocumentAccessService](../../../sif/src/Service/InvoiceDocumentAccessService.php#L11) | `download()` |

Una classe present nega una afirmació d’absència absoluta, però no prova integració, permisos de tots els callers o execució completa. Les fletxes i classes FINAL continuen essent disseny quan no hi ha correspondència acreditada.

## 4. Traçabilitat, proves i evidències

[Registre de decisions](../../../00-control/01-governanca/registre-decisions.md) · [Protocol UC](../../../00-control/04-auditories/protocol-auditoria-i-reorganitzacio-per-uc-2026-10-09.md) · [Evidència de la passada](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json)

**Proves executades en aquesta passada (pures/offline):**

- [`php sif/tests/run-uc007-document-read-pure.php`](../../../sif/tests/run-uc007-document-read-pure.php): **8 PASS**, exit 0; pur/offline; sense BD real ni serveis externs.

Resultat limitat al runner i les fixtures; no cobreix tot el criteri d’acceptació següent. MySQL, HTTP, concurrència real i E2E no executats. Els resultats antics conserven el seu tall.

**Dependències localitzades a la cerca de PR obertes** (títol/descricció consultats; canvis no incorporats aquí, sense certificació de CI o merge):

- [#876 · fix(UC-007): cerques incompletes, documents buits i consolidació auditada](https://github.com/orgmeriemprismacat-del/verifactu/pull/876).

## 5. Pendents i criteri de tancament

Consultar la mateixa factura com operador i com participant; verificar projecció mínima i denegació de documents aliens.

Aquest criteri és una prova d’acceptació proposada, **no un resultat PASS**. Cal completar inventari per pàgina/apartat, permisos efectius, fonts de dades/SQL, errors i recuperació, fiscalitat quan pertoqui, comunicacions, privacitat i concurrència amb evidència reproduïble. Es mantenen les decisions pendents de la fitxa, sense aprovar regles noves.

## 6. Documents conservats

Les fitxes i diagrames romanen a les ubicacions existents; només s’afegeix nota de vigència en els punts d’entrada. Els hashes anteriors i actuals són a l’evidència estructurada. No es creen fitxes ni UML buits duplicats.

**Estat de lliurament:** DOCUMENTAT parcial · IMPLEMENTAT només el que es referencia al codi · PROVAT parcialment amb runner pur/offline · VERIFICAT estàtic acotat · DESPLEGAT no acreditat.

