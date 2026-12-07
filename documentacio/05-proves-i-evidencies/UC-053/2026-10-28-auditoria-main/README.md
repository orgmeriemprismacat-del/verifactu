# UC-053 · Evidència local del tall 28/10/2026

**Base:** `main@ebc252d5fbe687741405b14262c1feddb821b272`.
**Resultat:** correcció canònica provada localment; defectes de fronts propietaris
encara reproduïbles a main; entorn ajornat. **Aquesta evidència no tanca UC-053.**

[Dossier del recorregut i compatibilitat](../../../04-casos-us/UC-053/06-auditoria-consolidacio-main-2026-10-28.md)
i [matriu de consolidació per fitxer](../../../04-casos-us/UC-053/07-matriu-consolidacio-2026-10-28.json).

## 1. Resultats executats

| Font executada | Resultat | Abast i evidència |
| --- | --- | --- |
| Workflow candidat + regressió nova | **61 PASS / 0 FAIL** | PHP natiu; classe de producció i dobles de PDO/comparador/gateway/auditoria. [Log](canonical-candidate.log), [metadades](canonical-red-green.json). |
| Workflow base + exactament la mateixa regressió | **14 PASS / 47 FAIL** | Control negatiu dels defectes corregits; no és un PASS de main. [Log](canonical-main-negative-control.log). |
| Lint de Workflow i regressió nous | **2 PASS** | PHP 8.3.6; [metadades](canonical-validation.json). |
| Reexecució independent de la candidata | **61 PASS / 0 FAIL** | Mateixos blobs; no es suma una segona vegada. [Revisió](independent-review.json). |
| #918 `80a78582…`, 13 suites PHP i una suite Python CLI | **301 comprovacions PASS** | Inclou tres comprovacions explícites amb dos fitxers de #992; les 45 comprovacions base incloses de nou per una altra suite es compten una sola vegada. [Desglossament](branch-918-results.json). |
| Lint de les fonts/dependències #918 materialitzades | **34 PASS** | [Fitxers i resultats](branch-918-lint.json). |
| Test #980 sobre main | **4 PASS / 2 FAIL** | `RECTIFICATION` no reconeix `RECTIFICATIVA`. [Log](main-with-pr980-negative-control.log). |
| Mateix test sobre #980 `3a36a882…` | **6 PASS / 0 FAIL** | La correcció existeix a la branca, no a main. [Log](pr980-python-tests.log). |
| Test #997 sobre worker de main | **5 PASS / 4 FAIL** | Fals recompte de processats després de perdre el lease. [Log](main-with-pr997-negative-control.log). |
| Mateix test sobre #997 `49e38d15…` | **9 PASS / 0 FAIL** | Bucle real del script amb I/O simulat. [Log](pr997-worker-summary.log). |
| Contracte #1021 + inspector del HEAD actual #918 | **5 PASS / 0 FAIL** | Composició explícita de fonts; no merge ni desplegament. [Log](pr1021-with-current-pr918-contract.log). |
| Lint auxiliar #980/#997/#1021 | **5 PASS PHP** | Rutes concretes a [metadades auxiliars](auxiliary-results.json); #980 s'executa amb Python. |
| JavaScript del panell de main | **13 PASS / 0 FAIL** | DOM/fetch simulats, Node natiu; [log](main-uc082-panel.log). |
| Inclusió del worker al manifest PAY de main | **FAIL, exit 1** | `scripts/sync-web-invoice-relations.php` absent de `sifFiles`. [Log](main-release-manifest.log). També absent al blob revisat de #976. |
| CI automàtica de GitHub sobre el commit publicat `e4acc336…` | **17 execucions FAIL; proves NO EXECUTAT** | 20 jobs sense runner ni passos; dos workflows sense cap job. [IDs, evidència i límits](publication-ci.json). |
| Parser local de dos YAML preexistents, base i candidata | **FAIL en les dues versions** | PyYAML 6.0.3: noms de pas amb `: ` sense cometes a workflows UC-106 i UC-088. No s'ha executat el contingut dels workflows. |

