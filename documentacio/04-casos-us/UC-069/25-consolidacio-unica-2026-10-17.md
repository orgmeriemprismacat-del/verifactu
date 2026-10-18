# UC-069 / 25 · Candidata única sobre main actual — reconciliació executable i documental

**Data:** 17/10/2026. **Estat:** DRAFT / NO-GO; sense merge a main ni activació d'HTTP, flags, FTP, DDL o deploy.  
**Base immutable inicial:** `main@2257d198e81bf408697a80a2d7fa8530ca269153` (tree `b4f0d911c0178302b0b1029a22e024d4ca8d5fdb`). Cal reconsultar main abans de fusionar.  
**Candidates:** #944@`c6b2528cfc952f6c6159ee63ee2675364b9e9469`, #1067@`fbb2d4c189d056abbc1ea62135d13d01150f1fa7`, #1073@`cc8606d2754e7f7327b98d3bfd38cdda26475ff5`, #1083@`43c963231580817a296e66056b9331cdd9a8b4d0` (apilada sobre #1073), #1069@`c657c452fdac52ce373a4d161e265ee63c6fd998`, #1072@`f5dd58c4933a7000c11f0db0feee75b705007605` i auditoria #1108@`034fb626c81a31df49df9142e5fbe277481afe3d`.

## 1. Mètode de combinació (no merge cec)

S'ha fixat una branca nova **nascuda del main més recent** i un arbre Git amb selecció de blobs exactes, no una fusió textual de 467 commits d'altres UC. Una comprovació dels subarbres `intranet/` (262 fitxers al main) i `sif/` (1928 fitxers al main), amb punts de comparació base/#1067/#1083, determina que les rutes de runtime UC069 incloses per #1067 i #1083 no han estat modificades per main des del seu ancestre comú `489c2bcff4a1dae1b95c369c171e817f199a1142`. Per tant, promoció selectiva sobre main sense revertir canvis simultanis d'altres fronts.

**Selecció:** #1083 és la base de les noves peces UC004-V2 i proteccions del #1073; #1067 és font de regressions i del control **estricte de Unicode invisible de l'actor** que #1083 no tenia; #944 dóna procedència i històric. NO copiar a cegues `InvoiceService`, `FiscalMapper` ni `InvoiceRepository` d'original/codi-drive. Els blocs moderns de main `InvoiceBeforePaymentServerPayloadAssembler.php`, `DecimalAmount.php`, decisió #1065 i res de F-03 / #852 resten intactes.

### Divergències reconciliades entre #1067 i #1083

| Ruta / contracte | Decisió de composició |
| --- | --- |
| `InvoiceBeforePaymentFiscalConfirmation.php` | **#1067**: rebutja actor/rol UTF-8 malformat i caràcters `Cf` invisibles/bidi; #1083 només comprovava separadors ASCII. Conserva `run-uc069-confirmation-no-db.php` de #1067 amb control negatiu Unicode. |
| `InvoiceBeforePaymentHttpInputValidator.php` | **#1083**: V1 no pot passar país, tipus, país de document ni número; V2 consentiment JSON `true` propagat a comandament, exclòs del hash. La diferència amb #1067 és de comentaris/format al fragment revisat. |
| `SifInternalApiClient.php` | **#1083**: única diferència observada respecte #1067 = comentari; mateixa lògica HMAC i de control Unicode en 1014 línies. No copiar el mètode escolar F-03 de #852. |
| `intranet/tests/test-uc069-session-context-no-db.php` | **#1067**: comprova hard 503 abans de dependències sense suposar un flag habilitable. |
| `sif/tests/Unit/InvoiceBeforePaymentHttpInputValidatorTest.php` | **#1067**: afegeix cases V1 anti-downgrade i comprova la propagació del booleà V2. Runner `run-uc069-v1-v2-declarations-no-db.php` conserva la versió ampliada de 15 assercions de #1083. |
| `intranet/tests/test-uc069-old-client-gate.php`, `uc069_integrated_boundary_static.cjs`, `SifInternalApiClient.php` | **#1083**: cas V1 país, workflow integrat i comentari de frontera coherent. |
| `run-uc069-offline.sh` | **Composició de dos runners:** conserva quick/ALL de #1083 i incorpora tests V1 proxy→SIF, transport literal consentiment HTTP→domini, hard-503 i regressions de província/actor de #1067. Sense BD ni serveis remots. |
| Dossiers i JSON | Les fotografies amb noms diferents conviuen; README històric #944 arxivat en la mateixa carpeta i **SUPERADA PARCIALMENT** pel README nou i aquest dossier. Registre canònic de decisions de main INTACTE. |

## 2. Traç real i errors

