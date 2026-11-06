# EXEC-MIGRACIO-SUPLEMENT-DADES-DEV-2026-11-06-01

## Estat, aprovació i motiu

**Encàrrec de preparació aprovat; implementat en branca. Pendent d'integració
i de validació PHP/MySQL a Comvive. No desplegat ni aplicat a BD remotes.**

La responsable demana revisar i fer executable la migració dels dumps
originals a DEV amb les eines disponibles. Aclareix que treballa l'estructura
SIF en un altre xat. Davant la proposta de preparar aquí la càrrega de dades,
respon «fes». Això autoritza aquesta preparació; no s'interpreta com una
validació de resultats al hosting ni com permís per modificar la càpsula C51.

Es detecta que el runner Python exigeix `STRICT_ALL_TABLES` i
`NO_AUTO_VALUE_ON_ZERO`, però només els inicialitza explícitament en LAB.
Un `SET SESSION` en PDO/phpMyAdmin no configura la connexió PyMySQL nova.

## Abast i implementació

Inicialitzar la mateixa política de còpia històrica en cada connexió del
runner canònic, també en DEV: `STRICT_ALL_TABLES,NO_AUTO_VALUE_ON_ZERO` i UTC.
És configuració SESSION, mai GLOBAL. Manté comprovacions de lectura de modes,
FK, claus úniques, UUID, locks, triggers, transaccions, abans/després i journal.
Preserva la política de dates zero històriques dels lots aprovats; no és una
regla de validació per a noves operacions de l'aplicació.

Un adaptador PHP CLI sense arguments prepara i invoca els mòduls canònics.
No conté SQL de negoci ni un segon importador. Escriptures desactivades per
defecte; accions explícites de preparació, simulació, aplicació i verificació.
Els plans es reconstrueixen amb els originals pinats i el hash nou del runner.
El constructor exigeix els tres manifests originals C51 exactes; els 60 lots
INSERT es validen amb el verificador existent. La reconstrucció exigeix
equivalència semàntica exacta de les 976 actualitzacions i identitat dels
payloads de les 65 còpies administratives.

S'abasta C37 (976 files / 2.790 camps / 18 taules), els 3.075 INSERT en
37 taules i C40 (65 còpies administratives GESTIO). La semàntica dels residus
de C51 es conserva: no convertir `review_required` global en PASS.

## Fronteres i alternatives

No canvia cap decisió fiscal, dades autoritzades, exclusions, permisos RBAC,
IDPAG, DDL, MigrationRunner, ledger, UC011, facturació, pagaments ni AEAT.
La importació SIF, projeccions WEB i postflights globals continuen pel seu
recorregut canònic. `intra_dev` només rep les dades base previstes; els
permisos i la configuració operativa requereixen les fases corresponents.

Es descarten copiar dumps complets sobre DEV, executar SQL autònom sense
controls, canviar globals MySQL o substituir silenciosament el runner dins
de `runtime-c51.zip`. El suplement té un manifest propi i conserva intacta
la càpsula C51 `1ab5b6493a00a7bcecf24f4ee03998f1e399c534`.
La incorporació de la correcció en una futura càpsula completa requereix
reconstrucció/qualificació dels seus pins; no s'afirma feta en aquesta tasca.

No escriure ni esborrar marcadors del panell C51 per saltar fases. Els rebuts
d'aquest suplement han de conciliar-se explícitament amb el recorregut global.

## Traçabilitat i proves

Base de branca revisada: #1410, `6509716110ed684706b9fb011da078973ea49111`.
Main observat: `5e706b5a3e9ee4b40d5ebe0c47f235584de54b56`.
Transport C51 íntegre: SHA256
`0cd964755b69d5ffda930cd491f47d795cfa6cb1f0dce477eb0d0c36ba19f41e`.
Runtime intacte: `76ecf74acb8bfee812ec9eea6135d30aeeac8c91bd34850776f0c465d21b3cde`.

Proves sintètiques de connexió DEV, lectura de guards, represa, rollback,
actualitzacions, còpia administrativa i rebuig de paquets alterats. La
preparació real dels originals i la comparació dels lots són offline.
PHP i MySQL no disponibles en aquest executor: no declarar proves reals
de PHP, BD ni Comvive executades. Dumps, plans, lots i credencials fora de Git.
