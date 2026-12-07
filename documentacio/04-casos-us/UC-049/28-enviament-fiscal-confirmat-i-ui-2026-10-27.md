# UC-049 · Enviament de factura al contacte fiscal confirmat

## Estat i procedència

Continuació de l’encàrrec «CTINUA LA IMPLEMENTACIO DEL CAS UC-049», a la mateixa [PR #1188](https://github.com/orgmeriemprismacat-del/verifactu/pull/1188), branca `audit/uc049-mail-boundary-20261020`. Tall inicial de treball: `90944cbfc42cce298a3357034d88fcdcb003221f`, base de la PR `39901472e3092d98e775ed0377c510d1c5bb7c55`.

**Reconciliació final de main:** després de publicar el commit d’implementació `28428eac6e1f8bd32bdd84c9dfb16514f9bae96b`, main havia avançat fins a `5e5a7f90c21bed9f7ed574969fbda4fc57389e81` per UC080/#1377. S’incorporen els onze paths no solapats exactes de main i es conserven conjuntament les entrades UC080/UC049 del registre, l’únic solapament. Cap font, test, manifest o workflow UC049 provat canvia en aquesta reconciliació. És una actualització de la branca; no és fusió de la PR a main.

**IMPLEMENTAT EN BRANCA:** circuit manual complet de previsualització, comanda, estat i cancel·lació per factura emesa al contacte fiscal confirmat; variant QA de DEV; interfície Intranet; productor i consumidor compartits amb UC058; manifests i suite offline.

**PROVAT LOCALMENT:** 109 invocacions natives correctes, sense fallades, amb PHP 8.3.6 i Node 24.22.1. **VERIFICACIÓ D’ENTORN PENDENT:** [#1378](https://github.com/orgmeriemprismacat-del/verifactu/issues/1378), amb MySQL, HMAC/sessió HTTP, navegador i SMTP QA. Aquest tall no acredita merge a main ni desplegament. La conciliació econòmica GRUP continua al front UC016/[#1017](https://github.com/orgmeriemprismacat-del/verifactu/pull/1017), encara obert; no se’n declara la integració des d’aquesta UC.

## 1. Reconciliació del bloqueig de destinataris

La [issue #1374](https://github.com/orgmeriemprismacat-del/verifactu/issues/1374) havia generalitzat una exigència de política nova, consentiment o titularitat de bústia per al lliurament de factures. Aquesta interpretació és **SUPERADA PER la lectura conjunta de les fonts ja existents**:

| Font | Regla ja documentada que aplica |
| --- | --- |
| [UC049/08, §§2 i 5.4](08-reconciliacio-main-receptors-correus-2026-10-24.md) | Preservar destinataris originals; controls fiscals segons dades confirmades, sense una nova aprovació humana per cada comunicació. Un emissor universal és fora d’aquest lot. |
| [Correus i plantilles, §§5 i 6.1](../../../documentacio-pendent-validacio/03-canvis-pendents/08-correus-i-plantilles.md) | La factura ha d’existir, tenir identitat/numero fiscal i PDF custodiat. No regenerar documents històrics ni tornar a demanar genèricament les regles originals de correu. |
| [Seguretat i accessos, §5.2](../../../documentacio-pendent-validacio/05-governanca-operacio/21-seguretat-permisos-accessos.md) | L’empresa o responsable pot rebre documents quan és receptor fiscal o contacte autoritzat; un lector/auditor no rep capacitat de mutació. |
| [DEC-UC069-CONFIRM-2026-10-16-01](../../../00-control/01-governanca/DEC-UC069-CONFIRM-2026-10-16-01.md) | Confirmació operativa del perfil fiscal, reconstrucció autoritativa i evidència vinculada a la factura. |
| [DEC-UC078-FORMATS-2026-10-16-01](../../../00-control/01-governanca/DEC-UC078-FORMATS-2026-10-16.md) | Document lliurable PDF amb QR incorporat. |
| [DEC-DEV-MAIL-REDIRECT-2026-10-26-01](../../../00-control/01-governanca/DEC-DEV-MAIL-REDIRECT-2026-10-26-01.md) | DEV funcional amb redirecció privada a QA; sense doble aprovació genèrica per provar cada correu. |

La política implementada és estreta: `UC049_CONFIRMED_FISCAL_CONTACT_V1`. L’adreça es resol des del contacte fiscal congelat de la factura, amb confirmació UC069 efectiva i coherència amb les dades actuals. No s’accepta una adreça del navegador, un responsable de grup com a substitut automàtic o un dret inferit de `VISIBLE_ALUMNE`.

El preflight documental continua retornant `NOT_PROVEN` i `send_allowed=false`; la integritat del PDF per si sola no dona permís. La ruta fiscal aplica separadament `Uc049FiscalMailRecipientResolver`, que valida l’evidència específica abans de presentar la comanda com a permesa. Aquesta composició aplica les regles existents; no és una nova aprovació funcional ni un procediment OTP de bústia.

## 2. Contractes i variants

| Operació | PAY QA | PAY contacte fiscal | Gateway Intranet |
| --- | --- | --- | --- |
| Previsualitzar | `uc049-preview.php` | `uc049-preview-fiscal.php` | `sifUc049QaPreview.php` / `sifUc049InvoicePreview.php` |
| Ordenar enviament | `uc049-send-dev.php` | `uc049-send-fiscal.php` | `sifUc049QaSend.php` / `sifUc049InvoiceSend.php` |
| Consultar resultat | `uc049-status-dev.php` | `uc049-status-fiscal.php` | `sifUc049QaStatus.php` / `sifUc049InvoiceStatus.php` |
| Cancel·lar pendent | `uc049-cancel-dev.php` | `uc049-cancel-fiscal.php` | `sifUc049QaCancel.php` / `sifUc049InvoiceCancel.php` |

Els fitxers PAY són sota `/api/notifications/`; les passarel·les, sota `/ajax/alumnes/`. Totes les operacions són POST. El scope és fixat pel fitxer del servidor, mai per un camp arbitrari de la petició. Cada ruta signa el seu path literal amb el contracte HMAC existent.

| Propietat | QA | Fiscal |
| --- | --- | --- |
| Scope | `DEV_QA_REDIRECT_ONLY` | `CONFIRMED_FISCAL_CONTACT` |
| Plantilla | `UC049_DEV_INVOICE_QA`, v1 | `UC049_FISCAL_INVOICE`, v1 |
| Destinatari lògic | Prova interna | Contacte fiscal confirmat |
| Clau idempotent | `UC049\|DEV_QA\|<command_id>` | `UC049\|FISCAL_CONTACT\|<command_id>` |
| Confirmació d’enviament | `SEND_DEV_TEST_ONLY` | `SEND_CONFIRMED_FISCAL_CONTACT` |
| Confirmació de cancel·lació | `CANCEL_UNSENT_DEV_QA` | `CANCEL_UNSENT_FISCAL_INVOICE` |
| Adjunt | `factura-dev-qa.pdf` | `factura.pdf` |

Preview admet només `document_id`; send, `document_id`, `command_id` UUIDv4 i la confirmació exacta; status, `command_id`; cancel, `command_id` i confirmació. JSON acotat a 8 KiB, sense camps per email, destinatari, text lliure, plantilla, URL o bytes.

La plantilla fiscal comunica que la factura està **emesa**, sense afirmar que estigui pagada. Preview i compositor comparteixen les classes de plantilla, amb sortida literal segura al navegador. El transport UC058 pot afegir el prefix/peu diagnòstic de DEV ja existent: el preview representa la plantilla de l’aplicació, no el MIME complet després del transport.

## 3. Permisos, document i destinatari

Intranet obté la sessió existent, actualitza els rols i exigeix edició de `/alumnes/factura/`, same-origin i CSRF mitjançant les dependències canòniques. Un lector sense edició no rep el panell d’enviament.

PAY valida HMAC, request-id i scope FULL amb `InternalInvoiceScopeResolver`. Per **send i cancel**, els dos modes exigeixen també `InternalInvoiceIssueScopeResolver` i els `invoice_issue.write_roles` existents (`SIF_INVOICE_ISSUE_WRITE_ROLES`). No s’introdueix un permís per la simple condició de lector, ni una configuració nova, ni dependència del flag UC005. Els serveis tornen a exigir el scope d’escriptura resolt. L’audit de mutació registra `invoice_issue_role`, el rol que l’ha autoritzada, fins i tot quan l’actor també és auditor. Preview/status segueixen essent consultes FULL; la comanda requereix l’autorització addicional.

`Uc049FiscalMailRecipientResolver` exigeix factura emesa, ALTA hash-verificada, coincidència de nom/NIF/correu actuals amb el snapshot i `UC069_OPERATOR_SNAPSHOT_CONFIRMED` per aquella factura. Una confirmació absent genera 409; errors de lectura, 503. El correu retornat és intern i no apareix a les respostes HTTP, al journal del navegador ni al payload durable. Outbox conserva hash del destinatari, document i actor.

Abans de la custòdia privada, es registra `PREVIEW/REQUESTED` o `MAIL_PREPARE/REQUESTED`; un error d’auditoria bloqueja la preparació. `PrivateDocumentStore::readVerified` verifica els bytes del PDF, l’arrel privada i el hash. El worker torna a resoldre el contacte abans d’inspeccionar o llegir el document i comprova la identitat congelada abans i després del claim UC058. No es reemet ni es regenera la factura per enviar-la.

## 4. Ordre, worker i recuperació

```mermaid
flowchart TD
    A["Operador i preview"] --> B{"Permisos i contacte confirmats?"}
    B -->|No| C["Denegació sense encolament"]
    B -->|Sí| D["Comanda UUIDv4 estable"]
    D --> E["Outbox i audit en una transacció"]
    E --> F["Revalidació i claim UC058"]
    F --> G["SMTP i registre d’intent"]
    G --> H{"ACK durable coherent?"}
    H -->|Sí| I["SENT"]
    H -->|No| J["Pendent o revisió"]
    E --> K["Cancel·lació només abans del claim"]
```

No s’ha creat una segona cua ni un transport paral·lel. El productor usa `notification_outbox` i `sif_audit_event` en la mateixa transacció; el worker compartit conserva claim, revalidació, intent i ACK. Repetir la mateixa comanda reusa la identitat durable.

El lector de resultat consulta en una sola sentència la fila d’outbox, l’últim intent i els intents previs que podrien contradir-la. `SENT` exigeix acceptació persistent coherent; HTTP 200 es reserva a aquest resultat i la resta d’estats de send es retorna amb 202. Ni una fila `SENT` sola ni un timeout equivalen a acceptació SMTP.

| Estat públic | Tractament |
| --- | --- |
| `PENDING` | Consulta o cancel·lació; qualsevol repetició conserva la mateixa comanda. |
| `AMBIGUOUS_REVIEW` | No es genera una altra comanda ni es reenvia des del navegador. |
| `SENT` | Acceptació SMTP acreditada, no garantia de lectura ni de lliurament a la bústia final. |
| `FAILED_REVIEW` | Conciliació; la UI no transforma l’error en un segon enviament. |
| `CANCELLED` | Cancel·lació durable abans d’intentar SMTP. |

La cancel·lació valida actor original, scope i payload, i delega a `cancelPending` UC058, que torna a comprovar l’estat sota lock. Una cursa amb claim no es presenta com a cancel·lació correcta. Si falla l’audit suplementari després de cancel·lar, status permet recuperar `CANCELLED` sense enviar.

El navegador desa només el localitzador de comanda a `sessionStorage`, amb namespace per actor/sessió, mode i document, abans del POST. Tolera doble clic, recàrrega i respostes desconegudes mantenint la mateixa comanda. **L’abast d’idempotència és per comanda:** tancar la pestanya o sortir de sessió pot perdre el localitzador; dues pestanyes poden iniciar ordres independents. No es declara exclusió global per factura ni garantia exactly-once entre ordres diferents. Els reenviaments manuals són explícits després de resultat terminal verificat i un preview nou.

## 5. Entorns i paquet

DEV admet els dos recorreguts i tots dos componen el destí a la bústia privada `SIF_DEV_SMTP_TEST_RECIPIENT`. UC058 també redirigeix a QA, com a segona protecció. La bústia absent o invàlida és un error de configuració. No cal una aprovació nova per cada prova DEV sota la decisió ja existent.

TEST permet preview fiscal/consultes, però no SMTP. La ruta QA antiga de preview conserva l’opt-in específic de TEST; la UI QA només s’ofereix a DEV. PRE/PROD només admeten el mode fiscal amb `SIF_NOTIFICATION_SMTP_ENABLED=1` i `SIF_NOTIFICATION_ALLOW_PRODUCTION=1`, controls UC058 ja existents. Aquest canvi no ha modificat cap flag o secret.

El manifest PAY inclou els 30 paths requerits pel contracte UC049 i les seves dependències compartides; el nou manifest additiu Intranet declara 16 fitxers i els prerequisits comuns. No és una còpia completa del canal Intranet. Les rutes físiques `/api/notifications/` ja són admeses pel `.htaccess` PAY; no cal un router nou.

La constant `Uc001InvoicePageCutoverGate::INVOICE_JS_BLOB` i la URL de cache s’alineen amb `bf2bf0c56edf8b5c0dd56fd3dae83f3185a74710`, el JS canònic que restringeix descàrrega a PDF READY/ARCHIVED amb ID vàlid, ja integrat per UC036/078/080. No es modifica aquest JS. Es mantenen `SIF_UC001_APPROVED_JS_BLOB`, els flags de pàgina i les aprovacions independents dels fitxers de sessió. Alinear el pin del codi no activa ni aprova el hosting.

## 6. Proves executades i límits

Evidència íntegra: [JSON natiu amb ordres, sortides i blobs Git](../../05-proves-i-evidencies/UC-049/2026-10-27-scoped-mail-native.json). Execució del 27/10/2026, 09:04:46.960–09:04:52.222 UTC.

| Bloc | Resultat |
| --- | --- |
| Lint PHP | 68/68 |
| Runners PHP | 25/25; 1.109 assertions, 0 fallades |
| Sintaxi Node | 9/9 |
| Runners Node | 7/7; 158 controls estructurals + 28 tests UI, 0 fallades |
| Inventaris, sense sumar-los com assertions | PAY 30/30; Intranet 16/16 |
| Inspector desactivat, comprovació addicional | exit 2, stdout buit, marcador exacte |

Les 109 invocacions equivalen a l’ordre i arguments del runner `node sif/tests/run-uc049-offline-suite.cjs --strict`, executades directament mitjançant Python `subprocess`. L’agregador Node havia retornat `EPERM` del sandbox en llançar subprocessos; **no es presenta aquella execució com a PASS**. El workflow actualitza la invocació única de la suite per a PHP 8.4/Node 22 en CI. L’execució local acreditada és PHP 8.3.6/Node 24.22.1, amb PDO carregat i sense servidor SQL.

No hi ha skips ni warnings de runtime. Els 77 fitxers declarats i els 132 fitxers del checkout selectiu eren byte-idèntics abans/després de la passada. El blob del runner és `75a1dd15adf66d23afe7bd4c19a59dc4adc2c8b5`; SHA-256 del JSON complet: `868dc32372411c8b8417917ae6e09273b80091c193c1b871f52fdb9fd521006a`. La documentació posterior no es compta com a codi executat.

Les fixtures cobreixen productor, resolver amb repositoris reals, compositor amb custòdia real de PDF sintètic, estats/intents, cancel·lació, permisos, parsers i passarel·les. PDO, identitat/HMAC i transport són dobles on s’indica al runner; els 28 tests UI inclouen DOM simulat, sense Chromium. No són una prova MySQL, criptografia HMAC d’extrem a extrem, navegador real, SMTP ni hosting.

## 7. Continuïtat i història

L’històric de [README anterior](29-historic-estat-abans-circuit-fiscal-2026-10-27.md) i els dossiers 01–27 es conserven. Els seus estats «sense productor», «sense UI», «manifest incomplet» i «suite nativa no executada» queden **SUPERATS PER aquest tall** només dins l’abast provat. El bloqueig genèric #1374 queda reconciliat amb les fonts existents; els tercers o enviaments universals continuen fora d’aquest circuit.

UC058 segueix sent propietària de transport i conciliació. Els guards PACK/REGAL/GRUP de la branca es mantenen; la conciliació del ledger GRUP de #1017 no es duplica ni es dona per integrada. [#1378](https://github.com/orgmeriemprismacat-del/verifactu/issues/1378) concentra les proves postpujada, distingint implementació, proves locals, validació efectiva i desplegament.
