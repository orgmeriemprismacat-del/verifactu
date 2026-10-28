# DEC-UC053-INTEGRACIO-2026-10-28-01 · Integrar UC-053 a main

**Data:** 28/10/2026. **Estat:** ACORDADA expressament per la responsable.

**Font de confirmació:** continuació del mateix encàrrec, després del lliurament
de la candidata completa: «completa la implementacio fins a donar el cas d'us
com a DESENVOLUPAMENT COMPLET. SI JA ESTA COMPLET INTEGRA'L AMB EL MAIN».

## Decisió, abast i condició

S'autoritza la integració ordinària de la [PR #1393](https://github.com/orgmeriemprismacat-del/verifactu/pull/1393)
si es manté complet el recorregut UC-053 i les dependències revalidades al
[dossier 08](../../documentacio/04-casos-us/UC-053/08-desenvolupament-complet-candidata-2026-10-28.md).
La revisió independent confirma la identitat dels 32 fitxers del manifest de
codi/proves i de les 67 fonts runtime respecte de l'evidència publicada, sense
cap pendent de codi propi identificat dins els 17 criteris d'acceptació.

El codi comprovat és `8c615767c5bd233db3850072ac8f6c1d7de2e90f`; la candidata
amb addendum és `db4ada526632d659256eb7f1fcb69b6ec3f43a1d`. `main` es va revisar
a `673c94ab332e6495ce823fa0c101b76b0896b46b` i ha avançat a
`ef345ce3bc0a1d329a9bc6b85d808d1dcbf14bcc` per la integració concurrent d'UC-031.
El delta de 105 paths no toca els 32 fitxers provats ni les 67 fonts runtime.
L'únic solapament amb els 117 paths d'UC-053 és el registre de decisions,
que es reconcilia preservant íntegre el contingut del nou main.

Una segona reconsulta observa `e1a7f3bd9f0777b942e5a7e2bafba02af0bb6c6b`,
addendum documental d'integració UC-031. També es conserva íntegrament; aquesta
és la base final de la reconciliació preparada, sense canvis nous de runtime.

El manifest PAY també incorpora tres dependències noves d'UC-031. Es conserva
el seu blob actual i l'extensió UC-053 segueix essent additiva; no hi ha hashes
ni recomptes antics fixats al mòdul o al test. La composició estàtica passa de
1.304 a 1.307 entrades. No es modifica cap runtime UC-053 en aquesta integració.

La fusió es demana amb el SHA esperat de la candidata final i les portes
normals de GitHub. No s'autoritza canviar proteccions, falsificar estats de CI,
ometre revisions exigides ni fusionar en bloc altres branques propietàries.
El SHA retornat pel merge i la identitat dels blobs s'han de comprovar després
de l'operació abans de declarar la integració efectiva.

## Superació limitada i alternatives

**SUPERADA PER aquesta decisió**, exclusivament per a la integració d'UC-053,
la prohibició anterior de merge de
[DEC-UC053-COMPLECIO-2026-10-28-01](DEC-UC053-COMPLECIO-2026-10-28-01.md).
Es conserva íntegre el seu context històric i la resta de restriccions.

Alternatives descartades: tornar a implementar el codi ja complet; copiar
branques històriques senceres; sobreescriure el canvi UC-031; considerar una
candidata com a main abans de verificar el merge. La integració conserva les
promocions exactes #918/#980/#997 i les fronteres UC-047/081/082/086.

## Estats independents i límits

- **DOCUMENTAT:** autorització i evidència d'integració versionades amb el lot.
- **IMPLEMENTAT:** desenvolupament complet en candidata; integració efectiva
  pendent del resultat de GitHub i de la verificació posterior.
- **PROVAT:** evidència prèvia de 14 suites/483 PASS i sintaxi 32/32, vinculada
  als seus blobs. Aquesta revisió d'integració no executa proves noves.
- **CI:** al HEAD `db4ada52`, 28 checks FAIL en 21 runs, tots sense passos ni
  runner assignat. No es declara CI PASS ni es determina aquí la causa.
- **VERIFICAT EN ENTORN:** MySQL, HTTP/SSO/navegador, grants, concurrència i
  recuperació real entre servidors continuen NO EXECUTATS/AJORNATS.
- **DESPLEGAT:** NO. No s'autoritzen desplegament, FTP, migracions de BD,
  activació de flags, configuració de secrets ni operacions reals.

Continua vigent [DEC-GOV-UC-DEV-2026-10-16-01](DEC-GOV-UC-DEV-2026-10-16-01.md):
la qualificació canònica de **DESENVOLUPAMENT COMPLET** s'ha de referir al codi
i dependències integrats a un SHA de main. La integració no aprova criteris
fiscals nous ni acredita la validació operativa dels casos derivats a altres UC.

## Execució verificada

GitHub confirma #1393 **MERGED** el 28/10/2026 a les 02:08:44 UTC:
`main@3fc0d618dd8d553dda7252dadea29c2206c19373`, pares `e1a7f3bd…` i `d99dc07d…`.
L'arbre `21e09aa9bcea87a773b8043c95326b14406b8ae2` és idèntic al de la candidata
revisada. **DESENVOLUPAMENT COMPLET A MAIN** del perímetre UC-053, després de
verificar 123 paths, 32 fitxers de codi/proves, 67 fonts runtime i les 26 promocions
pendents. [Dossier i SHA complets](../../documentacio/04-casos-us/UC-053/10-integracio-main-2026-10-28.md).

**SUPERAT PER aquesta comprovació** l'estat d'integració efectiva pendent de la
taula anterior. Es conserven el context previ i tots els límits operatius.
No s'han executat proves noves durant el merge. CI del merge: 9 checks FAIL,
8 runs, tots els jobs sense passos ni runner; no s'atribueix CI PASS.
