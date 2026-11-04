# WEB-DEV — prova controlada SMTP de Contacte (04/11/2026)

**Abast:** formulari públic `/contacte`, només WEB-DEV. **No és cap enviament real executat en aquest tall.**

## Comprovacions prèvies

S'han revisat `PublicContactSubmission`, el lector de `params.TIPUS = 'authNoReplyFormacio'` i `MailSMTPComvive`. Els dos tiquets s'autentiquen amb el mateix compte i utilitzen `From: no-reply@formacio.prisma.cat`; el segon té `To: secretaria@prisma.cat`, no un segon `From`.

El servei Comvive fa SMTP amb `Host=prisma.cat`, port `587`, TLS i autenticació. En mode DEV `redirect` **substitueix tant To com Reply-To per `WEB_DEV_SMTP_TEST_RECIPIENT`**, en ambdós enviaments. En `sink` no prova l'autenticació real; en `mock` no connecta.

La sessió de desenvolupament no disposa d'accés directe al FTP, a la BD WEB-DEV ni a la bústia QA. La visita de `https://web-dev.prisma.cat/contacte` tampoc ha estat accessible des del navegador de consulta. Per això **no hi ha encara SMTP real, E2E HTTP ni verificació de lliurament**.

## Instrument executable al hosting

Font versionada: `web/app/scripts/contacte-smtp-qa-probe.php`. És privada i CLI-only: **no copiar-la a `public/`**. Destí selectiu del fitxer al servidor: `htdocs/app/scripts/contacte-smtp-qa-probe.php`.

Requereix:
- Ruta física real sota `web-dev.prisma.cat`, `htdocs/public` i `htdocs/private` separats, i PHP CLI.
- `SIF_ENV=development`, `WEB_DB_NAME=web_dev`, `WEB_CONTACT_FORM_ENABLED=1`.
- `WEB_DEV_SMTP_MODE=redirect` i `WEB_DEV_SMTP_TEST_RECIPIENT` configurada com a **bústia QA privada**, diferent de `secretaria@prisma.cat` i `no-reply@formacio.prisma.cat`. No publicar ni improvisar aquesta adreça.
- Credencial `authNoReplyFormacio` existent, activa i única a `params`, valor legacy `username|password|display-name`; fonts PHPMailer 7 a `htdocs/vendor/phpmailer/src/`.
- `htdocs/private/diagnostics/` escrivible o permís per crear-la.

### Ordre exacte amb una tasca CLI de Comvive

1. Carregar selectivament les dependències de la PR al WEB-DEV; mai substituir codi desplegat a cegues ni fer FTP a PRE/PROD.
2. Comprovar la configuració privada del hosting; no incloure cap contrasenya al cron ni al repositori.
3. Executar **una vegada** per tasca programada, des de WEB-DEV:

```sh
php /furanet/sites/web-dev.prisma.cat/web/htdocs/app/scripts/contacte-smtp-qa-probe.php --check
```

4. Recuperar per FTP privat `htdocs/private/diagnostics/contacte_smtp_qa_probe_result.json`. Només si `status=PREFLIGHT_PASS_NO_SMTP_ATTEMPT`, `code=OK` i tots els `checks` són `true`, executar **una sola vegada**:

```sh
php /furanet/sites/web-dev.prisma.cat/web/htdocs/app/scripts/contacte-smtp-qa-probe.php --send-qa
```

5. Recuperar el mateix JSON i comprovar **dos correus** a la bústia QA. Han de ser dos tiquets etiquetats `[DEV`, mateix From `no-reply@formacio.prisma.cat`, identificant respectivament els destinataris previstos `contacte-qa-probe@example.test` i `secretaria@prisma.cat`. **No ha d'arribar res a Secretaria ni a cap visitant real.**
6. El fitxer `htdocs/private/diagnostics/contacte_smtp_qa_probe_attempted.lock` bloqueja reexecucions accidentals. **No eliminar-lo ni reintentar a cegues** si el resultat és incert. La sortida `SMTP_ACCEPTED_BOTH_QA_CHECK_INBOX` significa acceptació pel transport SMTP, no lectura/lliurament final; `delivery_to_inbox_verified` continua `false` fins a contrast manual de la bústia.
7. Desactivar o eliminar la tasca programada de Comvive després d'un sol intent; mantenir el fitxer i resultat privats per auditoria segons la política de retenció.

### Sortida i límits

El JSON inclou codis d'error en llista tancada, booleans de preflight, quantitat d'acceptacions SMTP i necessitat de revisió manual. **Mai inclou contrasenyes, usuari SMTP, destinatari QA, dades de contacte real ni detalls interns del servidor**. Si el segon SMTP falla, consta acceptació del primer i revisió manual; cap reintent automàtic.

## Evidència real executada en aquesta sessió

- **PHP 8.4.24**: `php -l` del probe **PASS**.
- **Node 22**: test estàtic + execució negativa fora de l'arbre WEB-DEV **PASS**, sense SMTP/BD. La font executada en local té Git blob SHA `9d768612b7a9654ca617781c5ef6dd1aa34f0282`, idèntic al versionat; el probe interromp l'operació si no pot deixar constància privada de l'intent **abans** de connectar a SMTP.
- **Entorn sintètic amb arbre físic WEB-DEV i configuració de producció:** tant `--check` com `--send-qa` retornen `WEB_CONTACT_QA_PREFLIGHT_FAILED`, `send_attempted=false`, zero SMTP acceptats i cap fitxer de bloqueig. El JSON es desa exclusivament sota `private/diagnostics/`. No s'ha obert cap connexió externa.
- **HTTP, MySQL8 real, autenticació TLS, SMTP, dos correus QA, entrega/recepció a QA, FTP i cron a Comvive:** NO EXECUTATS / NO VERIFICATS. No modificar-los ni donar GO sense el resultat real.

Referència: [DEC-WEB-CONTACTE-SMTP-PARAMS-2026-11-04-02](../../00-control/01-governanca/DEC-WEB-CONTACTE-SMTP-PARAMS-2026-11-04-02.md), PR #1545.
