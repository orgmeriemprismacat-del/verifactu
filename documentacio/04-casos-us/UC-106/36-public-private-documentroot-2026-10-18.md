# UC-106/36 · Arrel HTTP pública, dependències PHP privades i proves de regressió

**Tall de revalidació:** 18/10/2026 · `main@055e37d75ff5981290f998a5560f0a9eaeb0a670` · `AGENTS.md@8ece6077a291e927a528219a3fc70a4564fadaef`. **Treball exclusivament a la PR #1141, DRAFT, sense merge.** S'han revisat els paths afectats de les PR #976, #996, #1066, #1075 i #1130, sense solapaments amb les sis rutes d'aquesta correcció. Referència precedent: [UC-106/35](35-postmerge-recorregut-original-i-guards-2026-10-18.md), que conserva la traça anterior i les proves dels SHA anteriors.

## Regla funcional sense canvis

**DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02**, ja integrada per **#1133**: sessió Moodle autentificada, `$USER->username` canònic i lectura literal de `WEB.inscripcions.USUARI`. El `Moodle.user.id` continua sent actor d'auditoria, no titular WEB. **Secretaria no vincula, verifica ni revoca comptes**. La inscripció i IDPAG originals persisteixen quan no hi ha cobrament i poden rebre un enllaç nou sense repetir una alta. L'antiga exigència de vinculació manual `VERIFIED` i el seu SQL són **SUPERADA PER** aquesta decisió; DDL **NO APLICAR**. Aquest lot **no** altera l'emissor de factures, el journal, els imports, el preu ni els flags.

## Defecte aïllat i correcció en codi

Els guards UC-106/33 i UC-106/35 comprovaven que `PRISMA_COURSE_ACCESS_CODE_ROOT` i els PHP inclosos no resolguessin a `intranet-alumne/` o `intranet/`. Però el portal és normalment un **subdirectori del DocumentRoot del mateix host**: un directori PHP germà del portal podia ser públic sense coincidir amb el subarbre guardat. Igualment, un symlink individual podia apuntar a aquest directori germà.

La PR #1141 amplia la comprovació existent a l'**arrel HTTP física del mateix host** (`$_SERVER['DOCUMENT_ROOT']`, amb `realpath()`) tant per al directori de codi com per als fitxers PHP. Un `DOCUMENT_ROOT` configurat però no resoluble retorna **503**, mai ignora silenciosament el control. El PHP continua resolent abans dels `require_once`. A més, les tres rutes que emeten/mostren l'enllaç (portal i Secretaria) inclouen ara **el target absolut `realpath()` prèviament validat**, en lloc de tornar a resoldre el path configurable entre la comprovació i la inclusió. El context PAY i la ruta V2 ja usen el mateix patró. No hi ha permisos ni identitats noves. Si `DOCUMENT_ROOT` manca als tests CLI, es manté el guard preexistent del directori del portal/Intranet, però això **no certifica el hosting**. No es poden inferir altres virtual hosts o `Alias` només amb la variable d'aquest host: són verificació d'entorn diferida.

| Ruta afectada | Blob candidat revisat | Acció i classificació |
| --- | --- | --- |
| `intranet-alumne/inc/Uc106StudentShellAuth.php` | `17f45cc32f2cc88057fadda6230d33c181e8a46a` | **Adaptat en #1141**: shell autenticat; no publica PHP de carpeta germana |
| `intranet-alumne/pagaments-cursos.php` | `0d0afd260c584334f811b047d9bb6fb17faaa65f` | **Adaptat en #1141**: pàgina de matrícules; conserva el gate Moodle i import pendent |
| `intranet-alumne/ajax/cursos/obtenirUrlPagament.php` | `c11b1182437579c431d38165b21b0a3f034d2f88` | **Adaptat en #1141**: mateix IDPAG i token servidor, cap cobrament nou |
| `intranet-alumne/ajax/cursos/contextPagament.php` | `0ad06ce58bbfd38a4c2886c2527fa337649c2e41` | **Adaptat en #1141**: context PAY, inclou target `realpath()` comprovat |
| `intranet/enllac-pagament-curs.php` | `56c479fb058831120084e3590a27cd8b44b713b2` | **Adaptat en #1141**: permís de Secretaria preexistent primer, sense vincular Moodle |
| `intranet-alumne/ajax/cursos/obtenirUrlConfirmacio.php` | `0f003fee1fd9ca9691475842462d08793372c0dd` | **Adaptat en #1141**, dependència UC-107: POST + sesskey + HMAC, sense token CBC |

