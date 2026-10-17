# UC-069 · Auditoria creuada de main, candidates i procedència (17/10/2026)

**Tipus de document:** inventari i evidència independent de lectura/execució acotada, **NO** una nova decisió funcional o fiscal, ni un successor d'integració de runtime.  
**Abast:** confirmació explícita del receptor fiscal abans de facturar, especialment UC-004 INTRANET→SIF, i només les fronteres de UC-087, UC-088/128, pagaments i documents que hi intervenen.  
**Fotografia de main:** `e61fb18b00840cf59219fb6d20077e73304e186c` (reconsultat estable abans de documentar).  
**AGENTS i governança llegits:** `AGENTS.md`, `00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md`, `registre-decisions.md`, `DEC-UC069-CONFIRM-2026-10-16-01.md`, dossier UC-004 i candidatures #944/#1067/#1073/#1083. No alterar decisions de main.

## 1. Tall de branques i regla vigent

| Font | SHA HEAD al tall | Estat i límit |
| --- | --- | --- |
| main | `e61fb18b00840cf59219fb6d20077e73304e186c` | #871 precisió UC004, #1063 nucli pur UC087, #1065 decisions UC069/087/088, #962 guard multireceptor integrats; no és PROD |
| #944 | `c6b2528cfc952f6c6159ee63ee2675364b9e9469` | OPEN/DRAFT, propietària de la confirmació UC069, UI/receptor/evidència; no main |
| #1067 | `fbb2d4c189d056abbc1ea62135d13d01150f1fa7` | OPEN/DRAFT, client HMAC, receptor, guards centrals, test i preflight; no main |
| #1073 | `cc8606d2754e7f7327b98d3bfd38cdda26475ff5` | OPEN/DRAFT, cadena coherent amb 7×503; no main |
| #1083 | `43c963231580817a296e66056b9331cdd9a8b4d0` | OPEN/DRAFT apilada sobre #1073; guarda E1 explícit, emissor central i preflight de #1067; no main |
| #942 / #945 / #856 / #976 | Veure els seus HEAD al moment d'integrar | Propietaris d'identificació AEAT, confirmadors WEB/PAY, multireceptor i manifest PAY respectivament |

**Decisió ACORDADA en main:** la confirmació de comanda i de dades fiscals pot ser un sol acte només si les dades són visibles, editables, expressament acceptades i confirmades per un actor autoritzat, amb snapshot i evidència immutable. L'anterior exigència universal de pantalla separada queda **SUPERADA PARCIALMENT**; no ho queden l'acceptació fiscal ni les comprovacions server-side. No pressuposa que el checkout WEB/PAY multivariant sigui implementat. `IDOtro` OFF, fiscalitat estrangera pendent; un CHARGE amb N receptors no implica que l'executor N factures existeixi.

## 2. Recorregut comprovat, comportament d'error i recuperació

