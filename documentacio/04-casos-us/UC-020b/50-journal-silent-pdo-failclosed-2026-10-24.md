# UC-020b — journal idempotent sense falsos resultats PDO (24/10/2026)

**Propietari:** PR #973, branca `audit/uc020b-sensitive-invoice-projection-20261016`. Main de referència: `62755589d449ea8ba2ce49a43f37bf2987e4bd74`, **no** inclou encara aquesta correcció. És un increment additiu de l'enduriment del circuit SIF, sense nova decisió comercial/fiscal ni activació.

## Defecte i contracte

El servei `SensitiveDiscountProjectionJournal` permetia que `PDOStatement::execute()` retornés `false` en SELECT o INSERT amb un PDO en mode silenciós. En SELECT `false`, `fetch()/fetchAll()` podien tractar un error de driver com a absència d'operació o REVIEW; en INSERT `false`, `rowCount()` podia confondre fallada SQL amb un conflicte de concurrència. La regla necessària és **error tècnic = 503 + rollback**, no negació comercial, èxit ni nou registre.

## Fitxers modificats en la PR existent

- `sif/src/Service/SensitiveDiscountProjectionJournal.php@9278453b1967be9eef8d4f329759eada92224931`: SELECT únic/múltiple i INSERT verifiquen que `execute() === true`; `fetchAll()` no-array falla tancat. Continua exigint autorització per cas, `REVIEW PENDING_PROJECTION`, locks de SIF, `COMMIT===true`, fingerprint i `request_id` idempotent. No reenvia cap notificació ni escriu a WEB.
- `sif/tests/run-uc020b-projection-journal-fakepdo.php@70b9e036be94257baee9ac9863275ba54824a75b`: injecció sintètica de `execute=false` al SELECT single, SELECT multiple i INSERT; les proves esperen 503, cap fila `PRICE_PROJECTION` durable i transacció recuperada.
- `sif/tests/uc020b_journal_silent_pdo_contract.test.cjs@aeff2cc647e102b4ad4c9fe0e45de1272fdc5761`: contracte estructural executable.

**Evidència:** **10/10 PASS de comprovació estàtica V8**, amb imports Node simulats però tres blobs de la branca obtinguts directament de GitHub. El test PHP FakePDO ampliat **NO EXECUTAT nativament** en aquest torn, com tampoc MySQL/dues sessions, HTTP, PAY o CI. Els PASS històrics del runner de #973 són d'altres commits i no proven aquest SHA nou.

## Errors i recuperació

- SELECT o INSERT `false` → `SifException::unavailable` i rollback intern.
- SIF reintenta la mateixa clau immutable; la consulta del journal reconcilia el `request_id`, sense projectar dues vegades el mateix `UUID_EVIDENCE`.
- `COMMIT` de resultat incert continua sent un conflicte que exigeix conciliació, **no** s'envia directament una segona escriptura ni un cobrament.
- Els errors de `SensitiveDiscountProjectionReconfirmation` es documenten per separat en [dossier 49](49-reconfirmacio-pdo-false-failclosed-2026-10-24.md): mateix criteri 503, sense confondre `READY_FOR_WEB` amb `PRICE_PROJECTION/DONE` o un dret pagable.

**Pendents de les cinc variants:** #1162 AP SIF, #1156 historial WEB, #963 preview i consumidor principal, #973 política documental i productor/projecció/consentiment, #978/#1089 proves modes, #1137 UML. En particular, **UC-020b encara no és desenvolupament complet** perquè falten decisions aprovades de política 5–8, garanties privades reals i integració transversal amb gates de pagament; aquest codi no les inventa.

No s'ha fet merge, DDL, FTP, flags, migracions, SMTP ni desplegament.
