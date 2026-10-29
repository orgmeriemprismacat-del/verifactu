# EXEC-MIGRACIO-DDL-POBLAT-I-HISTORIC-ADMIN-2026-10-29-13

**Estat de l'encàrrec:** ACORDAT, continuació expressa «continua» després del
lliurament `2fa46e9020d95809ba02998eda68617820f59061` de #1410.
Registra l'abast tècnic de preparació i proves locals dins l'encàrrec original;
no aprova polítiques fiscals, autoritat de dades divergents o efectes SIF.

## Composició i problemes concrets

1. La prova anterior carregava les files després del bootstrap DDL. Afegir
   un assaig separat sobre les119.200 files de les10 taules existents afectades
   pels contractes obligatoris WEB/INTRA, motor GESTIO i prerequisit IDPAG.
   Carregar primer els destins pinats, incloses les409 inscripcions divergents
   que es preserven tal com són. Aplicar després els planners i SQL canònics
   existents; comprovar totes les columnes originals, PK i comptador IDPAG,
   més postflight/replay. No copiar files legacy divergents ni activar
   assignadors. Reutilitzar i separar les fases del helper de proves, amb el
   wrapper anterior compatible. No relaxar modes de sessió per simular PASS;
   qualsevol incompatibilitat real s'ha d'acreditar i tractar explícitament.
2. Les eines existents exclouen `gestio_dev.factures` del postflight copiable,
   i UC011 concilia legacy→SIF per identitat. Falta comparar la còpia
   administrativa històrica de24 camps. Preparar un compositor offline només
   de lectura amb els parsers, PKmap, columnes i comparador exactes existents.
   Pins abans/després, SHA extern del destí actual, duplicats i PK no vàlides
   en revisió, sense arrodoniments o projeccions aprovades per altres taules.
   Comptar coincidències, absents, divergències i només destí, amb tipus DDL
   separats. Les diferències de representació literal no s'han de presentar
   com a corrupció monetària demostrada. Una igualtat Decimal exacta eventual
   només pot ser diagnòstic separat, mai arrodoniment o aprovació material.
   Preparar un índex JSONL privat de les PK/casos i només els literals dels
   camps divergents per permetre revisió concreta; cap valor al report agregat
   o a STDOUT/Git. Les files absents es vinculen al material original existent.
   No ampliar allowlists, generar SQL corrector o importar factures.
3. Preparar, com a contracte de lliurament independent, el CSV privat tècnic
   de quatre camps de `factura_rectificacio` que ja defineix el propietari
   UC011. Reutilitzar el lector/parsers del snapshot SIF; preservar totes les
   files, parents, modes i motius originals, incloses multiplicitats. No
   col·lapsar originals ni inferir el mode/motiu de cap R nova. No modificar
   els quatre CSV existents o el descriptor del perfil126b, que no consumeix
   aquesta tercera entrada. La preparació de dades queda separada de la
   selecció o execució del consumidor propietari; tots els gates falsos.

## Alternatives i límits

El dossier privat96 casos es lliura també a la carpeta Drive indicada per la
responsable, com a continuació de la via de lliurament privada ja utilitzada.
Permisos només del propietari comprovats abans i després, sense ampliar-los;
cap URL, ID de fitxer, compte o contingut privat s'inclou a GitHub.

Es precisa el text del component econòmic i es regenera la classificació:
preservar íntegres les files administratives existents no certifica una còpia
completa. Aquesta precisió supera aquella lectura de «es conserva completa»,
sense canviar `PRESERVE_EXISTING_READ_ONLY`, `automatic_data_write=false` o la
propietat dels absents/divergències. Els resultats previs mantenen els seus pins.

Es descarten un ETL o writer fiscal paral·lel, incorporar factures al runner
no fiscal i reetiquetar la prova anterior com si hagués aplicat DDL sobre
dades poblades. El comparador administratiu no acredita contingut fiscal,
originals/PDF, importació o custòdia; la projecció de lineage tampoc aprova
relacions existents ni noves R amb múltiples originals.

La branca UC011 observada ha avançat a35a99ab9, però conserva els bytes del
classificador/builder R/preview dd905b amb el canvi de representació ja
reproduït. No es repeteix aquella prova sense canvi de font ni s'adopta un
perfil nou. Les evolucions materials i de custòdia del propietari continuen
separades, amb el perfil seleccionat126b explícit i els seus límits.

Sense SQL a `web_dev`, `gestio_dev`, `intra_dev`, `sif_dev` o producció. Només
esquemes nous `migration_lab_*` sense xarxa; sense DROP/TRUNCATE, grants o
activacions, edició manual del ledger, factures modificades/reemeses,
cobraments, AEAT o hashes fiscals nous, desplegament o merge. Dumps, CSV i
revisions amb identificadors personals queden fora de Git. No s'eliminen
fonts, decisions o eines prèvies per fer encaixar el diagnòstic.

DOCUMENTAT/IMPLEMENTAT/PROVAT es registren amb fonts i resultats reals;
VERIFICAT AL HOSTING/DESPLEGAT continuen separats. La recuperació SIF i les
decisions materials pendents no queden autoritzades per aquesta continuació.