1. **INTRANET:** la pàgina `intranet/alumnes-genera-factura-abans-pagar.php` i cinc AJAX propis (cerca, token, entitats, emissió, document) continuen amb un `503` incondicional abans de sessió/BD. La candidata manté els mateixos sis bloquejos, malgrat tenir el codi V2 preparat.
2. **Client signat i HTTP SIF:** `SifInternalApiClient` V2 aporta context país/tipus/document, província, rol/actor i consentiment. La versió V1 només pot ser consultiva i no ha d'admetre quatre camps d'identificació fiscal nous. El receptor `sif/public/api/factures/before-payment.php` de **main** (blob `2019375a683b32c3fb1d02908fd378e45c5cf046`) no té `503` incondicional, requereix HMAC+rol i encara passa `UC004-V1` a preparació/confirmació. El de #1067/#1073/#1083 (blob `75e2fb5de70d97c3867edb17f00c8645185c9816`) retorna `503` abans d'autoload. Mai inferir exposició pública ni equivalència HMAC=consentiment.
3. **Preview:** SIF rellegeix la selecció d'inscripcions/entitat i dades econòmiques en fonts autoritatives, crea proposta i `fingerprint`; és consulta, no emissió. Identitat o imports aportats només pel navegador no són font fiscal.
4. **Confirmació V2 en candidata:** `InvoiceBeforePaymentHttpInputValidator` exigeix un array JSON real per a IDs, rebutja V1 amb dades UC087 noves i exigeix JSON literal `confirmed_fiscal_snapshot === true`; `InvoiceBeforePaymentCommandService` exclou el booleà del fingerprint, reconsulta i rebutja diferències amb `hash_equals`. Cal actor/rol verificables i procedència declarada; país de domicili no determina automàticament tipus documental.
5. **Emissor:** `InvoiceBeforePaymentService` i el guard de `InvoiceService::issueInvoice` en #1083 exigeixen writer autoritzat, fins i tot per invocació central directa (excepció només sintètica test/testing+CLI). Abans del commit es registra versió 1 a `billing_profile_history` i un esdeveniment `CONFIRM_FISCAL_SNAPSHOT` a `sif_audit_event`, lligats al UUID i hash de factura; `assertRecorded` comprova ambdós. Es denega callback buit/evidència incoherent, inclòs el replay sense acceptació històrica.
6. **Errors i recuperació:** formulari/sessió/HMAC/rol invàlid → denegació, no emissió; camps/booleà/IDOtro invàlids → validació 4xx; canvi de proposta o acceptació caducada → conflicte/preview nou; disputa idempotent o cobertura → no duplicar factura; fallada després de commit del job PDF → `UC004_DOCUMENT_ADAPTER_FAILED` i recuperació documental sobre el mateix UUID, no reemissió. Cobraments posteriors són UC-002/003, no noves confirmacions UC069. Notificacions SMTP, AEAT i documents finals no acreditats en aquest tall.
7. **Document fiscal:** `sif/public/api/factures/before-payment-document.php` ja manté `503` en main; client `intranet/SifUc004DocumentClient.php` ja existeix. S'ha inspeccionat la frontera; descàrrega real, ACL FULL, PDF/QR i custòdia necessiten prova d'entorn.

## 3. Codi-drive, original i fitxers necessaris

| Peça | Classificació al tall | Tractament sense solapaments |
| --- | --- | --- |
| `intranet/alumnes-genera-factura-abans-pagar.php`, JS i 5 AJAX | **Ja consolidat parcialment** a main, però HTTP 503; **adaptat en les PR propietàries** per UC069 | Els blobs de `codi-drive/intranet-actual` difereixen, habitualment sense el hard-503; **no promocionar-los sencers** ni considerar la diferència una fallada |
| `intranet/SifInternalApiClient.php` | Ja consolidat per canals antics, V2 **pendent de promoció** #1067/#1083 | Main `fbca76559595e4649167b1caaa06c81fd45c4cb5`; drive `3744c655b8c044c704655634f112035ce7dc177e`; preservar modernes rutes signades |
| `intranet/Date.php` | **Pendent de promoció**, però ja portat per #944/#1067/#1073 | Absent a main; drive `567fc49567a90297169cca4cc81d81625e3833ca`; revisar transitives, no crear altra còpia |
| `intranet/Intranet.php` | **Pendent de determinar** composició/transitives | Blobs diferents main/drive; el connector no ha retornat contingut íntegre per comparació |
| `sif/public/api/factures/before-payment.php`, validador, command, preparació i writer evidència | V1 a main; V2 i guards **pendents de promoció des de PRs** | No sobreescriure unilateralment 11 divergències entre #1067/#1073; revisar semàntica i hard-503 |
| `InvoiceService.php`, `InvoiceBeforePaymentPayloadBuilder.php` | Main funcional sense guard central UC069 ni E1 explícit complet; **adaptats en #1083** | Main `InvoiceService` blob `c3fa418373b14752b1ad90b1e86c2776dfcd6127`; preservar altres famílies fiscals i precisió #871 |
| `InvoiceBeforePaymentFiscalConsentGate.php`, `FiscalConfirmationRepository.php`, `EvidenceSchemaPreflight.php` | **Pendents de promoció** des de #1083/#1067 | Classes absents de main, presents en candidata; no restaurar escriptures legacy |
| `intranet/ajax/alumnes/generaFacturaElectronica_Factures.php` | **Substituït** a main per tombstone 410, blob `1c8f0754fd43758623cba1c7c53ff522844f22b7` | L'original blob `350ab3d75e2e81d22ee228fb47c5b44b65783d77` invocava el mutador històric; no restaurar-lo |
| `sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql` | **Ja consolidat** el DDL en main, blob `7853919c63bbe39d712ffb715c89f1283badbdd9` | Defineix `billing_profile_history` i `sif_audit_event` amb InnoDB/utf8mb4 i clau única de versió; la seva existència física/permisos NO comprovats |
| Manifest de release PAY | **Pendent del front #976** | Cap edició competitiva; verificar presència de classes i proves al paquet final |

