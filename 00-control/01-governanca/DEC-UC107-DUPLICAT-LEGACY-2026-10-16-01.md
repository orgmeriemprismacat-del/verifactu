# DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01 · Regla existent de matrícula duplicada

> **REVALIDACIÓ TÈCNICA POSTMERGE 17/10/2026, SENSE NOVA DECISIÓ:** **SUPERADA PER #1008** (merge `1253b53091fbee6b62f107f80cffe83199d0d39b`) la fotografia històrica d'aquest document que diu que els escriptors encara no invoquen el mutex. Els escriptors CURS/USOC/TALLER/PACK/GRUP són a `main`; els reforços del rebut, ID_INSC, IDPAG i ACK batch ja s'han integrat per [#1056](https://github.com/orgmeriemprismacat-del/verifactu/pull/1056), merge `703b89f3e9ff881301d9ca200a4fca9b5d018b78`. Es manté intacte el **predicat ratificat DNI/CURS/ANY/MES amb `INSC CURS IN ('0','1')`**, sense deduplicar per IDPAG/correu ni equiparar V2 a un pagament. Les migracions i proves d'entorn/finals continuen pendents. Les altes d'altres UCs, com canvi de curs i REGAL/AMICS, mantenen els seus fronts.


**Estat de la decisió:** ACORDADA / RATIFICACIÓ DE COMPORTAMENT HISTÒRIC (16/10/2026).  
**Origen:** consulta ja implementada al codi original de la WEB i confirmació expressa de la responsable del projecte (16/10/2026): el mateix document, curs, any i edició, amb matrícula vigent, és un duplicat. Aquesta decisió **no introdueix una política nova** ni requereix tornar-la a aprovar.  
**Aplicació a `main` (revalidació posterior):** el document, el precheck revisat, el classificador i el mutex han estat **integrats a `main` per la PR #937**, merge `3f0a7c7daca4612bd8aa94e808e7a4540bd28287` (16/10/2026). **El mutex encara NO està connectat** als escriptors de `enviarInscripcio.php` i `enviarInscripcioAfiliat.php`; per tant, la unicitat transaccional no està implementada ni desplegada.

## Regla de negoci exacta i base de codi

Una nova petició és una **matrícula duplicada** si la WEB ja té alguna fila `inscripcions` que compleix simultàniament:

```sql
SELECT 1
FROM inscripcions
WHERE DNI = :dni
  AND CURS = :curs
  AND ANY = :any
  AND MES = :mes
  AND (`INSC CURS` = '0' OR `INSC CURS` = '1')
LIMIT 1;
```

Aquesta equivalència, amb les conversions que utilitza realment el llegat i el collation de WEB, és **el contracte funcional que s'ha de conservar**. La transició a un servei concurrent no pot substituir-la per correu, `IDPAG`, `DS_ORDER` o una correspondència només de curs sense edició.

**Exemples i límits de la regla vigent:**

- Mateix `DNI/CURS/ANY/MES` amb `INSC CURS=0` o `1`: **DUPLICAT**, impedir nova inscripció, nova IDPAG i efectes econòmics addicionals per simple reintent.
- La matrícula `0/1` pot tenir pagament pendent. **No** caduca automàticament pel pas del temps ni per una intenció Redsys caducada (coherent amb DEC-UC106-2026-10-16-01).
- Una altra edició (`ANY` o `MES` diferent) o document diferent: **no és duplicat segons aquest predicat**. Això no eximeix altres validacions acadèmiques o fiscals.
- Una fila que no tingui `INSC CURS` en `0/1`, incloent baixes històriques `D` o `M`, **no activa per si sola aquest detector**. No es crea una regla nova de reingrés ni es dispensa de requisits externs; es respecta la selecció històrica.
- Mateix correu per dues persones, diferents pagadors o persones legítimes amb un `IDPAG` compartit de PACK/GRUP: **no** és prova de duplicitat de matrícula.
- Detectar una coincidència és una **decisió acadèmica de no duplicar l'alta**, no una autorització per modificar, anul·lar o duplicar cobraments, factures o registres AEAT.

