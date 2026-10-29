> **Evidència històrica del primer lliurament `c42e7caf2062e52264ba9f97218164fd2f3e8f7b`.** La [continuació posterior](continuacio/README.md) implementa i prova la revisió/represa i executa la suite SQLite. Aquests logs es conserven íntegres; els seus FAIL/NO EXECUTAT no descriuen el nou arbre.

# UC-030 — Evidències executades el 28/10/2026

**Base:** `main@ebc252d5fbe687741405b14262c1feddb821b272`.
Arbre: `60d4e64bfb154c302c0308201e93bf0f9b494949`.
Els dos runners UC-030 són nous en aquest lot; els blobs exactes són a
[results.json](results.json). No es reciclen PASS històrics.

## Resultat i límit

| Verificació | Resultat real | Evidència |
| --- | --- | --- |
| 13 runners PHP aïllats, serveis reals amb models PDO/sessió | **PASS**, 250 comprovacions, exit 0 | [offline.log](offline.log) |
| Consumidor JavaScript UC-075, Node VM amb DOM/HTTP simulats | **PASS**, 11 comprovacions, exit 0 | [browser-double.log](browser-double.log) |
| Contraprova del capçal rebutjat, `--require-recovery` | **FAIL funcional esperat**, exit 1; les 25 garanties de seguretat passen, recuperació `BLOCKED` | [recovery-diagnostic.log](recovery-diagnostic.log) |
| Suite comuna UC-074/075 amb SQLite en memòria | **NO EXECUTAT**, exit 2: falta PDO SQLite | [common-case-sqlite.log](common-case-sqlite.log) |
| Sintaxi dels 42 fitxers PHP de la selecció local, inclosos els 2 runners nous | **PASS**; no és prova funcional | [lint.log](lint.log) |
| Endpoint legacy GET/POST/DELETE i crida directa al mètode retirat | **PASS**, 4 invocacions PHP offline: HTTP/exception 410 | [retirement-probes.json](retirement-probes.json) |
| Integritat respecte de la base main | **PASS**, 205 fitxers idèntics i 2 cossos històrics preservats; els SHA resultants dels banners consten a results.json | [source-blobs.json](source-blobs.json) |
| MySQL real, concurrència, navegador real, HTTP entre serveis, AEAT, SMTP i hosting | **NO EXECUTAT** | Ajornats expressament; cap activació en aquest lot. |

Les 25 comprovacions de la contraprova **ja són dins de les 250** del runner
agregat; la segona invocació no augmenta la cobertura ni el recompte.
La suite SQLite queda fora dels 13 runners executats, amb resultat propi.
La revisió estàtica del circuit comú tampoc es compta com a prova executada.

**Conclusió funcional: UC-030 no està acabada.** El camí nominal és integrat,
però la correcció posterior pot quedar darrere del capçal `DEAD_LETTER`.
El FAIL explicita aquest límit; no és una fallada del tancament de seguretat.
No s'ha implementat ni assajat un procediment d'alliberament.