Comparació acotada a les rutes anteriors; no és un inventari exhaustiu de `original/` i `codi-drive/`. No s'ha editat cap de les dues carpetes.

## 4. Evidència executada nova i límits

- **PHP 8.4.24, codi exacte de la candidata:** `InvoiceBeforePaymentFiscalConsentGate.php` blob `34931684362d06c39f271065af90eb626f49f66d` reconstruït amb `git hash-object` igual al GitHub blob. `php -l` PASS. **27/27 PASS** amb substituts d'excepció, validador idempotent i repositori d'auditoria + instància PDO simulada. Coberts: absència de callback rebutjada fora de TEST CLI, restricció SAPI (inclosa no excepció HTTP), callable present, writer invocat una vegada i postcondició simulada invocada una vegada. No és una transacció MySQL ni verifica la signatura HMAC. Primera execució amb `php -n` fallà per manca de PDO; repetida amb PHP normal, 27/27 PASS, sense alterar la font.
- **17/17 assercions estàtiques PASS** sobre fonts exactes GitHub: les set barreres 503 de #1083, forma JSON real, V1→V2, consentiment literal, fingerprint, evidence/replay, guard emissor, E1 explícit, preflight i dos diagnòstics de manca a main. **Aquestes dues mancances a main són bloquejos, no PASS de funcionalitat UC069 a main.**
- **NO EXECUTAT:** `bash sif/scripts/run-uc069-offline.sh --quick` / `--all` de #1083 en checkout complet; base MySQL8/InnoDB real, dos clients concurrents, HTTP/HMAC/CSRF i sessió real, PDF/QR/XML/XSD/AEAT, Redsys, SMTP, proves DEV/PRE/PROD, DDL, workers. No prendre `steps=null` de GitHub Actions com a èxit PHP. Es manté l'ajornament exprés de proves de crash PDF en BD compartida.

## 5. Divergència concreta de suites i dependències

`#1067@sif/scripts/run-uc069-offline.sh` blob `454289598a1316e0223baed30a5b50df86ab2763` inclou regressions que `#1083` blob `ec77a40592e2da51c66e122f3576e0b1c6408e5a` no porta. A #1083 no existeixen `sif/tests/run-uc069-http-domain-consent-bridge-no-db.php` (#1067 `14eb4555b4520f4542cf950496be0ae3b1700fbe`), `sif/tests/run-uc069-v1-proxy-to-sif-no-db.php` (#1067 `27586c4c490c02ee83d92ede10bf29085b365d70`) ni `intranet/tests/test-uc069-hard-503-release-boundary-no-db.php` (#1067 `6d0984beb775d80a847f699c63c9877718e610f5`). S'ha documentat al [fil de #1083](https://github.com/orgmeriemprismacat-del/verifactu/pull/1083#issuecomment-6235910900) amb fitxer, blob, prova i dependència. Això és **gap de cobertura de suite**, no una afirmació de defecte de runtime nou: comparar amb els tests alternatius existents abans d'importar.

El validador de #1067 `6e04f3f7d0c5e13992409ab9f8b10ffd6d845bd1` i #1083 `28e70111580e65a87adb2505f770d0acae0a1320` tenen només diferències de comentaris/format en els hunks contrastats de V1/V2 i consentiment; no crear una tercera classe.

**Pendents de decisió o dependència:** #942 fiscalitat NIF/IDOtro i tipus 07; #945 confirmadors WEB/PAY i província ES; #856 emissió N factures / 1 CHARGE per consentiment multireceptor; #976 manifest PAY; qualificació fiscal internacional, E1 per producte, esquema físic/índex i permisos; prova de rollback/replay real. La normalització postal avançada d'UC128 resta expressament ajornada.

**Estat global:** DECISIÓ FUNCIONAL A MAIN; runtime integrat **PARCIAL/NO-GO**; implementació V2/acceptació/evidència **EN CANDIDATES DRAFT**; proves focalitzades aquí PASS, suites compostes/entorns no executats. Aquest document no és GO fiscal, ni merge, ni deploy, ni activació.