**Matís verificat:** el precheck original **compara el valor `DNI` registrat**; no executa, per si mateix, una comprovació documental o de titularitat autenticada. Les autoritzacions d'entrada i consulta pública són un control de seguretat independent, no una excusa per considerar pendent la regla de duplicitat.

## Fonts i SHA

- `original/web/ajax/inscripcioDuplicada.php` — blob `1fc459fbbf84cafddfe81165a1bd26c3f5256dc2`; consulta GET amb aquest predicat, preexistent a la modernització.
- `codi-drive/web-actual/ajax/inscripcioDuplicada.php` — blob `b023109f45ee7306273371e72f4312716e768fbd`, idèntic al `web/ajax/inscripcioDuplicada.php` de `main@c3480e175eb1b1015c6df021c577022576521187`.
- `documentacio-pendent-validacio/06-fitxes-funcionals/uc-107.md` i UML històric — **fitxes anteriors amb pregunta [PENDENT] SUPERADA PER aquesta ratificació del predicat**, conservades sense reescriptura. No inferir que tota la implementació històrica està verificada.
- Codi parcial de `web/inc/Uc107EnrollmentMutex.php` i `web/inc/Uc107MysqliEnrollmentMutexStore.php` en PR #937: consulta `0/1` preparada, però no connectada als POST.
- `web/ajax/enviarInscripcio.php` i `enviarInscripcioAfiliat.php` ja incorporen les distincions USOC de la PR #900 fusionada, però **continuen sense invocar el mutex UC-107**. La consulta AJAX de la UI no substitueix el control de concurrència dins del servidor.

## Implementació i recuperació (sense decisions noves)

1. Adoptar el **mateix** predicat `0/1` sota bloqueig compartit en els escriptors que creen matrícules del mateix domini, abans de qualsevol efecte no idempotent.
2. Si hi ha duplicat, no crear una segona matrícula, IDPAG, correu contradictori, pagament ni factura. La reutilització del resultat/URL d'una alta ja existent requereix comprovar-ne la titularitat; en cas contrari, resposta neutra de conflicte.
3. Si no hi ha coincidència, el detector permet continuar **subjecte a les altres validacions** del cas d'ús; no és una autorització autònoma de cobrament/factura.
4. En error de DB, d'alliberament de lock o de commit incert, no repetir una alta cega; conciliar el resultat existent i preservar moviments bancaris/fiscals immutables.

**Alternatives descartades per al criteri de duplicat:** redefinir-lo amb correu/IDPAG/DS_ORDER; considerar impagament com a caducitat automàtica; imposar `UNIQUE(IDPAG)` (grups/pack legítims) o `UNIQUE(DNI,CURS,ANY,MES)` sense filtrar estats vigents.

## Estat de lliurament i proves diferides

- **DECISIÓ:** ratificada i integrada a `main` per PR #937 (merge `3f0a7c7daca4612bd8aa94e808e7a4540bd28287`); la nota «encara no integrada» dels talls previs queda **SUPERADA PER** aquesta verificació.
- **IMPLEMENTAT a `main`:** predicat de la consulta AJAX original, però no verificació atòmica a tots els escriptors.
- **IMPLEMENTAT A `main` com a components aïllats:** precheck revisat, classificador i mutex de #937; **NO IMPLEMENTAT** el seu wiring als escriptors ni el recorregut E2E.
- **PROVES:** els resultats locals ja obtinguts conserven valor històric. **Les proves pendents d'entorn, concurrència, E2E, SMTP, Redsys, AEAT i privacitat es programen per al FINAL DEL DESENVOLUPAMENT, sense executar-les ara.**
- **Referència de proves a fer:** `documentacio/05-proves-i-evidencies/UC-107/PROVES-DIFERIDES-FINAL-DESENVOLUPAMENT.md`. El fet que estiguin ajornades no elimina els requisits d'implementació encara pendents.

