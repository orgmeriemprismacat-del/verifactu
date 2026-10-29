# UC-087/33 · Continuació: consultes coherents, capacitat acadèmica i composició runtime

> **Fotografia històrica del 25/10. Estat actual parcialment SUPERAT PER [dossier 34 del 26/10](34-continuacio-validacio-events-i-main-2026-10-26.md): nou main reconciliat, correccions de captura/historial i capacitat comercial SIF encara pendent dels owners.**

**25/10/2026.** Continuació sobre la mateixa PR [#1307](https://github.com/orgmeriemprismacat-del/verifactu/pull/1307).
Baseline d'aquest torn: **88b5e58fbf5ec1e2493d35fba4f853297049ae4b**.
Main reconsultat: **175bb506144a2b13223f310a83e5a79e8eb4536f**.
Tall de codi implementat: **2de7cca008753a5ccc6cdabdb18f94f694a41e98**.
Les decisions, els límits d'autorització i l'ajornament de proves del [dossier 30](30-continuacio-captura-i-contractes-2026-10-25.md) continuen vigents. Aquest dossier en supera parcialment l'estat del codi.

## Correccions implementades

| Defecte real | Resultat |
| --- | --- |
| Els manifests ometien els nous helpers acadèmics encara que els handlers els requerien | Cinc helpers declarats una sola vegada a webRuntimeFiles i pay-web-dependencies; contracte existent ampliat a nou fonts i tres arestes d'include. Cap paquet generat |
| La consulta de preu rebia DNI amb separadors i documents estrangers en minúscules, diferents del número persistit | Getter canònic del document actual per preus, promocions i historial als quatre JS; mateixa normalització acadèmica de PHP, sense canviar elegibilitat |
| El cupó podia utilitzar el document anterior perquè el global s'actualitzava després de calcular | Consultes llegeixen el camp actual; CURS actualitza també el valor de presentació abans del càlcul |
| Una normalització del POST hauria trencat reintents tipats ja existents | El POST conserva la representació declarada original i retallada, llegida del DOM; només les lectures utilitzen el número canònic. Hashos i comprovants originals intactes |
| USOC enviava dues consultes d'historial, tenia una branca derivada inabastable i acumulava confirmacions | Un flux seqüencial, comprovació opcional de curs derivat i un sol gestor de confirmació que s'elimina abans d'enviar |
| L'upload auxiliar de titulació podia retornar HTTP 200 amb cos 0 i el navegador anunciava èxit | Es comprova l'ack de ruta simple; error o ack malformat atura la redirecció i conserva el comprovant. Document de l'upload vinculat a uc107Payload.dni; accents com Març admesos |
| USUARI es calculava tard i es vinculava com double dins d'una columna INT signada | Guard de metadades i rang abans de cap nou claim/IDPAG/SMTP; valor decimal exacte vinculat com string als cinc INSERT i mailing |
| Una correcció fiscal autenticada sense marcador exacte podia esquivar la revocació del nonce | Presència de challenge o acció identifica la correcció; autentica CSRF/abast/caducitat, revoca el consentiment anterior i després rebutja l'acció incorrecta. Només cadena exacta 1 permet nonce nou |
| El postflight comparava tipus/país amb collation insensible i podia ocultar dades no canòniques | Tipus comparat com bytes, país de dos bytes i regex textual sensible a majúscules; compatible amb ICU de MySQL 8, sense executar SQL |

Els quatre carregadors de formulari utilitzen la nova versió de caché pay-7-uc087-canonical-preview. El workflow existent només afegeix dos filtres de paths de helpers; no s'ha fet servir CI com a prova funcional.

## USUARI: protecció tècnica, política d'identitat preservada

S'aplica DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02. Els sis esquemes WEB versionats defineixen inscripcions.usuari com INT signat NOT NULL.
El nou Uc087LegacyStudentAccount comprova a runtime les metadades de la mateixa connexió i exigeix aquest contracte escrivible; int i int(11) són compatibles. Altres disposicions es rebutgen amb 503, sense alterar-les.

La conversió continua sent la històrica: extreure dígits ASCII i conservar el número decimal que emmagatzemava la columna, eliminant zeros inicials.
Sense dígits o amb tots zeros continua resultant **0**, el sentinel anterior que el portal denega.
Per a valors positius es compara llargada/strcmp amb **2147483647**, sense passar per int/float.
Fora de rang hi ha **422 abans dels nous efectes**; no clamp, truncament, zero alternatiu ni username inventat.
Metadades i rang es comproven només després del retorn d'un replay original provat.
GRUP valida tots els participants abans del primer claim del lot i reutilitza els valors validats.

**Això resol el desbordament, la pèrdua flotant i la fallada tardana; no resol la identitat Moodle de qualsevol document.**
Documents amb només lletres continuen amb 0 i sense accés automàtic al portal; documents diferents amb els mateixos dígits continuen necessitant el contracte UC106.
Un document acadèmic de format vàlid amb valor numèric no representable encara no pot completar una nova alta amb l'esquema actual, però ara es rebutja abans d'efectes parcials. No es modifica la clau acadèmica ni es creen vinculacions manuals.

## Proves i evidències reals

[Evidència conjunta sobre fonts exactes](../../05-proves-i-evidencies/UC-087/2026-10-25-followup-aggregate-v8.json):

| Execució real | Resultat | Què acredita |
| --- | --- | --- |
| V8, funcions JS de consultes i callbacks simulats | 203/203 | Número canònic actual, payload cru preservat, flux USOC, upload i recuperació; quatre scripts parsejables |
| V8, contracte de seguretat USUARI | 60 invariants + 9 mutacions rebutjades | Ordre, bind i fallada tancada inspeccionant fonts PHP; no executa PHP |
| V8, contracte del marcador de confirmació | 22 invariants + 8 mutacions rebutjades | Autenticació/revocació/rebuig abans del nou nonce; fonts |
| V8, fixtures del manifest existent | 29/29 | Absències, duplicats, fitxers transitivament absents, symlinks i escapada del directori; filesystem simulat |
| V8, tancament estricte de fonts reals | 9 fonts / 3 includes | Presència i declaracions, sense construir release |
| Python textual de migració i postflight | 15/15 | SQL/guards de font; cap SQL executat |
| Regressions V8 anteriors sobre el tall conjunt | PASS | Documents 114, col·lisions/esquema 34, TALLER 54, GRUP 20, Intranet 31, replay 27+11, error PACK 16+8 |
| Comprovació independent de bindings i metadades | PASS | Cinc alineacions INSERT i vuit casos de regex de tipus; sense PHP natiu |
| Hashos, diff i referències locals | PASS | Integritat de fonts, procedència i documentació |

Cinc defectes del navegador s'han reproduït amb les funcions exactes del baseline: preu DNI formatat, preu estranger minúscul, cupó amb document anterior, doble consulta USOC i HTTP200/cos0 tractat com èxit.

Evidències detallades:
- [Preus/historial/ack i casos anteriors](../../05-proves-i-evidencies/UC-087/2026-10-25-followup-request-parity-v8.json).
- [USUARI i procedència](../../05-proves-i-evidencies/UC-087/2026-10-25-followup-account-safety-v8.json).
- [Composició runtime](../../05-proves-i-evidencies/UC-087/2026-10-25-followup-runtime-closure-v8.json).
- [Marcador de consentiment](../../05-proves-i-evidencies/UC-087/2026-10-25-followup-pay-action-v8.json).
- [Postflight exacte](../../05-proves-i-evidencies/UC-087/2026-10-25-followup-postflight-static.json).

**Preparat, no executat:** runner PHP de rang/metadades/ordre de recuperació; fixture de pantalla fiscal ampliat de 13 a 22 escenaris; runners Node versionats.
**NO EXECUTAT expressament:** PHP CLI/lint, Node CLI, proves natives, MySQL8/concurrència, DDL, HTTP/navegador, SMTP, Redsys/AEAT/PDF, entorns, builder/paquet, FTP, merge o desplegament. Els resultats no certifiquen cap d'aquests passos.

## Pendents justificats i fronteres

- **UC106:** representació de documents no numèrics/no representables, col·lisions de dígits i propietat del portal. La protecció nova no concedeix una nova identitat.
- **#1314:** decisió per mateix número amb tipus/país diferents; bloqueig preventiu conservat.
- **#1006**, HEAD 216f17599a2671ea12de5660270723475bafe95d, i **#856**, HEAD 724f0f3c309756a14766cc084fdffc1be5190ce6: confirmació i lectures fiscals PACK/GRUP, formats del pagador, revocació/immutabilitat/fraccions als fronts propietaris. No se'n duplica la implementació.
- **UC111 titulació específica:** el servidor legacy encara genera noms físics a partir de document/edició, pot fallar amb una barra del document, enviar SMTP després del move fallit i no vincula l'upload a un comprovant autenticat. El guard client evita un fals èxit; **no prova custòdia, autenticitat ni repara el protocol servidor**. Cal actuació del propietari de justificants, sense convertir-ho en revisió general de DNI/passaport.
- **Intranet/UC006**, circuits aparcats REGAL/AMICS i estructura separada UC108: contractes anteriors conservats.
- **IDOtro:** continua sense activar; aprovació fiscal expressa pendent.
- **Proves autoritzades i desplegament:** abans de GO cal executar els runners natius i els casos MySQL; després de migració/publicació autoritzada, verificar l'esquema real, publicació i caché, cookies/sessions, recuperacions, receptor/pagador diferents, snapshots congelats, factures prèvies/fraccions i bloqueig abans de Redsys.

## Estat i commits

| Estat | Resultat |
| --- | --- |
| Documentat | Sí, amb manifest de rutes i blobs |
| Implementat en branca | Sí, sobre #1307 |
| Integrat a main | No per als canvis de la PR; main continua al SHA fixat |
| Provat | Només fonts i JS aïllat amb dobles |
| Verificat en entorn / desplegat | No / No |

| Commit exacte de codi | Lot |
| --- | --- |
| bf21d8adae4d113ce60e112dc67fef18937f4eed | Diagnòstic de classificacions no canòniques |
| 535eea7dcc0ed008aee4bb984846cd1034266df6 | Marcador de correcció fiscal i revocació |
| e15ba1ef755cbe0166750cc51e48df278301c85d | Capacitat USUARI abans d'efectes |
| dcbeb368eff737f0c11b024193672e6c0821ef23 | Helpers dins del runtime WEB/PAY |
| 2de7cca008753a5ccc6cdabdb18f94f694a41e98 | Consultes canòniques, USOC i ack de titulació |

[Manifest del torn: tots els fitxers, hashes i contraparts](../../05-proves-i-evidencies/UC-087/2026-10-25-followup-manifest.json).
El commit documental posterior referencia aquest tall de codi sense anticipar el seu propi SHA.

**PR preparada per a revisió tècnica, continua DRAFT.** No declarar UC087 global completada ni GO d'integració/activació completa mentre hi hagi les dependències anteriors i proves ajornades. Cap nova decisió de negoci, cap canvi de secrets/flags ni desplegament.
