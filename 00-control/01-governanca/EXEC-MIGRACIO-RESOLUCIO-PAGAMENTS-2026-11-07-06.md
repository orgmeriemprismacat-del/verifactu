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
| 1 diferència residual | Notes amb traspàs i despeses de gestió; explicació numèrica concordant, font de decisió i moviment de traspàs encara pendents |

**721 de les 722 diferències queden explicades per les dades contrastades.**
El cas restant conserva un estat propi: no s'assimila a un pagament pendent ni
es dona per executat el traspàs. La referència de decisió indicada a les notes
no s'ha recuperat independentment; no és autoritat per crear cap moviment nou.
Els identificadors i imports del cas queden exclusivament al resultat privat.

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

Font de codi revisada: #1605, `4551f7c6d0609c4a714b8d9b9e25dfe2ede95aff`.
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
  --out-private /privat/resolucio-nova \
  --work-sha256 5dbbfe8e8bb6ee8b9b5a6f98728b02d588b56571aa8abd843c30c8e644cfbe35 \
  --gestio-sha256 291a0e8c7fb1611296e58cb126c40fc9c9660ca5fd72f1ddc8f6ae9e93a06e9f \
  --sif-zip-sha256 09ad0d97dfbe7ee9396a08a0eb82b5a1adf2743ec8973942dcbaddfca4ec43e9
```

36 proves locals PASS: 18 regressions anteriors i 18 de resolució. Inclouen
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
pendents el cas de traspàs delimitat, els rebuts no presents en aquests inputs
i l'aplicació coordinada de les dades qualificades al destí actual.
