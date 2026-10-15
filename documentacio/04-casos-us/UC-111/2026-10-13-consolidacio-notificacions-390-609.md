# Notificacions SIF→INTRA i guards UC111 — 13/10/2026

## Abast i procedència

DEC-PR-HYGIENE-2026-10-12-01, per «continua unint prs». Fonts #390 (`ed88cd6f8c296cfd79bcb0a7556479506cc09f17`) i #609 (`a032f942cc0b4ec0b25f30654967387f014fe0d5`), sobre main `b347f0a667e907682ff6e6bb22c682ea8dd66fa8`.

Una candidata reuneix els dos canals del lot de notificacions: feed minimitzat d'incidències cap a INTRA i guards de journal/claim/destinatari UC111. No són el mateix transport ni una transacció conjunta. Es manté el contracte únic candidat `sync_page` de #609; l'endpoint/projector alternatiu de #597 no s'importa.

51 paths font: **40 blobs exactes, set coberts per main i quatre reconciliats**. Diff de 48 paths incloent dossier/[manifest](2026-10-13-consolidacio-notificacions-390-609-manifest.json)/log i runner nou. Els heads font es preserven com a pares Git, amb branches conservades.

## Canvis i preservació

- Client `intranet/SifInternalApiClient.php`: es conserva **byte a byte tot main**, afegint només el mètode `incidentSyncPage` de #609. No es perden revocació/deute PAY, reconciliació, queries ni controls de transport actuals. Redireccions HTTP streams ja bloquejades a main, preservades. L'aplicació de sync controla separadament host/BD/entorn/RBAC abans de persistir.
- README UC111: conserva les entrades actuals, inclòs writer candidat, i recupera journal/preclaim/proves amb nota de vigència.
- `NoviceSecretarySmtpRecipientGuard`: corregida una **fallada real de sintaxi PHP** de #390: literals SQL NOVICE_TEACHER/PARTICIPANT dins d'una cadena delimitada amb cometes simples. Només s'escapen les cometes PHP; el SQL resultant i les condicions de negoci no canvien.
- Prova de bridge SIF→INTRA: el fixture inicial enviava DETAILS/UUID_FACTURA, que el codi candidat ja rebutjava. Fixture net i casos negatius explícits per aquests camps; no es relaxa la minimització.
- Journal, preclaim, dades/índexs i serveis source preservats. **Handler secretaria incondicionalment 503 és exactament main**, amb el seu test. No es connecta el journal a un sender ni s'autoritza cap correu.

Els passatges antics de les fonts sobre dependències apilades o falta d'execució són snapshots, no evidència d'un estat actual. Els pendents runtime romanen; aquesta nota no converteix la consulta de fitxers o un PASS pur en integració real.

## Verificació d'aquesta sessió

PHP 8.3.6, [log](../../05-proves-i-evidencies/2026-10-13-notificacions-390-609-pure.log).

| Perímetre | Resultat local |
|---|---|
| UC111 plan/policy/classificador/contractes de migració | 10 mètodes PASS |
| Handler desactivat GET/POST/PUT | 3 casos PASS |
| Contracte de notificacions | 26 assertions PASS |
| Productor d'errors/roles | 18 assertions PASS |
| Bridge minimitzat, inclosos camps extra rebutjats | 16 assertions PASS |
| Cursor canònic | 2 casos acceptats +8 rebutjats |
| Configuració invàlida del client incident | 6 rebutjos PASS |
| Guard real de destinatari amb PDO fixtures | 13 casos PASS |
| Total de vuit suites | **102 comprovacions PASS / 0 FAIL** |

Lint de 41 PHP i sintaxi JS PASS, sense marcadors de merge. 72 blobs font/main/base i vuit dependències main amb bytes Git exactes. Els 13 casos nous exerceixen `authorize` amb student/secretary, hash/adreça, estat del journal/attempt, decisió/participant/payload, ambigüitat i error SQL; no resolen correus reals ni invocan SMTP.

## Pendents que es conserven

**#311 i #755 OPEN**: ordre legacy/SIF/SMTP, connexió writer/journal/transport, resolució privada auditada de destinatari, producer immutable, missatges amb marcadors eliminats, concurrència i reconciliació d'estat incert. No es declara exactly-once extern ni atomicitat entre BD.

SIF→INTRA: verificar físicament `notificacions`, `notificacions_usuaris`, rols i `errors_verifactu`; la responsable ja ha indicat taules existents, **no tornar a executar CREATE**. Els quatre SQL de migració candidats (tres UC111 i un INTRA) es conserven **sense aplicar-los**, i els diagnòstics tampoc s'executen. Config/flags de sync continuen desactivats per defecte. Cal HMAC HTTP/rols/sessió/CSRF, revocació, paginació/retry, dos clients i compatibilitat d'esquema real. La discrepància de versions amb UPDATED_AT dins del mateix segon continua pendent de decisió/reconciliació; no s'elimina per unir branques.

No MySQL real, sync que escrigui a INTRA, HTTP, SMTP, DDL, FTP, hosting, correus o dades reals en aquesta sessió. DOCUMENTAT/IMPLEMENTAT a candidata DRAFT; PROVAT només els perímetres locals indicats; VERIFICAT integritat/preservació main; DESPLEGAT no. Cap nova regla fiscal/funcional ni GO de producció.
