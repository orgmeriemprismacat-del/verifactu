# UC-015 / UC-128 — PACK: longitud Unicode real del pagador

**Tall:** 17/10/2026. **Propietari exclusiu:** PR [#1006](https://github.com/orgmeriemprismacat-del/verifactu/pull/1006), fitxer `web/inc/PackBillingConfirmation.php`, **sense duplicar-lo a la PR #945**. Document complementari a [UC128/19](../UC-128/19-paritat-unicode-limits-format-2026-10-17.md).

## Error reproduït i adaptació

A la confirmació PACK, el camp `payer.name` tenia límit textual de 2–150 caràcters, però el normalitzador feia `strlen($name)`, que compta bytes UTF-8. **Un únic `À` satisfà erròniament el mínim 2 i 150 `À` tenen 300 bytes i es rebutjaven injustificadament.** El mateix error estava als confirmadors CURS/GRUP/REGAL i a la frontera signada SIF, propietat #945.

El normalitzador PACK ara calcula `$payerCharacters = preg_match_all('/./us', $name)` i exigeix un recompte `int` dins de `[2, 150]`, sense dependre de `mbstring`. **Manté íntegres** les proteccions existents: tipus POST `is_string`, presència de caràcter visible `/[^\\p{Z}\\p{C}]/u`, rebuig de formats Cf, text XML no representable, document declarat, sessió i CSRF abans de classificar errors fiscals, separació de receptors/participants i vuit slots IDPAG. **No modifica import, cobrament Redsys, snapshot fiscal, beneficiari ni titularitat bancària.**

## Codi i proves al propietari

- `web/inc/PackBillingConfirmation.php@8ca6cceadc070dc4cc89c7279384dc7f156769e1`, commit `2b6e4f002a5a1d60757900e79c6663223d2d8333`.
- `web/tests/uc015_pack_parallel_checkouts_test.php@6b0cdfdbd6ecc890e6c96c7e998c13bd9d6cdc7b`, commit `35db22454c6a1016031582acecf565558281c2bc`. Quatre casos inicials: `À` i 151 accents denegats, dos accents i 150 acceptats; dos casos addicionals d'error de pagador a confirmació amb CSRF autoritzat. Resta de proves multi-PACK intacta.
- **47 comprovacions previstes, NO EXECUTADES en el HEAD nou.** Les dades sintètiques de PHPUnit/PHP no són un E2E.

**PASS extern aïllat PHP 8.4.24**, sense codi de repositori executat: 20/20 per longitud Unicode dels camps i 10/10 per guard Unicode del pagador, tant en PHP normal com amb `php -n`. S'ha comprovat estàticament que el guard PACK inclou el nou recompte i conserva els controls XML/Cf. Els scripts locals estan etiquetats com a contractes aïllats, no com a proves reals dels dos fitxers.

## Estat d'integració

#1006 és una candidata DRAFT, no fusionada ni desplegada. #945 manté la política signada `CourseBillingConfirmationPolicy`, les quatre pàgines PAY i les regressions de receptor. **Un merge separat de #945 sense el confirmador PACK corregit de #1006 no certificaria aquesta variant.**

Fiscalitat internacional, IDOtro OFF, CP no-ES, la legitimació individual de múltiples receptors i l'executor N F1 / 1 CHARGE de #856 continuen PENDENT VALIDACIÓ FISCAL. No activar el pagament multireceptor per aquesta correcció de cadena. No merge, rebase, DDL, FTP, flag ni deploy.
