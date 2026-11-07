# DEC-MIGRACIO-C51-SIF-TRIGGERLESS-STAGING-2026-11-07-01

**Data:** 2026-11-07 · **Estat:** ACORDADA per la responsable respecte de preparar l'estructura de `sif_dev` sense triggers, no respecte de l'activació fiscal. **PR:** #1410. **Font:** petició directa «doncs fes i avancem duna vegada», sobre l'acord reiterat «no podem executar triggers».

## Problema i límit

El C51 canònic contempla 149 fitxers SQL, però els controls UC010 i el bloqueig de numeració per coexistència històrica UC011 requereixen triggers que el compte de hosting no pot crear. No és correcte executar les 149 migracions originals, tractar un resultat de 0 triggers visibles com a garantia d'immutabilitat ni completar artificialment `sif_schema_migration`.

El destí observat el 07/11/2026 tenia 169 taules i 59 assentaments, dels quals 58 corresponen al baseline de l'11/10 i el 59è és `2026_10_02_000033_allow_usoc_course_change_execution.sql`. Els 59 noms i SHA coincideixen amb les fonts del perfil C51. El checkpoint estructural `c51-triggerless-resume-064` declara 39 aplicacions, 58 comprovacions parcials i 13 diferiments; el C52R confirma les correccions de quatre àrees físiques. **Cap d'aquests resultats equival a completar MigrationRunner.**

## Excepció acordada (preparació limitada)

S'admet un **mode preparatori de l'esquema** a través del codi de la mateixa branca C51, separat del `MigrationRunner` canònic. Només pot executar `ALTER TABLE` per:

- Ampliar `uc090_postpayment_reviewer_grant.ACTION_CODE` de 40 a 64 (contracte canònic del 30/10) i `commercial_operation_party.NIF_CIF` de 20 a 30 (UC087), quan els metadades dels predecessors siguin exactament els qualificats.
- Afegir els **53 CHECKs** del catàleg immutable `sif-baseline-check-contracts.json` i els **8 CHECKs** canònics del dashboard, agrupats per taula, sempre que manquin, que no hi hagi col·lisions o clauses divergents i que les files actuals siguin compatibles.

Aquesta via **no crea/modifica/elimina triggers, no escriu el ledger, no executa `UPDATE/INSERT/DELETE` de dades, no executa seeds i no altera les fonts SQL històriques**. Conserva el bloqueig consultiu del mateix MigrationRunner. Els canvis DDL es confirmen individualment a MySQL i les repeticions es tornen a planificar sobre l'estat físic real; no es promet rollback d'un lot interromput.

L'executor és `sif/scripts/c51-triggerless-structure-stage.php` (CLI privat). Per defecte és només pla. Per aplicar requereix el SHA del pla físic, confirmació literal, escriptors aturats, `SIF_ENV=development`, servidor fix, MySQL 8.0.40, 149 fonts amb SHA C51 i ledger de 59 entrades exactes. Si existeix un canvi desconegut, es bloqueja.

## Fora d'abast i bloqueig obligatori

Aquesta decisió **no supera** els contractes de triggers d'UC010 ni els de protecció de `fiscal_sequence` en la coexistència UC011. La taula de hold sense triggers **no protegeix la numeració**, i per això no s'activa ni s'importen factures històriques contra el SIF fins a disposar d'un mecanisme equivalent, qualificat i aprovat. No s'habiliten emissió, AEAT, devolucions ni altres operacions fiscals. La via canònica C51 i la seqüència de permisos de la PR es conserven; cap execució de schema-only marca les 149 migracions com a aplicades.

**SUPERADA PARCIALMENT:** l'exclusió d'una preparació estructural sense registrar migracions que derivava de DEC-MIGRACIO-SIF-DEV-SUBSTITUCIONS-ACOTADES-2026-11-06-01; només per aquest conjunt ADD/ALTER i sense modificar-ne els acords de triggers, les aprovacions ni els guards de MigrationRunner.

## Evidència i estat

- DOCUMENTAT: aquest acord, la guia de represa i l'entrada al registre.
- IMPLEMENTAT: script preparatori a la branca C51, separat de `main`.
- PROVAT: comprovacions estàtiques i lint (cal conservar un rebut del test concret).
- VERIFICAT A `sif_dev`/DESPLEGAT/MERGED: **NO** fins a rebre el JSON real i el postflight.
- PENDENT VALIDACIÓ FISCAL: equivalència de proteccions de numeració/immutabilitat abans d'UC011 o activació.

Cap credencial, URL pública de migració, escriptura remota per l'agent ni aprovació automàtica del destí.

## Addenda: sortida persistent per tasques programades (07/11/2026)

La responsable recorda expressament que les tasques programades del panell PHP del hosting **no mostren el JSON de stdout**. El procediment no pot exigir copiar una sortida inexistent. S'acorda que l'executor CLI `c51-triggerless-structure-stage.php` generi per cada invocació un JSON en un espai privat del kit C51, amb nom únic i un `latest.json` actualitzat, incloent resultats de `plan`, `apply`, errors i estats `RUNNING_NOT_COMPLETED` després d'interrupcions.

Ubicació relativa versionada: `private/c51/triggerless-results/` sota l'arrel privada del checkout C51, **mai dins de cap DocumentRoot**. Directori 0700, fitxers 0600, escriptura atòmica, lock local, identificador de run, mode i UTC. La falta d'espai o de permisos bloqueja el procés abans de connectar i no legitima l'aplicació. L'evidència es recupera per FTP; cap secret es publica ni s'habiliten URLs de consulta.

Aquesta addenda no canvia els permisos d'APPLY, el ledger, els hashes fiscals, el `MigrationRunner`, ni la prohibició de triggers. Les proves locals sintètiques de persistència JSON no constitueixen verificació del hosting. **Referència:** missatge «saps que has de generar el json ja que no es mostra un json quan s'executa una tarea programada» i la guia actualitzada de C51.
