# Resoldre les atribucions i diferències dels pagaments existents

**ID:** EXEC-MIGRACIO-RESOLUCIO-PAGAMENTS-2026-11-07-06.  
**Data i responsable:** 07/11/2026, Meriem.  
**Encàrrec ACORDAT:** «doncs fe», després d'aclarir que els lots els ha de treballar
l'agent per resoldre les 49 atribucions i les 722 diferències i presentar només
els casos concrets que necessitin informació. Continuació de
[EXEC05](EXEC-MIGRACIO-LOTS-PAGAMENTS-2026-11-06-05.md), dins de #1605.
No és una nova aprovació de moviments, traspassos o saldos.

## Error de la comparació anterior i correcció

La primera preparació només atribuïa cobraments a través de
`fact_rels.INSCRIPCIO/ORIGIN`. Aquesta relació identifica la inscripció d'origen
documental. Després d'un canvi de curs, pot diferir de la inscripció que conserva
els diners. El camp `payment_transaction.NOTES` ja conté una altra identitat
explícita, `enrollment_id`, i, quan correspon, la família completa, els orígens
amb import zero i la inscripció de destí. Els cinc CSV no exposaven aquestes notes.

El nou consumidor offline
[`resolve_uc011_payment_cases.py`](../../scripts/migration/4bd-2026-10-29/resolve_uc011_payment_cases.py)
contrasta aquesta procedència amb els originals. Conserva separats origen
documental i inscripció finançada, sense modificar cap relació ni comptar dues
vegades un pagament. No infereix destinataris a partir d'IDPAG, DNI o pertinença
a un grup. Les referències de correus i els seus hashes ja existien a la migració;
aquesta comprovació no torna a validar els rebuts bancaris originals.

El codi legacy corrobora el significat dels camps: `original/intranet/Intranet.php`
posa `PAGAMENT=0` a la inscripció antiga en `updInscCanviCurs`; el callback
`original/web/realitzaPagamentAutomatic.php` acumula l'import anterior i el nou
a `$pagats`. Es consulta aquest codi immutable, sense modificar-lo.

## Contrast executat sobre les fonts originals

| Conjunt anterior | Resultat verificat offline |
|---|---|
| 12056 pagaments i assignacions | Identitats, comanda, idempotència, imports, factura original, capçalera/línia SIF i inscripció de les notes concorden |
| 49 sense ORIGIN individual | 49 assignacions vinculables a 41 inscripcions explícites de les notes, contrastades; no s'insereix ORIGIN |
| 637 diferències amb import legacy zero | Orígens donats de baixa, presents al context explícit; import conservat a la inscripció de destí, amb total concordant |
| 84 diferències amb import positiu | Concordança en sumar una sola vegada tots els pagaments amb aquella inscripció explícita, encara que les factures tinguin altres orígens |
| 1 diferència residual | Traspàs i despesa de gestió recuperats al registre de fons, amb procedència i auditoria aparellada concordants |

**722 de les 722 diferències queden explicades per les dades contrastades.**
**SUPERADA** la pendència anterior de l'últim traspàs: la lectura de les taules
de fons recupera arrel, traspàs i despesa ja registrats, amb arestes CONSUMES
i parella operational_event/sif_audit_event concordants. La data històrica
continua desconeguda; no es substitueix per CREATED_AT. El document canònic
de la decisió no s'ha recuperat, però sí l'evidència de decisió registrada a
la parella d'auditoria. No s'aprova ni es crea cap moviment nou.

L'opció `--include-fund-ledger` reutilitza el mateix consumidor i afegeix
[la conciliació del registre de fons](../../scripts/migration/4bd-2026-10-29/resolve_uc011_fund_cases.py):
12930 moviments (12007 EXTERNAL_ALLOCATION, 772 INTERNAL_TRANSFER i
151 NON_RETURN_EXIT), 923 relacions de procedència i 11550 inscripcions amb
moviments. Sense orfes, cicles, sobreconsum ni saldo net negatiu dins del
snapshot. Els imports nets atribuïts no es converteixen en crèdit lliure.
Es verifica la concordança dels dos registres d'auditoria i dels seus hashes,
sense afirmar una rederivació semàntica de tots els payloads històrics.

**Les 49 atribucions també són 49 pagaments existents sense arrel de fons:**
331750 cèntims, 41 inscripcions explícites. Queden a
`missing-existing-fund-roots.jsonl`; no són rebuts nous ni autorització
d'alta automàtica. Totes les seves línies mantenen origen
HISTORIC_WEB_FACTURES. El repositori genèric exigeix una línia INSCRIPCIO
única per reconstruir una atribució: no es força canviant l'origen material.

Els 1203 casos amb factura/import anotat i sense moviment explícit es redueixen
a famílies de revisió, mantenint totes les inscripcions:

| Categoria | Inscripcions | Famílies documentals |
|---|---:|---:|
| Individuals: manca rebut atribuïble | 763 | 502 |
| Grups: cal rebut compartit i assignacions | 390 | 57 |
| Packs: cal rebut i assignacions | 9 | 6 |
| Anotació administrativa «marco pagat» | 41 | 3 |

Els 41 marcadors administratius no proven ni cobrament ni impagament. Els
recomptes de famílies són categories de revisió, no nombre de transaccions
bancàries absents. Els 1105 literals Caixa/BBVA, 91 buits i 7 TPV que apareixen
a les factures d'aquests casos són observacions del llegat, no proves bancàries.
El resultat privat conserva cada factura, número, data, import, forma anotada,
comanda i inscripcions per contrastar els rebuts concrets, sense sumar imports
repetits de files de la mateixa família ni inventar repartiments.

## Reproducció, garanties i proves

