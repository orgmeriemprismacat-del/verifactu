# EXEC-MIGRACIO-BESCANVIS-REGAL-PREPAGATS-2026-11-05-48

**Data:** 05/11/2026, Europe/Madrid. **Estat:** concreció tècnica de
l'encàrrec de completar la preparació, amb qualificació documental de fonts.
**Aplicació real:** no executada ni autoritzada per aquest document.

## Encàrrec i regla conservada

La responsable ha encarregat preparar tota la migració amb el codi i els
contractes existents, conservant les factures i sense crear cobraments,
devolucions, drets o efectes fiscals. Aquesta concreció no aprova una
excepció UC004 per a documents emesos abans de cobrar. La pregunta de la
responsable «de quins parles» tampoc és una aprovació d'aquella proposta.

Dos documents A pendents corresponen a bescanvis de regals ja cobrats.
Les compres originals tenen apunts datats anteriors a les noves A; els
codis de regal, el camp USAT com a PK literal d'inscripció, les anotacions
de reemissió i la conservació exacta del total acrediten la seqüència.
No es dedueix el cobrament d'E_FACT, d'una coincidència de nom o del grup.
Els apunts legacy són evidència comptable, no autenticació bancària.

La data documental de pagament de cadascuna de les dues A és quatre segons
posterior a l'emissió. Es conserva íntegrament: no s'arrodoneix, trunca ni
reordena. En aquests dos casos revisats, aquell apunt és el trasllat
documental del bescanvi; el pagament acreditat correspon a les compres de
regal anteriors. El flag explícit abans de cobrament zero reflecteix
aquesta cronologia, amb payment_status UNKNOWN. E_FACT zero es conserva
com a indicador electrònic independent.

El productor genèric d'arxiu continua retornant REVIEW davant les dues
dates posteriors. No se'n relaxa el guard. El lot finit usa el builder
PROCESS ordinari ja existent, amb l'evidència anterior i el delegat pur
del material del repositori. No es fa passar la qualificació pura per
admissió o importació efectiva.

## Lot finit i preservació

Preparar exactament dues A, en un únic grup WEB amb un membre. Les dues
identitats són diferents i es conserven; no afegir-les al lot243 o al de
deu. El JSON d'origen no conté UUID prospectius dels documents nous.

Les compres antigues i les rectificatives associades ja existeixen a SIF.
Preservar les vint files comprovades: quatre capçaleres, quatre línies,
sis relacions, quatre claims i dues arestes de rectificació. Quatre
descripcions antigues difereixen de GESTIO; preval la protecció de la
factura existent, sense aplicar-hi la prevalença no fiscal C37.
El grup de bescanvi té el seu conjunt WEB antic buit; els grups de les
compres dins del component SIF són diferents i no s'han de confondre.

La relació nova és exclusivament HISTORIC_WEB_FACTURES/HISTORIC_LINK.
No fabricar ORIGIN REGAL o INSCRIPCIO, cobertura UC004, saldo, consentiment,
permís individual de factura/PDF, pagament o devolució. La traça directa
USAT forma part de la prova; no és autoritat per crear un nou dret.

## Vinculacions immutables

| Artefacte | SHA256 |
| --- | --- |
| JSON d'origen, format PRISMA_C48_PREPAID_GIFT_SOURCE_CASES_V1 | `bebf2eeb3a847763bad98cf6ea2b8fd970328fa81c923a56e202abe8c19d3155` |
| Manifest de les27 fonts documentals | `c2e93ee7d00750b07c81618d2b2d07f653b9cfeb408b58300591ab1e0deea956` |
| Qualificació pura: dues acceptacions i108 comprovacions | `bfdba39588b890490c044578a53a4ec572d4fbb07c1206bde74a6093b4e5dde7` |
| Recomputació independent pura | `271e2e61fca96f04eea3b60f5770462afae63d0cda153808aea49fe7967f50d2` |
| Identitat/material del conjunt | `7acd0e1ce6e2852bb3338c63aab0933dd9f74958ac90cc027d1dee878d62dfec` |
| Context dels set camps | `3236cb9fd2a2aad31d7eb8c1e310d2f9ddb76c38626a13238f36bff0e22e4af9` |
| Conjunt complet WEB preservat | `97b3dd129b5c1792813b1620e0cbb2e5c3c7112ca1acba45aaf39fa53406ba75` |
| Component SIF antic preservat | `96fae95bf1011ccffc9d9dec580ccb3d7bfa963b523d9705307a521f1a5c51bd` |
| Arestes de famílies antigues | `84df39e5239b0a5b73e2cc28429603f9f3f1b13b484f8c7a07dcd0903addfb89` |

El transport ZIP i les proves natives tindran manifests i rebuts propis,
sense modificar aquest JSON o els antecedents per afegir-hi UUID futurs.

## Implementació i proves dins de l'encàrrec

Reutilitzar l'importador UC011 i el mateix preparador, planner, reader,
writer, journal i outbox del pont. No crear un segon emissor o migrador,
SQL nou, permís65 ampliat, comptador alternatiu o ledger manual.

En laboratori aïllat, provar dues admissions/importacions ordinàries i
dos replays amb els guards reals. Restaurar les files antigues de la
fixture literalment i comprovar-les abans/després, incloent-hi les
divergències antigues protegides. Un refús canònic queda en REVIEW.

El mode documental ha d'admetre explícitament dues identitats en un grup.
Excloure de la comparació del grup només les dues parelles noves d'aquest
pla, resoltes amb claims reals i amb tot el seu material, llinatge i
metadades de link validats. No confiar en UUID estructurals del pla ni
ocultar una parella aliena o un sibling divergent. Mantenir el lock de
grup, les leases i el journal durable abans del commit WEB.

Provar la concurrència, rollback, commit ambigu, represa i conflictes en
fixtures pròpies noves quan calgui conservar els dos links ja completats.
No buidar o reinicialitzar taules per fer encaixar les proves. Els lots72,
deu i243 conserven els seus pins i replays independents.

## Límits i estats

FONT QUALIFICADA i PURES PROVADES; admissió UC011 i projecció WEB natives
encara pendents en registrar aquesta concreció. Els rebuts posteriors
acreditaran només les execucions efectives i les fonts provades.
Altres A emeses abans de cobrar i les R encara no qualificades mantenen
la seva revisió. No inferir tancament operatiu d'una inscripció amb estat1.

No SQL a web_dev, gestio_dev, intra_dev, sif_dev o producció; no
DROP/TRUNCATE, activació fiscal, CHARGE, devolució, AEAT, hash fiscal,
desplegament, merge a main o escriptura a les branques propietàries.
Els originals i els informes C43/C44/C45 es conserven.
