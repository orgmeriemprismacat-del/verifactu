# EXEC-MIGRACIO-GUARD-ORDINARI-I-POSTFLIGHT-PACK-2026-10-30-22

**Continuació tècnica de l'encàrrec ACORDAT de #1410,30/10/2026.** Font:
«continua» després del lliurament cfe5eb3, amb l'objectiu vigent de preparar
estructura i dades correctes, reutilitzar el runner i preservar els històrics.
No registra cap regla funcional nova o aprovació de dades divergents.

## Problemes acreditats al tall21

El recorregut delimitat1–90 té proves locals i comparteix ledger amb migrate().
El recorregut ordinari encara executa la migració89 de capacitat UC090 com
ALTER cru i la salta si és registrada sense comprovar-ne l'efecte físic.
El guard90 cobreix53 CHECK del baseline, no la taula de grants UC090. Per tant
no protegeix una columna de128caràcters, un CHECK divergent o altres canvis
que aquell ALTER podria ocultar. Les proves anteriors només qualificaven
ordinary147→148: es conserva aquest límit i la seva evidència, sense reetiquetar-la.

El preparador comercial existent analitza matrícules PACK, marcador, capçalera
i candidats de curs, però no la parella (PACK_ID,curs.ID_CURS) de cada matrícula
contra packs. La CLI només admet les dues fonts inicials pinades i no permet
revisar un export WEB posterior amb SHA extern. El lineage de components
existent no substitueix aquella comprovació individual.

## Regla tècnica i reutilització

1. Incorporar la qualificació de capacitat89 al mateix runner ordinari, abans
   de DDL/no-op/registre i abans de saltar un fitxer ja registrat. Reutilitzar
   el comprovador físic UC090 i el catàleg de fonts existent, amb context
   ordinari explícit i validació del ledger real. No desactivar el guard lab
   dels DROP ni exigir governança buida a una migració additiva ordinària.
   Predecessor30 exacte→64; successor64 exacte→no DDL; qualsevol altra forma,
   font, dada o procedència divergent→revisió. Sense font SQL o ledger nou.
2. Completar el mateix preparador de cohorts amb els candidats PACK per
   matrícula, inclosos absència, ambigüitat de curs i parelles repetides.
   Exportar-los al JSONL privat i agregar recomptes; no inferir FK, reconstruir
   preus, deduplicar, reassignar matrícules o emplenar snapshots històrics.
3. Permetre el postflight sobre un export WEB amb SHA extern explícit,
   cobertura de camps i procedència abans/després; conservar el mode inicial
   pinat i impedir substituir la font legacy amb aquell argument. Cap resultat
   comercial acredita automàticament elegibilitat, pagament o autoritat fiscal.
4. Acreditar routings funcionals de la matriu només quan decisions, dossier,
   consumidor i estat de PR ho sustentin. Conservar les notes/matrius21 i els
   UNKNOWN sense prova. semantic_effects_approved continua false.

## Alternatives i límits

No es crea un segon migrador, manifest de fonts rival o ledger de represa.
No s'accepta l'ALTER cru com a prova d'equivalència ni s'amplia un flag perquè
les transicions DROP arribin al camí ordinari. El guard additiu i les
substitucions de CHECK conserven entrades i contractes diferents.

Es mantenen les excepcions exactes d'EXEC17/20, només en laboratoris. Cap SQL
a web_dev/gestio_dev/intra_dev/sif_dev o producció, altres DROP/TRUNCATE,
seed, grant, importador UC011 duplicat, factura modificada/reemesa, cobrament,
hash fiscal/AEAT, SMTP, activació, desplegament o merge. Originals i referències
immutables; dumps, deltes, IDs de revisió i empremtes de files fora de Git.

Els976 conflictes copiables,3de configuració,65/31factures administratives,
gates UC011/UC044, permisos i model UC125 mantenen els seus propietaris i
revisions. Les proves noves han de distingir components amb ledger simulat,
execució canònica real, represa/replay i assajos de lectura de fitxers.
Les fonts148 i els plans88/89/90 romanen immutables.

DOCUMENTAT; IMPLEMENTAT/PROVAT segons codi i evidència resultants.
Cap validació al hosting, aplicació integral o desplegament acreditats aquí.
