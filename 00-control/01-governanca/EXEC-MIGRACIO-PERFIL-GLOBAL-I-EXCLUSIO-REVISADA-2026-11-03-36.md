# EXEC-MIGRACIO-PERFIL-GLOBAL-I-EXCLUSIO-REVISADA-2026-11-03-36

**Estat:** continuació tècnica ACORDADA de #1410/#1441.
**Font:** responsable, 03/11/2026: «revisa dpncs per acabar i poder realitzr
la migracio», després de d9569aec. Preparació i qualificació local;
cap accés o aplicació a DEV/producció, activació o merge a main.

## Defectes acreditats i abast

El perfil global del runner de lots observava l'UUID, però el resolutor
ignorava PRISMA_MIGRATION_DB_SERVER_UUID i no fixava el servidor esperat.
Un reproductor pur reutilitza els fixtures existents: dry-run enA, mateixa
configuració amb UUID esperatA i endpoint efectiuB, apply acceptat amb un
INSERT simulat. No hi ha connexions ni dades reals en aquest reproductor.

El catàleg de destins continua enviant gestio_dev.intranet a revisió, tot
i que EXEC04 ja ordena excloure aquesta intranet antiga i preservar qualsevol
taula existent. No té relació amb intranet_prisma o intra_dev.
És una classificació pendent indeguda, no una autorització de migració.

La guia també ha de distingir les17 taules de la fase bàsica INTRA de les
deu candidates UC130 opcionals: --include-optional no aprova el seu abast.
Els recomptes de27 pressuposen totes les taules presents; absència no és zero.
Precisar la compatibilitat existent de la confirmació genèrica IDPAG per a
ADD_SINGLETON_CHECK, sense relaxar el pla revisat, l'UUID o la prova de files.

## Correcció dins els mecanismes existents

Exigir UUID global vàlid a hosting i comparar-lo abans de locks o escriptures
de negoci, igual que als perfils per esquema. Conservar precedència scoped,
normalització UUID i excepció del socket amb mapa explícit migration_lab_*.
Conservar el journal i la represa existent: els lots registrats es rellegeixen
en verify; no es fa skip cec i no es reescriu cap ledger.

Usar new_tables_policy del component GESTIO existent per reflectir EXEC04.
gestio_dev.intranet roman inventariada, preservada i exclosa de còpia/backfill;
no crear-la si falta, buidar-la, eliminar-la ni aprovar-la buida.
No extrapolar aquesta exclusió a cap dels altres destins en revisió.

Afegir regressions dels dos defectes i adaptar només els fixtures legítims
al nou UUID global conegut. No debilitar asserts, guards o contractes.
Qualificar MySQL local si es pot disposar d'un runtime verificat en prefix
privat, amb dos servidors, xarxa desactivada i només esquemes migration_lab_*.
Només dades sintètiques i CREATE/ALTER/INSERT necessaris als executors;
cap DROP/TRUNCATE, nou usuari/grant, dada real o circuit fiscal.
Una limitació d'entorn queda NO EXECUTAT, mai PASS.

## Lliurament i límits conservats

Regenerar paquet i postflight amb els pins finals, inventari i anotacions
coherents; preservar paquets antics i dades. Verificar ZIP/extracció i sidecar
extern contra el commit real, sense dades o hashes de dades a Git.
Reutilitzar MigrationRunner, ledger,148 SQL i la classificació SIF86/4.
El perfil de factures126b/32 pins i el contracte històric afcda/nou fonts
continuen separats; cap importador UC011 paral·lel ni consumidor seleccionat.

976 divergències, factures administratives65/31, ACL i revisió material
no es resolen amb aquestes correccions. SIF>14 continua LAB-ONLY.
Cap SQL real a DEV/producció, sobreescriptura, factura modificada/reemesa,
cobrament, grant/seed, registre/hash fiscal, AEAT, activació o desplegament.