Els FAIL de main continuen sent FAIL encara que siguin controls negatius esperats
o que la branca propietària passi. No s'agreguen aquests grups en un percentatge
únic: corresponen a versions i contractes diferents.

## 2. Blobs del canvi i fonts

| Fitxer | Blob Git |
| --- | --- |
| Workflow de main | `d83dda00c5406db1adf093baee59750cb1399ac2` |
| Workflow candidat | `3719e88486410754b2767cf583739ae9fc1c6754` |
| Regressió nova | `7d8213b339e2ecd8976d5fe61924bcfbdbd5e114` |

`source-blobs.json` registra la verificació dels **83 fitxers de les fonts base**
abans de modificar el workflow. No afirma que el workflow candidat conservi el
blob base. `auxiliary-source-blobs.json` fixa les vuit fonts dels controls
auxiliars. Els SHA dels heads, merges i documents de governança consten al dossier.

S'han descarregat fitxers per SHA immutable i s'ha verificat
`SHA1("blob " + longitud + NUL + bytes)`. Els snapshots de main, #918, #992 i les
composicions auxiliars són separats; no s'ha construït una release integral.
Només es publiquen el canvi focal, el test i la documentació/evidència pertinents.

`ownership.json` conserva el tall de 192 PR i 8.936 rutes revisades.
`publication-preflight.json` registra la reconsulta de 193 PR, el canvi de #1295
i l'alta de #1387, sense solapament amb els fitxers d'aquest lot. El manifest PAY
continua reservat als altres fronts; el nou workflow canònic no tenia propietari
en cap PR oberta d'aquests talls.

## 3. Reproducció focal

Prerequisits locals: PHP 8.3.6 amb PDO (no cal driver de BD), Python 3.12.14 per
les suites indicades i Node 24.22.1 per al panell/manifest. No es faciliten ni es
requereixen credencials. Des de l'arrel de la candidata:

```sh
php -l sif/src/Service/LegacyReconciliationWorkflow.php
php -l sif/tests/run-uc053-canonical-resolution-boundary-no-db.php
php sif/tests/run-uc053-canonical-resolution-boundary-no-db.php
node sif/tests/uc082-panel.test.cjs
```

Per al control negatiu, en una còpia temporal aïllada, conservar exactament el
test nou i substituir **només** el workflow pel blob base indicat. La suite
només necessita l'excepció canònica, el workflow i els seus dobles; no substitueix
els fitxers de treball ni fa connexions. El resultat esperat del control és
`exit 1`, 14 PASS i 47 FAIL. Les ordres enregistrades són a
`canonical-validation.json` i `canonical-red-green.json`.

Les ordres de cada suite #918 són a `branch-918-results.json`. La prova de
compatibilitat rep com a argument l'arrel `sif/` d'un snapshot de
#992 `9d9d57158a987315f205c2c7c480add019081c8c`; només consumeix
`Contract/LegacyReconciliationStore.php` i
`Repository/LegacyReconciliationRunRepository.php`. No usar-hi les classes
del nou contracte canònic de main com si fossin equivalents.

`auxiliary-results.json` especifica les ordres, directoris, refs i exits de
#980/#997/#1021 i els controls sobre main. `$AUDIT_ROOT` representa el directori
temporal de materialització, no una ruta de servidor ni una configuració del producte.

## 4. Què prova la regressió nova

- Contracte de run/item, estat, diagnòstic, àmbit i hashes; denegació d'evidència
  absent, futura o inconsistent abans de resoldre.
- Preservació de JSON amb claus reordenades, Unicode, barres, NULL, tipus
  escalars, referències de factura repetides legítimes i 500 inscripcions.
- Canvi a una altra identitat o causa vàlida entre la lectura i el lock;
  l'item substituït no hereta la verificació de fonts.
