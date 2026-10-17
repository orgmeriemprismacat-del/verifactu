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
