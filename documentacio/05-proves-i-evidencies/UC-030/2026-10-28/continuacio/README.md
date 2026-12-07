# UC-030 — Evidències de la continuació implementada

> **Tall històric 9159449.** La [descoberta i revalidació posterior](../descoberta/README.md)
> afegeix el productor dels identificadors d'entrada i registra un FAIL de
> composició amb les noves branques UC031. La qualificació anterior de
> desenvolupament complet en candidata queda SUPERADA PER la separació actual
> entre implementació provada en branca i certificació canònica pendent.
> Els logs, recomptes i hashes d'aquest directori es conserven íntegres.

## Abast i estat

**PASS local del desenvolupament en candidata #1391.** El circuit inclou
revisió humana, justificant immutable, recuperació i selecció ordenada pel
worker real. La proposta continua inactiva i pendent de ratificació operativa;
aquestes proves no acrediten integració a main, AEAT real ni desplegament.

Base: `main@ebc252d5fbe687741405b14262c1feddb821b272`.
Primer commit d'auditoria: `c42e7caf2062e52264ba9f97218164fd2f3e8f7b`.
El commit que conté aquest directori és la continuació publicada a la mateixa
[PR #1391](https://github.com/orgmeriemprismacat-del/verifactu/pull/1391).
[source-manifest.json](source-manifest.json) fixa els blobs exactes del codi
executat i la seva procedència, sense una autoreferència impossible al SHA del
commit que encara s'està construint.

La [matriu de tancament](../../../../04-casos-us/UC-030/05-continuacio-revisada-2026-10-28.md)
explica requisits, recorregut, persistència i errors. La
[decisió proposada](../../../../../00-control/01-governanca/DEC-UC030-CONTINUACIO-CAPCAL-2026-10-28-01.md)
separa l'encàrrec de desenvolupament de la ratificació i activació operatives.

## Proves executades

| Grup | Resultat | Evidència i límit |
| --- | --- | --- |
| Nucli UC030 i suites compartides UC074/075 | **353 PASS, 0 FAIL; 16 runners PASS, 0 NO EXECUTAT** | [offline-reviewed.log](offline-reviewed.log). PHP amb models PDO i SQLite en memòria; el transport AEAT és sintètic. |
| Dins del grup anterior: continuació revisada | **55 PASS** | Worker, writer i serveis canònics; ALTA/ANULACIO rebutjats, justificant i successor. No sumar-los altra vegada. |
| Dins del grup anterior: límits de l'API nova | **30 PASS** | Autenticador HMAC real amb nonce journal sintètic i subprocessos de l'endpoint per a negatives abans de BD. |
| Dins del grup anterior: circuit comú SQLite existent | **18 PASS** | Ara executat amb PDO SQLite; al primer tall era NO EXECUTAT. Aquesta fixture, tota sola, no prova la nova represa. |
| Accés i contracte d'entrada Intranet | **38 PASS, 0 FAIL** | [intranet-access.log](intranet-access.log): dobles de sessió/permisos i entrades reals OFF abans del bootstrap de BD. |
| Client Intranet HTTP/HMAC | **25 PASS, 0 FAIL** | [intranet-client.log](intranet-client.log): 13 comprovacions de configuració i 12 amb servidor sintètic efímer a loopback. Transport streams. |
| JavaScript de revisió UC030 | **23 PASS, 0 FAIL** | [intranet-browser.log](intranet-browser.log): JS complet en Node VM, DOM/HTTP/sessionStorage simulats. |
| Regressió del consumidor UC075 | **11 PASS, 0 FAIL** | [uc075-browser.log](uc075-browser.log): Node VM, sense navegador real. |
| Sintaxi PHP dels fitxers nous/modificats | **19 PASS, 0 FAIL** | [php-lint.log](php-lint.log); no substitueix les proves de comportament. |

Total de comprovacions de comportament PHP: **416 PASS** (353 + 38 + 25).
JavaScript: **34 PASS** (23 + 11). El recompte de runners i el lint són
dimensions separades. [results.json](results.json) conserva ordres, runtime,
codis de sortida, hashes dels logs i àmbits no executats.

## Què acredita la continuació

La prova conserva el terminal `REJECTED/DEAD_LETTER` i tota l'evidència anterior,
crea la correcció pel writer UC075 existent, registra una única revisió i fa
que `SerialWorker` lliuri el successor una sola vegada. El selector del worker
i `claimNext()` comparteixen la mateixa prova. No hi ha mutació del terminal a
SENT ni reenviament dels seus bytes.

També s'han executat negatives per a gates OFF, rols, evidència inconsistent,
últim intent ambigu, intents previs del successor, origen i predecessor
incorrectes, prova caducada, fila intermèdia, REVIEW, HOLD, justificant
malformat o alterat, fallada SQL i context d'entorn incompatible.

La revisió independent va reproduir i corregir fallades concretes: SQL que
retornava `false` com si no hi hagués fila; justificant lògicament invàlid amb
AFTER_HASH recalculat; comanda reutilitzada en un altre capçal; preview d'una
identitat diferent; configuració de rols inactiva que alterava el constructor
antic; pèrdua del resultat d'alliberar el lock; i coercions de tipus al client
JavaScript. Els casos corresponents formen part dels logs PASS finals.

La recuperació prova commit durador amb resposta perduda, status i replay
exacte, alliberació de lock incerta, preservació de l'error primari, timeout,
recàrrega, doble clic, emmagatzematge corrupte i canvi d'actor. Desar la comanda
precedeix la petició HTTP; no hi ha confirmació automàtica ni una nova identitat
per amagar un resultat incert.

## Reproducció local

Cal PHP amb PDO SQLite, SQLite3, DOM, mbstring i les dependències canòniques del
repositori, més Node. L'execució registrada usa PHP **8.3.6**, SQLite **3.45.1** i
Node **v24.22.1**. El runtime temporal no es publica ni canvia cap hosting.

```sh
php sif/tests/run-uc030-offline.php --require-recovery
php intranet/tests/test-uc030-rejected-head-access.php
php intranet/tests/test-uc030-rejected-head-client.php
node intranet/tests/test-uc030-rejected-head-browser.cjs
node intranet/tests/test-uc075-cancellation-browser.cjs
```

L'allowlist de l'agregador només executa el nucli i les suites compartides.
Les comprovacions Intranet/HTTP/JS noves són ordres separades. La prova de
client necessita permisos per obrir un socket a `127.0.0.1`: el sandbox inicial
ho va denegar amb EPERM; l'execució aïllada posterior va ser aprovada pel revisor
automàtic. El servidor es va aturar i els temporals es van retirar. No hi ha
connexió a SIF, AEAT o dades reals en aquesta prova.

El runner històric `run-uc030-rejected-cancellation-boundary-no-db.php` conserva
la fixture **sense justificant**: ha de continuar bloquejada. El seu flag
individual antic `--require-recovery` continua retornant FAIL en aquesta
fixture, expressament; no és el runner de la nova represa revisada. Per exigir
la continuació implementada s'utilitza l'agregador indicat més amunt.

## Revisió estàtica, fronts i història

[ownership.json](ownership.json) fixa la consulta de noms de fitxer de les
198 PR obertes del tall inicial i la reconsulta dels 14 fronts recents abans de
publicar. Els únics dos fitxers runtime existents adaptats són `SerialWorker`
i `FiscalQueueRepository`, sense solapament al tall. Les dependències amb
propietari continuen sense editar.

[diagnostics-dependency.md](diagnostics-dependency.md) documenta els fitxers,
blobs, prova pendent i propietaris #924/#922 del diagnòstic físic/efectiu.
Aquesta revisió és estàtica: no s'ha fet passar el diagnòstic compartit per
una nova prova d'entorn ni s'ha silenciat el NO-GO global.

Els logs del [primer tall](../README.md) conserven el seu significat:
la recuperació llavors absent era FAIL; les comprovacions disponibles eren
PASS i SQLite no s'havia executat. **SUPERADA PARCIALMENT PER aquesta
continuació** la manca d'implementació en la candidata, no pas l'estat de main
ni la qualificació d'entorn. No es reescriuen aquells logs ni les seves dades.

## NO EXECUTAT i activitats posteriors

- Locks, concurrència i transaccions de MySQL real; la fixture adapta la
  sintaxi i simula explícitament els locks per a SQLite en memòria.
- Navegador i sessió reals amb Intranet → SIF → BD en un mateix entorn.
- Branca cURL, TLS, certificats i secrets reals; cURL no estava carregat.
- Custòdia privada real, xarxa/servei AEAT i respostes fiscals reals.
- Hosting, desplegament, FTP, migracions de BD i activació de flags.

La validació d'entorn continua ajornada expressament segons les decisions
vigents. No es demana ni es pressuposa que s'hagi completat per marcar
DESENVOLUPAMENT COMPLET en candidata.