**Traçabilitat:** UC-107 / PR #937 **ja fusionada**; PR #900 **ja fusionada** però sense guard UC-107 als escriptors; UC-106/#933, titularitat del precheck amb #957; UC-115 pausada. **Fusió de codi no equival a desplegament ni a test funcional**: proves d'entorn diferides, sense migració, execució sobre BD real ni activació de flags per aquesta ratificació.


### Continuació executable UC107 — 16/10/2026, candidats no integrats

El lot #990 (`fa5d8405af804b47b7f77efa827666231a6a28ce`) afegeix rebut privat vinculat a una capacitat de navegador, POST dels writers, replay sense repetir alta/IDPAG/SMTP i retirada del precheck anònim amb 410. Conserva el journal UC106 i totes les comprovacions SMTP del commit concurrent e71f09b574ba5ba11803bb2d1c9baf7eed9e3707; són responsabilitats diferents: traça operativa i rebut idempotent recuperable.

Els deltes compartits s'han aplicat als fronts propietaris: #954 (`340a7b4b4a167e2fa7e24ac84ed89085c4eff81d`) per PACK/GRUP, #957 (`720256a4b805d1f6c1547b44838570e31968a998`) per al client CURS i #967 (`997f310279eb5b8d46a1d7b17ff583def5ab70c1`) per al manifest. Cap còpia competidora d'aquests fitxers a #990. Dossier vigent de la candidata: [08 · replay privat i escriptors compartits](https://github.com/orgmeriemprismacat-del/verifactu/blob/fa5d8405af804b47b7f77efa827666231a6a28ce/documentacio/04-casos-us/UC-107/08-replay-privat-i-escriptors-compartits-2026-10-16.md).

Regla de negoci **ja acordada**, sense nova decisió pendent de clau/estats. Implementació només EN BRANQUES; main continua sent el seu propi estat. Les dues migracions de traça/rebut són **preparades, no aplicades**. 22 PHP i quatre JavaScript amb sintaxi comprovada; models i proves funcionals UC107 **NO EXECUTATS**, ajornats al final. REGAL/AMICS continuen aparcats. Ni aquesta documentació ni els commits acrediten tancament global, integració, hosting, proves físiques, merge o desplegament.


### Tall final de la continuació UC107 — SUPERADA PARCIALMENT PER aquest estat

Main reconsultat `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`, sense canvis des del tall anterior.
Codi #990 `948475e2c53193938b207dc54d0fa2a4dfeb2087`; PACK/GRUP a #954 `eaa257cded13e621769ad017926ae97ce19ad886`; client CURS a #957 `720256a4b805d1f6c1547b44838570e31968a998`; manifest #967 `ae173a27d48cfe1950259f101a020a89033cb85a` (conservat també el seu test de staged dependencies concurrent).

Els cinc writers vigents disposen de locks acadèmics comuns. Els tres individuals tenen replay privat de comprovant; PACK/GRUP conserven el seu replay i afegeixen rebuts durables per component abans d'SMTP, sense tokens alternatius de producte. La consulta anònima queda 410; POST, versions de caché i mòdul WebCrypto/sessionStorage connectats. El journal UC106, els seus errors SMTP, migració i recuperació CLI es conserven; el rebut de capacitat és una responsabilitat separada.

**PASS executat: sintaxi 26 PHP + 4 JS**, parseig/paths JSON i invariants estàtiques. Els models individuals/de lot i el paquet funcional UC107 **NO s'han executat**, ajornats al final. Cinc workflows del head 948475e2c531 fallen amb cinc jobs steps=[]; cap execució de proves acreditada. Dues migracions preparades, NO aplicades. REGAL/AMICS aparcats, criteri fiscal/preu TALLER i validació física no certificats. No merge, deploy, FTP, DDL o flags.

[Implementació, procedència i límits revalidats](https://github.com/orgmeriemprismacat-del/verifactu/blob/948475e2c53193938b207dc54d0fa2a4dfeb2087/documentacio/04-casos-us/UC-107/08-replay-privat-i-escriptors-compartits-2026-10-16.md). No presentar l'UC global com acabada per haver completat aquest lot candidat.
