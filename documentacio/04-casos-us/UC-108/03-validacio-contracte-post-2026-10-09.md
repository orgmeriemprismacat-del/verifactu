# UC-108 — Segon tall: contracte POST verificable (09/10/2026)

**Branca:** `audit/uc-108-contracte-post-2026-10-09`, nascuda de `main@eda2f15fb6dc3bef8a3d78313e5f86b4d905e660`.
**Abast:** validació pura i proves de P-TAS-03. No es connecta cap endpoint ni es fa cutover.
**Resultat del cas d'ús complet:** NO-GO, malgrat la unitat nova provada.

## 1. Fonts i defectes contrastats en el mateix main

| ID | Arxiu / línies | Comprovació i conseqüència |
|---|---|---|
| B01 | `codi-drive/web-actual/ajax/enviarInscripcioTastet.php:21,51-73` | `$request` definit; `$input` i `$esPost` no inicialitzats al handler. Contracte de dades servidor no executable de forma fiable |
| B02 | `codi-drive/web-actual/js1619773569/mostrarInscripcionsTastets.min.js:826-855` | JS llegeix `emailConf` i `tipusDoc`, però POST omet `email_conf` i `tipus_doc` |
| B03 | `codi-drive/web-actual/ajax/enviarInscripcioTastet.php:390-460` | Token retornat dues vegades; fragment mailing duplicat i blocs try/if inconsistents. Cal lint integral i reescriptura segura abans de promoure |
| B04 | `codi-drive/web-actual/ajax/enviarInscripcioTastet.php:345-355` | SELECT duplicat → INSERT no atòmic; requereix esquema MySQL, restriccions i prova concurrència |
| B05 | `codi-drive/web-actual/ajax/mostrar_confirmacio_inscripcio_tastet_automatic.php:14-57` | Valida token CBC llegat llegint GET i no invoca la classe v2 versionada |
| B06 | `codi-drive/web-actual/js1619773569/mostrarConfirmacioInscripcioTastetAutomatic.min.js:135-155` | Token del fragment reapareix a query string de la petició AJAX POST |

**Context:** #8, #9, #10 i #285 fusionades, la darrera amb fitxa, UML i traçabilitat. El codi de `codi-drive` és còpia de contrast, no prova del desplegament real.

## 2. Canvi executable creat

S'afegeix `Uc108Validation::validarContractePost(array $request)` a `web/Uc108Validation.php`. És una funció pura que retorna codis d'error estables; valida camps obligatoris, correu i confirmació, tipus de document NIF/NIE/Altres i document segons tipus. No accedeix a BD, no envia correus, no dedueix la identitat de `mailing`, no activa el campus, no resol la unicitat ni admet GET per si mateixa. La ruta i el codi de tastet s'han de resoldre a BD al handler; el camp `url` només es comprova com a no buit.

El test `web/tests/uc108_validation_test.php` s'amplia de 10 a **20 assercions**; manté les 10 originals i comprova POST vàlid, camps absents, email erroni/diferent, NIF incorrecte, passaport alternatiu i camp de tipus array.

### Fonts de codi, identitat i prova

| Fitxer | SHA blob de main anterior | SHA blob del candidat provat |
|---|---|---|
| `web/Uc108Validation.php` | `cae231363a864650006cea59c40467ddd74269e4` | `bc2498fedd8b64c8707b3333ac4c285fb61e7487` |
| `web/tests/uc108_validation_test.php` | `69415bcb2efa28fe535a84fa2a664522a028991f` | `b6d196c6ab2da335d81ab6d31a427e61e4fd4738` |

Prova local executada amb els bytes que corresponen als dos blobs remots de la branca:

```bash
php -l web/Uc108Validation.php
php -l web/tests/uc108_validation_test.php
php web/tests/uc108_validation_test.php
```

**Resultat:** 2/2 lints sense errors; **20/20 assercions correctes**. No s'han executat tests HTTP, SQL, concurrència, SMTP, Moodle o CI del repositori. Cap prova de producció.

## 3. Diagrama puntual del tall i límit d'integració

```mermaid
sequenceDiagram
  participant JS as P-TAS-03 JS actual
  participant H as AJAX legacy actual
  participant V as Uc108Validation (web nova)
  participant DB as MySQL legacy
  JS->>H: POST actual sense email_conf/tipus_doc (B02)
  Note over H,V: El handler NO invoca validarContractePost
  H->>DB: SELECT + INSERT no atòmic (B04)
  Note over H,DB: B01/B03 continuen impedint activar aquest camí
```

**Objectiu posterior, no implementat:** JS envia tots els camps → handler sanititza i valida amb `validarContractePost` → comprova slug/curs al servidor → transacció i idempotència per persona+tastet → outbox → resposta única → confirmació POST token verificat.

## 4. Acceptació pendent abans de connectar aquesta funció

- Corregir `$input/$esPost`, el JS i l'ús efectiu del validador de forma coherent, després de comparar amb les PR concurrents.
- Corregir syntax/control de B03, tipus del bind, connexió BD i errors abans de qualsevol migració de l'endpoint; provar `php -l` del handler real.
- Contracte autoritatiu d'identificació de tastet, transacció/índexs, retry/idempotència i sortides HTTP/JSON.
- Token v2 coherent en emissió, verificació, transport i TTL amb DEC-108-01; acceptació històrica explícita.
- Mailing obligatori amb baixa i supressió de UC-125 sense reactivació per retry. Decidir A→baixa→B; mantenir DEC-108-06 oberta.
- Proves d'entorn HTTP, MySQL, SMTP, Moodle i procediments de secretaria 24–48 h i set dies exactes d'activació.
- Evidència CI per SHA concret; no confondre prova unitària local amb deploy.

## 5. Reorganització i convivència

**Modificats:** `web/Uc108Validation.php`, el seu test, UML, matriu i control UC-108; **nou:** aquest document. **Intactes:** `original/`, `codi-drive/`, `sif/`, `intranet/`, `intranet-alumne/`, `intranet-tutor/`, `documentacio-pendent-validacio/`. Cap component compartit traslladat o duplicat. La nova funció continua **desconnectada** dels fluxos productius. Per tant, unitat **PROVADA** però UC completa **PENDENT/NO VERIFICADA/NO DESPLEGADA**.

## 6. CI detectat al SHA d'aquest tall

La PR #291 dispara `UC-111 integration verification`, run [37876953038](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37876953038): **failure**. El job `uc111-tests` reporta `steps=[]`, i la descàrrega de logs ha retornat `BlobNotFound (404)`. No hi ha evidència que s'hagi arribat a executar codi UC-108; tampoc és un CI verd. Queda com a **CI NO VERIFICAT / incident de runner pendent d'investigar**, diferenciat de les 20/20 proves locals.
