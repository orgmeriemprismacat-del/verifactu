# UC-069 · Continuació d'implementació V2 i comprovació local executable

**Tall:** 16/10/2026 · main `23d37db9ceb5b919fd9349ee1aee0c7cf9de0c0c`. Front propietari: [PR #944](https://github.com/orgmeriemprismacat-del/verifactu/pull/944) (`audit/uc069-snapshot-fiscal-20261016`), sense merge. **Estat UC global: PARCIAL / NO-GO, codi candidat i proves locals acotades.** La documentació anterior (00–06), els SHA antics i l'històric es conserven; aquesta revalidació els **SUPERA PARCIALMENT** només on s'indica. `original/` i `codi-drive/` intactes.

## Regla vigent i límits

DEC-UC069-CONFIRM-2026-10-16-01 (documentada a #944) permet confirmar dades fiscals juntament amb la comanda si es mostren, editen, accepten i congelen amb les mateixes garanties; en INTRANET ho fa l'operador amb rol autoritzat. No anul·la els preflights, la distinció pagador/receptor/contacte, l'acceptació literal `true`, ni la immutabilitat d'intents i factures. `DEC-PAY-BILLING-CONFIRM-2026-10-12-01` queda **SUPERADA PARCIALMENT** únicament quant a l'obligatorietat universal d'una pantalla independent. No s'inventa una política fiscal, una font postal o una autorització d'IDOtro.

**Execució efectiva avui:** a `main`, `intranet/alumnes-genera-factura-abans-pagar.php`, `intranet/ajax/alumnes/sifFacturaAbansPagar.php` i la descàrrega documental conserven **503 amb `return` abans de l'execució**. Les correccions aquí són de fronteres preparades, no un tall d'activació.

## Correccions de codi real publicades al front propietari

1. **INTRANET `intranet/SifUc004IssueRequestValidator.php`:** confirmació `UC004-V2` exigeix `billing_country` explícit en el proxy (422 abans del client signat). La preview llegat sense país continua consultiva. Es preserven IDs estrictes, fingerprint, consentiment booleà, província Unicode i el transport tipat de classificació. Commit [`9335d5a2`](https://github.com/orgmeriemprismacat-del/verifactu/commit/9335d5a2b8fe497cccae3fc4e4326d1dbd269d19), blob final `11fb3ae75fd2a25162faf7c9fd6c9874f2a85bf3`.
2. **Observacions fiscals UTF-8 coherents:** INTRANET i SIF exigeixen UTF-8 vàlid abans de transport HMAC/preparació; compten caràcters Unicode, no bytes, amb `preg_match_all('/./us', ...)` si no hi ha `mbstring`. 500 `à` són vàlides; 501 o seqüències malformades → **422**. El SIF no pateix ara la crida incondicional a `mb_strlen()` d'aquest handler. Fitxer `sif/src/Service/InvoiceBeforePaymentHttpInputValidator.php` blob `8d6322ad3e873bef89d382b9dabbc84a4f0073de`, commit [`a94a931a`](https://github.com/orgmeriemprismacat-del/verifactu/commit/a94a931a15c1118b6537a22e74888e08c45bc097). Cap modificació de càlcul monetari, BD o emissió.
3. **Proves versionades:** `intranet/tests/test-uc004-issue-request-validator.php` ampliat (commit `60c1897f`); runner independent `intranet/tests/test-uc069-v2-fiscal-boundary-no-db.php` (blob `58f38c371b492cd36b9c21bfb87206254e40a5d0`, commit [`7d34933a`](https://github.com/orgmeriemprismacat-del/verifactu/commit/7d34933ac0ee61f13afa5aed7424b98a4e926069)); runner SIF `sif/tests/run-uc069-sif-http-consent-no-db.php` (blob `8fe3bbb64fd208d0f6c1f22d1c9ea6f7bcffccf0`, commit `68eabe0f`). El workflow `.github/workflows/uc069-confirmation-pure.yml` afegeix les suites i la reexecució sense `php.ini` (`php -n`), commit `aa5cf134`. Aquest workflow encara no acredita un PASS remot.


4. **Paritat de selecció d'inscripcions:** el proxy rebutjava IDs invàlids però acceptava `inscription_ids` com a mapa JSON (`{"unexpected_object_key":11}`) i el transformava silenciosament en `[11]`. Ara exigeix `array_is_list`, exactament com el validador HTTP SIF, abans de preparar el HMAC; els JSON object retornen **422**. Reproduït primer amb la classe exacta (`[11]`), corregit al mateix front: [commit `5be31fa6`](https://github.com/orgmeriemprismacat-del/verifactu/commit/5be31fa6eed03c348f973df168cfd9907d7ec60d), prova negativa [`cacd4898`](https://github.com/orgmeriemprismacat-del/verifactu/commit/cacd48984da1a4fb82f3ba96401177a8aaa161e0). **14 SIF + 34 INTRANET = 48 PASS locals**; la fotografia anterior de 33 INTRANET es conserva a l'evidència com a història.

## Recurs i error/recuperació

`INTRANET UI → validador proxy → SifUc004IssueCommand → client #852 HMAC V2 → autenticador/ACL SIF → validador HTTP → preparació autoritativa → fingerprint → confirmació fiscal → InvoiceService amb callback → billing_profile_history + sif_audit_event → cua documental`.

- Sense país o acceptació, document/tipus invàlid o UTF-8 incorrecte: **422**, sense canviar factura ni intenció.
- Rol o identitat d'operador no verificats: **403/401** segons frontera; no confiar en un rol del navegador.
- Fingerprint, import, província, receptor o versió divergents: **409**; cal nova previsualització, no mutar l'ordre existent.
- Replay equivalent: reutilització amb comprovació de perfil i auditoria; replay antic sense evidència: conflicte, sense fabricar acceptació.
- PDF fallit després de factura confirmada: recuperació del mateix UUID; no segona factura. Cap CHARGE ni notificació SMTP pròpia d'aquest canvi.

## Proves locals executades (nous resultats, no històric heretat)

**Entorn:** PHP **8.4.24 CLI `-n`**, sense `mbstring`, MySQL ni xarxa. Fonts copiades selectivament del GitHub i **contrastades amb `git hash-object`**; no checkout complet.

| Prova exacta | Resultat | Límit |
| --- | --- | --- |
| `php -n sif/tests/run-uc069-sif-http-consent-no-db.php` | **14/14 PASS** | Validador SIF real; autenticació HMAC/HTTP no executada |
| `php -n intranet/tests/test-uc069-v2-fiscal-boundary-no-db.php` | **34/34 PASS** | Validador INTRANET real; sense sessió/HTTP |
| `php -n sif/tests/diagnostics/uc069-web-recipient-contract.php <policy#945> <src#942>` | **1 PASS focal** | Blobs exactes de policy #945, normalitzador #942 i diagnòstic #944; catàleg de prova només ES/FR, no XSD complet |
| `php -n -l` de 10 fonts PHP selectives | **10 PASS** | No lint global del repositori |

[Evidència JSON i blobs](../../05-proves-i-evidencies/UC-069/2026-10-16-v2-fronteres-php-n.json).

### Revalidació de defecte anterior

**SUPERADA PARCIALMENT `UC069-WEB-IDTYPE-945`**: `CourseBillingConfirmationPolicy.php` al HEAD de #945 (blob `64b7ed63cd137979023b52f1ebe5cf2e9e72691d`) preserva `id_type/id_country`, i el diagnòstic #944 passa amb la frontera real #942 (blob `b83f70603bc935ead72e357b34b1b40fb2ab7f5b`) per **domicili FR + NIF espanyol explicitat**, amb catàleg ES/FR de prova. És una comprovació **pura i acotada**, no una aprovació de tot IDOtro ni un flux de pagament real. Les notes 05–06 que deien «FAIL reproduït amb els blobs antics» es conserven com a història; no descriuen l'HEAD actual de #945.

## Dependències de codi no duplicades

| Front | Propietat / estat | Pendent |
| --- | --- | --- |
| [#852](https://github.com/orgmeriemprismacat-del/verifactu/pull/852) | `SifInternalApiClient.php`, signatura HMAC, `InvoiceService` central | Test/correcció d'espais Unicode al client directe **documentats al comentari [#852](https://github.com/orgmeriemprismacat-del/verifactu/pull/852#issuecomment-6218593037)**. El SIF ja falla tancat; no modificar-lo a #944 |
| [#945](https://github.com/orgmeriemprismacat-del/verifactu/pull/945) / [#942](https://github.com/orgmeriemprismacat-del/verifactu/pull/942) | Confirmadors i política NIF/IDOtro + província mínima | Integració, validesa documental/fiscal, país/tipus 07; gate IDOtro OFF |
| [#871](https://github.com/orgmeriemprismacat-del/verifactu/pull/871) | Assembler amb precisió de cèntims i retirada legacy | Integrar sense substituir-lo per còpies antigues |
| [#856](https://github.com/orgmeriemprismacat-del/verifactu/pull/856) | Consentiment multireceptor PACK/GRUP | Productor d'evidència per inscripció i executor fiscal plural encara no completats |
| [#885](https://github.com/orgmeriemprismacat-del/verifactu/pull/885) | Checkout CURS / intents | E2E de confirmació/intenció amb dades reals pendent |

**No modificar `original/`, `codi-drive/`, els serveis o les polítiques dels altres fronts.** L'estat provisional de les PR no equival a `main`; el registre compartit de decisions requereix conciliació per fitxer en una integració futura autoritzada.

## Ajornaments explícits i criteri de tancament

**NO EXECUTAT:** `phpunit` global, MySQL8 amb locks/dues sessions/transacció, sessió/CSRF/HTTPS/HMAC end-to-end, UI real/navegador/CSP, Redsys/banc/callback/worker, XML/XSD complet/AEAT, PDF/QR, SMTP, DEV/PRE/PROD i dades o configuració efectives. Les anomalies d'Actions sense passos no es qualifiquen com a errors PHP.

La UC només podrà considerar-se implementada globalment quan tots els canals activats compleixin acceptació/snapshot/actor/receptor/evidència i siguin integrats coherentment, amb verificacions d'entorn i autorització separada. **Sense merge, deploy, FTP, DDL ni flags en aquest lot.**
