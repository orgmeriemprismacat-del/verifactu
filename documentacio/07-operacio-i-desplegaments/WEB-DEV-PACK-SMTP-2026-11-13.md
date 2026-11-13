# WEB-DEV · UC-015 · Correu de matrícula PACK — diagnòstic i correcció acotada (13/11/2026)

## Incidència i estat de l'evidència

L'operadora comunica que, després d'inscriure's al pack «Neuroeducació, altes capacitats i estratègies d'aprenentatge efectiu» a WEB-DEV, no rep el correu de matrícula. **La causa exacta no està acreditada per logs HTTP, MySQL ni SMTP del hosting.** No es dedueix un missatge enviat, lliurat o matrícula persistent de la pantalla de confirmació.

La revisió de `main` de `web/public/ajax/enviarInscripcioPack.php` evidencia un defecte del codi: les credencials SMTP es llegeixen de dues claus `params` amb el mateix `mysqli_stmt`; abans del segon `execute()` no es feia `store_result()/free_result()` del primer resultat. Aquest patró ja va ser corregit al writer CURS (#1587) per risc de `mysqli errno 2014` (`Commands out of sync`). No prova per si sol que sigui el motiu de la incidència del PACK.

També s'ha detectat observabilitat insuficient: els 3 enviaments interns **anteriors a l'INSERT** no comprovaven el resultat `enviat()`; dels 3 enviaments **post-COMMIT**, només es registrava un recompte de fallides, i no el mode de proves. `MailSMTPComvive` no envia en `mock`, i en `redirect` reemplaça destinataris originals per `WEB_DEV_SMTP_TEST_RECIPIENT`.

## Canvi preparat en PR (sense desplegament)

- `web/public/ajax/enviarInscripcioPack.php`: executar el preflight `WEB_DEV_SMTP_MODE`/bústia QA i llegir les dues credencials **només de WEB.params** abans de reservar IDPAG o obrir UC107; exigir una única fila vigent per compte, drenar la primera SELECT abans de la segona i rebutjar files absents/malformades sense exposar secrets; conservar exactament les claus de `params` acordades i l'ordre de correus. El send-as de `inscripcions@formacio.prisma.cat` s'ha de validar al servei de correu, no substituir-lo sense aprovació.
- Anotar `UC015_PACK_PREINSERT_MAIL_REVIEW slot={SHORT|RESGUARD|SECRETARIA}` si `enviat()` retorna fals fora del mode mock; en una excepció de transport anterior a INSERT, anotar `UC015_PACK_PREINSERT_SMTP_EXCEPTION class=...`. No registrar `obtenirError()`, dades de matrícula, correus, contrasenyes, SQL ni hashes.
- Després de COMMIT, conservar `UC015_PACK_POSTCOMMIT_MAIL_REVIEW failed=N` i afegir `UC015_PACK_MAIL_STATUS pre_failed=N post_attempted=N post_accepted=N post_mocked=N post_failed=N`. No hi ha reintents automàtics ni un outbox nou; un error no desfà la matrícula confirmada.
- Només a `SIF_ENV=development`, retornar a la resposta AJAX sense dades personals: `X-Prisma-Enrollment-Mail-Mode` (`MOCK`, `SINK`, `REDIRECT`) i `X-Prisma-Enrollment-Mail-Handoff` (`NOT_SENT`, `SMTP_FAILURE_REVIEW`, `TRANSPORT_ACCEPTED_NOT_DELIVERED`). Aquest darrer estat acredita, com a màxim, l'acceptació per l'SMTP, **mai el lliurament a una bústia**.
- Es retiren dos `mysqli_stmt->fetch()` després d'INSERT a `mailing` i `poblacions_validar`, igual que a la candidata CURS #1596. Es comprova el resultat d'`execute()`; una fallada d'aquestes taules després del COMMIT **no** es converteix en un fals error de matrícula ni impedeix els correus (que ja s'han intentat abans dels auxiliars).
- El HASH de confirmació de matrícula, `IDPAG`, l'enllaç de pagament, les plantilles `enviamentPack*.php`, les destinacions acordades, l'estratègia de recuperació pre-INSERT, i la separació WEB/PAY/SIF no canvien. No s'envia cap correu real amb aquesta PR.

