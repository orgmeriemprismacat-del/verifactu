# UC-030 — Evidència final de la composició canònica

**PASS local: 587 comprovacions PHP, 43 JavaScript i 18 PHP lint; 0 FAIL
en les execucions finals.** Són assertions a la granularitat de cada runner,
no 630 escenaris de negoci independents. Els 18 casos de composició ja són
dins les 396 comprovacions del runner UC030; no se sumen dues vegades.

Base canònica: `main@e1a7f3bd9f0777b942e5a7e2bafba02af0bb6c6b`, arbre
`35b79bf1ab806437967b388095d7f59e505625cc`. La implementació UC031 es va
integrar a `ef345ce3bc0a1d329a9bc6b85d808d1dcbf14bcc`; el delta posterior
de 14 fitxers és exclusivament documental. Pare de la candidata UC030:
`c8d053bf80b677d670e1675f3775125bacf6e28a`. La publicació de l'increment es
fixa al commit i al cos de [#1391](https://github.com/orgmeriemprismacat-del/verifactu/pull/1391).
El [manifest de fonts](source-manifest.json) fixa els blobs i SHA256 exactes
de les fonts materialitzades de la composició provada.

**Reconciliació de publicació posterior:** main
`94a80d08f6ea42491c2eeb2452df22e2c1f03a6f` afegeix UC053/007 en 191 paths.
Cap runtime de l'inventari provat canvia; només hi coincideix el README
d'Intranet. La candidata conserva l'arbre nou, inclòs el registre canònic
`6eb29b5f1d594fbe1fef171a104949080ab607a9`, abans d'aplicar el seu delta030.
[Diferències i límits](main-reconciliation.json). Els PASS anteriors mantenen
els hashes executats; aquesta comprovació estàtica no és un nou test runtime.

El darrer tall de publicació és `3880abd4940552de3c8582bb056ade82fff58b27`,
arbre `9abb93da11937c5cc6894df08ad4bedcbc53a34b`: afegeix només vuit documents
de certificació UC053 respecte de 94a80d08. També es preserven, amb el registre
canònic `d765031ff4ca63794ef666b12a9353c27c6382a0` i l'única addició UC030.
El contrast de compatibilitat amb la consulta UC007 és estàtic; cap prova nova
s'atribueix a aquests increments documentals o a main.

## Execucions finals

PHP 8.3.6, PDO SQLite/SQLite 3.45.1 i Node v24.22.1. Les BD són en memòria;
les identitats, permisos, configuracions, XML i transports són sintètics.
Els flags de prova només existeixen al procés aïllat i es restauren. No
s'ha accedit a BD, credencials, dades, AEAT o hosting reals.

| Ordre des de l'arrel del repositori | PASS | Log |
| --- | ---: | --- |
| `php sif/tests/run-uc030-offline.php --require-recovery` | 396 en 18 runners; 0 FAIL / 0 NO EXECUTAT | [offline.log](offline.log) |
| `php sif/tests/run-uc031-terminal-recovery.php` | 40 | [uc031-terminal.log](uc031-terminal.log) |
| `php sif/tests/run-uc031-read-model.php` | 10 | [uc031-read-model.log](uc031-read-model.log) |
| `php sif/tests/run-uc077-queue-sqlite.php` | 18 | [uc077-queue.log](uc077-queue.log) |
| `php sif/tests/run-uc054-queue-head-no-db.php` | 6 | [uc054-head.log](uc054-head.log) |
| `php sif/tests/run-uc054-queue-alerts-pure.php` | 76 | [uc054-alerts.log](uc054-alerts.log) |
| `php intranet/tests/test-uc030-rejected-head-access.php` | 41 | [intranet-access.log](intranet-access.log) |
| `node intranet/tests/test-uc030-rejected-head-browser.cjs` | 32 | [intranet-browser.log](intranet-browser.log) |
| `node intranet/tests/test-uc075-cancellation-browser.cjs` | 11 | [uc075-browser.log](uc075-browser.log) |
| `php -l` sobre els 18 PHP modificats del nou increment | 18 | [php-lint.log](php-lint.log) |

Les ordres exactes, dates, sortides, exits i recomptes per runner són a
[results.json](results.json). Les 26 proves del client HTTP/streams del tall
anterior continuen atribuïdes a c8d053bf i al seu log; no s'han repetit ni
comptat com a noves. El seu fitxer no ha canviat.

### Què acredita la composició

[composition.log](composition.log) és l'extracte del mateix `offline.log`,
no una segona execució. El runner portable és
`sif/tests/run-uc030-031-composition-no-db.php` i usa els productors reals
UC074/075/031 amb SQLite en memòria. Comprova:

- UC031 amb UC030 OFF i ON; UC030 només amb gate explícit i rebut verificat.
- La mateixa selecció efectiva a worker, claim i mètriques, sense salts sobre
  una factura intercalada, HOLD, REVIEW o altres obligacions no resoltes.
- Errors SQL (`prepare=false`, `execute=false`, excepció), evidència corrupta
  i presència simultània dels dos contractes: error/bloqueig, zero transport.
- Lectures de mètriques sense escriptures, `FOR UPDATE`, `GET_LOCK` ni
  `RELEASE_LOCK`; igualtat de les dades funcionals i d'auditoria abans/després.
- Cadena mixta completa: ALTA rebutjada → SUBSANACIO aprovada/certificat UC031
  → SUBSANACIO rebutjada → ANULACIO aprovada UC075 → descoberta i revisió
  UC030 → una única entrega simulada ACCEPTED. Els dos terminals queden
  reconeguts, els replays recuperen els mateixos resultats i l'històric es
  preserva sense convertir rebutjos en SENT.

El subcas independent de predecessor SUBSANACIO té [9 PASS](subsanacio-predecessor-after.log).
No s'afegeix al recompte global perquè se solapa amb la matriu portable.
La [sonda original](subsanacio-predecessor-probe.php.txt) és una còpia textual
d'auditoria amb rutes del checkout; el runner anterior és l'entrada reproduïble
del repositori. La [versió anterior de la prova](before/subsanacio-predecessor-proof.php.txt)
i el seu [manifest](before/subsanacio-predecessor-source.json) es conserven
com a text, fora de les rutes runtime.

## FAIL reproduïts i resolts

| Defecte reproduït | Evidència conservada | Resolució |
| --- | --- | --- |
| Rebut030 ignorat pel selector031 literal | [Tall anterior](../descoberta/composicio/README.md) | Un únic `FiscalQueueSchedulingHead` conserva els dos verificadors; l'adaptador030 hi delega. |
| Fixture duplicava `XML_PAYLOAD` en clonar el nou esquema031 | [fixture-incompatibility.json](before/fixture-incompatibility.json) | Reutilitzar l'esquema canònic i preservar l'intent ACCEPTED inicial. |
| Configuració privada ON denegada perquè el gate es llegia abans del loader | [api-private-config.json](before/api-private-config.json) | Carregador canònic abans del gate; 3 regressions noves dins els 33 PASS de l'API. |
| SUBSANACIO rebutjada, ja admesa pel writer075, denegada per Proof030 | [4 PASS / 1 FAIL abans](before/subsanacio-predecessor-before.log) | Admetre predecessor SUBSANACIO/RegistroAlta, mantenint successor exclusivament ANULACIO. |
| Primera bateria composta: mock SQL antic i expectativa UC076 PENDING obsoleta | [16 runners PASS / 2 FAIL](before/offline-first-composition.log) | Mock estricte actualitzat; PENDING/0 UC076 exigeix revisió duradora i zero nova aprovació/registre, segons main031. Última bateria18/18 PASS. |

Les dues proves031 de lectura SQL silenciosa ara exigeixen fallada
d'infraestructura i preservació completa de l'estat. No es relaxa cap
verificador per produir PASS; les altres 38 proves es mantenen.
Les anotacions PASS històriques no substitueixen aquests resultats finals.

## Revisió estàtica i inventari

- [Inventari del paquet](package-inventory.json): 1.294 entrades SIF de main
  preservades i sis fonts030 afegides, **1.300 úniques**. Cap font declarada
  absent de l'arbre canònic o de la candidata; cap altra clau/ordre de main
  modificada. No s'ha generat cap release.
- [Inventari de consolidació](../../../../04-casos-us/UC-030/08-inventari-composicio-2026-10-28.json):
  245 fonts materialitzades, 218 ja consolidades i 27 adaptades. Complementa
  l'inventari original de 62 peces i la seva comparació amb codi-drive/original.
- Registre de decisions reconstruït des del main actual amb una única entrada
  UC030; checker canònic UC128 PASS. Història, ajornaments i autoritzacions
  UC128/031 conservats. Cap canvi a `original/` ni `codi-drive/`.
- Paritat dels runtime main/#922/#924 comprovada abans de l'extensió. Els
  deltes d'aquells fitxers ja eren integrats; no es publica una implementació
  competidora als fronts antics. La PR1394 té addicions de manifest UC035
  diferents, encara no integrades: no s'importen ni se'n copia la base antiga.

## NO EXECUTAT i ús posterior

MySQL/InnoDB, concurrència/deadlocks/durabilitat reals, Chromium, sessió/RBAC
al hosting, HMAC/TLS entre hosts, transport cURL, custòdia privada, certificats
i AEAT TEST/PRE/PROD continuen **NO EXECUTAT**. PDF/QR/SMTP d'entorn, build,
FTP, desplegament, DDL/migracions i activacions tampoc s'han executat.

Cal configurar explícitament els gates i rols030 a cada canal, els permisos
compartits UC001/007/074/075 i la ruta/HMAC del mateix entorn; aportar intents,
evidència i aprovacions coherents. Una fila antiga sense prova no rep backfill
ni un alliberament automàtic. La revisió humana no allibera HOLD ni tanca
incidències i no acredita acceptació AEAT. Ús operatiu/validació fiscal i
activació segueixen subjectes a les decisions i autoritzacions existents.

**Implementació i composició completes en candidata; certificació canònica
pendent d'integració autoritzada.** Les proves d'entorn ajornades no es
presenten com a manca de codi. La prohibició expressa de merge continua
vigent; aquesta publicació no modifica main.
