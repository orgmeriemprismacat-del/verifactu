# UC-106 · reconciliació de la PR #933 amb main

Data: 16/10/2026. Petició expressa: «RECONCILIA LA PR #933 AMB EL MAIN».

## Fonts i resultat

- HEAD original: `39a5491831325a87bc9e2573a2660e118103df5f`.
- main incorporat: `c3480e175eb1b1015c6df021c577022576521187`.
- Ancestre comú: `6f72def5b5b638e0582733a174190da7717bd9c6`.
- Reconciliació de tres vies dels sis fitxers modificats, conservant els dotze fitxers nous de la PR i tots els altres fitxers de main.
- Únic conflicte textual: `web/PagamentCursAutomatic.php`, branca de múltiples files. Resolució: `$stmt->num_rows > 1`, propietat de mysqli_stmt.
- Preservats el bind IDPAG com a string, la retirada de l'echo cru i les correccions de formulari/import de main; preservats DecimalAmount i la precisió monetària del lector SIF.
- Preservats els quatre guards d'IDPAG ambigu, els textos sense promesa de plaça i DEC-UC106-2026-10-16-01. UC-115 continua PAUSADA segons aquesta decisió en branca.
- Aquesta operació actualitza la branca #933 amb dos pares (HEAD anterior i main). No fusiona #933 a main ni desplega res.

## Proves executades sobre els fitxers reconciliats

- `node web/tests/uc106_course_idpag_uniqueness_test.cjs`: PASS.
- `node web/tests/uc106_academic_expiry_inventory_readonly_test.cjs`: PASS.
- Execució real de Node CLI sobre fonts exactes recuperades de GitHub; arbre local parcial, no checkout íntegre.
- PHP no disponible en aquest entorn: proves PHP, lint PHP i MySQL NO EXECUTATS. Els PASS PHP d'altres talls són evidència històrica, no reexecució actual.
- HTTP, SMTP, Redsys sandbox, dues sessions concurrents, inventari del hosting i E2E DEV/PRE NO EXECUTATS.

## Dependències reconsultades

#900, #937, #938 i #978 continuen obertes i no fusionades. No s'ha trasplantat codi d'aquestes branques. #935 està tancada sense merge: els seus pendents no s'han de descriure com una PR oberta ni com resolts pel seu tancament. main ja incorpora correccions de caducitat genèrica i de reús PACK/GRUP d'UC-112; això no acredita el tancament del servei d'estat CURS ni d'UC-106.

## Estat

DOCUMENTAT i IMPLEMENTAT en la branca reconciliada; dues regressions estructurals PASS; verificació funcional completa pendent. UC-106 PARCIAL / NO-GO de tancament i desplegament. PR conservada en draft. Les descripcions anteriors de compatibilitat amb main queden SUPERADES PER aquest tall; l'històric de proves es conserva amb el seu SHA.

## SUPERADA PARCIALMENT · propietat del lector coordinada amb #938

Per petició expressa de la responsable, #938 assumeix en exclusiva LegacyCourseSnapshotRepository.php, amb unicitat IDPAG, exclusió TALLER, DecimalAmount i lectures USOC. #933 retira el delta del lector i trasllada les tres proves SIF de persistència a #938. El codi WEB i les proves WEB continuen aquí. Contracte: [DEC-LECTOR-CURS-OWNER-2026-10-16-01 a #938](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc019-019a-019b-revalidacio-20261016/00-control/01-governanca/DEC-LECTOR-CURS-OWNER-2026-10-16-01.md). Dependència no integrada a main. Els resultats anteriors corresponen al seu tall, no a l'execució de la nova branca USOC.