Font de codi inicial revisada: #1605, `4551f7c6d0609c4a714b8d9b9e25dfe2ede95aff`.
Continuació del registre de fons: `697c4ba32e8bd632c6b0a2534db99d6d2592b756`.
Main consultat separadament: `5e706b5a3e9ee4b40d5ebe0c47f235584de54b56`.
La implementació continua en branca; no es presenta com integrada a main.

| Font privada | SHA-256 |
|---|---|
| ZIP original de lots | `5dbbfe8e8bb6ee8b9b5a6f98728b02d588b56571aa8abd843c30c8e644cfbe35` |
| GESTIO original | `291a0e8c7fb1611296e58cb126c40fc9c9660ca5fd72f1ddc8f6ae9e93a06e9f` |
| ZIP SIF original | `09ad0d97dfbe7ee9396a08a0eb82b5a1adf2743ec8973942dcbaddfca4ec43e9` |
| SQL dins del ZIP SIF | `5545d753b09a17e9583bcef80772de80678bcb12e1975dc5681325f93fddf7a8` |

El consumidor exigeix pins externs dels tres inputs, vincula el SQL SIF al
manifest original, verifica cada lot i rebutja identitats duplicades, notes
incompletes, famílies truncades, conflictes d'origen i discrepàncies d'import.
Reutilitza el parser SQL i les eines de sortida privada existents; no obre una BD.

```sh
python3 scripts/migration/4bd-2026-10-29/resolve_uc011_payment_cases.py \
  --work-zip /privat/lots-originals.zip \
  --gestio /privat/gestio.sql --sif-zip /privat/sif.zip \
  --out-private /privat/resolucio-nova --include-fund-ledger \
  --work-sha256 5dbbfe8e8bb6ee8b9b5a6f98728b02d588b56571aa8abd843c30c8e644cfbe35 \
  --gestio-sha256 291a0e8c7fb1611296e58cb126c40fc9c9660ca5fd72f1ddc8f6ae9e93a06e9f \
  --sif-zip-sha256 09ad0d97dfbe7ee9396a08a0eb82b5a1adf2743ec8973942dcbaddfca4ec43e9
```

55 proves locals PASS: 18 regressions anteriors, 18 de resolució i 19 del
registre de fons. Les noves proven cicles, sobreconsum, imports inexactes,
orfes, divergències d'auditoria, mateix import amb assignació errònia i
preservació de data desconeguda. Inclouen
fraccions amb orígens documentals diferents, origen cancel·lat, identitat
inexistent, família truncada, context absent, conflicte d'origen, comanda/import
divergents, REFUND/PENDING, claus JSON duplicades, referències absents,
anotacions administratives i traspàs sense autorització nova. Execució completa
del consumidor amb els inputs reals també verificada; dades personals fora de Git.

## Abast i estat de lliurament

DOCUMENTAT, IMPLEMENTAT i PROVAT offline en #1605. No desplegat, no aplicat a
DEV i no fusionat amb main. No hi ha cap payload monetari nou, escriptura SQL,
seed de saldo, modificació de factura, número, registre fiscal o enviament AEAT.
La frescor del servidor no està acreditada per aquests dumps.

Es preserven el primer manifest i les càrregues no fiscals ja verificades.
#1606 manté l'estructura SIF i l'altre front manté permisos/login INTRA. Aquesta
resolució no canvia C51 ni substitueix els writers canònics d'UC011. Queden
pendents completar les 49 atribucions de fons per la via canònica, els rebuts
encara no recuperats i l'aplicació coordinada al destí actual.

## Recuperació documental de tres cobraments TPV

Llegits els correus originals disponibles a Gmail, sense enviaments ni canvis.
Tres notificacions d'aplicació amb resultat 0000 concorden per comanda,
import, data, alumne i curs: una de 60 EUR i dues de 70 EUR. La identitat de
l'alumne no s'assimila al titular de la targeta. Aquestes comandes i referències
de missatge no apareixen en els 12056 pagaments del snapshot pinat, ni les
comandes a les 12056 reclamacions de rebut extern. Cap assignació existent
a les factures documentals o a les factures before-pay proposades.

Els dos cobraments de 70 EUR corresponen a una factura conjunta de 140 EUR.
El fil de Secretaria i la resposta de correcció, les dues rectificatives SIF,
els seus pares i la cobertura before-pay concorden. Es conserven els dos
rebuts; no se sintetitza un tercer cobrament de 140 ni una devolució bancària
a partir de les anul·lacions documentals.

Dels 1203 casos originals, **3 tenen notificació recuperada i 1200 continuen
sense rebut recuperat**. El resultat cru de 1203 no es reescriu: suplement
privat separat amb correspondències, missatges, hashes i límits. Les
notificacions no equivalen a un extracte bancari actual ni a verificació de
liquidació. Admissió del writer canònic, duplicats al destí actual, transacció,
auditoria i postflight continuen pendents; zero payloads monetaris executables.

Empremta del suplement:
`8a078095595178099bf55978698973987d98b62bc75023974c324091fae9b9a6`.
ZIP privat actualitzat sense alterar els 126 lots, prioritats ni ZIP original:
`a064605c622e942c2c0d7b706b8931d8d3176ee36fe03a5cbc5e2d6a56a158f3`.
[Resultats privats](https://chatgpt.com/library?file_id=libfile_f0b7d67583888191b424b1d783625c04&account_id=personal),
versió 2. No importar aquest ZIP a phpMyAdmin.

No hi ha PHP/MySQL disponibles per repetir validació nativa. Les proves
Python i l'execució completa del reconciliador són locals, sobre els inputs
pinats, i no acrediten frescor del servidor.
