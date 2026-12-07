# UC-013: integració selectiva del circuit implementat

26/10/2026. Candidata sobre `main@76261957de7c39f780273b360e017fcf69965779`, amb la implementació UC-013 de `afc5b1dcd` aplicada selectivament. La branca font es conserva.

## Autorització i abast

**EXEC-UC013-INTEGRACIO-2026-10-26-01. ACORDADA.** Meriem, al mateix fil de treball, després de confirmar que el codi encara no era a main: «llavors l'hauriem dintegrar no?». Autoritza integrar el codi UC-013 implementat i provat al repositori. No canvia les regles comercials o fiscals ni autoritza desplegament, activació, DDL de hosting o operacions reals.

Es manté DEC-SIF-2026-10-12, DEC-FRAC-2026-10-11-04/05 i DEC-USOC-TARIFA-DESCOMPTES-2026-10-16-01. Imports exactes, 10 EUR d'alumne i resta d'entitat, pagadors separats, classificació fiscal humana i controls UC-074/UC-005. Quotes zero i devolució automàtica d'excessos continuen sense regla aprovada; el circuit falla tancat. **PENDENT VALIDACIÓ FISCAL** dels supòsits reals.

## Composició i dependències

- Només el delta UC-013 de 139 paths font; les branques anteriors d'auditoria de factures i circuit comú UC-074 no s'integren com a dependències implícites.
- Registre de decisions conciliat conservant íntegres les entrades concurrents de main.
- `CourseBillingConfirmationPolicy` conserva exactament la correcció equivalent de JSON que ja hi havia a main.
- Els runners generals `run-tests.php` i `run-test-file.php` queden exactament com a main, inclòs el lock de la suite. El worker específic passa a `run-uc013-test-file.php`; la suite i el workflow UC-013 el consumeixen.
- Configuració PAY, manifest i worker Redsys conserven els increments concurrents de main; només s'hi afegeix el delta UC-013.
- Es reutilitzen aprovació, resolució i emissió UC-074/UC-005 de main. No es copia el classificador ni el nou circuit comú d'una altra branca.
- Dependència selectiva de `RectificationCommandService`: onze línies de la branca font `534d61271` preserven `source_fingerprint` després del normalitzador, perquè el confirm estricte el revalidi contra la factura bloquejada. La primera passada sobre main sense aquesta dependència va donar 298 PASS / 5 FAIL; diagnòstic conservat. No s'afebleix la comprovació ni es copia la resta de la branca UC-074.
- `original/` i `codi-drive/` no tenen cap canvi. La matriu de completitud continua al [dossier integral](2026-10-26-implementacio-integral.md).

## Proves i estat

Les evidències anteriors corresponen a la branca font i es conserven sense reescriure. La candidata es verifica de nou sobre main amb PHP 8.4 / MySQL 8.4 aïllats, esquemes sintètics, callbacks HTTP locals, Moodle sintètic i transport de correu inert. [Resultats de la integració](../../05-proves-i-evidencies/uc013-2026-10-26/resultats-integracio-main.json).

Resultat: **303 PASS / 0 FAIL en els 52 fitxers USOC**; frontend de baixa 23, fiscal 49 i canvi de curs 26 comprovacions PASS. Aprovació UC-074 10, resolució 4, propietat del consumidor 25, guard UC-005 32 i carregador general preservat 12 PASS. Lints, manifest, comprovació de paquet PAY i regressions de secretaria PASS; fonts estables segons els hashes de l'informe.

Hi ha **39 ordres PASS i un diagnòstic compartit amb quatre FAIL**: `RectificationCommandServiceTest` espera tres treballs de document on ara n'hi ha cinc, o zero on n'hi ha un. La mateixa candidata amb només l'adaptador substituït pel blob exacte de main reprodueix els quatre FAIL idèntics (1 PASS / 4 FAIL en tots dos casos). És una contraprova del delta d'onze línies, no una execució global de main. No es relaxen les assertions ni es presenta tota la bateria executada com a verda. La primera invocació del test del carregador tenia un muntatge read-only i una imatge PHP sense les extensions exigides; es conserva el diagnòstic i la reexecució correcta de 12 PASS amb directori temporal escrivible.

Publicada la [PR #1341](https://github.com/orgmeriemprismacat-del/verifactu/pull/1341), GitHub confirma mergeable sobre la mateixa base main. Al head de codi `2bdb81b0b`, Actions retorna failure, inclòs el workflow UC013 `40395340824`; els tres jobs no exposen passos. Mostra boundary `121826770803`: steps=[] i log 404/BlobNotFound. [Resposta remota conservada](../../05-proves-i-evidencies/uc013-2026-10-26/ci-remot-integracio-main.json). No s'atribueix causa ni PASS remot; no es desactiven workflows, es forcen controls o es modifica la protecció del repositori. La fusió ordinària continua subjecta als controls efectius de GitHub.

DOCUMENTAT i IMPLEMENTAT en candidata. PROVAT/VERIFICAT només segons les ordres i hashes de l'informe de la integració. La integració efectiva i el SHA es comproven a GitHub després de fusionar la PR; cap resultat local es presenta com a CI remot o suite SIF global verda. **DESPLEGAT: NO.** Gates OFF i validació d'entorn separada.
