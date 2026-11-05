# EXEC-MIGRACIO-RETORNS-RESIDUALS-ACREDITATS-2026-11-05-49

**Data:** 05/11/2026, Europe/Madrid. **Estat:** concreció tècnica de
l'encàrrec vigent, després de completar l'auditoria de fonts dels32 casos
R residuals. Criteri fiscal C41 conservat; cap excepció UC004 nova.
**Aplicació real:** no executada ni autoritzada per aquest document.

## Criteri existent i resultat de l'auditoria

La responsable ha encarregat completar la preparació i ha validat R1 per
diferències per a baixes/anul·lacions amb retorn acordat. La revisió
residual separa aquesta finalitat de correccions administratives,
retenció/ajornament de diners, atribucions incertes i capacitat consumida.
No considerar que qualsevol R negativa sigui un retorn ni que cada
incidència requereixi una nova decisió de la responsable.

Vuit casos tenen motiu, original únic, cobrament registrat abans de la R i
conservació d'imports acreditats. Set ja disposaven d'una qualificació
pura intermèdia independent, que es conserva sense ampliar-ne el segell.
El vuitè correspon a una anul·lació total amb una factura de substitució
de menor import que ja existeix a SIF: el retorn acordat és la diferència
de diners, no l'import del crèdit documental que anul·la l'original.

En aquest vuitè cas, l'únic original rectificat és l'original anul·lat.
La factura de substitució es preserva; no s'afegeix com a capacitat o com
a segon original. El seu apunt de fracció posterior a la R s'exclou de
la prova de cobrament previ. El cobrament anterior deriva del callback
correcte de l'original. No s'infereix una devolució bancària executada.
Conservar literalment les tres factures i els imports/dates respectius.

El lot complet reutilitza HistoricalRectificationEvidence, el builder
PROCESS i el delegat pur del material del repositori. S'han qualificat
vuit inputs i448 comprovacions de preservació, sense PDO ni writer.
Es conserven set E_FACT zero i un E_FACT u, sense usar aquest indicador
electrònic per deduir la cronologia. El flag abans de cobrament zero es
basa en apunts datats previs independents; payment_status és UNKNOWN.
Les diferències de nom/adreça del receptor de la R respecte de l'original,
quan comparteixen el NIF comprovat, es conserven com a dades de cada
document; no copiar les del pare per fer passar la prova.

## Lot finit i precondicions de preservació

Suplement separat de vuit R: vuit grups, vuit originals A diferents i deu
inscripcions de context. No hi ha solapament amb els lots72, deu,243 o els
dos bescanvis de regal, ni entre candidats del mateix suplement.
El cens original complet de436 R acredita una sola R a cada grup del
lot; el graf SIF comprovat no conté cap R prèvia entrant als originals.
No seleccionar l'original més antic ni inventar una distribució.

Preservar els nou links WEB antics complets, amb tots els seus camps i
estats. En el cas de substitució, les dues A antigues constitueixen un
component SIF de vuit files: dues capçaleres, dues línies, dos claims i
dues relacions. Comparar també els conjunts buits de famílies. La
substitució no és un document nou ni una relació a reescriure.

Un original seleccionat s'havia emès abans de cobrar i té dues relacions
INSCRIPCIO/ORIGIN preexistents. La fixture ha de restaurar totes les
cobertures UC004 reals associades, sense assumir-ne una per factura.
Aquesta restauració literal de proves no crea drets ni autoritza imports
reals. Les vuit R noves només creen HISTORIC_WEB_FACTURES/HISTORIC_LINK;
cap ORIGIN, cobertura, saldo, consentiment o permís individual nou.

## Vinculacions immutables

| Artefacte | SHA256 |
| --- | --- |
| JSON d'origen PRISMA_C49_SOURCE_BACKED_LEGACY_RETURNS_V1 | `17c834878afa83967ff74feec8bfa8781e3f3d42c0e7256aa0c45d2486446bae` |
| Manifest de fonts dels vuit | `a93d764e1856b894f2dd8328530d83f94f0fa6d1636a1c2ecfb4229ace629ed6` |
| Qualificació pura dels vuit | `5928df1e87f1f0c9090ed267f8243f3e383489af63f73af1564660e592d26dca` |
| Matriu completa dels32 casos residuals | `2454d83aa0c4b45f7f66fef399fc22000fc33583d34f88636526aa88ec45fac9` |
| Identitat/material del conjunt | `1841d679e2bcee7fa0aa6cfdc559f1c69966e2f2cec0114d7db95675ecb3a8ca` |
| Context dels set camps | `ceaf0d131282e33cf737f77d24a064bbb5e0242c0e0d93504449ebf22e569ad4` |
| Conjunts complets WEB preservats | `ca9cf9673011b9a4e4b040523b9345afdc91479abccdf00c5251b1e379e7240f` |
| Component SIF antic preservat | `b0efcab4543c4c80486422723693f9d565c249d871033438695333ee05935771` |
| Arestes de famílies antigues | `c13c461077d0945f76298cb285b8bea4b0c97971f34a1b42084933d990fa5cbd` |

El JSON no conté UUID prospectius dels documents nous. El transport ZIP i
els rebuts natius tenen manifests propis, amb l'entrada fixa
documentary-source-backed8-handoff_PRIVATE.json; no reescriure aquest
JSON o els antecedents per incorporar-hi resultats posteriors.

## Implementació i proves dins de l'encàrrec

Preparar un descriptor finit propi en el mateix pont canònic i un lot
d'inputs per al mateix importador UC011. No ampliar els perfils72/deu/243
ni el permís65; no afegir un altre writer o SQL de migració.
Resoldre els UUID nous amb els claims reals després de l'admissió.
Les exclusions dels conjunts preservats només poden usar fills realment
validats contra el material i el llinatge de les fonts d'aquest pla.

Provar vuit imports i vuit replays en un laboratori aïllat, amb el servei
ordinari i els seus guards íntegres. Provar el pont, represa, lease,
rollback, commit ambigu, conflictes i concurrència en fixtures pròpies.
Preservar material antic, comptadors, cadena, ledger, contextos i drets.
Restaurar un ledger literal en una fixture no és executar el runner.
Qualsevol refús canònic queda en REVIEW; la prova pura no és admissió.

## Revisions que es conserven

Les24 R restants tenen aquests motius primaris, sense duplicar casos:

- Cinc dèficits reals de capacitat, un import zero i una traça de cobrament insuficient.
- Dos retorns de família que no acrediten el motiu de la R concreta i cinc motius/retorns acordats no acreditats.
- Cinc correccions administratives/any/pagador i quatre retencions o ajornaments de diners fora del criteri C41.
- Una atribució de curs incorrecta.

Un cas administratiu també té l'original ja rectificat íntegrament: hi ha
sis restriccions de capacitat en total, amb aquest solapament explícit.
Els nou propòsits coneguts fora de C41 no s'han de presentar com nou
desconeixement humà. Cal el seu contracte funcional/fiscal corresponent.
Les15 A pendents —incloses sis vinculacions ajornades— segueixen separades.

Si totes les fases es qualifiquen, la partició material serà495=
335 fonts preparades+39 revisions+121 SL excloses de SIF i conservades a
GESTIO. És una partició de preparació del snapshot, no una migració real
executada, una acceptació de les revisions o una comprovació del hosting.

No SQL a web_dev, gestio_dev, intra_dev, sif_dev o producció; no
DROP/TRUNCATE, ledger manual, activació fiscal, cobrament/devolució, AEAT,
hash fiscal, desplegament, merge a main o escriptura a les branques
propietàries. Les fonts, segells intermedis i informes anteriors es conserven.
