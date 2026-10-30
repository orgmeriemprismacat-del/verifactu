# EXEC-MIGRACIO-INTEGRITAT-PAQUET-PREPARAT-2026-10-30-28

**Estat:** continuació tècnica de l'encàrrec ACORDAT #1410.
**Font:** «continua» després de la publicació C27 `b231b004`, 30/10/2026.
L'encàrrec ja exigeix preparació reproduïble, detecció de divergències i
comprovacions abans/després. No és una aprovació de dades o d'aplicació.

## Problema reproduït i límit de C27

Dos assajos sintètics sobre `b231b004` han acreditat que alterar un JSONL
no fiscal o el seu manifest després de publicar el marcador no impedeix
que el preparador retorni èxit. El verificador pur existent de WEB rebutja
posteriorment els mateixos fitxers. Un tercer assaig amb l'exportador RBAC
real altera el snapshot mantenint JSON vàlid: el preparador conserva èxit
amb el hash anterior. Cap assaig ha obert connexions o executat SQL.

C27 vincula fonts, codi, contractes, nou artefactes del handoff d'alumnes i
el marcador final; no acredita la integritat de tots els productes. No
reinterpretar els seus resultats locals com una cobertura global absent.
Els rebuts RED privats es conserven separats dels resultats de la correcció.

## Compleció del preparador existent

Ampliar el report i el guard de `prepare_four_db_migration.py` amb un
inventari privat tancat dels fitxers generats. Capturar-los quan cada etapa
acaba, contrastant els hashes, longituds i JSON declarats pels productors
quan existeixen; no acceptar una alteració anterior fent només un hash
tardà del directori. Incloure manifests, reports, deltes, lots i productes
RBAC, material, identitat, lineage, cohorts i dossiers dels scopes aplicables.

Revalidar el conjunt, els bytes i les identitats abans i després de publicar
el report final. Un fitxer absent, afegit, substituït, desviat per symlink o
alterat bloqueja. Retirar només el marcador propi qualificat; preservar
fitxers aliens i la sortida parcial per revisar-la. Els hashes de dades i
paths privats romanen fora de Git. REVIEW conserva el seu significat.

Reutilitzar els productors, hashes i primitives de fitxers existents. El
verificador WEB existent necessita un report ja publicat i lots WEB; no és
equivalent al tancament offline de tots els scopes. El runner no fiscal
obre BD també en verify/dry-run: no invocar-lo per aquesta comprovació.
No crear un altre runner, parser de dades, importador, grant o writer fiscal.

## Consolidació selectiva i dependències

La continuació controlada #1441 parteix de `b231b004`. La branca propietària
#1410 ha avançat fins a `43d38e35dda540f297057eb1ea0f1fffc7ac33ec` amb
quatre commits i quatre fitxers: dos guards UC010 exigeixen SQLSTATE net
després del fetch, una suite sintètica específica i la seva evidència.
Promocionar selectivament aquests quatre fitxers, conservant el codi exacte
dels guards i la suite; corregir només l'enllaç documental al dossier UC011
amb un URL immutable del propietari. No moure ni sobreescriure el seu ref.
Registrar els nous hashes i rangs de les referències de codi afectades amb
la seva procedència Git exacta; no generalitzar una excepció a altres pins.
Les proves C27 sobre els guards antics continuen sent antecedents, no
resultats dels nous bytes. Els 148 SQL i el ledger no canvien.

El nou arxiu legacy de `main` no interseca els contractes de runtime
seleccionats: no importar-lo ni llegir llistes personals o configuracions.
UC011 `c143d075` aporta documentació posterior, sense seleccionar-ne el
runtime. Conservar perfil 126b/32 pins i contracte font a44 dels cinc CSV.
La futura integració del readmodel necessita un contracte propietari de
runtime que inclogui HistoricalStudentPrivateAtomicPublisher i les seves
proves; els nou pins de font no acrediten aquell runtime. No duplicar-lo.

## Qualificació i prohibicions

Cobrir els casos RED amb productors reals, modificacions abans/després del
marcador, paths inesperats i substitucions. Executar proves locals i una
preparació offline amb els originals privats, comparant els lots i handoffs
anteriors. Qualificar separadament els guards consolidats amb PHP sense BD;
no inventar PASS si els recursos impedeixen executar-los.

Es conserven les revisions de model, les divergències de dades i identitats,
els propietaris UC011/INTRA/UC090 i els gates del destí. No es declara la
migració global completa ni aplicada. Cap SQL o connexió a DEV/producció,
DROP/TRUNCATE addicional, ledger manual, grant/seed, factura modificada,
cobrament, hash fiscal/AEAT, HMAC, activació, desplegament o merge.

## Annex tècnic — bindings SIF de C28

El perfil `current90-c28` conserva les notes C27 immutables, SHA256
`38106efb96cc115c7dec9f45650a616903016f3fd7cd8dd39c918b7f53ca7e42`.
Rebasa únicament els dos guards, comprovats contra els blobs Git exactes de
`b231b004022c9f4733d79882191e079de47852bb` i
`43d38e35dda540f297057eb1ea0f1fffc7ac33ec`, i quatre referències del registre
amb l'append documentat d'EXEC28. El SHA actual del registre correspon a
aquest append local autoritzat, sense atribuir-lo al commit extern:

| Font | Referències | Rang anterior → actual | SHA256 anterior → actual |
| --- | ---: | --- | --- |
| `sif/src/Database/Uc010MigrationSafetyGuard.php` | 11 | `[1,697]` → `[1,699]` | `72ac8186f298612687b16f9cad40c2be0450fbf8016a43e2b6944cb3b57c9813` → `81ee6741e0984c918e112d2f375a1867280a66a99e2e2260c0f0830c501cdacd` |
| `sif/src/Database/Uc010GovernancePrefixRecoveryGuard.php` | 1 | `[1,706]` → `[1,708]` | `e620f664c09fa143340088956467cb6799989f94e828ef61c40dd8d3f52d90e4` → `565059a222d0b090b83d35cdeeb697308d8dcf43946ddc8500e647674964ff0c` |
| `00-control/01-governanca/registre-decisions.md` | 4 | Rangs i anchors preservats | `c970120fafa1ce8003567f364771e05024ee68d5a7917472d933f1c7b8e4c96c` → `3dca6dabc50c3aeb58b4091368f61c5d12b8202b351da7e3e1b37e7ada1c84e2` |

Les dotze referències dels dos guards declaren el fitxer complet actual i
conserven els anchors previs. La referència anterior
`general:governance_prefix_recovery_contract` no declarava hash de font;
el seu únic tancament s'acredita amb el blob de `b231b004`, el SHA anterior
de la taula i el rebut SIF C27 conservat. No s'autoritza una excepció per
nom de fitxer ni cap altra referència sense hash. Les quatre referències
del registre conserven exactament els fragments de decisions anteriors.

S'afegeix només aquest annex com a evidència de governança. La matriu
estructural C23, els 148 SQL, les 90 fonts, la classificació 86 de domini i
4 tècniques compartides, els efectes i les rutes es mantenen. Els tests C27
s'executen com a dades Git històriques, sense executar codi Python antic;
el perfil actual comprova les noves fonts i rebutja canvis fora dels pins
aprovats. Això no concedeix autoritat funcional, fiscal, de permisos, DDL,
aplicació o adopció de ledger.
