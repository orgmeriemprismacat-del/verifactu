# EXEC-MIGRACIO-LOTS-PAGAMENTS-2026-11-06-05

**Estat: ACORDADA per Meriem.** Font: «fem», després de concretar la preparació
de pagaments/assignacions, saldos, canvis/baixes i continuació UC011 en aquest
front, mentre #1606 completa l'estructura SIF. PR propietària d'aquest
increment: #1605, apilada sobre #1410. No implica merge o desplegament.

## Objectiu i frontera

Preparar els lots concrets del primer bloc econòmic sobre els dumps ja
aportats, conservant els moviments SIF existents. El material374 continua
essent el lot documental: no cobreix per si sol tota la migració econòmica.
L'autorització cobreix la preparació i conciliació; no canvia el significat
de PAGAMENT/DATA_PAG ni autoritza generar un CHARGE a partir d'un acumulat.

Es reutilitzen els cinc CSV i el manifest del handoff UC011 existent.
El nou consumidor no duplica l'importador fiscal ni crea un ledger/model
de saldo o un altre reconstructor de fitxa d'alumne. Prepara referències,
conservació i incidències per fer possible el lot monetari posterior.
No modifica el preparador C51, els seus pins, els CSV o el runner estructural.

Alternatives descartades: repetir els 12056 moviments; interpretar una
diferència d'acumulats com un cobrament nou; repartir per IDPAG/grup;
presentar l'existència d'un servei de cobrament ordinari com a migrador
històric; marcar una absència de files com a saldo funcional zero.

## Implementació

- [prepare_uc011_payment_batches.py](../../scripts/migration/4bd-2026-10-29/prepare_uc011_payment_batches.py):
  consumidor offline, SHA extern obligatori del manifest, cinc CSV verificats,
  capçaleres del contracte existent, imports en cèntims exactes, IDs/UUID únics,
  correspondències INSCRIPCIO/ORIGIN literals i totals d'assignació per moviment.
- [test_uc011_payment_batches.py](../../scripts/migration/4bd-2026-10-29/test_uc011_payment_batches.py):
  18 casos de regressió.
- Dependències existents exactes de #1605: private_io.py blob
  5018fa52ce182e90f2b6fcf2666ce4be3a49b29a i contracte de transport blob
  4cf2e5da18291307959927b0a4da6585db88b168.

Les assignacions sense factura/pagament/origen, amb origen repetit o
compartit, totals divergents, moviments no CHARGE/CONFIRMED i imports no
positius queden en revisió. Cap part dubtosa d'un moviment s'atribueix
parcialment. Diverses assignacions vàlides de la mateixa inscripció se sumen
una sola vegada per ID; no es calcula deute ni saldo net.

Cada lot conserva els identificadors originals disponibles, la procedència
i les referències de factura/origen. No exporta DNI, noms, adreces o correus.
Els CSV originals continuen privats. Manca de prova bancària és explícita.
La diferència d'acumulats no es converteix en proposed_payment_amount_cents.
missing_transaction_count és null, no el nombre d'inscripcions observades.

## Execució efectuada sobre els materials reals

Manifest d'entrada SHA-256:
a768f24849c3cdfcfa480ef48e875de4f5e556d31f7870c5c684c560beddf107.
Dump GESTIO:
291a0e8c7fb1611296e58cb126c40fc9c9660ca5fd72f1ddc8f6ae9e93a06e9f.
Dump SIF:
5545d753b09a17e9583bcef80772de80678bcb12e1975dc5681325f93fddf7a8.
No són una lectura fresca/simultània del hosting.

| Resultat | Recompte |
| --- | ---: |
| Inscripcions llegides | 118703 |
| Factures llegides | 63977 |
| Relacions llegides (filtre del handoff existent) | 77244 |
| Moviments existents preservats en el pla | 12056 |
| Assignacions existents preservades en el pla | 12056 |
| Assignacions sense INSCRIPCIO/ORIGIN explícit | 49 |
| Inscripcions amb import coincident | 10183 |
| Inscripcions amb import diferent | 722 |
| Import anotat sense moviment atribuïble | 84245 |
| D'aquestes, amb origen de factura explícit | 1203 |
| Data anotada sense moviment atribuïble | 4102 |
| D'aquestes, amb origen de factura explícit | 37 |
| Sense evidència en els camps seleccionats | 19451 |
| Payloads de pagament nous / sentències SQL | 0 / 0 |

Les cinc categories d'inscripcions sumen 118703. Les 1203 i 37 són
subconjunts, no nous casos a sumar. 12007 moviments tenen assignació
atribuïble segons els vincles existents; no equival a nova confirmació
bancària. Els 49 ja tenen assignació a factura, però manca el vincle
individual. No són 49 pagaments pendents de crear.

Sortida: 126 lots, 12056 referències de pagaments, 12056 d'assignacions i
99252 files d'inscripció per contrast/revisió. La resta consta al resum.
Manifest final amb mida, recompte i SHA de tots els lots; verificats 126/126.
Les tres vistes privades de prioritat (49, 722 i 1203) repeteixen files
d'aquests lots exclusivament per facilitar la revisió, sense ampliar la càrrega.

Codi executable SHA-256:
0f9b0af5079b71d7ae5b3542df8dc1c6a7ae317df5248d8871bba716c6a5c019.

## Reproducció i continuació

```sh
python3 scripts/migration/4bd-2026-10-29/prepare_uc011_payment_batches.py \
  --handoff=/private/uc011_student_history_handoff \
  --expected-manifest-sha256=a768f24849c3cdfcfa480ef48e875de4f5e556d31f7870c5c684c560beddf107 \
  --out-private=/private/payment-work-new \
  --batch-size=1000
```

Requereix un directori privat nou fora del checkout i del handoff. Prohibeix
symlinks i sobreescriptura, sortides 0600/directori 0700. Exit0 significa
preparació acabada, sempre application_allowed=false. No existeix --execute.
Una reexecució es fa en directori nou; no muta els lots previs.

Primer treball delimitat: resoldre les 49 atribucions i les 722 diferències;
examinar les 1203 inscripcions que ja tenen factura/origen explícit per
identificar moviments originals. Cada alta futura necessita identitat,
data, import, pagador, assignació i comprovació de duplicitats al destí actual.
No hi ha encara cap rebut addicional al conjunt d'entrada que autoritzi una
alta monetària nova. La font de moviments i el contracte de càrrega corresponent
continuen pendents; no es presenta aquest paquet com un import executable.

## Qualificació

DOCUMENTAT i IMPLEMENTAT en #1605. PROVAT: 18/18 unitàries Python PASS,
incloent duplicats numèrics i UUID, precisió monetària, sobreassignació,
orígens compartits/absents/repetits, devolució que invalida una coincidència,
SHA alterat, symlink, determinisme i no-overwrite. Preparació real offline
acabada i tots els lots verificats. No són proves MySQL ni prova bancària.
DESPLEGAT/IMPORTAT: no. Cap connexió remota, CHARGE/REFUND/saldo/factura,
numerador, ledger, AEAT o notificació creats. L'estructura #1606 i el front
de permisos INTRA es mantenen independents.
