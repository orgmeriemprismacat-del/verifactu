# DEC-INTRA-CONSULTES-PAGAMENTS-WEB-FIRST-2026-11-20-03

**Data d'aprovació:** 20/11/2026.
**Estat de la decisió:** ACORDADA expressament per la responsable en aquesta conversa: «sempre que es pugui utilitzarem els apagar i pagament. si no hi ha altre remei utilitzarem el sif».
**Àmbit:** criteri transversal de lectura de l'estat de pagament en la recuperació de funcionalitats de la **intranet de gestió** de PrisMa. Amplia l'abast de [DEC-INTRA-AVISOS-WEB-FIRST-2026-11-20-02](DEC-INTRA-AVISOS-WEB-FIRST-2026-11-20-02.md) més enllà dels avisos habituals. **SUPERADA per a aquests lectors** l'obligació inicial d'utilitzar sempre la projecció SIF d'UC-042 a [DEC-INTRA-AVISOS-LECTURA-SIF-2026-11-20-01](DEC-INTRA-AVISOS-LECTURA-SIF-2026-11-20-01.md).

## Problema i objectiu

Molts apartats de la intranet només han de saber si una inscripció consta pagada, parcialment pagada o pendent, per mostrar una informació, filtrar una llista o decidir si cal afegir a una comunicació l'apartat «com pagar». Fer dependre sistemàticament aquestes consultes del SIF complicaria la recuperació de funcionalitats i bloquejaria inscripcions encara sense factura.

## Regla transversal acordada

1. **Primera opció: WEB.** Si per a la funcionalitat n'hi ha prou amb la informació de `WEB.inscripcions`, consultar `A_PAGAR` i `PAGAMENT` de la **matrícula exacta**, com al codi original, i aplicar els seus criteris acadèmics i comercials associats. Són imports comercials per a visualització i preparació de missatges, no acreditació fiscal d'un cobrament.
2. **SIF només quan sigui necessari.** Si la consulta al WEB no permet determinar l'estat de forma coherent, hi ha sospita de desfasament de la projecció, una operació especial, pagador compartit, devolució, rectificativa, compensació, canvi, baixa, o cal comprovar el cobrament real o el deute jurídicament exigible, utilitzar el circuit SIF que correspongui. No fer consultes SIF preventives per defecte per a cada fila d'una llista ordinària.
3. **Sense fallback insegur.** Si ni WEB ni el servei econòmic apropiat poden acreditar la informació necessària, indicar `REVISAR`; no afirmar deutes ni confirmar pagaments a partir de valors incomplets o inconsistents. No deduir de `A_PAGAR - PAGAMENT` un deute fiscal quan l'acció implica reclamació, baixa, devolució o liquidació.
4. **Escriptures econòmiques separades.** `issueInvoice()`, `registerPayment()`, rectificatives, devolucions i conciliació segueixen els fluxos canònics SIF. No autoritza escriure directament a `A_PAGAR` o `PAGAMENT` des de la intranet, duplicar cobraments ni substituir els mecanismes postcommit de projecció cap al WEB.
5. **Correus i enllaços.** En comunicacions corrents, conservar la plantilla habitual i afegir el bloc de maneres de pagar només quan pertoqui segons les dades verificades. Els enllaços han de sortir dels productors autoritzats; mai construir-los de manera inventada. Permisos, sessió, POST, CSRF, destinatari correcte, cua i idempotència es mantenen com a requisits independents.
6. **Abast de la recuperació actual:** continuar excloent Passar pagaments, Factures, Consulta info i Canvi de curs del lot de restauració dels altres apartats; no canvia les seves regles aprovades.

## Exemple operatiu

- Curs ordinari amb `A_PAGAR = 80.00`, `PAGAMENT = 80.00`: no afegir instruccions de pagament.
- Curs ordinari amb `A_PAGAR = 80.00`, `PAGAMENT = 20.00`: per a un avís habitual, preparar el bloc de pagament restant de 60.00 €; per a una reclamació formal, validar les dades fiscals i el pagador quan sigui necessari.
- Curs ordinari amb `A_PAGAR = 80.00`, `PAGAMENT = 0.00`, encara sense factura: es pot preparar l'avís sense exigir una factura SIF.
- Cas amb un pagament SIF confirmat que encara no s'ha projectat al WEB, imports incompatibles o situació de baixa: no suposar deute actual basant-se només en la resta del WEB.

## Alternatives descartades

- Consultar sempre el SIF per a qualsevol pantalla que mostri pagaments (necessitat excessiva per a lectura rutinària).
- Confiar cegament en el WEB per a rectificatives, operacions fiscals o reclamacions de deutes (inadequat quan hi ha moviments complexos).
- Recuperar els endpoints GET originals que modificaven dades o enviaven correus (no autoritzat).

## Traçabilitat i estat de lliurament

**Traça:** decisió expressa del 20/11/2026 → aquest registre → criteri de recuperació d'Intranet → PR #1957 (primer consumidor: avisos ordinaris WEB-first) → validació HTTP/BD i controls de correus abans d'activació.

- **DOCUMENTAT:** en aquesta branca, amb entrada al registre canònic de decisions; no és decisió present a `main` fins a la fusió.
- **IMPLEMENTAT:** només al primer consumidor de previsualització de PR #1957; no es declaren tots els apartats adaptats.
- **PROVAT:** proves unitàries del consumidor segons evidència de la PR; integració funcional dels altres apartats no verificada.
- **VERIFICAT en entorn i DESPLEGAT:** PENDENT. No activar correus ni modificar el SIF per aquesta decisió.
- **PENDENT VALIDACIÓ FISCAL:** qualsevol extensió que vulgui tractar els imports WEB com a prova fiscal o determinar exigibilitat; la decisió actual no ho fa.
