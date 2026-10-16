# Continuació de carpetes finals — guia i integritat del generador

Data: 14/10/2026. PR #860, mateix front; sense nova PR competidora.
Main revisat: `7cb5a00398477989263df7ad8bc51eb1a85dcbe8`.
Head anterior de #860: `4b03f62348810f32d61766b3cb5b8d235a6f3c56`.

**Aplicació de DEC-REL-REPAIR-2026-10-12-01 i DEC-GOV-2026-10-11-01**,
ja al registre canònic. Cap regla fiscal/comercial ni activació nova.
L'antecedent [auditoria inicial](../../../00-control/05-qualitat-i-cobertura/auditoria-carpetes-finals-2026-10-14.md)
és una fotografia conservada. **SUPERADA PER aquesta continuació:** només
la qualificació de CF-05 com a no corregit en la candidata #860. A main el
conflicte seguia present al tall; publicar la candidata no equival a fusionar-la.

## Canvis executats

La guia `RELEASE-WEB-PAY-DEV-2026-10-12.md` contenia **dos blocs i sis marcadors**.
S'han retirat els marcadors, no el text dels dos costats. Un avís datat separa
els recomptes/proves/pendents històrics de l'estat actual: no s'usen les xifres
del 12/10 per declarar fitxers absents o gates superats el 14/10.

El generador existent, `sif/scripts/build-pay-dev-overlay.cjs`, es modifica
selectivament; no es crea un segon generador ni es copien fonts de codi-drive:

- Guia absent, buida, no UTF-8, symlink, fora del repositori o amb marcadors:
  error abans de crear la sortida. Detecta inici/final/separador/ancestre diff3,
  CRLF, BOM, indentació i marcadors ampliats; una citació inline no és un conflicte.
- Es distribueixen els mateixos bytes llegits i comprovats, amb font/destí/SHA-256
  a `manifest.json.releaseGuide`, separat de `files` (que continua només codi).
- Una sortida no zero, un senyal o l'absència de l'inspector no poden produir
  `code_dependencies_complete=true`, encara que stdout afirmi el contrari.
  Es conserven els detalls del report i s'afegeix l'estat fallit del procés.
- `codeDependenciesComplete` també exigeix zero dependències obligatòries
  absents. Abans el procés podia retornar error i el manifest continuar amb true.

No canvien els mapes de desplegament, rutes de canals, flags, custòdia,
callbacks, workers fiscals ni models/BD. `readyToActivate=false` es conserva.

## Proves efectivament executades

Fonts base recuperades a una **còpia parcial**, no un clon complet; els tres
blobs base del JSON coincideixen amb GitHub abans de modificar-los.
Node **v22.16.0**. El mateix runner contra el generador original i el candidat:

| Execució | PASS | FAIL | Exit |
|---|---:|---:|---:|
| Baseline | 10 | 20 | 1 |
| Candidat | 30 | 0 | 0 |

**20 expectatives fallides no equivalen a 20 defectes productius.** Inclouen
variants del mateix problema i nous controls. Es reprodueixen el pas de guia
corrupta, el fals verd d'inspectors amb error/senyal i la inconsistència del
manifest quan manca una dependència mínima. No són incidents del hosting.

El runner executa el **generador real** en arbres temporals amb manifestos,
fonts d'aplicació i inspectors sintètics. Els inspectors `.php` dobles els
executa Node per controlar stdout/exit/senyal: **no són els inspectors PHP
reals ni una prova transitiva de WEB/SIF**. També prova no-overwrite, rebuig de
secrets, fitxer absent i runtime SIF no declarat, preservant aquests controls.
Es netegen només els temporals propis en `finally`.

Sintaxi Node: 2/2 PASS. YAML del workflow parsejat; totes les ordres `run` i
la configuració del servei preexistents preservades. S'afegeix la regressió al
workflow PAY existent, abans de les suites, i la guia als seus paths de trigger.
**Això no acredita CI remota**: els PASS anteriors són locals.

```sh
node web/tests/pay_domain_release_safety_test.cjs
```

[Resultats, casos i pins exactes](continuacio-resultats.json).
Els 7 casos PHP del lliurament anterior no s'han sumat ni reexecutat aquí.

## Coordinació, publicació i límits

S'han consultat AGENTS, el registre/DEC-REL-REPAIR, protocol, README pertinents,
guia, generador i prova de release existents; cerques de PR obertes de release
i del generador. Els canvis de main des de la base anterior eren 41 commits,
sense modificar guia/generador/workflow ni AGENTS. Es conserven els quatre
fitxers anteriors de #860 i els canvis aliens de main en la reconciliació de
la candidata. No es reescriu la història ni es fa merge a main.

El clone directe ha fallat per resolució DNS del contenidor. L'accés de lectura
GitHub continua disponible; no s'ha presentat aquesta còpia parcial com un
checkout íntegre. No s'han executat inspectors globals, paquet real complet,
MySQL, HTTP/navegador, SMTP, Redsys, AEAT, FTP ni proves d'entorn.

**Pendent de codi:** completar la traça de dependències P1 sobre totes les fonts
reals i el paquet, no únicament els noms d'un manifest; coordinar els fronts
existents sense restaurar handlers retirats. **Pendent d'entorn:** configuració,
dades i E2E del mateix artefacte. Els portals/intranet completa no esdevenen
bloqueig P1 global per aquesta correcció. La migració històrica de fact_rels
no es reobre; la projecció de noves dades és un front independent.

**Estat:** implementat i provat localment en el perímetre indicat; candidat
en draft. Consolidació global NO VERIFICADA. Desplegament/activació: NO.
