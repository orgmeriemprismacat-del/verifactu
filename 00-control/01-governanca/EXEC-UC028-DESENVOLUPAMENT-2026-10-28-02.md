# UC-028 — Compleció del desenvolupament del registre de devolucions

**ID de traçabilitat:** `EXEC-UC028-DESENVOLUPAMENT-2026-10-28-02`.  
**Data:** 28/10/2026.  
**Encàrrec expressament acordat:** completar la implementació de UC-028.  
**Font:** instrucció de la responsable en la mateixa sessió d'auditoria: «completa la implementacio fins a donar el cas d'us com a DESENVOLUPAMENT COMPLET».  
**Publicació:** PR [#1390](https://github.com/orgmeriemprismacat-del/verifactu/pull/1390), sense autorització de fusió.

**Resultat de la revisió de compleció:** la candidata implementa el recorregut
propi, però **UC-028 global encara no és DESENVOLUPAMENT COMPLET**. La nova
sortida des de fons indirectes no pot confirmar-se fins que el repositori
compartit del front #903 reconegui la prova. És una dependència de codi
reproduïda, diferenciada de les proves d'entorn ajornades.

## Abast de l'encàrrec

Completar el recorregut general de registrar al SIF una devolució externa ja
executada: font acreditada, origen monetari i titular, operador autoritzat,
proposta versionada, confirmació, un moviment amb N assignacions, persistència
atòmica, consulta després d'un error i comunicació recuperable. Inclou diners
directes, procedència per traspàs/aplicació de saldo i saldo monetari pendent.
La suma dels trams ha de coincidir amb una única sortida externa.

Aquesta és traçabilitat d'execució dels contractes vigents, no una nova aprovació
fiscal ni la designació d'una entitat bancària, signador o rol concret. La
responsable encarrega desenvolupar; la configuració efectiva i les proves
d'entorn es faran quan faciliti l'entorn. Es conserven expressament els límits
de l'encàrrec inicial: no merge, desplegament, FTP, migracions de BD ni flags.

## Regles aplicades i fonts revalidades

| Regla | Font existent |
| --- | --- |
| REFUND contra factura existent; no crear una venda per registrar el retorn | Registre de decisions, Fase 5 (05/06) i Fase 11 devolucions manuals (12/06). |
| Retorn real abans del registre; comunicació posterior; rectificativa separada quan correspongui | Flux «Devolució» de `documentacio-pendent-validacio/03-canvis-pendents/04-fluxos-facturacio.md`, revalidat; separació UC-005/074. |
| Titular econòmic, representació i consentiment no deduïts del receptor fiscal | `PROCEDIMENT-PACK-GRUP-TITULARITAT-FONS-2026-10-12.md`; dossier complet UC-029. |
| Retorns després de canvi de curs i fons amb procedència indirecta | UML UC-028; `documentacio/06-compliment-aeat/uc006-usoc-refund-font-factura-2026-10-10.md`; UC-013 `2026-10-26-desbloqueig-execucio.md`. |
| Un saldo monetari pot retornar-se consumint el dret simultàniament; un descompte promocional no acredita diners | `DEC-USOC-JASOM-SALDOS-2026-10-15-01.md`, §4; aplicació de saldo UC-029a. |
| REQUESTED durable; efectes i terminal correcte en la mateixa transacció | `DEC-UC086-IMPLEMENTACIO-2026-10-26-01`. |
| No confondre desenvolupament, validació d'entorn i desplegament | AGENTS, protocol de decisions i ajornament d'entorn consignat al registre el 26/10. |

La tècnica d'atestació aplica la frontera de confiança existent: una font
independent autoritzada comprova el retorn i signa el seu contingut; PAY només
té claus públiques i el comprova. La signatura és de l'atestador, **no es presenta
com a signatura del banc o de Redsys**. L'eina offline de preparació no consulta
ni executa el banc i no converteix una declaració no comprovada en realitat
bancària. Identitat, prova, clau i autoritat efectives són dades d'operació.

La continuació additiva concreta també els drets sobre un crèdit intermedi ja
aplicat: l'atestació pot identificar-ne la UUID exacta amb
`credit_ownership_bindings`, titular econòmic, prova del dret i consentiment
quan pertoqui. Aquest camp implementa la necessitat de prova existent; no
aprova una cessió ni atribueix propietat al receptor fiscal. La lectura de
CourseChange i Cancellation reconcilia els snapshots del productor sense modificar-los;
`BILLING_PARTY` continua sent el valor original i no es converteix en un tipus
de titular econòmic. Els documents signats anteriors sense l'extensió es
conserven. Contracte complet al dossier 05 i cobertura executable al dossier 06.

Els bindings econòmics consumits queden fixats al journal terminal. Una
alteració posterior impedeix el replay, la consulta certificada i l'enviament
fins a la reconciliació; conserva el cas durable i el mateix UUID del retorn.
El compositor reutilitza la verificació completa del workflow, amb el rebut,
N assignacions, claims i procedència, i allibera els locks abans del transport.

El lector de cancel·lacions conserva els guards fiscals canònics: no acredita
`NO_FISCAL_EFFECT` quan el productor vigent el rebutja, ni inventa la factura
de destí d'una compensació. Un destí absent o ambigu necessita dades/font
autoritzades. Les proves del productor real sobre PDO simulat no executen
UC-005 ni acrediten una decisió fiscal real.

## Alternatives descartades en executar el contracte

- Restaurar `anularFactura` o promocionar el modal que escrivia fiscalitat
  llegada: contrari a la retirada integrada i a la separació econòmica/fiscal.
- Obrir el registre genèric de pagaments a REFUND o tractar un booleà de
  navegador com a prova: no manté la frontera acreditada ni el titular.
- Donar per completa la UC amb un lector de signatures sense productor
  executable, o amb un guard que rebutja tots els orígens monetaris indirectes:
  deixaria recorreguts aprovats sense implementar.
- Reescriure els writers compartits o els executors que ja porta una altra PR:
  duplicaria fronts. El workflow UC-028 i les seves peces específiques són
  additius; el registre financer i l'auditoria canònics es reutilitzen.
- Esperar el hosting per acabar codi i documentació: contradiu la seqüència
  acordada. Les proves físiques continuen a la issue [#1396](https://github.com/orgmeriemprismacat-del/verifactu/issues/1396).

## Vigència i límits

**SUPERADA PARCIALMENT PER aquesta execució, dins de la candidata #1390:** la qualificació
inicial d'absència del canal general UC-028, proposta versionada, prova externa,
lector de variants monetàries i comunicació recuperable dels dossiers 01/02. Aquests
dossiers es conserven com a fotografia de l'auditoria anterior; la cobertura
final, les proves i els SHA figuren al [dossier 03](../../documentacio/04-casos-us/UC-028/03-desenvolupament-recorregut-complet-2026-10-28.md).
No queda superat el bloqueig de codi de la confirmació indirecta #903/#739.

No supera els defectes dels executors propis de baixa/UC-090 o la finalització
acadèmica/SMTP d'altres UC, ni els seus estats de PR. No atribueix a main cap
fitxer només publicat a la candidata. L'ordre de banc, la decisió fiscal i la
generació de rectificatives pertanyen als seus recorreguts; el retorn no els
substitueix ni els executa silenciosament.

## Estats de lliurament

El [README vigent de UC-028](../../documentacio/04-casos-us/UC-028/README.md)
separa DOCUMENTAT, IMPLEMENTAT EN BRANCA, PROVAT LOCALMENT, INTEGRAT A MAIN,
VERIFICAT AL HOSTING i DESPLEGAT. La classificació de desenvolupament s'ha de
basar en la cobertura executable i la matriu del dossier 03, mai en l'existència
d'aquest registre o en una CI que no ha executat passos.
