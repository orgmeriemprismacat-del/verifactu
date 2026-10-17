> **Codi UC-051 — actualització 17/10/2026:** [tancament de codi del receptor i contracte d'entrada](2026-10-17-tancament-codi-parametres-manifest.md) · [evidència SHA/proves pendents](evidencia-tancament-codi-2026-10-17.json). Nova defensa de JSON signat amb arrays/objects i paràmetres grans, sense avisos PHP ni saltar la MAC; 13 tests de valors signats i 2 de formulari afegits, **NO EXECUTATS**. El launcher offline té **9 runners** (95 assercions antigues PASS, no reexecutades al nou head). Manifest PAY declarat a la PR propietària #976, no a main; #968 continua sense merge i sense GO d'entorn. Les referències inferiors a 8 runners o un únic pendent de manifest corresponen a talls històrics, **SUPERATS PARCIALMENT**.

> **Vigència sobre main del 17/10/2026:** [reconciliació selectiva post-#1057](2026-10-17-main-1057-reconciliacio-selectiva.md) · [evidència SHA](evidencia-main-1057-2026-10-17.json). Ja són a main amb els mateixos blobs l'endpoint d'intents genèrics, el guard i el runner de fonts. Queden a #968 el callback millorat i el servei de revisió; el manifest PAY de 900 rutes **només omet el servei de revisió**. Les notes inferiors sobre dues absències i els SHA anteriors queden **SUPERADES PARCIALMENT**; no són l'estat actual. Cap merge de #968 ni proves d'entorn.

> **Tancament de la frontera genèrica (17/10):** error 5xx sanejat i dependències bootstrap/config protegides a `/api/redsys/intents/create.php`; runner executable nou **20/20 PASS** amb `JsonResponse` real, ara dins del llançador de **8** subprocessos. Sis runners exactes reexecutats localment: **95 assercions PASS** (no E2E); [evidència](evidencia-errors-intent-2026-10-17.json) i [dossier](2026-10-17-replay-canonic-i-consolidacio.md). Conjunt 8/8, MySQL, entorn i manifest PAY continuen pendents; cap merge ni desplegament.

> **Dependència de release (17/10/2026):** els dos serveis nous UC-051 no són al manifest PAY de `main` [evidència](evidencia-release-manifest-2026-10-17.json). El contracte read-only `run-uc051-release-manifest-contract.php` s'ha afegit a #968 i al workflow, però el manifest és responsabilitat del front #976/#1045; no hi ha GO de paquet fins que s'hi afegeixin els paths i es validi el build. Cap manifest sobreescrit en competència.

> **Actualització executable (17/10/2026):** [formes d'entrada i recuperació del receptor](2026-10-17-replay-canonic-i-consolidacio.md), amb 75 assercions offline PASS (5 runners reproduïts sobre blobs Git exactes), inclosos errors de formulari Redsys, font d'intent no textual i recuperació UNKNOWN/MISMATCH/CONFLICT. [Evidència reproduïble](evidencia-frontera-malformada-2026-10-17.json). **Resultat històric: 7 runners; SUPERAT PARCIALMENT per l'ampliació actual a 8, no executats en conjunt**, MySQL/HTTP/E2E pendents i #968 només en branca; NO-GO PRE/PROD.

> **Continuació vigent (17/10/2026):** [replay canònic REVIEW i conciliació de fronts](2026-10-17-replay-canonic-i-consolidacio.md). Corregida a #968 la incidència duplicada d'una autorització tardana repetida, sense nou settlement; 15 casos offline nous PASS. #994/#919/#902 ja són a main, #968 encara en branca i proves MySQL/E2E pendents. [Dossier precedent del receptor](2026-10-16-completament-receptor.md) preservat, **SUPERAT PARCIALMENT** només pel nou replay i estat dels fronts.

# UC-051 · Callback Redsys denegat, tardà, duplicat o contradictori

**Baseline inicial històrica:** la candidata #968 es va iniciar sobre `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`; **SUPERADA PARCIALMENT** per la reconciliació selectiva sobre `main@04f2d65dadc08b91f0449bb32157fe5e251b5dd2` (commit `871a3c79`). La PR continua sense fusionar ni desplegar. UC global PARCIAL / NO-GO PRE-PROD.

- [Recuperació de quarantena i incidència](2026-10-16-recuperacio-quarantena.md): regla vigent de la candidata, fases de commit, reintents i limitacions.
- [Reauditoria del recorregut i procedència](2026-10-16-reauditoria-main-i-proves.md): callback, persistència, consumidors, comparació Drive/original i proves anteriors.
- [Fonts admeses a la creació genèrica](2026-10-16-gate-intent-generic.md): 422 per CURS/USOC_ALUMNE/GRUP/REGAL; vies dedicades preservades.
- [Dossier antecedent revalidat de #917](2026-10-15-auditoria-callback-redsys.md): font històrica conservada; les fotografies de branca no equivalen a main actual.
- [Evidència de recuperació](evidencia-recuperacio-2026-10-16.json) i [evidència anterior](evidencia-reauditoria-2026-10-16.json).

Reproducció sense BD: `php sif/tests/run-uc051-offline.php` (vuit runners; no s'ha executat el conjunt complet en aquest tall). MySQL: `php sif/tests/run-redsys-callback-review-tests.php`, **només en una BD de test efímera autoritzada**, no executat en aquesta passada.

Abans de donar la UC per completada: integració expressament autoritzada; MySQL i persistència real; HTTP/HMAC; dues ordres/dos workers, fraccions legítimes i factura prèvia; conciliació bancària; verificació dels consumidors i de configuració/cutover legacy. #994 i #919 estan integrades a main; #852 i #976 mantenen els seus àmbits en branca. Cap devolució, factura o notificació es dona per feta només pel callback.

Decisions canòniques: DEC-REDSYS-2026-10-12-01, DEC-REDSYS-REVIEW-FIRST-2026-10-12-01 i DEC-FRAC-2026-10-11-01/05. Històrics preservats amb precedència explícita; original/ i codi-drive/ no modificats.
