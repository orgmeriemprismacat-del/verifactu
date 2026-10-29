# UC-087/36 · Recuperació vinculada i lectures completes

> **Estat posterior parcialment SUPERAT PER [dossier37](37-confirmacions-valides-i-replays-complets-2026-10-26.md): ACK del navegador, replays de producte i contractes comercials/GRUP detallats. Els resultats d'aquest tall es conserven com a fotografia.**

26/10/2026. Continuació de la mateixa [PR #1307](https://github.com/orgmeriemprismacat-del/verifactu/pull/1307).
Baseline 132fefadecbf20a77ed9f2087e1e6f9cce2b7dd8; main c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45, reconsultats sense canvis.
Tall de codi 70a398cbbade12cc1be94374d6421bb6be5a6e3f. Cap nova decisió funcional ni fiscal.

Continuen vigents DEC-UC087-SENSE-REVISIO-DOCUMENTAL-2026-10-24-01, DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01, DEC-UC107-CONFIRMATION-V2-2026-10-16-02 i DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02.
La captura segueix sense revisió manual ordinària d'autenticitat; no es creen identitats, còpies obligatòries, cues de Secretaria o classificacions fiscals noves.

## Rectificació de l'informe anterior

La qualificació de num_rows() com a mètode invàlid era incorrecta. mysqli_stmt exposa **tant la propietat num_rows com el mètode num_rows()**, àlies de mysqli_stmt_num_rows.
S'ha contrastat amb la [font oficial PHP 8.3.13 fixada a dd8481e093498fd2e54d9009574ae58962c9332b](https://github.com/php/php-src/blob/dd8481e093498fd2e54d9009574ae58962c9332b/ext/mysqli/mysqli.stub.php), declaracions 1176/1295; SHA-256 10c4f0f20d0a4fc55e532524abd1d586943be3c58db9720999a81e61da21ede8.

El canvi anterior a propietat és una variació de sintaxi, **no un defecte funcional resolt**. Es conserva la correcció real del doble tancament de l'historial.
El test accepta ara explícitament ambdues formes i rebutja l'absència del predicat de recompte.
[Rectificació i evidència](../../05-proves-i-evidencies/UC-087/2026-10-26-mysqli-api-correction.json).
Els resultats històrics 716 incloïen aquell gate incorrecte i no s'utilitzen com a prova que el mètode fallava; la suite rectificada passa 717.

## Defectes reals corregits

| Defecte acreditat per font/model | Implementació en branca |
| --- | --- |
| El lookup de col·lisions tipades tractava fetch=false/errno=0 com EOF; abans de la primera fila podia semblar que no existia matrícula | Només true incorpora fila; s'exigeix EOF null i errno=0 abans de tornar absència o coincidència |
| El preflight podia acceptar les tres metadades compatibles encara que la lectura acabés amb false/errno=0 | Finalització completa comprovada abans d'acceptar el layout. Mateixa connexió WEB i SQL de metadades |
| La consulta administrativa podia presentar una llista parcial com a resultat vàlid | Els tres SELECT comproven bind/execute/store; es llegeixen com a màxim 21/51 files, incloent sentinella i EOF, amb recompte exacte i errno=0. Una fallada retorna 503 sense llista parcial |
| El lector V2 llegia ID original→IDPAG i el constructor tornava a seleccionar per IDPAG en una altra connexió | L'ID autenticat es passa també al constructor i es vincula a AND ID=?; una reassignació d'IDPAG no pot seleccionar una altra matrícula |
| TALLER no excloïa altres matrícules històriques del mateix IDPAG i podia resoldre un producte diferent | Exigeix TIPUS_INSC=T i absència de qualsevol germà del mateix IDPAG, independentment de l'estat. CURS conserva el seu predicat noT i unicitat existents |
| Els nous errors controlats haurien arribat al renderer legacy que envia correu de suport | Després de netejar la connexió, dos codis exactes per circuit retornen un 503 fix sense identificadors abans de missatgeError |

Els renderers CURS/USOC i TALLER mantenen el caller d'un argument de la ruta de pagament; l'ID esperat és opcional per compatibilitat i obligatòriament passat pels dos lectors V2.
Els mateixos tokens, scopes COURSE/TALLER, claus, rebuts, locks, IDPAG, pagaments i snapshots es conserven.
Els estats 0/1/M de presentació històrica no s'han redefinit. Els mètodes de presentació/pagament després dels constructors són byte-idèntics al baseline.
No s'activa el checkout TALLER aparcat a issue 779.

**Límit SMTP:** només les noves denegacions controlades eviten el renderer legacy. Les altres excepcions, incloses possibles excepcions estrictes del driver mysqli, mantenen el fallback anterior. No s'afirma haver eliminat tot l'SMTP d'error del sistema.

## Fitxers i commits

| Commit exacte | Canvi |
| --- | --- |
| 0c33e95d0d01760db3eecb8efb1bff8403b83e97 | Rectificació de l'API mysqli i del test |
| 046b03be5acd69208c476dae7198f20b7da6b5ef | Finalització dels reads d'esquema i col·lisions |
| fc4e812479c874f7e0e10bfa45eb6f62ff19195f | Consulta administrativa completa |
| 70a398cbbade12cc1be94374d6421bb6be5a6e3f | Recuperació V2 lligada a la matrícula original |

Producció: dos helpers WEB, UC116DiscountSummaryReader, PagamentCursAutomatic/PagamentTallerAutomatic i els dos endpoints de confirmació V2.
Tres fixtures PHP noves preparades, tres gates CJS nous i gates existents actualitzats.
[Manifest amb totes les rutes, blobs i contraparts](../../05-proves-i-evidencies/UC-087/2026-10-26-recovery-read-manifest.json).

## Verificació executada

[Evidència conjunta: vuit suites i 41 fonts exactes](../../05-proves-i-evidencies/UC-087/2026-10-26-recovery-read-aggregate-v8.json).

| Execució real | Resultat | Què acredita |
| --- | --- | --- |
| Fetch complet | 26 | Fonts PHP, vuit mutacions rebutjades i model de true/null/false; no driver |
| Consulta administrativa | 21 + 6 mutacions rebutjades | Fonts, guard i predicats preservats; gate existent 36 PASS |
| Vinculació de recuperació | 78 | Fonts i model explícit de selecció, no motor SQL |
| Gate existent dels lectors V2 | 20/20 | Cablejat token/ID/constructor |
| Events/fallades de captura | 717/717 | Funcions JS reals amb dobles en memòria; API mysqli corregida en el gate de font |
| Col·lisions/esquema existent | 34/34 | Font i ordre abans dels efectes |
| Manifest estricte | 9 fonts / 3 includes | Dependències presents; no paquet construït |
| Revisió independent | 32 | Fonts, permisos, paginació, presentació i gates conservats |

El model dels blobs exactes del baseline seleccionava ID 22 en tres contraexemples sintètics: reassignació d'IDPAG a CURS i TALLER, i TALLER original inactiu amb una altra matrícula activa. Ara aquests casos no seleccionen cap fila.
Això **no és una demostració executada en MySQL ni una exposició real de dades**.
El model de fetch reprodueix tres acceptacions indegudes de false/errno=0 i les rebutja després del canvi.

Durant la revisió s'ha corregit també l'arrencada d'un fixture PHP: les classes simulades es declaren dins un else perquè class_exists no les detecti anticipadament.
És una reparació de la prova preparada; no se n'ha executat el runtime.

Evidències detallades:
- [Lectures completes](../../05-proves-i-evidencies/UC-087/2026-10-26-read-completion-v8.json).
- [Consulta administrativa](../../05-proves-i-evidencies/UC-087/2026-10-26-admin-read-completion-static.json).
- [Vinculació i contraexemples](../../05-proves-i-evidencies/UC-087/2026-10-26-confirmation-binding-v8.json).
- [Revisió independent](../../05-proves-i-evidencies/UC-087/2026-10-26-recovery-independent-static.json).

**NO EXECUTAT:** PHP/Node CLI, lints natius, les tres fixtures PHP, MySQL/SQL/concurrència, HTTP/navegador, SMTP, Redsys/AEAT/PDF, builder/paquet, hosting, DDL, FTP, merge a main o desplegament.
El fetch modelat i els tripwires de font no substitueixen PHP/MySQL. La CI no es tracta com a prova funcional.
Continua l'ajornament exprés de les proves natives i d'entorn; l'autorització d'altres fronts no s'hi aplica.

## Propietaris i pendents

#1006@216f17599a2671ea12de5660270723475bafe95d, #856@724f0f3c309756a14766cc084fdffc1be5190ce6,
#1096@bb888f1ad602427516e4ec8df9f362eab66903e2 i #976@cc78ab8038091a57aabd55bfd0ee62a2570aa3f6 continuen OPEN/DRAFT amb els mateixos SHA.
S'han consultat els diffs i les llistes actuals de fitxers: no s'han duplicat els stagers ni els protocols fiscals dels owners.
UC116/20 acredita que la font antiga #1114 ja havia estat consumida selectivament per #1117; #1122 també està fusionada. No s'ha restaurat aquell front ni cap monòlit administratiu.

Es mantenen els pendents reals del [dossier 35](35-contracte-document-academic-sif-i-owners-2026-10-26.md):
- Capacitat del participant acadèmic SIF encara VARCHAR(20), propietat CURS/USOC/AP.
- UC106 per identitat Moodle, documents no representables i col·lisions de dígits.
- #1314 OPEN, sense decisió nova, per mateix número/tipus/país diferents; bloqueig preventiu conservat.
- Confirmació fiscal PACK/GRUP #1006/#856 i metadades acadèmiques del lector UC130.
- Protocol servidor del justificant específic UC111, escriptures administratives UC006/Intranet i elegibilitat històrica per número als owners UC020/117.
- IDOtro OFF, PENDENT VALIDACIÓ FISCAL. REGAL/BESCANVI/AMICS aparcats; UC108 separat.

La revisió acotada de preus, promocions i comunicacions no ha confirmat un altre truncament o embedding insegur independent fora dels pendents coneguts. No equival a certificar totes les consultes dinàmiques o entorns.

## Estat

| Dimensió | Resultat |
| --- | --- |
| Documentat | Sí |
| Implementat en branca #1307 | Sí |
| Integrat a main | No per al delta UC087 |
| Provat | Només fonts, models explícits i JS V8 aïllat |
| Verificat en entorn / desplegat | No / No |

Abans de desplegar: executar els runners natius autoritzats i els casos sintètics MySQL, incloent reassignació concurrent entre connexions, cardinalitat, historial i fetch errors.
Després de publicació/migració autoritzades: contrastar layouts/grants/indexos reals, còpies/caché, cookies i sessions WEB↔PAY, recuperació autèntica, SMTP controlat, fraccions i factures prèvies, i bloqueig fiscal abans de Redsys/AEAT.

PR #1307 **DRAFT i preparada per a revisió tècnica**, sense GO global ni autorització operativa. El commit documental posterior no anticipa el seu propi SHA.
