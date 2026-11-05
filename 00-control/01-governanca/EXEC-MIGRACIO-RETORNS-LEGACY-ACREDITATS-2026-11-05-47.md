# EXEC-MIGRACIO-RETORNS-LEGACY-ACREDITATS-2026-11-05-47

**Data:** 05/11/2026, Europe/Madrid. **Estat:** concreció tècnica i qualificació
de fonts dins de l'encàrrec vigent; criteri fiscal C41 conservat.
**Aplicació real:** no executada ni autoritzada per aquest document.

## Encàrrec i criteri existent

La responsable ha encarregat completar i empaquetar tota la migració i ha
confirmat que cal continuar amb els pendents. La resposta vigent és
«fes doncs». L'abast inclou auditar les decisions, el codi i les dades i
reutilitzar els mecanismes canònics. C41 ja recull la validació expressa
de R1 per diferències per a baixes/anul·lacions amb retorn acordat.

La nova revisió no proposa una categoria fiscal, no amplia el «SI» dels
set casos C43 i no dedueix un cobrament d'una data o d'E_FACT. Contrasta
les escriptures PHP originals, les anotacions exactes de retorn i les
empremtes de cobrament registrat abans de la R: callbacks correctes i
apunts manuals de cobrament. Això és evidència comptable del legacy, no
una autenticació bancària ni una devolució executada.

Una comprovació antiga de l'auditoria interpretava un GROUP BY IDPAG com
una sola inscripció. El codi original compta grups de pagament; diversos
membres exactes d'un mateix grup són admissibles. L'absència d'un lexema
al motiu de baixa tampoc invalida per si sola una instrucció de retorn
exacta en import i instant. Les lectures antigues es conserven; no es
reescriuen els originals ni els seus camps per fer passar una comprovació.

## Lot finit revisat

Preparar un suplement separat de **243 R**, amb els identificadors
originals i un original A seleccionat per cas. Hi ha 290 membres de
context, 243 grups diferents i cap solapament amb els lots anteriors de
72 i deu, ni amb les 64 A noves anteriors.

242 casos tenen originals diferents, import negatiu íntegre, cap R
prèvia sobre l'original a la instantània comprovada i cap altra R del
legacy al grup. La revisió cobreix el conjunt complet original i el graf
tipat preexistent; no tria un guanyador per ordre de data.

Un cas addicional conserva un component antic tancat amb dues A i una R
preexistent que ja vincula ambdues en el graf tipat preservat.
El conjunt de totals és compatible amb la R pendent. No s'infereix cap
repartiment de la R antiga ni es modifica cap de les seves arestes.
El dossier privat conserva els imports, identitats i justificació exactes.

La qualificació pura actual acredita 243 acceptacions i 13.608 comprovacions
de preservació. Es reutilitzen HistoricalRectificationEvidence,
HistoricalInvoicePayloadBuilder i el material del repositori existent,
pel recorregut PROCESS de l'arxiu. L'adapter antic que fixa HUMAN es
contrasta separadament; no s'inventa una persona revisora. Es conserva
UNKNOWN per a l'estat de cobrament operatiu, E_FACT en els seus set casos
electrònics i el flag abans de cobrament zero només perquè el cobrament
previ està acreditat independentment.

## Vinculacions immutables

| Artefacte | SHA256 |
| --- | --- |
| ZIP privat segellat | `757bb08fe0cba18042d1121e7071629ccce11faf86257bd5b8bf5701ce8009b9` |
| JSON d'origen, també entrada fixa `documentary-source-backed243-handoff_PRIVATE.json` | `3e7cfdb254768f4a6ffece997f396ad96a8cc202accdc751f50697e961e707b6` |
| Manifest de fonts | `ddb3040194f92b6b10aee062054e964abb33151246d3eca8c3bccac1f521cd1b` |
| Qualificació pura | `3e9745826214f30a9e02460c0839184157268775dfc1765b3296b32d18674c6b` |
| Identitat/material del conjunt | `d5ac4e790d0a729d0270276a17e5cdf94ecc1f3d10755f92fbff39c33f11ec90` |
| Context dels set camps | `9e85ff4b1c67f5ad43a85e5057acf0f6fa09409ea398153110cd360a75db8ea1` |
| Conjunts complets d'enllaços WEB | `5015f7842ce0165d71df8e6fb6f87ae4e019020c49e7a31a335932c1bca762d0` |
| Component SIF antic preservat | `6247c295b018ee0fc8506724b1989078d41e2a3333292e5d48ffd35c8e00a227` |
| Arestes prèvies de les famílies d'originals | `9dc9b0141d858340dadac5d4244d8f80a71d14537eea452dc58a44b66492ae58` |

El JSON d'origen no conté UUID prospectius dels documents nous. Conservar
els 252 enllaços WEB preexistents complets —251 INVOICE i una R— amb ID,
estat, clau, forma de pagament i timestamps, incloent els conjunts buits.
No assumir una sola fila per grup ni promocionar PENDING.

## Implementació i proves dins de l'encàrrec

Preparar aquest tercer perfil finit dins del mateix preparador, planner,
reader, writer, CLI, journal i outbox. No substituir el MigrationRunner,
el ledger o l'importador UC011. Els perfils de 72 i deu conserven els seus
pins i contractes. El nombre de casos, material, context i proves del nou
perfil són exactes; cap retall o ampliació arbitrària és admissible.

Provar admissió, importació i replay en **laboratori aïllat** amb el servei
UC011 ordinari sense modificar-ne els guards. No usar el permís de 65,
staging, UUID futurs inventats o preflights simulades. Davant d'un refús
canònic, conservar REVIEW; la qualificació pura no és admissió.
Una restauració literal del ledger d'una fixture no es registra com una
execució nova del runner ni permet editar-ne files manualment.

Abans de la projecció WEB, resoldre tots els UUID nous a partir dels claims
reals del destí i validar-los. Comparar exactament els conjunts d'enllaços
WEB revisats, excloent només les parelles noves d'aquest pla ja validades.
Les arestes entrants prèvies són una precondició de dades: buides per a
242 casos i les dues antigues revisades en el component especial. Una R
aliena nova és divergència, no s'oculta amb un UUID estructural del pla.

Comparar també, només en lectura, el component antic complet: capçaleres,
línies, claims, relacions i arestes de la R antiga i les dues A. El reader
no calcula cobertures o repartiments ni escriu imports. La comprovació és
de preservació d'una instantània concreta, no una prohibició general de
múltiples R sobre un original.

Els source-case hashes, proofs i guards han de mantenir el vincle abans
del commit WEB, amb els locks, leases i journal durable existents.
Conservar tots els registres antics, les relacions i els drets. Cap origen
INSCRIPCIO, cobertura UC004, consentiment o permís de factura/PDF nou.

## Límits i estats

No confondre FONT QUALIFICADA, ADMISSIÓ PROVADA, IMPORT LAB, PROJECCIÓ LAB,
PAQUET REPRODUÏBLE i APLICACIÓ DEV. Versionar els rebuts reals separadament.
Els altres casos de la revisió original continuen identificats; les dues
A de bescanvi de regals són un estudi separat, no part d'aquest lot.

No executar SQL sobre `web_dev`, `gestio_dev`, `intra_dev`, `sif_dev` o
producció; no DROP/TRUNCATE, activació fiscal, cobrament, devolució, registre
AEAT, hash fiscal, desplegament, merge a main o escriptura a la branca
propietària UC011. Els originals, C43/C44 i els perfils històrics congelats
es conserven.
