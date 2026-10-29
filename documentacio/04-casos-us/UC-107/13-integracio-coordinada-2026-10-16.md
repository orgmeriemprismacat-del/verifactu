# UC-107 · Consolidació coordinada d'escriptors, replay privat i lots PACK/GRUP

**Tall candidat d'integració de 16/10/2026** — no declara proves finals, desplegament ni migració.

## Fonts fixades i no-competència

- `main` de sortida: `cbcb547c31967f43592a79a1cb36bfa18f8e5565`.
- #990 `948475e2c53193938b207dc54d0fa2a4dfeb2087`: 34 fitxers UC-107/106 recuperats íntegrament.
- #954 `eaa257cded13e621769ad017926ae97ce19ad886`: 16 fitxers del front propietari PACK/GRUP i invitacions gp2, sense copiar escriptors en #990.
- #957 `720256a4b805d1f6c1547b44838570e31968a998`: 9 fitxers del client CURS i preview privat UC-117, amb les seves dependències.
- #967 `8745c181a9b56b7f645ee8b14eea81c913604c70`: **promogudes selectivament** les entrades de runtime del manifest que són efectivament cobertes en aquest lot; la resta de la PR UC-020d **NO** es presumeix integrada.
- #983 `912c3d17e8e7e8981b3f9cb3c19201d5ed322b1f`: decisió, README i registre adaptats preservant les noves notes UC-112 i USOC ja afegides a `main`.
- #1007 `d6a8616b86c87652c1e959f4ac85c58a18104782`: **NO INCORPORADA en aquest primer lot** per gate de seguretat de l'IV del token V1; dos lectors de confirmació mantenen el codi preexistent fins a correcció coordinada.
- #976 (UC-016, SIF GRUP): canvis posteriors de `main` preservats. La llista `sifFiles` manté `src/Service/GroupPaymentNotificationService.php`; no se sobreescriu el manifest amb l'anterior de #967.
- #1000 UC-020a: una correcció de preus condicionada en una PR apilada sobre #990; **no** està integrada per aquest lot. Cal no sobreescriure-la quan s'integri el seu front.

## Regla i recorregut canònics

Regla **ACORDADA**: dos intents amb el mateix `DNI, CURS, ANY, MES` i inscripció `INSC CURS IN ('0','1')` són duplicats, encara que no hi hagi pagament. No és el mateix que comparar correu, IDPAG, DS_ORDER o una simple vista AJAX. `INSC CURS` fora d'aquests estats no activa el predicat original, sense suprimir altres controls acadèmics. No es caduca automàticament la matrícula per impagament.

| Tram | Font integrada en aquest candidat | Contracte |
| --- | --- | --- |
| Formularis | `web/pagina_inscripcions.php`, `pagina_inscripcio_afiliats.php`, `pagina_inscripcio_taller.php`; JS corresponents | POST same-origin i capacitat aleatòria WebCrypto guardada en sessionStorage; cap DNI en GET del precheck. |
| Autoritat d'alta | `web/ajax/enviarInscripcio.php`, `enviarInscripcioAfiliat.php`, `enviarInscripcioTaller.php` | Mutex acadèmic sobre el mateix schema WEB i connexió abans d'IDPAG/SMTP, fins a INSERT/COMMIT; comprovació de propietat. |
| Persistència | `web/inc/Uc106EnrollmentAttemptJournal.php`, `Uc107EnrollmentReceipt.php`, `Uc107EnrollmentWriteScope.php`; dues migracions additives WEB | Intent i reserva IDPAG confirmats durablement; matrícula, snapshots i rebut dins del mateix COMMIT; error incert = REVIEW_REQUIRED, mai segon INSERT cec. |
| PACK/GRUP | `web/ajax/enviarInscripcioPack.php`, `web/DescompteGrup.php` i `Uc107EnrollmentBatchScope.php` | Locks acadèmics comuns ordenats per component; rebuts per participant i IDPAG compartida legítima, replay dels journals del producte. |
| Recuperació | `web/scripts/reconcile-uc107-receipt.php`, `review-enrollment-attempt.php` | CLI privats de DEV/PRE; cap esborrat automàtic ni reversió de pagaments/factures; operadora verifica l'estat abans de tancar un intent. |
| PAY/SIF | Lectura de matrícula/IDPAG i comprovant per serveis existents, sense nou writer fiscal | El comprovant prova possessió de l'intent, **no** identitat civil ni autorització fiscal. Redsys i AEAT mantenen idempotència i fronteres pròpies. |

