# UC-028 — Evidència de la continuació de desenvolupament

**Codi de base:** `main@ebc252d5fbe687741405b14262c1feddb821b272`.  
**Main reconsultat:** `673c94ab332e6495ce823fa0c101b76b0896b46b`.  
**Publicació:** [PR #1390](https://github.com/orgmeriemprismacat-del/verifactu/pull/1390), branca `audit/uc028-consolidacio-20261028`; no merge ni desplegament.

## Resultats executats

| Conjunt | Resultat | Abast real i evidència |
| --- | --- | --- |
| Regressió transaccional inicial | **40 PASS / 0 FAIL** | Classes productives reals i PDO/persistència d'events simulats; [log](refund-transaction-no-db.txt). |
| Prova signada i custòdia | **26 PASS / 0 FAIL** | Sodium real, signatures efímeres, fitxers privats sintètics, immutabilitat i permisos; [log](refund-evidence-no-db.txt). |
| Workflow i procedència | **44 PASS / 0 FAIL** | Gateway, repositories, serveis i fonts reals sobre PDO simulat; [log](refund-workflow-no-db.txt), [11 blobs](refund-workflow-manifest.json). |
| Comunicació i recuperació | **32 PASS / 0 FAIL** | Outbox, compositor, delivery i recuperació productius; PDO/transport simulats; [log](refund-notification-no-db.txt), [manifest](refund-notification-manifest.json). |
| Frontera PHP Intranet | **59 PASS / 0 FAIL** | Client HMAC i validacions reals, substituts explícits de sessió/ACL; [log](intranet-validation.log), [manifest](intranet-validation.json). |
| Navegador/HTTP loopback | **13 PASS / 0 FAIL** | Pàgina/proxy PHP i JS/Chromium reals; SIF i sessió/ACL sintètics; mateix log Intranet. |
| Productor independent | **35 PASS / 0 FAIL** | CLI real, política privada, clau efímera, compatibilitat amb el verificador receptor i absència de secrets a stdout; [log](independent-attestor-validation.log), [manifest](independent-attestor-validation.json). |
| Consumidor compartit, main i #903 | **FAIL reproduït** en tots dos | Retorn indirecte anterior bloqueja el crèdit posterior; control directe PASS, rollback i zero commits. [Prova i blobs](shared-consumer-dependency.json). |
| Proposta #903, còpia temporal | **52 PASS / 0 FAIL** | 42 regressions, 2 recorreguts positius i 8 negatius amb patch només a còpia temporal; [log](owner-handoff-903-no-db.txt), [manifest](owner-handoff-903-manifest.json). **No és canvi aplicat a #903.** |

PHP **8.3.6**, Node **24.22.1**, Chromium Headless **156.0.8078.73**. Els binaris
temporals i les dades de fixture no formen part de la release. Els tests amb
PDO simulat comproven les fronteres de servei i la coherència dels efectes
representats; no proven el planificador SQL, locks de MySQL o concurrència
de dues connexions.

Els controls d'error són deliberats: el runner del bloqueig compartit retorna
exit `1` quan reprodueix el defecte. No es compta com a suite verda. Els 52 PASS
de la proposta no substitueixen el FAIL de les versions publicades del ledger.

## Ordres reproduïbles sense BD ni serveis externs

```sh
php sif/tests/run-uc028-refund-transaction-no-db.php
php sif/tests/run-uc028-evidence-no-db.php
php sif/tests/run-uc028-workflow-no-db.php
php sif/tests/run-uc028-refund-notification-no-db.php
php tools/uc028/tests/test-independent-attestor.php
PHP_BIN=php CHROMIUM_EXECUTABLE=/path/to/chromium bash intranet/tests/run-refund-registration.sh
php tools/uc028/tests/reproduce-shared-consumer-dependency.php
```

El darrer comandament té el resultat FAIL reproduït indicat. L'assaig positiu
del front owner exigeix preparar separadament una còpia exacta del ledger #903
i aplicar-hi el [hunk documental](../../../../tools/uc028/owner-handoff-903.patch),
sense canviar el fitxer canònic del checkout. Ordres i verificació de blobs al
[README de l'eina](../../../../tools/uc028/README.md). No s'ha executat cap
`TestDatabase`, migració, MySQL, import amb dades reals ni SMTP.

La comprovació directa de l'endpoint amb GET retorna 405 abans de configurar
BD. Els arguments invàlids de l'importador retornen ús/exit 2 abans del runtime.
Són comprovacions natives acotades; el circuit HTTP PAY autenticat amb BD real
continua pendent de l'entorn.

## Revisió estàtica, procedència i publicació

- [Lint global](global-php-lint.txt): **38/38 PHP PASS**; hashes de les fonts
  idèntics abans/després. [Dependències d'execució](runtime-overlay-review.json):
  42 referències PHP directes i 6 transitives concretes, cap dependència absent.
- [Manifest individual de consolidació](development-manifest.json): cada fitxer
  propi, classificació, procedència, blob Git i SHA-256. Exclou el seu propi hash.
- [Overlay PAY/Intranet](../../../../intranet/config/refund-registration-deployment.json):
  20 addicions PAY, 2 replacements ja publicats, 37 dependències PAY i 19 pins
  Intranet; frontera pública/privada i exclusió del signador offline.
- [Avanç de main](main-refresh.json): comparació completa de 6 commits i 28
  fitxers UC128, sense dependències runtime UC028 modificades. El registre de
  decisions final es preserva byte a byte afegint només l'entrada UC028.
- [Dossier 03](../../../04-casos-us/UC-028/03-desenvolupament-recorregut-complet-2026-10-28.md)
  i [dossier 06](../../../04-casos-us/UC-028/06-procedencia-monetaria-2026-10-28.md):
  cobertura, errors i dependències reals; l'històric inicial es conserva a la
  carpeta d'evidències anterior.

Els fitxers canònics materialitzats només per executar aquest checkout parcial
no es publiquen com a novetats. El ledger compartit, PaymentService,
TransactionRunner, el client HMAC compartit i l'executor de canvi de curs es
preserven. `original/` i `codi-drive/` no s'han modificat.

## Estats que no s'han d'assimilar

**IMPLEMENTAT EN CANDIDATA:** font/productor, canal general, consum directe i
de saldo, procedència, auditoria, recuperació, comunicació i protecció de la
dependència compartida. **DESENVOLUPAMENT COMPLET GLOBAL: NO**, perquè un nou
REFUND_EXIT indirecte encara depèn de codi del front #903, i el productor
ordinari #927 no aporta tots els bindings autoritatius. Proposta temporal
provada no equival a fitxer owner publicat o integrat.

**NO EXECUTAT:** MySQL/schema/permisos efectius, dues connexions, deadlocks i
ACK de xarxa real; font independent i prova bancària/consentiments/contactes
reals; HMAC entre hosts amb sessió corporativa; SMTP i lliurament real; hosting,
FTP, migracions, activació de flags i desplegament. Seguiment específic a
[#1396](https://github.com/orgmeriemprismacat-del/verifactu/issues/1396).

## Publicació verificada i CI del commit de codi

Commit de desenvolupament publicat: `b75318acf7ec029c6233ea1e3042f5c1dbb68f8f`.
Els **76 fitxers** del lot s'han rellegit de GitHub i els 76 blobs coincideixen
amb els preparats; cap error de verificació. La branca continua oberta/draft,
sense merge. [Evidència individual i CI](publication-ci.json).

**CI REMOTA del commit de codi: FAIL; proves NO EXECUTADES.** Els 21 workflows
consultats acaben en failure; els 29 jobs tenen `steps=[]` i `logs_url=null`.
És coherent amb el patró d'arrencada/plataforma documentat a #235, sense
determinar-ne una causa específica. No hi ha cap PASS remot ni s'ha reintentat
cap workflow. Les comprovacions d'un eventual commit posterior de documentació
s'identifiquen separadament a la PR; aquests IDs corresponen només al commit
de codi indicat.

El defecte i la proposta coordinada, amb els SHA i les proves, s'han afegit a
[#739](https://github.com/orgmeriemprismacat-del/verifactu/issues/739) conservant
l'històric. Aquesta publicació no aplica el patch al front #903 ni converteix
la proposta provada en una dependència integrada.
