# UC-111 — Tall acotat A111-03: idempotència de secretaria (09/10/2026)

**Base de treball:** `main@eda2f15fb6dc3bef8a3d78313e5f86b4d905e660`. **Branca pròpia:** `fix/uc-111-secretaria-idempotency-2026-10-09`. **Estat:** desenvolupat en branca, **NO merge / NO deploy**.

## Contrast real i defecte

- ORIGINAL immutable: `original/intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php` (blob `6a1697ea...`): acceptava `GET` sense contracte CSRF/idempotència modern.
- DESENVOLUPAT de contrast: `codi-drive/intranet-actual/ajax/alumnes/sendMsgValidatProfessorNovell.php` (blob `98c90c8f...`), línies 78–87: el mapa de sessió indexava `requestId` i retornava el resultat anterior **sense** comparar inscripció, decisió o actor. La línia del client `alumnes-validar-descomptes.js` generava UUID nou, però no elimina la necessitat de protecció al servidor.
- ACTUAL PRODUCCIÓ: **NO VERIFICAT**, sense hash de deployment ni prova de servidor.
- FINAL: només reutilitzar una resposta si `(actor autenticat, idInsc, verificat)` coincideix amb el context original del `requestId`; valor diferent o registre antic sense fingerprint → `409` sense mutacions.

## Codi segregat a `intranet/`

| Fitxer nou | Motiu | Estat |
| --- | --- | --- |
| `intranet/NoviceValidationRequestMemo.php` | Helper pur de fingerprint canònic SHA-256 i memòria de sessió limitada a 50 elements. Rebutja col·lisions i entrades antigues sense context. | **IMPLEMENTAT; PROVAT AÏLLADAMENT** |
| `intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php` | Candidat funcional derivat del handler desenvolupat, **modificat** per resoldre l'actor *abans* del replay, comparar el payload complet i recordar èxit *després* de confirmar SIF. | **IMPLEMENTAT EN BRANCA; HTTP/BD NO VERIFICATS** |
| `intranet/tests/uc111-decision-request-memo-test.php` | Regressions del memo i comprovacions de posició de crides al handler. | **FITXER DE PROVES DISPONIBLE; RUNNER COMPLET PENDENT** |

No s'ha modificat `original/`, `codi-drive/` ni el nucli `sif/`. No s'ha copiat cap fitxer de `codi-drive/` que no tingui modificació funcional justificada.

### Dependències que impedeixen el cutover

El handler candidat requereix `LegacyNoviceValidationLookup.php` i `SifInternalNovicePromotionClient.php` (encara a `codi-drive/intranet-actual/`), i el segon necessita `SifInternalUsocClient.php` compartit. També requereix includes legacy de l'aplicació completa, pàgina/JS/CSRF, `SifAuthenticatedActor`, `LegacyInvoiceMutationAuthorization`, credencials HMAC i l'endpoint SIF `/api/novice-promotion/manage.php`. **No promocionar ni duplicar aquests dependents sense auditar els consumidors de les UC que ja els utilitzen.** La carpeta `intranet/` és un overlay incomplet, no una aplicació autònoma.

### Proves realment executades

En entorn PHP CLI local s'ha reconstruït el helper i comprovat l'**exactitud del blob Git `f5b2717714dff8ac3aa00495dd6e4413534f3b7f`** (`git hash-object` = SHA de GitHub). Execució:
- `php -l NoviceValidationRequestMemo.php`: sense errors de sintaxi.
- 9 checks PHP independents: miss sense cache, replay idèntic, col·lisió per inscripció/decisió/actor, format de cache històric, resultat diferent, límit 50 i expulsió FIFO → **9 pass / 0 fail**.

**No executat:** lint del handler staged, fitxer test complet versionat, MySQL, SIF, HTTP/sessió real, navegador, CI d'aquest HEAD, preproducció. No substituir aquestes evidències per 9 proves del helper.

## A111-03 — seqüència desenvolupada en aquesta branca

```plantuml
@startuml
actor Secretaria
participant "POST sendMsgValidatProfessorNovell.php" as H
participant "SifAuthenticatedActor" as A
participant "NoviceValidationRequestMemo" as M
database "sessió PHP" as S
participant "LegacyNoviceValidationLookup" as L
participant "SifInternalNovicePromotionClient" as C
participant "SIF Projector" as P
Secretaria -> H : idInsc, verificat, requestId, CSRF
H -> H : POST, sessió, origen, CSRF i rol
H -> A : fromUser()
A --> H : actorId i rols
H -> M : cachedResponse(S, requestId, idInsc, verificat, actorId)
alt mateixa clau amb fingerprint diferent/format antic
 M --> H : DomainException(409)
 H --> Secretaria : 409, cap nova mutació
else replay exacte d'èxit
 M --> H : resposta guardada
 H --> Secretaria : resposta anterior
else clau nova
 M --> H : null
 H -> L : status(idInsc)
 H -> H : decisió legacy només si VALIDAT=0
 H -> C : projectDecision(actor, rols, requestId, idInsc)
 C -> P : API HMAC
 P --> C : decisió VALIDATED/REJECTED
 C --> H : resposta SIF
 H -> H : exigir HTTP 2xx, ok=true, mateixa decisió
 H -> M : rememberSuccess(S, fingerprint, resposta)
 H --> Secretaria : èxit confirmat
end
@enduml
```

**Original** documentat com a GET en codi immutable; **producció** NO VERIFICAT; **desenvolupat** aquesta seqüència només al candidat `intranet/`; **FINAL** pendent de dependències, contracte de retry durable, E2E i desplegament coordinat.

## Gates abans d'integrar

1. Revalidar la PR contra `main` a cada integració paral·lela; revisar especialment UC-001/UC-002/UC-020 i compartits.
2. Auditar/promoure les dependències necessàries amb comparació original↔còpia↔destí, sense moure fitxers intactes injustificadament.
3. Executar lint i `intranet/tests/uc111-decision-request-memo-test.php` des de checkout real; afegir prova HTTP reproduint el mateix `requestId` amb actor, decisió i inscripció diferents, comprovant HTTP 409 i absència de correu/projector.
4. Validar també error del SIF després d'aplicar legacy, reconciliació posterior i un sol email amb reintents.
5. Tests MySQL 8 i CI sobre el HEAD final i E2E navegador preproducció; el check `uc111-tests` de `main@eda2f15f` continua en **failure**, sense causa confirmada en aquesta reauditoria.
6. Corregir de forma independent l'upload de titulació A111-02 i els connectors d'alta JASOM; no aprovar UC completa a partir del tancament A111-03.

**No es modifica producció ni s'autoritza merge d'aquest candidat fins passar els gates.**