- Reserva immutable del comandament, fallada terminal i recuperació posterior;
  deriva entre intents rebutjada abans de consultar/reparar fonts de negoci.
- Pendent antic sense anchor rebutjat sense modificar-lo; nova preview/clau
  pot verificar una font ja corregida sense tornar a invocar el writer WEB.
- Rebut completat confrontat amb les columnes físiques i un únic terminal
  d'auditoria; denegació de `after_hash` alterat, terminal absent/ambigu o discordant.
- Compatibilitat explícita del rebut antic sense anchor; una petició de
  recuperació nova pot tenir request/correlation diferents dels de la reserva.

La suite no prova una signatura criptogràfica externa ni impossibilitat de
manipulació coordinada de tota la BD. Prova coherència entre evidència congelada,
autorització guardada, fonts simulades i terminal auditat en els casos descrits.

## 5. Revisió estàtica i NO EXECUTAT

**Revisió estàtica:** productor i consumidor canònics, permisos d'adaptador,
persistència i límits de transacció, dependències UC-047/082/086, outbox/worker,
matriu d'origen i propietat de PR. La presència d'una classe no és una prova
funcional ni de desplegament.

**NO EXECUTAT:** MySQL real, sintaxi/pla SQL de la consulta terminal, locks/MVCC,
commits entre SIF i WEB reals, suite `run-uc082-mysql.php`, HTTP/navegador real,
proves CI remotes, build estricte de release, grants i flags efectius del hosting,
SMTP, AEAT, PDF, TPV, migracions, FTP o desplegament. Els resultats MySQL
històrics de #1356 no es presenten com a resultats d'aquesta candidata.

La verificació d'entorn ajornada expressament es conserva com a pendent.
La correcció no requereix una migració nova, però això no acredita l'esquema
actual del hosting. La UC continua oberta per les dependències, la cobertura
del contracte més ampli i l'acceptació d'entorn descrites al dossier.

## 6. Publicació i estat automàtic de CI

[PR #1393](https://github.com/orgmeriemprismacat-del/verifactu/pull/1393), draft,
branca `audit/uc053-main-anchor-20261028`.
El [commit `e4acc336c2cbd0e20800b57f22cd224b51ecba80`](https://github.com/orgmeriemprismacat-del/verifactu/commit/e4acc336c2cbd0e20800b57f22cd224b51ecba80)
publica el codi, la regressió i les evidències inicials. La comprovació remota
de tots els 47 blobs és [aquí](publication-verification.json); els cinc fronts
que han avançat durant la publicació tampoc solapen els fitxers del lot.

GitHub inicia automàticament els workflows de la branca/PR. S'han observat
17 runs amb conclusió `failure`, amb 20 jobs sense runner assignat i sense
passos; dos dels runs no creen cap job. **Els checks són FAIL i no s'han executat
proves remotes.** No es compten com a regressions funcionals executades ni se'n
dedueix una causa concreta. Els logs consultats dels checks focals retornen
`BlobNotFound`; l'accés disponible no exposa les anotacions detallades.

Els 17 workflows són idèntics per blob entre base i candidata. El parser local
rebutja dos YAML ja incorrectes a la base:
`.github/workflows/uc106-verified-campus-binding-no-db.yml` (línia 81) i
`.github/workflows/uc088-single-recipient-payment-fraction-no-db.yml` (línia 71).
Tots dos tenen `: ` sense cometes dins un nom de pas. Aquesta fallada estàtica
és compatible amb els dos runs sense jobs; la causa exacta de la plataforma
i el bloqueig general de la resta de jobs continuen pendents de determinar.
També s'han observat jobs sense runner/passos sobre el SHA exacte de base.

L'[evidència de CI](publication-ci.json) fixa el commit observat, IDs, timestamps,
workflows i límits. No s'ha disparat cap rerun ni canviat els workflows, els
permisos o l'entorn. Aquest addendum és documental i manté els blobs de codi
provats; l'estat d'execucions posteriors s'ha de consultar pel seu propi SHA.
