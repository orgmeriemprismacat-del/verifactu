# Continuació: CLI, receptors sintètics i evidència de versions

**26/10/2026 · EXEC-REGRESSIONS-EN-CURS-2026-10-26-02.**
La responsable demana «no pots arrefkar mes?». Es continua la reparació sobre
la mateixa PR [#1338](https://github.com/orgmeriemprismacat-del/verifactu/pull/1338).

**37 fallades addicionals corregides, cap fallada nova.**
Suite final: **3.158 PASS / 202 FAIL**, encara exit 1.
La PR acumula **67 correccions** respecte de la candidata pare #1337.
Els 270 casos inicials queden en 67 RESOLT / 202 PENDENT / 1 SENSIBLE_ENTORN;
l'últim continua separat de les reparacions de codi.

## Canvis

| Àmbit | Casos recuperats | Correcció |
| --- | ---: | --- |
| CLI i preflights | 12 | Rebuig d'entorn abans de credencials/BD; host abans de HTTP; test de migració coherent amb el nom físic. |
| Payloads PACK/GRUP/USOC i verificador PACK | 18 | Dades postals sintètiques completes dels inputs explícits i missatge del rebuig E1–E8 vigent. |
| Governança UC010 | 2 | Ordre JSON del backup en verificar hashes i reposició dels triggers durant la prova de manipulació. |
| Proves UC008 | 5 | Correccions existents a #1336: namespace PDO, taula canònica i request_id. |

**CLI.** Es carrega el lector privat existent `load-runtime-secrets.php` i es
comprova l'entorn efectiu abans de validar credencials o obrir connexions.
L'entorn privat preval sobre el del procés; majúscules i espais no permeten
esquivar el bloqueig de producció. Els orquestradors que només necessiten
l'entorn deleguen la configuració completa als seus preflights.

El go/no-go retorna NO-GO immediat fora TEST/PRE, sense publicar una verificació
d'esquema que no ha executat. L'host del diagnòstic HTTP es comprova abans de
configuració i transport. En entorns admesos es conserva la frontera central de
credencials: DEV amb una BD `sif_test` segueix rebutjat.

Dos nous mètodes executen **44 denegacions CLI**: 11 entrades amb tres variants
de production i amb production procedent de l'INI privat encara que el procés
declari TEST. DSN invàlid, sense fatal de configuració ni execució del treball
posterior. El reset conserva també la denegació abans de credencials fora TEST.

**Receptor fiscal.** Les províncies afegides pertanyen exclusivament als arrays
sintètics subministrats als builders/snapshots. No es canvia cap SELECT ni es
pretén que una lectura legacy aporti dades que no consulta. El validador,
els casos d'adreça incompleta i les negatives d'exempció es conserven.
La prova USOC invàlida continua exigint 422 amb el missatge vigent E1–E8.

**Evidència UC010.** MySQL reordena les claus d'objectes JSON. El productor
calculava el hash del resum de backup abans de desar-lo; el verificador el
reconstruïa amb l'ordre del JSON de MySQL. Ara utilitza l'ordre de la projecció
autoritativa del productor **només quan el contingut complet és estrictament
igual després d'ordenar claus**. Amb valors o claus diferents es conserva
l'objecte divergent i les comprovacions fallen.

No es reescriu cap hash ni journal, ni es modifica el productor de versions.
La prova nativa torna a passar i continua rebutjant un BACKUP_HASH alterat.
L'altra prova esperava runtime vàlid mentre mantenia eliminats els triggers:
ara els restaura abans d'exigir OK i els torna a retirar per preparar la
següent corrupció. Triggers absents continuen fent `runtime_complete=false`;
traces alterades/duplicades continuen rebutjades.
[Diagnòstic previ: només checks fallits](version-before-diagnostic.json).

**UC008.** Port selectiu dels hunks de prova de
[#1336@94a2ac17](https://github.com/orgmeriemprismacat-del/verifactu/pull/1336).
Tres fitxers són byte-idèntics al tall propietari; d'IncidentLifecycleTest
s'incorpora únicament el nom correcte de taula.
[Procedència i blobs](uc008-test-provenance.json).
No s'importen el nou lifecycle ni la seva prova funcional addicional.

## Evidència executada

| Comprovació | Resultat |
| --- | --- |
| Suite global pare de l'increment | 3.119 PASS / 239 FAIL |
| Suite global final | 3.158 PASS / 202 FAIL |
| Selecció focal final | 136 PASS / 0 FAIL |
| Contractes del runner aïllat | 12 PASS / 0 FAIL |
| Frontera de credencials | 21 PASS |
| Sintaxi dels PHP de l'increment | 26 PASS |

PHP8.4.27 / MySQL8.4.13, bases sintètiques SIF/WEB/GESTIO i defaults
`utf8mb4_unicode_ci` idèntics al tall anterior. Es reutilitza el log versionat de
`3886275121871043a4da0ebfd52e2787eb4391ae`, verificat contra el blob Git.
El pare no s'ha reexecutat en aquesta continuació.

Hi ha **un canvi de nom explícit**: l'antic test que permetia DEVELOPMENT
sobre `sif_test` ara prova la reexecució segura a TEST i el rebuig de la BD
incompatible a DEV, a més del bloqueig PROD. La comparació correlaciona els dos
noms i conserva el canvi de contracte; no es compta com a cas omès.
La resta conserva els noms i s'afegeixen els dos mètodes de denegació CLI.

- [Comparació, 37 casos recuperats i estat actual dels 270](comparison.json).
- [Suite final íntegra](full-final.log); [selecció focal final](focused-final.log).
- [Reproducció inicial dels 12 CLI](before.log).
- [Contractes del runner](runner-contract.log), [credencials](credential-guards.log) i [lint](lint.log).
- [Manifest de fonts](source-manifest.json), [entorn MySQL](mysql-environment.log) i [ordres](commands.txt).

## Estat

Mateixa branca/PR #1338, dependent de #1337 i #1329. Les correccions de proves
no substitueixen les integracions funcionals pendents dels owners.
Els 202 FAIL globals continuen visibles: no s'han relaxat receptor, evidència
bancària, idempotència, fiscalitat, immutabilitat ni permisos per fer-los passar.

**DOCUMENTAT / IMPLEMENTAT EN CANDIDATA / PROVAT LOCALMENT.**
**VERIFICAT AL HOSTING: NO. DESPLEGAT: NO.**
Sense merge, migració operativa, activació, correus o dades/banc/AEAT reals.
La CI remota no és l'evidència de les execucions locals.
