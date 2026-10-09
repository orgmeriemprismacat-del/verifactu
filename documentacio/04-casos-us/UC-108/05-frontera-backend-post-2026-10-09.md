# UC-108 — P-TAS-03: frontera backend POST, sense cutover

Data: 09/10/2026. Referència main: c34e0aa4afe36370a044c60d92cbc1fdad0aa322.
Branca: audit/uc-108-backend-boundary-2026-10-09.
Veredicte: **implementació i prova unitària parcial**; alta HTTP, MySQL, mailing i confirmació **NO-GO**.

## 1. Evidència contrastada

| Component | SHA blob verificat | Evidència i conseqüència |
|---|---|---|
| original/web/ajax/enviarInscripcioTastet.php | 6c3357c7f27177578ddebdec0def714da323e3f0 | Font immutable, no acredita producció |
| codi-drive/web-actual/ajax/enviarInscripcioTastet.php | bb3696857375a521a01105c155f3c4a6e1e55d0f | L21 fallback GET; L51–63 variables sense inicialitzar; L124 connexió no definida; L345–355 INSERT sense serialització |
| codi-drive/web-actual/ConnexioBBDD_PreparedStatment.php | bd0b05e6bfabd748a024fb8ecc2b69720e6327d0 | Defineix connectarBD, beginTransaction, commitTransaction, rollbackTransaction i reserveNamedLock; NO instancia automàticament la connexió del handler |
| codi-drive/web-actual/inc/buscarPaginaStmt.php | e1f5a88eee1400ed01428d31de8a3dc71e50e9e3 | La connexió és local a buscarPagina i es tanca abans de retornar l'ID |
| codi-drive/web-actual/MailSMTPComvive.php | 8fd9d1f625a2045cdd628df88b906d6d7f6894df | Constructor envia via PHPMailer; no equival a outbox |
| web/Uc108Validation.php | bc2498fedd8b64c8707b3333ac4c285fb61e7487 | Validador pur preexistent, reutilitzat sense duplicació |

**Altres incidències verificades:** handler L347 usa CURRENT_TIME per DATA_INSC (tipus real pendent); L349 bind-param amb d per USUARI_MDL derivat de dígits (possible pèrdua de representació); L362–406 enviaments SMTP directes; L393 i L447 echo del token duplicat; L408–456 estructura condicional i try/catch inconsistent. No s'afirma execució del handler. La semàntica exacta d'INSC_CURS i el DDL real no estan acreditats.

## 2. Codi implementat i no connectat

- web/Uc108SubmissionBoundary.php, classe Uc108SubmissionBoundary::parse(method, post).
- Només accepta POST. GET/PUT es rebutgen sense llegir camps personals.
- Delega a Uc108Validation::validarContractePost les regles existents; no les duplica.
- Rebutja camps opcionals no escalars; només accepta una ruta /inscripcions/tastets/{slug} sense URL absoluta, query ni traversal. El patró de slug és provisional fins auditar amigable.URL real.
- Retorna una comanda normalitzada, inclòs document NIF/NIE canònic i claimedCourseCode. Aquest últim NO és autoritatiu: abans de qualsevol alta real cal consultar reptes.ESTAT=1 i verificar ID_URL/CODI_CURS.
- Ignora qualsevol selector mailing que enviï el navegador. No tramita baixa/alta ni imposa decisions pendents d'UC-125. No escriu a BD, no envia correus, no genera token i no és un endpoint PHP executable.
- SHA de fitxer implementat: e0bf4d1b186233d053764cafd531662031be7437.

## 3. Proves concretes i verificabilitat

Prova: web/tests/uc108_submission_boundary_test.php. SHA blob: 902bb743231363d80f51e7abdd60296465610e47.
Executades en PHP 8.4 sobre els mateixos bytes SHA que GitHub, amb Uc108Validation.php copiat byte-a-byte del main i comprovat per SHA:
- PHP lint del validador, parser i test: tots sense errors.
- Suite nova: **21/21 assercions correctes**.
- Casos: POST vàlid, slug, ruta, normalització NIF, GET/PUT, ruta absoluta, traversal, query, camps obligatoris, arrays, NIF incorrecte, document alternatiu, mailing ignorat i codi absent.
- Runner reproduïble: bash web/tests/run_uc108_backend_boundary_checks.sh, que inclou la prova del validador existent. La seva execució conjunta en checkout/CI continua pendent.

NO executat: PHP handler original complet, HTTP real, MySQL controlat, concurrència, SMTP, Moodle, CI d'aquest SHA, ni producció.

## 4. Diagrames DELTA, detall per acció

### Classes DESENVOLUPAT (component pur)

~~~mermaid
classDiagram
class Uc108Validation {
  +validarContractePost(request)$
  +normalitzarNifNie(document)$
}
class Uc108SubmissionBoundary {
  +parse(method, post)$
}
Uc108SubmissionBoundary ..> Uc108Validation : reusa
~~~

### Seqüència FINAL P-TAS-03 (objectiu; NO implementada)

~~~mermaid
sequenceDiagram
  actor U as Participant
  participant JS as Formulari JS
  participant H as Handler futur
  participant B as Uc108SubmissionBoundary
  participant R as Repositori MySQL
  participant O as Outbox futur
  U->>JS: Emplenar dades
  JS->>H: POST same-origin
  H->>B: parse('POST', dades)
  B-->>H: errors o comanda
  H->>R: Verificar tastet actiu i codi
  H->>R: TX + lock/índex + alta o replay
  H->>O: Registrar notificació idempotent
  H-->>JS: Resposta tipificada única
  Note over H,O: Flux DB/outbox encara no implementat
~~~

## 5. Bloquejos d'integració i quatre estats

1. P0: corregir sintaxi/estructura real del handler, variables i connexió; passar php -l abans d'incorporar cap endpoint a web/ajax. No traslladar còpies intactes.
2. P0: schema verificable de inscripcions_reptes, reptes, mailing i params; comprovar columnes DATA_INSC, USUARI_MDL, INSC_CURS, constraints i criteri persona+tastet. Repetir dues peticions simultànies, replays i rollback en BD controlada.
3. P1: tramitar mailing UC-125 amb baixa respectada i decidir A→baixa→B. Desar outbox amb commit i no reenviar en replay, evitar SMTP directe sense recuperació.
4. P1: confirmació per POST sense token a URL, validador v2 i compatibilitat legacy només segons DEC-108-01.
5. P1: antiabús/rate-limit, CSRF/same-origin si escau, PII fora de logs/URL, HTTP d'errors no informatiu.
6. P2: activació Moodle manual, finestres laborals i set dies des de data real; DEC-108-06 SIF segueix oberta.
7. PR #308 porta CI global en paral·lel; no sobreescriure aquesta branca/fitxers.

**ORIGINAL:** immutable. **ACTUAL PRODUCCIÓ:** no verificat. **DESENVOLUPAT:** parser pur provat + handler legacy bloquejat. **FINAL:** operació atòmica, idempotent, amb outbox i verificació segura. **DESPLEGAT:** no acreditat.
