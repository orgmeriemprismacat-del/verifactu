# DEC-UC130-RECEIPT-FENCE-2026-10-24-05 · candidat tècnic de coordinació

**Estat:** PROPOSADA / PENDENT REVISIÓ TÈCNICA DE DESPLEGAMENT.
**Autorització de treball:** la responsable demana continuar la implementació
UC-130. Això autoritza preparar i provar el codi, **no** aplicar aquests triggers,
grants, flags o un desplegament. No es modifica la decisió funcional -04.

## Problema i alternativa descartada

La confirmació comercial ha de rellegir SIF i no publicar canvis si un primer
cobrament confirmat ja afecta qualsevol membre. Un callback permissiu, GET_LOCK
local a INTRA o un SELECT remot previ al COMMIT no exclouen un escriptor SIF.
No s'ha trobat un protocol compartit acreditat en tots els fronts propietaris.

## Candidat implementat, encara sense activació

`Prisma\Sif\Service\Uc130ReceiptFence` i el SQL candidat SIF comparteixen una
fila mutex amb **27 triggers BEFORE INSERT/UPDATE/DELETE de nou taules**. Els
escriptors de cobertura SIF adquireixen el mateix lock abans de modificar dades.
El fence reté locks de metadades sobre aquestes taules i comprova, cada vegada,
MySQL8 primari, absència de rèplica entrant, InnoDB, sentinel, cos/timing/events
exactes dels triggers i absència de cascades modificadores des de pares no
protegits. Sense prova suficient retorna 503 abans del callback.

Durant el callback conserva el **mateix PDO SIF** del lector de cobertura.
L'ordre és SIF → locks WEB de matrícula/edició/tarifa/trams → transacció INTRA
de membres i preus. Els inputs WEB es rellegeixen amb FOR UPDATE; les taules
comercials s'attesten InnoDB sota lock de metadades abans d'escriure.

El callback pot confirmar la seva transacció comercial; el fence només allibera
la transacció de lectura/locks independent. Si falla l'alliberament després d'un
COMMIT comercial conegut, conserva el resultat i registra REVIEW; no declara
que s'hagi fet rollback comercial. Si el resultat comercial és desconegut,
cal consultar el journal amb el mateix requestId.

## Cost, permisos i límit

La fila SIF és global: una confirmació UC130 reté escriptures a les taules
protegides, no solament les del seu grup. A més, instal·lar els triggers
serialitza entre si les transaccions escriptores d'aquestes taules encara que
no hi hagi una confirmació UC130 activa. És una opció conservadora pendent de
mesurar en l'entorn real. Té temps d'espera acotats, no reintents cecs.
Cal revisar càrrega, callbacks, instal·lació, desinstal·lació i convivència amb
els triggers existents abans de qualsevol activació.

L'usuari candidat necessita SELECT en les taules de cobertura, UPDATE **només**
al mutex, visibilitat REPLICATION CLIENT i TRIGGER per inspeccionar-ne els cossos.
**TRIGGER permet DDL:** no és una identitat estrictament de només lectura.
No necessita INSERT/UPDATE/DELETE fiscals per executar aquest protocol.
El test prova permisos financers denegats; cap grant operatiu s'ha aplicat.
Una alternativa de permisos futurs és una attestation DEFINER acotada i revisada;
no s'ha implementat ni s'ha de donar per disponible.

El protocol protegeix escriptures **confirmades a SIF**. No és una transacció
distribuïda ni un bloqueig del banc extern. Els intents PENDING/callbacks incerts
continuen en REVIEW; l'expiració sola no és una revocació bancària. Cal validar
el recorregut real WEB/PAY/SIF, no extrapolar una fixture a l'host.

## Traçabilitat

Decisions -03/-04 de #1301, implementació #1315; propietaris #976/#1099 intactes.
SQL: `sif/database/schema-candidates/uc130_receipt_fence_mysql8.sql`.
Classe: `sif/src/Service/Uc130ReceiptFence.php`.
**52 proves MySQL8 locals PASS**, incloses carreres DML/DDL, permisos mínims,
instal·lació alterada i pèrdua de connexió després d'un resultat conegut.
Prova completa navegador/PHP/MySQL amb el protocol real en esquemes sintètics:
vegeu dossier UC130/16. Hosting, banc, AEAT i SMTP NO EXECUTATS.

DOCUMENTAT / IMPLEMENTAT EN BRANCA / PROVAT LOCALMENT; NO APROVAT PER ACTIVAR,
NO APLICAT AL HOSTING, NO DESPLEGAT.
