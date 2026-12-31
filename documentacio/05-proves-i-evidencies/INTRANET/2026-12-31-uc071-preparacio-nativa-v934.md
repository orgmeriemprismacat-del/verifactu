# UC071 — V9.34: un únic productor de preparació nativa

## Abast i contracte

Implementació de la via nativa coallotjada de la decisió
[DEC-FAC044-UC071-PREPARACIO-ACK-GRAF-2026-12-27-01](../../../00-control/01-governanca/DEC-FAC044-UC071-PREPARACIO-ACK-GRAF-2026-12-27-01.md).
No implica una decisió fiscal nova ni una substitució del propietari. Es manté
la separació de WEB, INTRA i SIF/PAY, el mode transitori, les ACL, els flags i
les claus existents, el V9 i el shell comú.

- La confirmació INTRA conserva la sol·licitud i el hash originals; després
  d'alliberar el mutex del comandament pot demanar la preparació al mateix
  endpoint HMAC SIF. El servidor selecciona la fase del diari WEB, no el client.
- CLI i POST consumeixen el mateix paquet privat PREPARE de tres autoritats
  independents, amb el mateix lock, vigència, actor i abast. El productor
  natiu comprova el hash del diari, l'edició, l'IDPAG, els imports, les notes,
  les despeses prèvies i incrementals, i l'acreditació FAC044 real del
  desplegament. Les credencials WEB les continua resolent l'adaptador INTRA.
- Una reserva no publica cap matrícula. El bloqueig PAY el fa
  PaymentLinkSourceBlockService amb la sessió SIF titular dels locks i es
  valida el rebut real. La publicació usa el productor únic stageDestination
  (inclosa la protecció del nou ID), escriu la matrícula i paid_stage en la
  mateixa transacció i verifica l'admissió de la parella exacta. Ja no hi ha
  una segona inserció CLI sense paid_stage. El diari té 11 DML WEB i 2 INTRA.
- El worker final d'imports impagats amb obligació fiscal pot llegir la prova
  independent de canal de la seva pròpia aprovació, vinculada al seu event
  zero-funds real. No utilitza el binding d'un event de traspàs pagat,
  ni emet ni autoritza una factura nova des del productor de preparació.
- No es repeteix una crida que hagi entrat en efectes i retorni una excepció;
  cal conciliar el checkpoint real. Cap reparació automàtica de files antigues
  PAID_DESTINATION_STAGED sense paid_stage.

## Validació i desplegament

**IMPLEMENTAT**: codi versionat; l'única via nativa de preparació fa servir
l'adaptador INTRA existent (no un segon usuari WEB ni un script que hagi
d'executar la responsable). El manifest PAY inclou el servei i el manifest
privat d'avisos incorpora el hash actual de l'abast SQL compartit.

**PROVAT**: Node, regressions de particions V9, controlador de revisió V9,
composició autenticada, abast DML, paquet d'avisos i nou contracte natiu.
Aquestes proves són sense MySQL/servidor, inclouen fixtures de controlador i
comprovacions d'estructura del codi. La regressió PHP d'abast i la resta de
proves PHP no s'han executat: l'entorn de treball no té PHP CLI.

**DEV/PRE/PROD NO VERIFICAT / NO DESPLEGAT**. L'entorn real ha de tenir el
root privat INTRA llegible i qualificat per PAY, les evidències PREPARE i
finals vigents dels propietaris reals, la configuració de transport HMAC i
l'acreditació FAC044 corresponent als hashes de la nova release. No es
generen signatures ni acreditacions substitutives. Els circuits sense
pagament ni obligació fiscal encara necessiten el seu propi wrapper/fence
independent; no s'han canviat la resta de propietaris i no es dona el
circuit global per acabat. No s'han modificat alumnes, executat migracions,
activat flags, enviat correus ni fet efectes fiscals.
