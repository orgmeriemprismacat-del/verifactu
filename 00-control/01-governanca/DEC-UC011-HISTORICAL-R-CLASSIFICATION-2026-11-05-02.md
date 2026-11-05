# DEC-UC011-HISTORICAL-R-CLASSIFICATION-2026-11-05-02

- **Estat:** ACORDADA expressament per la responsable el 05/11/2026. Preparació de material històric; admissió nativa i aplicació real es qualifiquen separadament.
- **Font:** respostes de la responsable a la revisió individual dels documents pendents de la migració. Les identitats, respostes i files originals es custodien en el material privat revisat.
- **Identitats exactes de les onze classificacions R1/DIFERENCIES noves:** SHA-256 `f116d8c3ac2ca04ee7b94995ea6e91a2de91905867c5bdebd418c5089b2a4134` de la llista ordenada dels identificadors originals.
- **Fonts i confirmacions privades:** SHA-256 `854aa37a8632ff1c0ec1415e4d58daf3a2ac291d348fc4659621687f4321a5a6`.

## Classificacions confirmades

La responsable valida explícitament `R1/DIFERENCIES` per a vuit documents de propòsit conegut: quatre anul·lacions amb diners conservats o reassignats i quatre anul·lacions administratives per tornar a facturar. També valida explícitament el mateix tipus i mode per a tres documents addicionals: una reducció de preu, l’anul·lació d’una factura positiva substituïda per la positiva correcta i l’anul·lació d’una factura positiva duplicada.

Es conserven els imports negatius i totes les dades originals. El motiu tècnic del material reflecteix el propòsit real de cada document: conservar o reassignar diners no s’etiqueta com a devolució bancària; una correcció administrativa no s’etiqueta com a baixa d’un servei si això no consta. La importació de la rectificativa històrica no executa l’operació econòmica descrita.

Aquestes són classificacions manuals explícites, amb fets revisats, dins del contracte existent UC011 i les decisions UC005/UC074. No s’afegeix una heurística general que derivi el tipus fiscal del signe, d’una paraula o de la presència de la sèrie R. Els altres documents s’han de qualificar amb els seus criteris i proves corresponents.

## Confirmacions documentals i temporals

La responsable confirma una devolució acordada, el tractament d’un regal, originals concrets i la recepció d’un cobrament anterior a una rectificativa. Aquestes dades resolen els buits documentals dels casos corresponents i permeten revisar l’aplicació del criteri C41 existent sense repetir una aprovació ja donada. Una altra atribució d’original queda confirmada documentalment; aquesta confirmació no s’utilitza per inventar una classificació fiscal que encara no consti aprovada.

Per a un document ordinari electrònic, la responsable confirma explícitament `EMESA_ABANS_COBRAMENT=0`. Es preserven `E_FACT`, la data d’emissió i la data documental de pagament originals. Aquesta declaració temporal no crea cap transacció ni assignació financera i no es dedueix només de l’ordre de dues dates.

Els documents R d’aquest material són rectificatives històriques de la font. La revisió del seu indicador temporal és independent de l’indicador electrònic copiat de l’original i de la cronologia de l’original positiu. L’apunt documental d’anul·lació anterior a l’emissió de la R es conserva com a procedència, sense presentar-lo com un moviment bancari. Els inputs han de portar el valor temporal revisat que exigeix el builder; no s’hi inventen orígens operatius UC004.

## Procediment i límits

Utilitzar el normalitzador de prova de rectificació, el builder, el material idempotent i l’importador UC011 propietaris. Cada R exigeix original o originals verificats, emissor, tipus, mode, motiu i referència de revisió íntegres. L’actor de preparació és `PROCESS`; les decisions de la responsable es vinculen com a prova i no es fabrica un revisor humà individual.

Conservar `HISTORICAL/MIGRACIO/NO_VERIFACTU`, cobrament `UNKNOWN`, IDs originals, imports, dates i literals originals. Les diferències de dades sobre una identitat existent es mantenen en revisió. Aquesta preparació no modifica cap capçalera històrica, no reemet documents, no crea cobraments, devolucions, drets, registres AEAT o hashes fiscals, i no altera manualment el ledger.

La revisió de vincles tipats anteriors i la representació dels documents duplicats tenen decisions i procediments controlats propis. No s’eliminen arestes antigues per fer quadrar una suma, ni s’aplica un veto de suma que l’importador no implementa quan el document i l’original ja estan acreditats. L’original, el tipus i el motiu es revisen a partir de proves reals.

Les capacitats finites de vuit documents ordinaris i el permís històric de coexistència conserven cadascun el seu abast exacte; el fet que aquest altre lot també contingui vuit rectificatives no els amplia. Els pins i artefactes C46 continuen immutables. Cap SQL sobre DEV o producció, activació, desplegament o merge queda autoritzat per aquesta decisió de classificació històrica.
