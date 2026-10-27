# UC-087/37 · Respostes de confirmació i replays PACK/GRUP

> **SUPERADA PARCIALMENT PER [dossier38](38-tres-pendents-pack-grup-capacitat-sif-2026-10-26.md):** corregits a la mateixa branca els tres defectes de codi de composició PACK, confirmació acadèmica GRUP i capacitat SIF. Es conserva aquesta fotografia històrica. Migracions, proves natives/entorn i fiscalitat propietària continuen pendents.

26/10/2026. Continuació sobre [PR #1307](https://github.com/orgmeriemprismacat-del/verifactu/pull/1307), mateixa branca.
Baseline 6378229427299112771f1141ef10ca1357e3a2ad; main inicial c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45.
Main ha avançat durant el torn a 33f16191f1d8006c94a742e011ddd04162a02a90. Codi propi 7a032a6c4a8cf56f367184a47d0ed5a39078af2d, reconciliat amb aquell main al merge 8dd7ed4869f67a6033b6308e3a613bad8a04dde6.

S'apliquen les decisions UC087 sense revisió manual d'autenticitat, UC107 de duplicats/V2 i UC106 d'identitat existents.
No es canvien la clau DNI/CURS/ANY/MES, els estats acadèmics, els hashos de petició, els protocols criptogràfics ni la fiscalitat.
Continua l'ajornament exprés de PHP/Node natius i proves d'entorn.

## Defectes corregits

| Defecte | Comportament implementat |
| --- | --- |
| PACK considerava qualsevol HTTP200 no buit sense el text error una confirmació, incloent 0/HTML, i eliminava REQUEST_ID | Només un envelope v2/base64url compatible activa el POST de confirmació i la neteja del request. Una resposta malformada conserva REQUEST_ID i desbloqueja la UI |
| PACK també eliminava REQUEST_ID en la branca de cos buit/error | Es conserva la capacitat original per recuperar un resultat que podria haver-se commitat |
| GRUP redirigia amb cos buit, 0 o HTML si no contenia error | Es comprova l'envelope base64 legacy abans de redirigir. Ruta i bytes del token es conserven |
| Els cinc circuits podien mostrar el cos d'una resposta malformada dins el modal HTML | Missatge local fix, sense reflectir la resposta i sense reenviament automàtic |
| El replay PACK podia acceptar un prefix de files vàlides després de fetch=false o EOF prematur | Bind/execute/store/result comprovats; només true incorpora files; EOF null, errno=0 i recompte total han de coincidir abans de continuar |
| La fallada de replay PACK arribava al renderer d'error legacy | Flag de lectura pendent cobreix l'operació: 503 segur, alliberament del request lock i tancament de connexió abans de sortir; sense nous claims/IDPAG/SMTP |
| GRUP podia interpretar fetch=false com absència de replay | Null només amb EOF buit, zero files i errno=0; token només amb una fila única vàlida i EOF complet |

L'error de lectura no prova que la compra no existeixi. Els missatges demanen conservar la pestanya i revisar-ne l'estat abans de tornar-la a enviar.
No s'afegeixen còpies del document, tasques de Secretaria o revisió d'autenticitat. La consulta a Secretaria dels missatges és per incidència administrativa, no per validar físicament DNI/passaport.

## Forma del transport i autoritat del servidor

Els helpers JavaScript validen només sintaxi/llargada de l'envelope existent:
- PACK: prefix v2., base64url sense padding, límit 2048 i forma IV16+MAC32+CBC16n.
- GRUP: base64 estàndard amb padding i forma legacy IV16+MAC32+CBC16n; mateixa ruta raw.

**Un envelope amb forma correcta no acredita MAC, identitat, caducitat, persistència o matrícula confirmada.** El consumidor autoritatiu continua verificant el token i el seu context.
No es desxifra al navegador ni es relaxa la frontera PAY/SIF. El productor GRUP no es converteix en gp2: aquest últim identifica una invitació de pagament diferent.

Cinc càrregues de caché actualitzades: pay-9-uc087-confirmation-ack als quatre formularis individuals i uc087-confirmation-ack-20261026 a GRUP.
Els GET/POST, destinacions, payloads crus i fingerprints existents es conserven.
Les funcions productores de RH1/payload/token de PACK i el hash de petició GRUP són byte-idèntics al baseline.

## Incorporació del nou main

La integració UC009/UC054 #1297 ha arribat a main mentre es tancava aquest torn. S'ha incorporat el SHA 33f16191f1d8006c94a742e011ddd04162a02a90 a la branca UC087 amb merge normal sense conflictes; no s'ha escrit a main.

[37 comprovacions de preservació](../../05-proves-i-evidencies/UC-087/2026-10-26-ack-replay-upstream-preservation-static.json): nou fonts requerides i cinc helpers acadèmics una sola vegada, sis declaracions SIF noves conservades, arrays sense col·lisions, 69 fitxers WEB propis byte-idèntics al tall 7a032, configuració de codi exacta del nou main i registres UC054/UC087 preservats. Cap flag/configuració efectiva modificats; IDOtro continua sense activar.

Dels 46 fitxers de les onze suites, 45 són idèntics; només ha canviat el manifest PAY. S'ha carregat el manifest nou i **s'han reexecutat les onze suites aïllades sobre el merge final, totes PASS**. Les proves i autoritzacions d'UC009/UC054 tenen el seu abast: no s'han atribuït a UC087 els seus PASS natius ni s'han executat aquí els seus serveis AEAT.

## Commits i fitxers

| Commit exacte | Lot |
| --- | --- |
| 4fc946756524220db3c1224c73bbdb158b774222 | Lectures completes del replay PACK/GRUP i fixture preparada |
| 7a032a6c4a8cf56f367184a47d0ed5a39078af2d | ACK, conservació de capacitats i versions dels bundles |
| 8dd7ed4869f67a6033b6308e3a613bad8a04dde6 | Main 33f incorporat a la branca UC087 |

Producció: DescompteGrup, enviarInscripcioPack, cinc bundles i cinc carregadors. Dos tests CJS nous, fixture PHP existent ampliada i tres expectatives de caché actualitzades.
[Manifest complet de rutes, blobs i contraparts](../../05-proves-i-evidencies/UC-087/2026-10-26-ack-replay-manifest.json).
El manifest separa els 18 fitxers del delta propi de la incorporació upstream. El commit documental posterior no anticipa el seu propi SHA.

## Verificació executada

[Onze suites sobre 46 fonts exactes](../../05-proves-i-evidencies/UC-087/2026-10-26-ack-replay-aggregate-v8.json).

| Execució real | Resultat | Límit |
| --- | --- | --- |
| Callbacks i helpers d'ACK exactes | 461/461 | V8 amb DOM/storage en memòria; cinc scripts només parsejats |
| Product replay | 32, incloses 9 mutacions rebutjades | Fonts PHP i model explícit de cursor; no PHP/SQL |
| Validadors individuals i GRUP | 184/184 i 28/28 | JS aïllat |
| Consultes/payload cru/USOC/ack auxiliar | 203/203 | Callbacks amb dobles |
| Events/fallades | 717/717 | JS i gate de font, amb API num_rows rectificada |
| Contracte TALLER i col·lisions | 54/54 i 34/34 | Fonts i JS aïllat |
| Regressió de replay històric | 27 + 11 mutacions | Fonts |
| Error d'esquema PACK | 16 + 8 mutacions | Fonts |
| Manifest estricte | 9 fonts / 3 includes | Sense construir paquet |
| Revisió independent de formes | 240 envelopes + 20 malformats | Helpers exactes amb dades sintètiques; no criptografia |
| Revisió independent de replay | 24 | Python textual, hashes i conservació dels productors |
| Revisió acotada de consentiment CURS | 14 | Fonts; cap defecte nou independent confirmat |

Vuit contraexemples s'han reproduït amb els callbacks exactes del baseline: 0/HTML/error PACK amb neteja indeguda, buit/0 GRUP amb redirecció i HTML reflectit als tres individuals.
Els models de cursor reprodueixen absència o prefix acceptats després de false/error/recompte incomplet i ara es rebutgen.
Cap resultat anterior és una execució nativa del servidor o una prova d'una exposició real de dades.

Evidències:
- [ACK i contraexemples](../../05-proves-i-evidencies/UC-087/2026-10-26-confirmation-acknowledgment-v8.json).
- [Replay i regressions](../../05-proves-i-evidencies/UC-087/2026-10-26-product-replay-completion-v8.json).
- [Formes, revisió independent](../../05-proves-i-evidencies/UC-087/2026-10-26-independent-ack-shape-v8.json).
- [Replay, revisió independent](../../05-proves-i-evidencies/UC-087/2026-10-26-independent-product-replay-static.json).
- [Consentiment CURS, revisió acotada](../../05-proves-i-evidencies/UC-087/2026-10-26-billing-consent-close-static.json).

**Preparat, NO executat:** fixture PHP ampliada amb fragments reals i mocks únics per al cursor/catch/finally; no carrega el mutador complet, SMTP ni SQL.
**NO EXECUTAT:** PHP/Node CLI, lints natius, MySQL/concurrència, HTTP/navegador, SMTP, Redsys/AEAT/PDF, builder/paquet, hosting, DDL, FTP, merge a main o desplegament. CI remota no és evidència funcional.
La distinció vàlida entre propietat num_rows i mètode num_rows() es conserva; no es reprèn el diagnòstic erroni anterior.

## Contractes propietaris que continuen sense implementar

[Inspecció fixada de les fonts i acceptació preparada](../../05-proves-i-evidencies/UC-087/2026-10-26-ack-replay-owner-contracts-static.json).

### Confirmació GRUP legacy i consumidor PACK

El productor DescompteGrup retorna la confirmació legacy base64 i la conserva a RETURN_TOKEN.
La ruta descompte-curs-grup/confirmacio carrega pagina_confirmacio_descompte_grup i el JS compartit mostrarConfirmacioPagamentGrupAutomatic.
Aquest fa GET a mostrar_pagina_confirmacio_pagament_grup_automatic, que llegeix uc015_pack_confirmation i utilitza PackConfirmationToken::decode.

**La forma d'ACK no repara aquesta discrepància.** Cal harmonitzar productor/consumidor i aïllar la identitat de producte al front UC015/UC016, sense seleccionar una cookie PACK aliena ni substituir silenciosament la confirmació per la invitació gp2.
És implementació pendent dels owners #1006/#856, no només verificació després del desplegament. No s'hi ha afegit un fallback criptogràfic.

### Composició comercial PACK incompleta

L'altre cursor de cursos, enviarInscripcioPack:367, continua amb while(fetch()) i només rebutja count(edicions)<2 a 381.
L'alta posterior itera aquell array a 794. Si el cursor seleccionat devia tenir tres cursos però falla després de dos, el mínim de dos no prova que s'hagi llegit tota la composició.
No és el lookup de replay corregit en aquest lot. Requereix guard de completitud del conjunt comercial autoritatiu abans de claims/IDPAG/SMTP al front UC015, preservant preus, filtres, quotes i regles vigents.

### Altres dependències mantingudes

- SIF encara desa el participant acadèmic en VARCHAR(20); [contracte 35](35-contracte-document-academic-sif-i-owners-2026-10-26.md), owners #1096/#976.
- UC106 per identitat Moodle, documents no representables i col·lisions de dígits; #1314 per mateix número amb tipus/país diferents.
- Fiscalitat PACK/GRUP, fraccions i receptor per cobrament dels owners; metadades acadèmiques UC130.
- UC111 servidor de justificants específics, escriptures administratives UC006/Intranet i elegibilitat històrica UC020/117.
- IDOtro OFF i PENDENT VALIDACIÓ FISCAL. REGAL/BESCANVI/AMICS aparcats, UC108 separat.

Heads propietaris reconsultats: #1006 216f17599a2671ea12de5660270723475bafe95d, #856 724f0f3c309756a14766cc084fdffc1be5190ce6,
#1096 bb888f1ad602427516e4ec8df9f362eab66903e2 i #976 cc78ab8038091a57aabd55bfd0ee62a2570aa3f6, OPEN/DRAFT sense canvis.
Cap nova decisió funcional aprovada en aquest torn ni importació dels seus stagers.

## Estat

DOCUMENTAT i IMPLEMENTAT EN BRANCA #1307. PROVAT només en fonts, models explícits i JS V8 aïllat.
UC087 NO INTEGRADA A MAIN, NO VERIFICADA EN ENTORN, NO DESPLEGADA. PR DRAFT preparada per a revisió tècnica del delta; no GO global.

Abans del desplegament: executar quan s'autoritzi els runners natius i casos MySQL sintètics de replay, cursor, locks i retorns; tancar els contractes d'implementació i decisions anteriors.
Després de migració/publicació autoritzades: comprovar layouts/grants/caché, WEB↔PAY, recuperació autèntica, SMTP controlat, fraccions/factures prèvies i bloqueig abans de Redsys/AEAT.
