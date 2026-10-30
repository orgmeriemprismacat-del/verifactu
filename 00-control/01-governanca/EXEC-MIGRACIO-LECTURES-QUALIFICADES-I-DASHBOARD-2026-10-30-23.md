# EXEC-MIGRACIO-LECTURES-QUALIFICADES-I-DASHBOARD-2026-10-30-23

**Continuació tècnica de l'encàrrec ACORDAT de #1410,30/10/2026.** Font:
«continua» després de d43da0a. Completa la preparació i qualificació amb els
instruments existents; no aprova cap regla funcional/fiscal nova o dada divergent.

## Problemes acreditats i acció

1. Un INSERT amb nom de taula no declarat podia quedar fora del filtre de
   lectura i convertir una referència o un grant ADMIN existent en un recompte
   zero. El postflight copiable també acceptava INSERT amb camps absents al
   DDL. Reutilitzar les gramàtiques actuals i una validació compartida abans
   de filtrar les files: taules/camps declarats, cobertura de la projecció,
   fonts i codi pinats, cap falsa absència. El parser de fragments sense DDL
   conserva el seu contracte; les entrades de diagnòstic de dumps són més estrictes.
2. El preflight de claims UC011 i diversos guards convertien una lectura
   COUNT fallida a0. Reutilitzar CommercialPdoBoundary per als recomptes,
   amb una frontera comuna de lectura que exigeixi prepare/execute/SQLSTATE
   i resultat vàlids. Un COUNT false/null/malformat/fora de rang o una lectura
   de ledger fallida queda bloquejada, sense confondre-la amb absència.
3. El camí ordinari de dashboard88 executava el SQL literal, que comprova
   noms però no equivalència de clàusula/enforcement; els salts registrats
   tampoc qualificaven tots els efectes. Reutilitzar la política física i
   els fragments ADD/CREATE del guard existent als25/88 ordinaris, abans
   de DDL/no-op/registre/salt. Context ordinari explícit, mateix ledger,
   progrés monòton per fragment i cap desactivació del guard lab dels DROP.
4. Qualificar també els defaults/options/comments de les cinc taules del
   dashboard. Perfils admesos només segons font canònica i oracle original
   MySQL8.0.40 pinat; no inferir equivalència perquè coincideixin les columnes.
5. Les FK declarades de debt_claim_case/event no provaven que un import
   anterior amb FK_CHECKS desactivat no hagués deixat orfes. Afegir dos
   recomptes de lectura al guard existent abans d'adoptar/registrar i al
   postflight, sense reparar files ni desactivar FK al migrador.

## Reutilització i fronteres

No es crea un altre migrador, parser SQL, manifest de fonts o ledger.
CommercialPdoBoundary es manté al seu companion canònic i es carrega
explícitament; no s'instancia cap repositori/servei comercial o writer.
El nou helper de lectura i les dependències reals es fixen a la binding
de revisió i al preparador. El resultat d'una lectura desconeguda és revisió,
mai un recompte0 o una autorització.

La còpia/validació de dumps no executa el seu SQL. Els diagnòstics continuen
fora de la concessió de permisos i de la certificació de hosting. Les sortides
privades es creen només després d'acreditar la cobertura i sense sobreescriure.

La revisió dels sis routings22 distingeix domini funcional, contracte tècnic
compartit i conciliació històrica pendent. El codi/documentació integrats de
la font224 UC012 no s'equiparen a l'arquitectura antiga140. Dashboard, mutex
i preludes poden tenir responsabilitat tècnica acreditada sense inventar un
propietari funcional exclusiu. Cap reclassificació aprova efectes operatius.
Es conserven les notes/matrius22 i es publica un perfil additiu amb evidència
de fonts i estat de PR verificables, sense ampliació automàtica d'autoritat.

La classificació de revisió23 és86 rutes de domini i4 tècniques compartides,
amb0 casos sense revisar i0 aprovacions funcionals noves. El6 té el domini
UC012 actual; el10 és outbox compartida UC058 amb consumidors UC012/UC049,
sense exclusivitat UC012. Els25/88(dashboard),32(mutex) i43(prelude dinàmic)
tenen responsabilitat tècnica compartida acreditada. Les categories es mantenen
separades a l'esquema, les mètriques i les proves; no es transformen els quatre
casos tècnics en propietaris funcionals per eliminar una etiqueta UNKNOWN.

## UC011 i dades històriques

Els tres predicats addicionals del preflight de la branca #870 s'han de
contrastar amb les decisions i els camps exactes. El pas8 és un backfill
d'identitat tècnica; no és el writer ni una aprovació de línies/rectificatives.
Aquesta continuació corregeix el transport PDO de #1410 i conserva els seus
SQL/contractes; no adopta el HEAD propietari, duplica l'importador o incorpora
regles materials simplement perquè siguin en una PR oberta. Els recomptes
offline dels tres predicats no substitueixen la revisió individual o fiscal.

No es reassigna cap alumne, curs, PACK, GRUP, responsable o factura. No es
reconstrueixen preus, marcadors, snapshots, grants o saldos històrics.

## Proves, permisos i límits

Els148 SQL, plans88/89/90, fonts originals i registres històrics són immutables.
Mateix MigrationRunner i camí de registre després del postflight complet.
Només laboratoris migration_lab_* comprovats per socket/UUID/versió, sense
xarxa o ports. Les excepcions exactes d'EXEC17/20 es mantenen; cap altra
substitució o relaxació de restriccions queda autoritzada.

Cap SQL a web_dev/gestio_dev/intra_dev/sif_dev o producció, DROP TABLE/TRUNCATE,
ledger manual, seed, grant, factura modificada/reemesa, cobrament, hash
fiscal/AEAT, SMTP, activació, desplegament o merge. Dumps, deltes, files,
IDs de revisió i empremtes de dades fora de Git.

Conservar proves anteriors i fallides amb els seus SHA. Separar fixtures
amb ledger simulat de registre canònic real i conjunt de dades original;
no inventar PASS ni certificar tot el sistema amb un diagnòstic parcial.
DOCUMENTAT; IMPLEMENTAT/PROVAT segons els fitxers/evidències finals.
Cap aplicació real o validació al hosting acreditada aquí.
