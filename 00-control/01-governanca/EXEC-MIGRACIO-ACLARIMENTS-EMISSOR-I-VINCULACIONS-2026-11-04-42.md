# EXEC-MIGRACIO-ACLARIMENTS-EMISSOR-I-VINCULACIONS-2026-11-04-42

**Data:** 04/11/2026. **Estat de decisió:** ACORDADA EXPRESSAMENT quant als
fets d'emissor i a l'ajornament de vinculacions descrits aquí.
**Font:** respostes de la responsable del projecte durant la continuació de
#1410, posteriors a C41. No constitueixen una aprovació fiscal general.

## Dos emissors aclarits, originals preservats

En consultar dues factures concretes amb emissor buit, la responsable
confirma literalment **«Associació»**. L'acord identifica només aquests dos
casos en el manifest privat de procedència; no estableix un emissor per
defecte per a altres registres buits.

Es pot preparar la interpretació revisada `Asso` en el material d'aquests
casos, amb referència a aquesta confirmació. Cal conservar els IDs i el camp
original buit, inclòs el literal SQL, al dossier privat. No es modifica la
font original ni cap factura històrica existent a GESTIO o SIF. La confirmació
no aprova altres camps, el tipus/mode/motiu d'una rectificativa, cobertura,
claims o elegibilitat d'importació.

**Motiu:** completar dos fets d'origen que la font no declarava, a partir de
la responsable, amb procedència auditable. **Alternatives descartades:**
inferir l'emissor del receptor o d'una plantilla, omplir tots els emissors
buits automàticament, o aplicar UPDATE sobre les factures històriques.

## Sis vinculacions ajornades

Per als sis casos sense context explícit d'inscripció o regal, la responsable
indica literalment: **«DEU FALTAR ALGUNA VINCULACIO PERO NO LA SE. ENVIA'M UN CORREU QUE HO PREGUNTARÉ I MES ENDAVANT JA LA VINCULAREM»**.
La consulta s'ha enviat segons aquesta instrucció; no s'hi dedueix una
resposta ni un vincle encara no conegut.

Conservar els sis casos en revisió amb els originals, grups i dates intactes.
La vinculació queda pendent d'aportació posterior de la responsable. No
classificar-los com a factures manuals independents, inventar inscripcions,
regals o `INSCRIPCIO/ORIGIN`, posar un flag fals, ni ampliar el writer per
eludir els guards de cobertura. El diferiment no és una exclusió fiscal ni
una autorització d'importació sense evidència.

**Motiu:** la responsable confirma una mancança de vinculació encara no
resolta. **Alternatives descartades:** considerar l'absència de context com
una prova de manualitat, reparar per nom/import/NIF o desbloquejar la
cobertura sense la relació acreditada.

## Traçabilitat, estat i límits

**Manifest privat de procedència SHA-256:** `034ea5ce4179fd25c5612845d7fdb3983d6179caebb9051b6eec1fee277428d6`.
Conté la identificació acotada dels dos emissors i les empremtes dels sis
casos ajornats. Els registres, números, dates, imports i literals originals
es conserven fora de Git; aquest annex només publica recomptes i autoritat.

Aquesta precisió complementa
[C41](EXEC-MIGRACIO-COBERTURA-HISTORICA-I-ASSAIG-COMPLET-2026-11-04-41.md).
**SUPERADA PER C42** només la pregunta sobre l'emissor dels dos casos i
qualsevol interpretació dels sis com a manuals ja acreditats. Es mantenen
l'exclusió de les 121 SL, els altres presumptes duplicats en revisió, el
criteri R1/DIFERENCIES delimitat i el perfil UC011 seleccionat, sense
adopció automàtica d'un HEAD posterior de #870.

DOCUMENTAT com a candidata per a #1410, pendent de versionar; interpretació
revisada pendent d'implementació acotada i requalificació de les fonts
afectades. Els guards i el ledger existents continuen sent obligatoris.
No s'acrediten aplicació real, verificació del hosting ni desplegament.
Cap SQL sobre BD reals, UPDATE/reemissió històrica, cobrament/devolució,
registre AEAT, hash fiscal nou, activació o merge a main queden autoritzats.