El precheck anònim `web/ajax/inscripcioDuplicada.php` del candidat passa a HTTP 410 i no consulta matrícules, per evitar revelar titularitat d'un DNI. Els clients modificats no en depenen. L'alta rebutjada retorna resposta neutra; el mateix nonce/canal/payload pot recuperar només el resultat original provat. Un nonce diferent no desbloqueja un intent pendent incert.

## Dependències de runtime / instal·lació posterior

- `sif/config/pay-domain-deployment.json`: s'afegeixen 8 dependències `webRuntimeFiles` (PersonalPromotionPreview, UC107 Mutex/Store/WriteScope/BatchScope/Receipt, UC106 journal, JS uc107-request) a la **versió actual de main**. No inclou per error scripts privats o migracions com a web públic.
- WEB: migracions `2026_10_16_course_enrollment_attempt_journal.sql` i `2026_10_16_uc107_enrollment_receipt.sql` **només preparades**, InnoDB, compatibilitat de schema a validar en entorn; cap DDL executat.
- SMTP de DEV ha de ser sink/mock/redirect segons política existent; cap lliurament real deduït d'una simulació.
- PAY-DEV i WEB-DEV continuen separats de PRODUCCIÓ; FTP, dades i flags sense canvis.

## Verificació i gate de tancament

**Verificat estàticament per font/SHA:** procedència de 34+16+9 fitxers, manifest parcial reconciliat i dret d'absència de merge/deploy. Les proves dels heads d'origen són històriques; **no s'atribueixen** PASS executats de les suites noves a aquesta combinació.

**NO EXECUTAT EXPRESSAMENT (final de TOT el desenvolupament):** 17 proves `UC107-FIN-01..17` de `documentacio/05-proves-i-evidencies/UC-107/PROVES-DIFERIDES-FINAL-DESENVOLUPAMENT.md`, concurrència MySQL 8/dues sessions, HTTP/cookies, SMTP, Redsys sandbox, factura, AEAT, E2E/hosting i migracions.

**Gate funcional no resolt:** #1007 detecta format de comprovant V1 AES-CBC on HMAC no inclou l'IV; abans de promocionar lectors de confirmació que ara fallen per `num_rows()`, cal contracte criptogràfic versionat/compatibilitat i tests de tampering. REGAL/BES CANVIA i AMICS són àmbits aparcats en altres fronts; UC-115 segueix pausada. El preu TALLER i els convenis USOC segueixen els seus gates independents; UC107 no certifica imports fiscals.

**Aquesta integració és de CODI / DOCUMENTACIÓ.** No converteix `main` en PROD ni permet declarar UC-107 completada sense verificar dependències externes. Conserva l'històric dels dossiers 00–12 i les referències SUPERADA PARCIALMENT PER.

## Estat de fusió

Aquesta fitxa descriu la candidata preparada; el SHA i les PR realment fusionades s'han de fixar en una nota posterior de verificació de `main`. La publicació de la branca no és una fusió.

## Evidència de merge posterior (16/10/2026)

La [PR #1008](https://github.com/orgmeriemprismacat-del/verifactu/pull/1008)
**s'ha fusionat a main** amb merge `1253b53091fbee6b62f107f80cffe83199d0d39b`.
Aquesta nota **SUPERADA PARCIALMENT PER** el resultat de merge la secció
«candidata, no fusionada» anterior, que queda com a història verificable.
Els 64 fitxers i la unió de manifest són codi main; #1007/v2 és un front
posterior fins que s'integri el seu SHA propi. No hi ha desplegament, DDL ni
proves finals d'entorn acreditades.
