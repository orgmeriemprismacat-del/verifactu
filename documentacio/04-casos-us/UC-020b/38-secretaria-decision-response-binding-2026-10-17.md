# UC-020b — Binding de resolució de Secretaria i idempotència (17/10/2026)

**Propietat:** PR #973 DRAFT / NO-GO. **main revisat:** e61fb18b00840cf59219fb6d20077e73304e186c. El protocol de decisions DEC-GOV-2026-10-11-01 i les regles UC-020/116 continuen vigents.

## Defecte observat

El controlador Intranet del UC-020b verificava sessió, CSRF i rols, i cridava el client HMAC UC-116. La projecció de resposta publicResult comprovava l'UUID del cas però **no comparava la decisió resolta pel SIF amb el valor exacte que l'operador havia enviat** (APPROVED o REJECTED). També convertia respostes on idempotency_reused era una cadena o absent en un false silenciós. Ni la signatura del transport ni la mera existència del registre garanteixen, per si soles, el binding de la resposta amb l'acció exacta.

## Correccions versionades a #973

| Fitxer | Blob Git després | Acció |
| --- | --- | --- |
| intranet/UC020bSecretaryEvidenceGate.php | 85e69bdf0c4c3550aa28570af9e62b50a8ffc262 | publicResult exigeix expectedDecision coincident per resolve, i idempotency_reused booleà en submit/resolve |
| intranet/ajax/alumnes/manageSensitiveDiscountEvidence.php | 850774bc298fdcbd916f22fbb2cfeee66b153af9 | Passa la decisió validada del POST a la comprovació de resultat; error genèric si no coincideix |
| intranet/tests/uc020b-secretaria-evidence-gate-pure.php | c77229a5d9bf27cb430ca088d59f998d6aa2a92e | Nou lot de 9 assertions negatives/positives de binding i replay |

Els errors de decisió contradita i replay absent/malformat retornen 409. Cal reconciliar la petició de negoci original; no inventar una altra decisió, import, idempotency key, enviament ni cobrament.

No es modifica original, codi-drive ni el productor de custòdia UC-116 que viu a la PR #972. Les respostes públiques continuen sense causa personal, storage ref ni identificador intern d'evidència.

## Proves i abast exacte

- **PHP 8.4.24 local:** 13 PASS, 0 FAIL sobre el mètode publicResult extret literalment de la classe de la branca, amb fixtures sintètics. Empremta i mida de l'extracte comparades amb GitHub: 2.882 bytes UTF-8, FNV-1a32 ea0599bd; la font Git blob 85e69bdf0c4c3550aa28570af9e62b50a8ffc262. Sintaxi del harness PASS.
- **Versionat, NO EXECUTAT íntegrament:** runner original intranet/tests/uc020b-secretaria-evidence-gate-pure.php amb 9 noves assercions. Les 13 proves locals del fragment no es confonen amb un PASS de tota la suite oficial.
- **NO EXECUTAT:** sessió real, HMAC amb el SIF, MySQL, custòdia/lectura privada, 34 runners agregats, navegador, SMTP, Redsys, AEAT, flags i entorns.

## Dependència de descàrrega a la PR #972

El handler UC-020b de download comprova bytes, SHA-256, mida i MIME. El servei UC-116 de #972, DiscountEvidenceContentService::read, retorna dades del storage i el seu endpoint afegeix content_base64, però **no inclou uuid_validation** al resultat de download. El gate servidor readForDelivery valida cas/operació/subjecte, per la qual cosa no es declara una filtració comprovada, però manca una comprovació directa de correlació al consumidor.

Defecte i proposta de prova registrats a la PR propietària #972, comentari 6235775172. No es crea una resposta artificial ni es bloqueja una crida vàlida des de #973; cal acordar i desplegar primer el contracte al productor, després exigir el camp en el consumidor.

**Estat:** canvi de codi i documentació dins #973, sense merge ni desplegament. UC-020b continua PARCIAL / NO-GO pels fronts #958/#972, #996, decisions funcionals/fiscals i proves d'entorn.


## Enduriment posterior: descàrrega vinculada a previsualització signada

**SUPERADA PARCIALMENT la limitació històrica d'aquesta fitxa:** l'adaptador UC-020b ja pot comprovar la vinculació del document sense esperar que #972 incorpori uuid_validation al resultat download. Aquest contracte directe continua sent desitjable per simplificar la comprovació, però no n'és una condició prèvia.

Recorregut executat pel controlador privat DEV en una sola acció autenticada de Secretaria:

1. Petició HMAC preview amb el mateix UUID de validació: UC-116 comprova de nou actor, rols i dret per expedient, i retorna uuid_validation, hash, MIME i mida.
2. El gate publicResult('preview') comprova que la previsualització pertany a l'expedient sol·licitat i valida els metadades.
3. Una segona petició HMAC independent download per al mateix cas torna a comprovar el dret per expedient a SIF i obté els bytes.
4. assertDownloadMatchesPreview comprova que el document descarregat té exactament el mateix hash, MIME i mida que el preview autoritzat; si el productor inclou uuid_validation a la resposta també exigeix que coincideixi. Una substitució concurrent o identitat equivocada retornen 409.
5. Després el controlador conserva la validació original de SHA256(bytes), MIME, mida i entrega com a adjunt amb nom genèric, sense storage_ref, nom original o causa.

La doble lectura afegeix una petició HMAC, però no modifica cap estat, grant, matrícula, factura o pagament. El productor UC-116 continua íntegrament a #972. Defecte original comunicat al comentari GitHub 6235775172, conservat per traçabilitat.

**SHA d'aquest lot:**

| Fitxer | Git blob actual |
| --- | --- |
| intranet/UC020bSecretaryEvidenceGate.php | a6d1eca4485a7401a3fee6fab5c9d2519a217463 |
| intranet/ajax/alumnes/manageSensitiveDiscountEvidence.php | d7d4004f52fd562311571b6bccbf8211f8b8921d |
| intranet/tests/uc020b-secretaria-evidence-gate-pure.php | 01e74f0555c4b05b30745f121d2b9f75ad79060a |
| intranet/tests/uc020b-secretaria-page-static.php | 91bf4e880645a45199f6fa35394fe705184ee70d |

**Verificació executada:** el mètode literal de binding de descàrrega del blob Git consta de 1.039 bytes UTF-8, empremta FNV-1a32 755e897c, i el banc local PHP 8.4.24 ha executat **14 PASS / 0 FAIL**. El mateix banc passa php -l. La revisió estàtica dels quatre blobs Git mostra **8 comprovacions PASS**, que verifiquen que preview va abans de download, la comparació va abans de descodificar bytes i que la resolució manté la decisió del POST.

**NO EXECUTAT:** runner complet de Secretaria amb les deu regressions noves de download i les nou regressions prèvies de decisió; runner estàtic íntegre, sessió, CSRF, HTTP/HMAC UC-116, MySQL, adjunts amb dades reals i suite UC-020b de 34 runners. Les proves de l'extracte no es confonen amb un PASS del circuit real.

**Estat:** codi, proves preparades i documentació dins #973, sense merge, SQL, flags ni desplegament. UC-020b continua PARCIAL / NO-GO per dependències #958/#972/#996 i decisions funcionals/fiscals pendents.
