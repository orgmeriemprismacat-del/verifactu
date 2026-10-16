# UC-020a · prova offline del preview CJ → Alumne PrisMa · 16/10/2026

**Estat:** EXECUTADA en PHP CLI sintètic; **IMPLEMENTADA NOMÉS EN BRANCA APILADA**. No equival a validació MySQL/HTTP/navegador/servei SOAP real, no autoritza merge, deploy, DDL ni flags.

## Base i traçabilitat
- GitHub: `orgmeriemprismacat-del/verifactu`.
- `main` revisat al començament del lot: `cbcb547c31967f43592a79a1cb36bfa18f8e5565`. No s'ha assumit que aquesta branca sigui `main` ni cap versió desplegada.
- Base exacta d'aquesta branca: PR [#974](https://github.com/orgmeriemprismacat-del/verifactu/pull/974), HEAD `423019b22f148b08739bfb3d555513f582410111`, que s'apila a [#963](https://github.com/orgmeriemprismacat-del/verifactu/pull/963), HEAD `ca179c0d8b96e835677a244196a9e8fadee17728`. El treball d'implementació CJ/AP de #963 **no es reescriu**.
- Governança: `AGENTS.md`, registre/protocol de decisions, `DEC-UC020-FALLBACK-2026-10-16-01` existent a #963, i dossier UC-020a de #974. Cap decisió funcional nova ni aprovació fiscal inferida.
- Fitxer nou: `web/tests/uc020a_preview_carnet_jove_offline_test.php`, Git blob **`7e79df9377f34606a4a8c8d143b5c22deb99c98a`**.
- Fonts executables copiades a un arbre temporal durant la prova: `web/ajax/calcularPreu.php` (**`8ea0cd55b2b3825ec86cc9bbd5566ceab89328f6`**), `web/inc/buscarAlumneCarnetJove.php` (**`f74ba2472511d310da9dde061210f9b687c7d2b1`**), `web/inc/buscarAlumnePrisMa.php` (**`6ee42e205412a3cc925f22a262ab527cf2558749`**) i `web/inc/buscarAlumneJornada.php` (**`2ee29171f4732864d910081f929bdaffd2bb2efc`**).
- Comparació codi-drive/original i classificació de fitxers: dossier de #974. Aquesta PR **només afegeix prova i evidència**, no altera el codi canònic, `codi-drive/` ni `original/` i no promociona el SOAP nuHTTP/credencials antigues.

## Execució i cobertura

```bash
php -n -l web/tests/uc020a_preview_carnet_jove_offline_test.php
php -n web/tests/uc020a_preview_carnet_jove_offline_test.php
```

**PASS: lint i 28/28 asserts de preview.** Execució local aïllada en PHP **8.4.24** sobre els quatre fitxers reals de la branca #974/#963, comprovats amb `git hash-object`; el blob del test local coincideix byte-a-byte amb el publicat a GitHub. La prova copia aquests fitxers en una carpeta temporal i hi substitueix **només** la connexió a BD, `Numero`, missatges i `SoapClient` per dobles sintètics. El codi real del preview, de l'adaptador i de la cerca d'Alumne PrisMa s'executa sense connexions externes.

Casos verificats: CJ concedit → TIPUS 2/import de catàleg; CJ denegat → consulta AP i TIPUS 1 si té dret; CJ i AP denegats → marcador de tarifa ordinària; retorns SOAP booleans explícits objecte/array; retorns buits, nuls i formats desconeguts → 503 sense consultar AP ni oferir descompte; fallada SOAP simulada → 503; `WEB_CARNET_JOVE_ENABLED=0` → 503 sense xarxa; CJ no seleccionat → AP vàlid sense SOAP.

**Revisió estàtica:** el test no fa requèria a bases de dades reals, ni HTTP, SMTP, `IDPAG`, TPV ni SIF. Només utilitza document `00000000T` i credencials fictícies; elimina la carpeta temporal a `finally`. No deixa dades reals ni artefactes dins el repositori.

## Fronteres i dependències

- [#1000](https://github.com/orgmeriemprismacat-del/verifactu/pull/1000) és propietària del **gate del POST amb pricing OFF** i està apilada sobre [#990](https://github.com/orgmeriemprismacat-del/verifactu/pull/990), responsable dels writers/mutex/replay/journal. **Ni el POST ni el mutex queden acreditats per aquest test de preview**.
- [#957](https://github.com/orgmeriemprismacat-del/verifactu/pull/957) edita el JS compartit del preview promocional i manté la privadesa; #963 l'ha de reconciliar abans de merge. #950 conté controls documentals compartits. Aquesta PR no edita ni substitueix cap d'aquests fitxers.
- La decisió de denegació CJ definitiva → AP → ordinària existeix a #963, **no a main** fins a integració autoritzada. El test no constitueix una nova decisió ni marca com a SUPERADA una regla de main abans del merge. El diagnòstic històric «no hi havia prova directa del preview» queda **SUPERAT PER aquesta evidència únicament dins la branca**.
- **NO EXECUTAT / DIFERIT:** pricing OFF + POST real, PHP/JS navegador, MySQL 8 i transaccions, concurrència/journal UC107, SOAP del proveïdor, dades/tarifes efectives, privadesa i transport del document, SMTP, Redsys, PAY/SIF i E2E. Cap test real que exigeixi intervenció de la responsable s'ha forçat.

**Criteri:** aquest lot tanca el buit de prova sintètica del preview però **no declara UC-020a completada, integrada, verificada d'entorn o desplegada**. Cal executar l'ordre de dependències #990 → #1000, reconciliar #957/#963 i integrar #974 + aquesta regressió, sempre amb autorització de merge.


## Troballa P0 de la mateixa UC fora del lot executable — POST `tipusDescompte` malformat

**Front propietari:** [#1000](https://github.com/orgmeriemprismacat-del/verifactu/pull/1000), apilada sobre #990. Vegeu el [comentari amb defecte i prova requerida](https://github.com/orgmeriemprismacat-del/verifactu/pull/1000#issuecomment-6216603206). **No es modifica cap dels seus fitxers competidors aquí.**

Sobre #1000@1170147cce2b03f10428d81005f46a9a11ba007a: `web/ajax/enviarInscripcio.php` llegeix `tipusDescompte` mitjançant `Numero::obtenirNumero()`, que conserva el valor rebut, i passa aquest valor a `CourseRegistrationDevActivation::mustValidateSubmittedDiscount()`. Amb pricing OFF, `"2spoof"` no activa la validació CJ (el test pur de #1000 fins i tot espera `false`). Més tard el mateix valor arriba a `$tipusDesc` i a un `bind_param` de tipus **`d`** per a `TIPUS_DESC`.

**Reproducció PHP 8.4.24 sense dades:** `"2spoof" == 2` dóna `false`, mentre que `(float) "2spoof"` dóna `2.0`. Això és un **risc potencial** de persistència d'un tipus CJ sense que s'hagi validat l'elegibilitat; **el comportament real de mysqli/HTTP/MySQL no s'ha executat ni es presenta com a explotació acreditada**. El cas és diferent del preview sintètic 28/28 d'aquesta PR.

**Correcció delegada a #1000:** validar fail-closed el valor **cru** de `$_POST['tipusDescompte']` com a enter decimal canònic i tipus admès abans de decidir el guard o la branca legacy, mantenint el mutex/journal i la revalidació SOAP. Proves negatives amb pricing OFF: `"2spoof"`, `"02"`, `"2e0"`, `"2.00"`, whitespace, array, `checkCarnet=0` i import CJ manipulat → rebuig **abans d'IDPAG/SMTP/INSERT**; cas `"2"` vàlid → només després d'eligibilitat/preu servidor. **PENDENT de codi al front #1000; NO-GO per a UC-020a completa.**


## CI del HEAD `967601fef94c87e3968f1201cb47a3095ffdcd53`

Els runs GitHub Actions [PAY domain boundary #38908717461](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38908717461), [Staged web and intranet route checks #38908717629](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38908717629) i [Developed channels checks #38908718263](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38908718263) consten amb `conclusion=failure`, però els tres jobs revisats informen `runner_id=0` i **`steps=[]`**. Això acredita **NO EXECUTAT** per CI (cap pas de prova iniciat), no una regressió PHP fallida ni un PASS CI. Es conserva l'evidència local executada 28/28 i lint sobre els mateixos blobs; no es rellancen aquests workflows.


## Superació parcial de P0 a la candidata
La troballa històrica sobre el valor `tipusDescompte=2spoof` queda **SUPERADA EN LA PR #1000@cecd13893771347a7ff16542542b835bb590e7c0** i ara seleccionada en la candidata d'integració: el POST aplica un parser canònic al valor cru abans de WEB/lock/IDPAG/SMTP/INSERT. Blob helper `b6bbf16a1ce5d921c58cdf433c81a049235629ed`, test `0b42bed06ef12f53b31c4f860f873d286c4d108e`, PHP 8.4.24 **48/48 PASS**, 2 lints. No s'ha provat el mateix cas amb mysqli/HTTP, ni integrat a main.


## Regressió del contracte mysqli_stmt — 16/10/2026
**FAIL reproduït sobre el codi anterior:** el preview cridava `num_rows()`, inexistent en `mysqli_stmt` natiu, als fitxers calcularPreu/CJ→AP/Jornada. El doble inicial que exposava indegudament un mètode amagava l'error; quan el test es va adaptar a la **propietat** `num_rows`, l'execució va fallar exactament a `calcularPreu.php:46`. **SUPERADA PER** la candidata d'integració: tres substitucions locals `->num_rows()` → `->num_rows`, sense modificar les consultes ni l'estratègia fiscal. Test real-file ampliat a **31/31 PASS** i `php -n -l` dels quatre fitxers **4/4 PASS**; proves MySQL/HTTP/host NO EXECUTADES. Evidència de l'error anterior preservada en aquest apartat.
