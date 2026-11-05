# EXEC-MIGRACIO-IDPAG-PREREQUISIT-DADES-2026-10-29-07

**Estat:** ACORDADA per instrucció expressa de la responsable el29/10/2026.
**Font:** després de comunicar l'error de preflight IDPAG i de retornar metadades
buides per `idpag_sequence` a WEB/MySQL8.0.40: «deixa-ho, resol-ho a la migració
de dades». No s'infereix autorització d'execució real de l'ús de phpMyAdmin.

## Regla

Aturar el lliurament de correccions als SQL manuals. Integrar la manca de
`idpag_sequence` com a prerequisit explícit i revisable del procediment de
migració de dades, sense executar DDL des del preparador offline ni dins dels
lots transaccionals de dades. El pla ha d'indicar CREATE_TABLE si falta, ADD_CHECK
si és compatible però manca la restricció, NONE si ja és equivalent i REVIEW
si existeix amb definició/dades divergent o col·lisió de noms.

Abans de carregar dades WEB es pot preparar l'estructura canònica buida amb PK,
InnoDB i CHECK singleton. Aquesta fase no insereix ni inicialitza cap comptador.
Les inscripcions i GRUP conserven els IDPAG originals. Només després del backfill
i la verificació es genera un pla nou de highwater i es concilien els màxims
amb el mecanisme monòton ja existent, sota quiescència i lock d'assignació.

La preparació offline ordena aquests passos però no els executa. Les aplicacions
continuen exigint plans privats revisats i comprovació d'estat real; no reutilitzar
plans anteriors al DDL o al backfill. No activar assignadors/cobraments ni crear
identificadors nous durant la importació històrica.

**SUPERADA PARCIALMENT** la modalitat de l'acord06 com a via per resoldre aquest
incident amb nous SQL manuals. Es conserven el codi publicat i els resultats
anteriors com a antecedent; no s'afirma que s'hagi corregit el hosting.

## Límits i traça

SIF continua sota el seu mecanisme canònic i la propietat UC011/#870; el runner
de dades no fiscal no hi escriu. No eludir errors/contextos pendents, executar
seeds ni modificar el ledger manualment. L'error SIF concret segueix sense
diagnòstic del hosting. Les metadades WEB buides proven absència visible, no
certifiquen per si soles privilegis o estat físic complet.

Alternativa descartada: inicialitzar IDPAG abans del backfill, executar l'INSERT
comercial del SQL inicial com a bootstrap, o aplicar DDL de forma oculta dins
d'un lot de dades. Cap DROP/TRUNCATE, secrets/dades privades versionades, SQL a
DEV/producció, merge o nova regla fiscal. Traça: #1410, guard de schema IDPAG,
preparador offline i highwater canònic.
