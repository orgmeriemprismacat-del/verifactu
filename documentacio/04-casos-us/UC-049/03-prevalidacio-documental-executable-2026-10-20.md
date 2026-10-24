> **SUPERADA PARCIALMENT (correcció d'evidència 20/10/2026):** el recompte de **64 PHP PASS** d'aquest document corresponia a un runner que intentava estendre repositoris `final` i **no era executable correctament en la forma publicada**. El codi test ja s'ha corregit. **Evidència nova verificada:** 41 PASS/0 FAIL d'un smoke PHP natiu amb fonts UC049 exactes i tres mètodes del lector de factura reproduïts; 22 invariants estructurals de GitHub PASS. **La suite PHP completa del repositori encara no s'ha executat**. Detall, SHAs i limitacions: [04-correccio-runner-i-evidencies-2026-10-20.md](04-correccio-runner-i-evidencies-2026-10-20.md) i [evidència smoke](../../05-proves-i-evidencies/UC-049/2026-10-20-native-core-smoke.json). Els paràgrafs inferiors es preserven com a fotografia anterior, no com a PASS vigent.\n\n# UC-049 — Lot executable: prevalidació privada de correu documental

**Data/tall:** 20/10/2026, `main@2e896a69ed75921cf65d157b1264f8590341eec5`; codi nou preparat a la [PR #1188](https://github.com/orgmeriemprismacat-del/verifactu/pull/1188) DRAFT. **No s'ha integrat a main ni desplegat.**

## Resultat real, sense confondre prevalidació i enviament

Aquest lot implementa **un servei PHP executiu de només lectura** que prepara una revisió d'un possible enviament de PDF fiscal **d'una factura que ja existeix**. No afegeix un servei SMTP, no encola notificacions, no ofereix un POST públic ni una UI, no modifica factures o cobraments i no fa accessible el document a cap persona nova.

El servei verifica que:
1. L'actor que el crida és un actor **resolt pel servidor** per `InternalInvoiceScopeResolver` amb `invoice_scope_source=INTERNAL_ROLE`, `projection=FULL`, rol inclòs a la identitat resolta i `actor_id` vàlid. Aquest array **mai** s'ha de construir a partir de camps lliures de navegador.
2. El document es llegeix amb `DocumentAccessRepository::findById()` i correspon exactament a `InvoiceReadRepository::findByUuid()`. `ESTAT_FACTURA=ISSUED`, `TIPUS=PDF`, `ESTAT=READY/ARCHIVED`, ID enter positiu i `NUM_VISIBLE` apte per a assumpte, sense injecció CR/LF.
2bis. **Abans de consultar bytes privats**, `InvoiceDocumentSnapshotRepository::loadFrozen()` verifica l'`ALTA` fiscal immutable (hash i payload), la identitat de factura, la coherència de les dades de facturació i els enllaços de rectificació. El servei exigeix a més que `payload.billing.email` congelat coincideixi amb `factura.BILLING_EMAIL`, sense deduir-ne permisos d'enviament. La injecció de lector per als tests usa un doble sense PDO, **mai en el CLI productiu**.
3. Les relacions vénen de `fact_rels` autoritatiu. Sense relació, amb més d'una, amb tipus desconegut, ocultació a l'alumne o discrepància d'UUID → `COMPLEX_REVIEW_REQUIRED`. Encara que hi hagi una sola inscripció, és `SINGLE_ENROLLMENT_UNVERIFIED`, **mai autoritzat per defecte**.
4. L'email llegit és `factura.BILLING_EMAIL`, validat i normalitzat. Un email sol·licitat diferent és `403`; el fet d'estar en aquesta columna **no acredita l'autorització per rebre el PDF**, especialment per a GRUP/empresa.
5. `PrivateDocumentStore::readVerified()` comprova arrel privada, symlinks, ruta, mida i hash SHA-256. `Uc049InvoiceEmailPreflight` valida a més el format superficial PDF (`%PDF-`, `%%EOF`) i el mateix SHA abans de preparar cap text. **No copia bytes ni emet URLs/tokens al resultat**.
6. El text preparat diu només que **la factura ha estat emesa**, mai «pagada», «liquidada» ni «correu lliurat». No conté NIF, import, dades d'alumne ni path físic. `status=REVIEW_REQUIRED`, `recipient_authorization=NOT_PROVEN`, `send_allowed=false`, `outbox_queued=false` en **totes** les respostes correctes.

El mètode retorna metadades internes (UUID/document/hash/email hash i previsualització), **no s'ha d'exposar directament al navegador ni usar com a capacitat de lliurament**. Una futura comanda real haurà de comprovar de nou document, correu, permisos i estats immediatament abans de reclamar l'outbox: un resultat antic d'inspecció no és una prova durable de destinació fiscal.

## Implementació i procedència

| Fitxer nou a la PR #1188 | SHA de blob publicat / funció |
| --- | --- |
| `sif/src/Service/Uc049InvoiceEmailPreflight.php` | `dea73cbffcd19e5e4231973a407287048ef1d96b`: contracte pur i revisió conservadora |
| `sif/src/Service/Uc049InvoiceMailInspectionService.php` | `4ec333e4f5e68dcb570ad296e7860fb7318bb528`: consulta de factura, relacions i bytes privats sense escriptura |
| `sif/scripts/inspect-uc049-invoice-email.php` | `dcdefa743e0343bb9b18f069baa0fcab13251d75`: CLI privat d'auditoria; `SIF_ENV=development/test` **i** `SIF_UC049_INSPECTOR_ENABLED=1`; per defecte OFF |
| `sif/tests/run-uc049-invoice-mail-preflight-pure.php` | `ef11f39c130502b9a1c266108704d0f267271888`: suite PHP amb casos positius/negatius i fixture local de bytes |
| `sif/tests/Contract/uc049-invoice-mail-boundary-no-db.cjs` | `097d2be5d8f006c5083b2ba0a688576af463e059`: contracte estructural de no SMTP/no outbox |
| `.github/workflows/uc049-invoice-mail-offline.yml` | CI específica de lint + proves pures, sense serveis externs; no és evidència de CI fins a una execució reportada |

**Dependències principals de `main` no modificades:** `PrivateDocumentStore.php@b07c8d0b7fc45966d037a384d6ce37fbcb5f462d`, `DocumentAccessRepository`, `InvoiceReadRepository`, `InternalInvoiceScopeResolver`, `SifException`. `codi-drive/` i `original/` queden intactes. Aquesta és una adaptació nova segura, no una promoció massiva de correus llegats.

## CLI de QA restringit (com a exemple, NO executat contra un entorn real)

```sh
# Només a DEV/TEST, amb configuració real i permisos de lectura ja validats.
SIF_UC049_INSPECTOR_ENABLED=1 php sif/scripts/inspect-uc049-invoice-email.php \
  --document-id=123 --actor-id=operador-qa --actor-role=FACTURACIO
```

Aquest exemple **no significa que el flag s'hagi activat**. El rol s'ha de trobar en el mapa `invoice_query.full_read_roles` de la configuració real. Els arguments CLI d'actor són **etiquetes de traça declarades per un operador que ja té accés al shell**, no una autenticació de sessió HTTP. El CLI mai retorna identificadors fiscals, email en clar, hash d'email, bytes, rutes, credencials o URL privada; només `REVIEW_REQUIRED`, estat de PDF i motiu neutre.

Amb el flag absent, `SIF_ENV=development` no obre BD ni custòdia: `UC049_INSPECTOR_DISABLED`, codi 2. A `production` el CLI sempre es denega, fins i tot si algú posa el flag; no s'ha habilitat PRE/PROD.

## Proves locals executades, no confondre-les amb E2E

**PHP 8.4.24 CLI natiu i Node 22.16.0, sense DB/socket ni credencials.**
- `php -l` dels dos PHP de servei, CLI i test: **PASS**.
- `php sif/tests/run-uc049-invoice-mail-preflight-pure.php` (còpia local **byte-idèntica** dels nous fitxers publicats) → **64 PASS / 0 FAIL**. El `PrivateDocumentStore` local també s'ha substituït per **exactament el blob de main** `b07c8d0...`. **Els repositoris SIF s'han substituït en prova per dobles PDO sense motor**, de manera que això no certifica les consultes MySQL ni els locks.
- `node sif/tests/Contract/uc049-invoice-mail-boundary-no-db.cjs` → **17 PASS / 0 FAIL** sobre còpies byte-idèntiques dels fitxers nous.
- CLI sense flag / producció fins i tot amb flag / arguments invàlids: tres denegacions esperades (`exit=2`) **PASS**. Cap connexió executada.
- **NO EXECUTAT:** regressió PHP amb repositoris MySQL reals, CI de GitHub en el nou HEAD, cap SMTP, endpoint HTTP, sessió/ACL real, PDF de producció, contingut QR final, concurrència, proves de navegador, o manifest/hosting.

## Límits i dependències NO-GO

- **UC049-POL-01 (decisió de negoci/facturació encara no acreditada):** tipologia d'avís, qui pot aprovar el lliurament, destinatari fiscal/representant vs pagador/contacte, autorització de reenvio, adjunt vs enllaç temporal i caducitat. Un `BILLING_EMAIL` o `VISIBLE_ALUMNE=1` són **indicis insuficients**. Aquest lot no decideix ni activa una política nova.
- **UC049-SEND-02:** manca encara el gateway autenticat de confirmació del destinatari, l'ordre idempotent explícita i el consumidor d'una plantilla UC-049 aprovada. Aquestes peces s'han de connectar a la **UC-058 existent**, no duplicar `NotificationOutboxDeliveryService` ni `NotificationPhpMailerTransport`.
- **UC049-G1:** el compositor de GRUP té correcció i relectura al **front propietari #1017**; no editar `NotificationMailComposer.php` ni afirmar que sigui a main.
- **Release:** els tres paths PHP nous de servei/CLI han d'entrar al manifest PAY **quan el front propietari del manifest ho autoritzi**. No s'ha tocat `sif/config/pay-domain-deployment.json`, ni s'ha construït/released cap paquet. Sense això **no és executable al hosting**.
- **Dades:** confirmar estructura física `factura.BILLING_EMAIL`, `factura_documents.STORAGE_REF`, permisos de `fact_rels` i estat de les migracions, sense fer DDL ni tocar dades reals en aquest lot.
- **Operació:** tot el circuit fiscal/de cobrament original és immutable. Ni PDF nou, ni reenviament a AEAT, ni CHARGE/REFUND, ni SMTP de prova real. Prova de revisió ≠ enviament ≠ factura electrònica lliurada.

**Estats separats:** **IMPLEMENTAT EN BRANCA (preflight read-only)** / **PROVAT PARCIALMENT OFFLINE** / **VALIDAT EN HOSTING NO** / **NOTIFICACIÓ FUNCIONAL FINAL NO IMPLEMENTADA** / **DESPLEGAT NO**.

## Addenda de conciliació i CI del 20/10/2026

**Branca reconciliada selectivament sobre** `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`: els 7 commits / 21 fitxers nous del main intervenen en UC-087/116 i **no** en els 13 paths UC-049. Els fitxers UC-049 s'han conservat exactes al recompondre la branca, sense substituir les millores del main. Històric anterior `archive/uc049-pr1188-before-main-reconcile-db7b56cb-20261020@db7b56cb612b3b0aae1af6d0052c38ccb751a286`. **Cap merge a main.**

**CI no superada:** workflow `UC-049 fiscal invoice email preview (no DB or SMTP)`, run **39366798208**, `conclusion=failure`. La consulta GitHub Jobs retorna **1 job fallit, `runner_name` buit i `steps=[]`**. Altres workflows del mateix SHA, inclòs `SIF PHP MySQL tests` (39366798134) i `SIF checks` (39366798222), també han fallat amb **zero passos executats**. Això és un bloqueig d'execució/infraestructura **sense evidència que cap assertion PHP/Node hagi fallat**; no declarar CI PASS ni inferir una causa tècnica concreta sense logs. La suite PHP 64/0 i Node 17/0 sí es van executar localment sobre blobs exactes segons l'evidència.

**Manifest PAY reconsultat** a `main@0e2d556...`, blob `97af56ef41c3b03c002fc9d0aed8d137c8bb585b`: **0/3** paths PHP nous de la UC-049. Aquest és un **bloqueig de packaging**, propietat transversal del front de manifest; no s'ha modificat ni generat un paquet competidor. Continuem sense hosting, DDL, flags ni SMTP.