1. Pàgina INTRANET UC004 i cinc AJAX → **503 incondicional** abans de sessions, BD i clients; la URL llegat `generaFacturaElectronica_Factures.php` es manté `410`, sense reactivar el mutador original.
2. El codi **preparat, encara sense trànsit públic** exigeix sessió/actor/rol/CSRF INTRANET, selecciona inscripcions reals, país `ES` per defecte de UI però receptor explícit V2 i identitat documental separada de domicili, provinça ES no inferida de CP; HMAC amb país/document/consentiment/actor.
3. Entrada SIF `sif/public/api/factures/before-payment.php` → **503 abans d'autoload** fins a cutover expressament autoritzat. Superat el gate en el futur, autenticació HMAC/rol, array JSON real d'IDs (no objecte `{"0":11}`), context fiscal V2 estricte, bool literal `true` en confirmació.
4. Preview: fonts WEB/INTRANET autoritatives (imports/preu, curs/edició, entitat i cobertura), `fingerprint` que no té autoritat d'emissió. Confirm: repetició de relectura i `hash_equals`; consentiment no altera fingerprint. Canvi de dades implica nova proposta, no mutació del registre congelat.
5. `InvoiceService::issueInvoice()` compta amb guard central i no confia en el caller; writer abans del commit registra perfil fiscal `billing_profile_history` i exactament un audit `sif_audit_event`. Sense evidència o replay d'una factura vella sense traça: conflicte, mai reconstrucció retroactiva. `EXEMPT` només `E1` explícit provinent de classificació aprovada; no fallback.
6. PDF/QR/document: un error de l'adaptador posterior no crea altra factura. La descàrrega UC004 continua 503; pagament posterior UC002/003 imputa al UUID existent, no s'origina CHARGE en UC069. Notificació SMTP, actor real, XML/AEAT i custòdia no comprovats en entorn.

## 3. Diagrames de seqüència i activitat de la candidata (NO de producció)

```mermaid
sequenceDiagram
  actor Op as Operador autoritzat
  participant UI as INTRANET (503 OFF)
  participant API as SIF HTTP (503 OFF)
  participant Prep as Preparació autoritativa
  participant Iss as InvoiceService
  participant DB as SIF MySQL
  participant PDF as Job documental
  Op->>UI: Selecció / dades fiscals i preview
  UI-->>Op: 503 fins a cutover autoritzat
  Note over UI,API: Després d'una futura activació expressa
  UI->>API: HMAC V2 + actor, país/doc, consentiment
  API->>Prep: Valida JSON, rol i context
  Prep-->>API: Snapshot + fingerprint
  API-->>UI: Preview consultiva
  Op->>UI: Confirmació literal explícita
  UI->>API: Confirm V2 signat + fingerprint
  API->>Prep: Relectura i comparació hash
  alt Canvi d'import/receptor/selecció
    Prep-->>UI: 409 + nova previsualització
  else Equivalent i permès
    API->>Iss: issueInvoice + writer
    Iss->>DB: Transacció factura + perfil + audit
    DB-->>Iss: Verificació precommit / UUID
    Iss->>DB: Commit (només amb evidència)
    Iss->>PDF: Job mateix UUID
    PDF-->>UI: Estat o error recuperable sense reemissió
  end
```

```mermaid
flowchart TD
 A[Entrada UI o SIF] --> B{Hard 503 desactivat?}
 B -->|Sí| X[503 sense efectes]
 B -->|No, després de cutover| C[Auth, CSRF/HMAC i consentiment V2]
 C --> D{Validació estricta i dades autoritatives?}
 D -->|No| Y[4xx, cap emissió]
 D -->|Sí| E[Recalcula fingerprint]
 E --> F{Mateix hash i consentiment literal?}
 F -->|No| Z[409 / nova preview]
 F -->|Sí| G[Transaction issueInvoice i writer]
 G --> H{Perfil fiscal i audit exactes?}
 H -->|No| W[Rollback o conflicte, no duplicar]
 H -->|Sí| I[Commit i job documental]
 I --> J[Consulta per UUID, pagament posterior separat]
```

Els UML de tots els checkouts WEB/PAY, PACK multireceptor i pagaments no queden homologats per aquests diagrames UC004. Fitxes històriques no igualen estat desplegat.

## 4. Matriu de promoció i propietaris no absorbits