Els canvis de procedència original/codi-drive, la matriu de fitxers **ja consolidats** i els reemplaçaments del legacy continuen a [UC-106/35](35-postmerge-recorregut-original-i-guards-2026-10-18.md) i [UC-106/34](34-identificacio-automatica-original-2026-10-17.md). **Cap fitxer de `original/` o `codi-drive/` s'ha editat o desplegat.** El JavaScript històric de producció, amb host PROD fix, **no es promociona sense reconciliació**.

## Proves: distingir execució d'actualització de suites

[Evidència de la continuació i SHA exactes](../../05-proves-i-evidencies/UC-106/2026-10-18-documentroot-host-private-guards.json).

| Activitat | Resultat real d'aquest tall |
| --- | --- |
| `git hash-object` de còpies locals dels dos PHP shell/V2 | **PASS**: blobs exactes `17f45...` i `0f003...` |
| `php -n -l` dels dos PHP byte-idèntics | **2 PASS / 0 FAIL** amb PHP 8.4.24 |
| Revisió estàtica de sis PHP canònics + manifest v14 | **36 PASS / 0 FAIL**, comparació de fonts GitHub, **no** PHP executat ni E2E |
| PHP shell real + fixture local temporal | **7 PASS / 0 FAIL**: root privat, autenticació, 401, directori públic germà, symlink sentinella, docroot invàlid i compatibilitat CLI |
| Endpoint de confirmació real en subprocessos PHP + fixture Python temporal | **19 PASS / 0 FAIL**: POST vàlid sintètic, 405/403, DocumentRoot invàlid, public sibling i symlink sense execució |
| Suites natives del repo `uc106_shell_auth_status_no_db.php`, `uc107_private_php_boundary_test.py`, `uc106_portal_entrypoint_boundary_test.py`, `course_payment_secretary_runtime_test.php` i `uc106_portal_entrypoint_private_root_contract_test.cjs` | **ACTUALITZADES EN BRANCA, NO EXECUTADES en aquest tall** |
| Altres quatre PHP modificats, suites completes de checkout i GitHub Actions del nou HEAD | **NO EXECUTAT / CI NO ACREDITADA** |
| WEB/MySQL, Moodle de hosting, correu SMTP, PAY/Redsys, SIF/AEAT, navegador i E2E | **NO EXECUTAT, diferit fins a la validació final** |

Els **29 PHP PASS** del shell i **43 PHP PASS** d'UC107 documentats a /35 eren sobre els **blobs anteriors**. **No s'atribueixen al nou HEAD.** Les fixtures temporals d'aquest tall utilitzen classes/sessions/DB falses i no executen cap pagament, SMTP, escriptura WEB ni recuperació fiscal.

## Dependències i recuperació no duplicades

- **UC-106:** l'alumne recupera l'enllaç per correu, Secretaria autoritzada o «Els meus cursos»; un error 401 demana autenticació; 403/405 rebutgen origen/mètode; 409 denega titularitat, IDPAG duplicat, saldo/estat incongruent; 503 no executa PHP públic i remet a Secretaria. La política de no caducitat de matrícula es manté, sense tocar el TTL tècnic de Redsys.
- **UC-107:** la confirmació V2 és independent del cobrament; conserva signatura, sesskey, auditories i owner `FOR UPDATE`; flag d'entorn no activat.
- **PR #976/#996 (propietàries):** guard de descomptes documentals 5–8/`VALID_DESC` abans d'un pagament; no s'ha tocat `web/inc/ExistingCoursePaymentAccess.php` ni cap escriptor/lector SIF per competir-hi. Prova pendent en el seu front: rebutjar el handoff i el pagament quan el justificant és pendent.
- **PR #1130 (Intranet):** recuperació selectiva de Consulta/Modifica alumne. No s'han copiat els JS, el modal ni les seves rutes originals.
- **UC-003/014/051/063/112:** validació de Redsys, intents, callbacks, terminal i factura és externa a aquesta vista d'inscripció. Mostrar saldo no demostra el cobrament bancari ni l'emissió fiscal.

**Gates postdesenvolupament i configuració:** inventari `realpath` i DocumentRoot per virtual host, `SIF_ENV`, `PRISMA_CAMPUS_CONFIG_FILE`, `PRISMA_CAMPUS_EXPECTED_ORIGIN` i `PRISMA_COURSE_ACCESS_CODE_ROOT`; fitxers privats i `Alias` del hosting; col·lisions històriques `WEB.inscripcions.USUARI`; sessions Moodle reals, crons, proves de correu i pagament original. Cap ALTER/CREATE/DROP/backfill, FTP, secrets, flag ni desplegament.

**Estat:** **CODI A LA PR #1141, NO A MAIN; PARCIAL / NO-GO d'entorn**. Les proves ajornades no autoritzen un merge ni un GO; cap declaració de completitud de la UC pel sol informe.
