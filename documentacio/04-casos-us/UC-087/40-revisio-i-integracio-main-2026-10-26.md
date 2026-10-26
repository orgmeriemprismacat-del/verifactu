# UC-087/40 · Revisió i integració autoritzada a main

26/10/2026. La responsable indica «revisa i integra-la amb el main si ja esta implementada». [DEC-UC087-INTEGRACIO-MAIN-2026-10-26-04](../../../00-control/01-governanca/DEC-UC087-INTEGRACIO-MAIN-2026-10-26-04.md) registra l’autorització abans de la fusió. SUPERADA PER aquesta decisió només la restricció de no-merge; la verificació operativa continua separada.

## Abast revisat i conclusió

HEAD publicat revisat `5e41adb5014d585a86ebf5ac609446f600ad544d`, tall de codi `0d2bd14f55ce41bb13cef3fee513f8c5d5fd2172`, contra main `46da43261aa29de0360ac4d99bf7830c6a7c5e6a`. Main ja és ancestre; candidata sense conflictes i amb diff net. La PR conté 211 fitxers de delta, 127 de codi/configuració/proves fora de documentació/control. [Manifest de hashes de la revisió](../../05-proves-i-evidencies/UC-087/2026-10-26-integration-source-manifest.json).

**Conclusió: GO per integrar l’abast de codi implementat de la PR #1307.** Les revisions independents no han detectat bloquejos de codi dins l’abast revisat. No es presenta UC087 com a operativament activada, validada fiscalment o desplegada.

La implementació cobreix la captura tipada als cinc circuits, persistència/revalidació, recuperació/idempotència, PAY/CURS, confirmació acadèmica GRUP, lectura segura de composició PACK i capacitat acadèmica SIF. Inclou les correccions del [dossier 39](39-complecio-academica-i-revalidacio-2026-10-26.md): document immutable USOC, classificacions contradictòries en consulta econòmica, còpia/handoff de canvi de curs amb tipus/emissor, lectures completes i recursos, consulta documental PAY i estat/recuperació/renderitzat GRUP.

No s’absorbeixen implementacions fiscals propietàries ni es redefineix la identitat acadèmica. Els guards conserven el rebuig preventiu dels casos pendents. Les migracions preparades no s’han executat; el guard SIF continua rebutjant documents de 21–30 sobre esquema 20 abans d’operacions noves.

## Revisió i evidència

| Comprovació | Resultat i límit |
| --- | --- |
| Evidència V8 existent | 18 suites PASS; 81/81 hashes encara exactes sobre el HEAD revisat. No nova execució nativa |
| Sis lots finals | 31/31 fitxers de runtime/tests coincideixen amb el manifest de lliurament |
| Revisió servidor | GO sense bloqueig; 32 hashes de font. Quatre suites Python repetides: capacitat 9, replay 6, economia 15, canvi de curs 10 =40 tests de font/model PASS |
| Revisió navegador/captura/GRUP/PAY | GO sense bloqueig; 81 fonts contrastades i 13 hashes de revisió final vigents |
| Dependències | Arrays sense duplicats o destinacions WEB solapades; declaracions de main conservades. Sense construir paquet |
| Fronteres | Receptor/pagador/alumne separats, NIF/IDOtro i IDOtro OFF, claus/rebuts/locks, fiscalitat, història original/codi-drive preservats |
| GitHub | Main ancestre, PR mergeable; cap review o fil de review pendent en el tall consultat |

Evidència: [servidor](../../05-proves-i-evidencies/UC-087/2026-10-26-integration-server-review.json), [navegador](../../05-proves-i-evidencies/UC-087/2026-10-26-integration-browser-review.json), [manifest](../../05-proves-i-evidencies/UC-087/2026-10-26-integration-source-manifest.json) i [estats GitHub](../../05-proves-i-evidencies/UC-087/2026-10-26-integration-github-status.json). No s’ha publicat una autoaprovació de review ni s’han tancat fils aliens.

La consulta GitHub ha retornat 41 workflows de pull_request amb conclusion=failure al HEAD revisat. S’han inspeccionat els tres UC087 de manifest, captura i mapper: cinc jobs amb runner_id=0 i steps=[]. No és evidència d’execució funcional ni s’hi atribueix PASS; la causa no s’ha establert amb aquestes respostes. Les proteccions/checks es conserven i s’accepta el resultat del circuit ordinari de fusió, sense bypass.

## Integració i estats

La candidata afegeix només documentació d’autorització/revisió a les fonts ja revisades. Abans de publicar es tornen a contrastar els hashes de runtime/tests i les refs. Es passa de draft a ready i se sol·licita merge normal de [PR #1307](https://github.com/orgmeriemprismacat-del/verifactu/pull/1307), amb el SHA final esperat. L’estat efectiu, commit de merge i data consten a la PR; aquesta fitxa es versiona amb la candidata, sense anticipar un SHA de fusió encara no generat.

Després de la fusió es verifica el main remot, els pares del merge i l’arbre integrat contra la candidata. No es fa push directe de runtime, squash de l’històric, modificació de proteccions o desplegament.

**DOCUMENTAT / IMPLEMENTAT / PROVAT només fonts-models-JS. INTEGRACIÓ DE CODI AUTORITZADA**, amb resultat efectiu a la PR. **VERIFICAT EN ENTORN / DESPLEGAT: NO.** Els avisos anteriors «NO MAIN/DRAFT» dels dossiers són fotografies històriques, superades només quant a la integració pel resultat de #1307.

## Pendents preservats

- #1314/UC106: identitat, mateix número amb tipus/país diferents, comptes i vinculació Moodle. No identitat composta nova.
- #1006/#856 i altres propietaris: fiscalitat/checkout PACK/GRUP, UC088, fraccions i factures prèvies; UC130, perfil/intranet i justificants específics mantenen el seu abast.
- Proves PHP/Node natius, lints, SQL/MySQL/concurrència, HTTP/navegador/hosting, SMTP/Redsys/AEAT/PDF continuen expressament ajornats. La petició de merge no els autoritza.
- DDL, migracions WEB/SIF, configuració real, flags/secrets efectius, FTP, builder/paquet, desplegament i activació no executats. IDOtro OFF, PENDENT VALIDACIÓ FISCAL.

La integració de repositori no resol aquests pendents ni converteix la documentació declarada en comprovació física d’autenticitat del document.