- **Ja integrats:** decisions #1065 i nucli pur #1063; imports exactes #871; guard anti-multireceptor #962; tombstone legacy 410. Preservats blob main; no se'n substitueix el contingut.
- **Adaptats o promocionats només a la candidata:** set rutes HTTP amb 503, UI/JS, Date.php i sessions tipades, client HMAC, normalitzador de país/document/província, comanda/consentiment/fingerprint, guard `InvoiceService`, E1 explícit, persistència atòmica/replay, preflight read-only, regressions.
- **Substituïts:** una única versió composta del runner offline; tests propietaris històrics que deixen de ser adequats al hard-503 s'actualitzen sense restablir flags.
- **No tocats / pendent de propietari:** #942 AEAT NIF/IDOtro, #945 confirmadors WEB/PAY/UC128, #856 consentiment per inscripció i executor N F1/1 CHARGE, #976 manifest release PAY. No anunciar multireceptor complet ni fiscal internacional resolt.
- **Pendent determinar/provar:** dependències transitives de pàgina en hosting, mappers/XML XSD, permisos físics, cobertura i locks, auditoria en transacció real, recuperació d'errors concurrents, notificacions, PDF/QR i AEAT. No executar proves ajornades de crash PDF en BD compartida.

## 5. Proves i evidència

**Inspecció de font:** tots els runtime candidates UC069 de `sif/` i `intranet/` difereixen de la base però són absents de canvis simultanis de main als mateixos paths (verificat amb subarbres Git SHA). El `503` és incondicional. Llista de fitxers i SHA exactes: manifest de promoció associat en aquesta carpeta de proves.  
**Proves natives:** `bash sif/scripts/run-uc069-offline.sh --quick` i `--all`; només declarar PASS quan s'hagin executat de debò sobre checkout complet d'aquesta branca. `php -n` en tests purs; PDO simulat amb `php` normal. GitHub Actions amb `steps=[]` no és evidència.
**NO EXECUTAT** en aquesta conciliació: MySQL8 real de dues sessions, HTTP real HMAC/CSRF, SIF/WEB/PAY DEV/PRE, Redsys, AEAT, PDF/QR, SMTP i DDL/flags/FTP/deploy. No és GO per merge automàtic.

**Fonts:** [AGENTS](../../../AGENTS.md), registre de decisions, #944, #1067, #1073, #1083, #1108; recuperació selectiva de #1069/#1072. Els dossiers anteriors es conserven, però els estats de HEAD en aquests són fotografies i queden **SUPERATS PARCIALMENT** per aquest tall. No s'autoritza fusió ni activació.


## 6. Auditoria de tancament i validació del successor (17/10/2026)

Es revalida el HEAD de la candidata única respecte a les vuit PR font **#944, #1067, #1073, #1083, #1108, #1069, #1070 i #1072**, comparant SHA de tots els fitxers modificats, no solament títols o l'estat 'mergeable'. Els dos fitxers de #1108 són literalment idèntics; #1083 només difereix en el runner compost. Les altres PR tenen versions anteriors de controls i/o workflows separats. **No tancar automàticament cap PR sense tenir un successor documental i de proves verificable; tancar sense merge preserva l'històric.**

### Correcció de cobertura executada en aquesta PR

El workflow `.github/workflows/uc069-integrated-atomic-v2-offline.yml` abans executava un subconjunt històric de #1073 i **no cridava** el runner consolidat de #1125. S'ha ajustat perquè executi `--quick` i `--all` a PHP 8.2 i 8.4, amb PDO configurat per als dobles; el filtre de paths inclou el runner, tests, `InvoiceService` i les rutes UI. El runner consolidat recupera tres proves preexistents que no apareixien a la seva llista:

- `sif/tests/run-uc069-preparation-no-db.php`: canvi de província, font i fingerprint, reacceptació, cas internacional fail-closed;
- `intranet/tests/test-uc069-recipient-v1-gate.php`: V1 només província consultiva, rebutja quatre camps d'identificació i confirmació;
- `intranet/tests/test-uc004-p06-browser.cjs`: polling i UUID documental, no acceptar respostes obsoletes.

Aquestes proves **ja eren al tree de la PR**, així que el canvi és només de cablejat; cap endpoint, flag, DDL, cap política nova. Les proves històriques `test-uc069-http-release-gate-no-db.php`, `test-uc069-ui-contract-static.php` i `test-uc087-operator-document-old-client-gate.php` no es promocionen, perquè pressuposen V1 amb país declarat o un gate variable activable i contradiuen les barreres estrictes actuals; el manifest preserva els motius i les fonts originals. El diagnòstic `uc069-web-recipient-contract.php` de #944 requereix paràmetres de dues candidates i no és una prova de release autònoma; dependència WEB/PAY propietat de #945.

**Estat de verificació:** comprovació de fonts, paritat SHA i configuració del runner: inspecció estàtica. Una ordre versionada en el workflow **no acredita execució**; `--quick`, `--all` i les comprovacions MySQL/HTTP/AEAT/SMTP/PDF/Redsys de la #1125 romanen **NO EXECUTADES** fins tenir registre d'execució amb HEAD exacte. GitHub Actions amb jobs `steps=[]` és una incidència d'infraestructura, no FAIL de PHP. NO-GO de publicació i cap merge/DDL/FTP/flags en aquesta revisió.