Dependència publicada: [#1388](https://github.com/orgmeriemprismacat-del/verifactu/issues/1388).

## Entorn local i ordres reproduïbles

PHP **8.3.6 CLI**, extensions DOM, mbstring i PDO; cap driver PDO disponible.
Node **v24.22.1**. SHA-256 del binari PHP executat:
`7f1ac2fe89d267364311651c0e7e6651d32ea006c9a701c0cab68eb2394a67d7`.
El runtime i les dades de prova són temporals i no formen part del canvi Git.

Des de l'arrel del repositori, amb un PHP equivalent i les extensions indicades:

```bash
php sif/tests/run-uc030-offline.php
node intranet/tests/test-uc075-cancellation-browser.cjs
php sif/tests/run-uc030-rejected-cancellation-boundary-no-db.php --require-recovery
php sif/tests/run-uc075-common-case-no-db.php
```

En aquest tall els codis són, en ordre, **0, 0, 1 i 2**. La tercera ordre és
diagnòstica: fixa la frontera bloquejada actual, amb un model PDO que rebutja
SQL desconegut. El model no implementa un release i s'haurà d'adaptar quan el
front propietari aprovi el contracte. No és un gate que, sense modificació,
pugui acreditar una recuperació futura.

El runner agregat usa una llista fixa de proves existents, subprocessos sense
shell i el mateix ini de PHP. No inicia servidor, BD, transport ni SMTP.
Retorna exit 2 si falten prerequisits o fitxers, i exit 1 per fallades dels
runners. Els arguments desconeguts o duplicats també s'han rebutjat amb exit 2
abans de carregar el bootstrap. El seu mode `--require-recovery` passa el flag
diagnòstic a la mateixa prova de frontera.

## Què acrediten les proves executades

Les suites UC-075 comproven l'origen ALTA/SUBSANACIÓ immutable, el snapshot i
XSD de `RegistroAnulacion`, els modes d'anul·lació, l'aprovació congelada,
l'actor executor, les empremtes i la idempotència. El model transaccional
comprova que la fallada d'auditoria desfà registre, cadena, cua i estat local.
Això no demostra els locks o el rollback d'una connexió MySQL real.

El consumidor dedicat comprova ACL/CSRF, selecció inequívoca de factura,
lectura per UUID, estat UNKNOWN durable abans de la crida i recuperació de la
mateixa aprovació. Les proves JS comproven també la confirmació, el bloqueig
de clics concurrents i la presentació separada de lliurament i resultat AEAT.
No s'ha obert un navegador ni comprovat la sessió al hosting.

La prova nova UC-030 travessa `FiscalRecordPayloadBuilder`,
`FiscalRecordTransitionValidator` i `SerialWorker` reals. Modela predecessors
ALTA i ANULACIO rebutjats, exigeix `RECHAZO_PREVIO`, rebutja NORMAL i els
estats incerts REVIEW/PROCESSING. Després posa un successor PENDING darrere
d'un DEAD_LETTER i comprova `HEAD_REQUIRES_REVIEW`, zero transports, cua intacta
i alliberament del lock simulat. El sentinel de la primera part és només
de transició; no es presenta com a snapshot acceptat pel guard d'origen.

### Retirada legacy

S'han executat quatre invocacions PHP sobre còpies amb els blobs verificats
a [retirement-probes.json](retirement-probes.json). Les rutes dels scripts
temporals s'han normalitzat en l'evidència; el seu contingut funcional és el
següent, reproduïble amb aquests dos fragments PHP des de l'arrel.

Crida directa, sense construir l'objecte ni la connexió de dades:

```php
require 'intranet/Intranet.php';
$intranet = (new ReflectionClass('Intranet'))->newInstanceWithoutConstructor();
try {
    $intranet->anularFactura(1, '1.00', '2026-10-28', 'synthetic audit');
    throw new RuntimeException('Retired method unexpectedly returned');
} catch (RuntimeException $error) {
    if ($error->getCode() !== 410
        || $error->getMessage() !== 'LEGACY_INVOICE_MUTATION_RETIRED') {
        throw $error;
    }
}
```

Endpoint, en tres processos separats amb `GET`, `POST` i `DELETE` com a primer
argument. El PHP estableix i comprova el codi de resposta; no és una petició
HTTP real:

```php
$_SERVER['REQUEST_METHOD'] = $argv[1];
$_GET = $_POST = ['id' => '1', 'tornar' => '1.00',
    'dataAnulacio' => '2026-10-28', 'obs' => 'synthetic audit'];
ob_start();
require 'intranet/ajax/alumnes/anularFactura_Factures.php';
$data = json_decode(ob_get_clean(), true, 32, JSON_THROW_ON_ERROR);
if (http_response_code() !== 410
    || ($data['error_code'] ?? '') !== 'LEGACY_INVOICE_MUTATION_RETIRED'
    || ($data['mutation_performed'] ?? null) !== false
    || ($data['ok'] ?? null) !== false) {
    throw new RuntimeException('Legacy endpoint did not fail closed');
}
```

Aquestes quatre comprovacions són de retirada de la via antiga, separades de
les 250. No s'ha executat el writer vell de factura R ni s'han promocionat les
seves dependències privades.

## Revisions estàtiques i comprovacions d'entorn pendents

La [matriu de procedència](../../../04-casos-us/UC-030/02-procedencia-2026-10-28.json)
descriu 62 peces, amb revisió parcial explícita de les classes llegades grans.
Els 207 blobs del manifest identifiquen les fonts i dependències **de la base
main** materialitzades. Dels fitxers publicats, 205 continuen idèntics i els
2 documents històrics incorporen un banner, amb el sufix original verificat.
Els dos nous runners i els documents històrics modificats tenen el SHA propi
a results.json. El hash correcte no equival a cobertura línia a línia ni a una release.
La [dependència DEP-UC030-01](../../../04-casos-us/UC-030/03-dependencies-2026-10-28.md)
fixa fitxers, propietari, prova i criteris de resolució.

La qualificació posterior necessita drivers i esquema real, concurrència i
locks, durabilitat de sessió entre peticions, secrets provisionats fora de Git,
rols efectius, certificats/AEAT de prova i dades sintètiques autoritzades. Cal
provar resposta perduda, reconsulta, rebuig terminal, reconciliació i la futura
represa canònica. `SIN_REGISTRO_PREVIO` requereix la qualificació de la seqüència
remota, sense deduir-la del predicat local.

La decisió UC-077 ajorna expressament el treball d'entorn fins que la
responsable faciliti l'entorn i autoritzi les comprovacions. Aquest lot no
demana accessos, no fa migracions, merge, FTP o desplegament i no activa flags.
