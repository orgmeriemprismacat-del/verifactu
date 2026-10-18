# UC-128 · Dades fiscals mínimes i verificació postal diferenciada

> **18/10/2026 · PR D'INTEGRACIÓ CANDIDATA, NO MAIN.** Revalidació de receptor i CSRF de confirmació WEB/PAY per **CURS, GRUP i REGAL** portada selectivament de la PR #945; el PACK té confirmador i pàgina pendents de reconciliar dins #1006. El nucli SIF UC087 està ja a main per #1146; l'operador UC069 per #1125 es manté amb 7 HTTP 503. **No-GO global** d'activació ni fiscalitat internacional.

## Font funcional i tècnica

- [Decisió mínima expressament aprovada](../../../00-control/01-governanca/DEC-UC128-MINIM-2026-10-16-01.md) — les dades fiscals reals es confirmen abans del snapshot; no acoblar tot el desenvolupament a geonormalització postal avançada. IDOtro, CP estranger, NIF censal i tipus 07 no aprovats.
- [01 · Integració WEB/PAY → SIF de CURS/GRUP/REGAL](01-integracio-captura-web-pay-sif-2026-10-18.md) — **dossier vigent d'aquesta branca**: SHAs, entrada→SIF, errors 409/422, dependències i proves.
- [UC-087, decisió i nucli SIF ja a main](../UC-087/README.md).
- [Font propietària #945](https://github.com/orgmeriemprismacat-del/verifactu/pull/945): conservar les fitxes històriques 01–21 i evidències de cada HEAD dins la seva PR. Aquest dossier **no** les promociona en bloc ni confon la seva anterior fotografia «#1067/#942 encara en branca» amb l'estat de main.
- [Verificacions postpujada del recorregut fiscal](https://github.com/orgmeriemprismacat-del/verifactu/issues/1150): proves reals expressament ajornades; no importar resultats de proves parcials d'altres commits.

## Estat per tram

| Tram | Estat |
| --- | --- |
| WEB/PAY confirmadors CURS/GRUP/REGAL, document/país, província ES, control CSRF tipat, Unicode, pagador separat i retorn d'error editable | **Implementat en candidata**, no a main |
| Confirmació PACK i protecció estricta de la sessió | **DEPENDÈNCIA #1006**, no promocionada en aquest lot |
| Contrat signat SIF `CourseBillingConfirmationPolicy` | **Implementat en candidata**, no a main |
| Emissió i registre fiscal central UC087 | **Main** via #1146; IDOtro OFF |
| UI/intranet UC069 | **Codi a main** via #1125, 7 rutes HTTP 503 |
| Dades reals/host/AEAT/Redsys/PDF/SMTP | **NO EXECUTAT / AJORNAT** |
| Geonormalització avançada, elegibilitat internacional i multireceptor | **PENDENT DECISIÓ / VALIDACIÓ FISCAL** |

**No merge, desplegament, FTP, migració, canvi de dades ni activació de flags en aquesta PR.**