## Comprovació segura al hosting

1. **Sense crear una inscripció nova**, obrir el preflight autenticat de WEB-DEV: `https://web-dev.prisma.cat/ajax/dev-course-preflight.php`, amb el token privat només dins el formulari POST (mai a URL, logs o GitHub). Consultar `checks.smtp_dev_redirect_test_inbox`: ha de ser `true` si es vol enviar realment només a la bústia de proves. L'antic `checks.smtp_dev_sink_or_mock` indica configuració de transport admissible, però no prova cap enviament.
2. Verificar al servidor, sense enganxar els valors secrets en cap xat, `SIF_ENV=development`, `WEB_DEV_SMTP_MODE=redirect` i un `WEB_DEV_SMTP_TEST_RECIPIENT` vàlid. `mock` significa explícitament zero correus; `sink` requereix el servei SMTP local.
3. A `web_dev`, inspeccionar només si hi ha les dues credencials actives, **sense seleccionar `VALOR`**:

```sql
SELECT TIPUS, COUNT(*) AS actives
FROM params
WHERE TIPUS IN (
  'autentificacioInscripcioCopiaInscripcions',
  'autentificacioInscripcio'
)
AND DATAI <= CURRENT_TIMESTAMP
AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP)
GROUP BY TIPUS;
```

   Si la consulta retorna 0 o més d'una credencial activa per identitat, revisar-ne la vigència a WEB-DEV sense mostrar ni canviar secrets arbitràriament. El transport actual no acredita que el compte SMTP tingui autorització per enviar amb el From acordat.
4. **Abans de qualsevol nou POST**, confirmar si les files `inscripcions` del pack s'han desat, el seu `IDPAG` comú, i el journal/rebut UC107 de l'intent. No crear un altre `requestId`, no repetir una matrícula ja existent ni compensar errors SMTP amb alta duplicada. No manipular `IDPAG` manualment.
5. Només després d'integració revisada i desplegament WEB-DEV, en una prova controlada **amb una alta legítimament nova**, consultar les capçaleres de Network del POST a `ajax/enviarInscripcioPack.php`, el `error_log` i la bústia QA. Si surt `SMTP_FAILURE_REVIEW`, inspeccionar de forma privada logs de servidor SMTP/send-as per a la causa exacta. Les capçaleres no apareixeran en el POST que ja s'ha fet abans de desplegar aquesta correcció.

## Proves i límits

- Test nou `node web/tests/uc015_pack_smtp_credentials_diagnostics_no_db.cjs` (contracte de font, sense DB/SMTP; 26 assertions comprovades amb V8 i un `fs` sintètic). El contracte anterior del writer (`uc015_pack_enrollment_writer_contract.cjs`) manté 40 assertions correctes en el mateix entorn sintètic. **No** són execucions natives de Node/PHP.
- Regressions existents: `node web/tests/uc015_pack_enrollment_writer_contract.cjs`, `node web/tests/web_enrollment_mail_formacio_no_db.cjs`, `php web/tests/uc015_pack_postcommit_mail_no_db.php`; lint `php -l web/public/ajax/enviarInscripcioPack.php`.
- **Verificació HTTP, PHP real sobre hosting, MySQL8, credencials, SMTP real, bústia i FTP no executades** per aquesta preparació. No confondre codi en branca amb incidència resolta al servei.

## Decisions que no es modifiquen

- `DEC-DEV-MAIL-REDIRECT-2026-10-26-01`: enviaments DEV només a la bústia privada de proves; cap destinatari original.
- `DEC-WEB-INSCRIPCIONS-SMTP-FORMACIO-2026-11-04-01`: identitats `@formacio`, dues claus `params`, tres avisos pre-INSERT i ordre/destinataris conservats.
- `DEC-IDPAG-RESERVA-PERSISTENT-2026-10-14-01`: reserva duradora i recuperació, independent de l'èxit SMTP.
