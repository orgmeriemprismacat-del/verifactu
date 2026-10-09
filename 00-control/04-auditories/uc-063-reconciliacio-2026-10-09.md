# Control auditoria UC-063 — 2026-10-09

## Base i fonts

* Repositori: orgmeriemprismacat-del/verifactu. Tall main: **3b50a7b5bbc08c70bb552cd4af3856e1ed1c2078**.
* Branca d'auditoria: audit/uc-063-reconciliacio-2026-10-09.
* Documentació UC vigent (estat de revisió estàtic): documentacio/04-casos-us/UC-063/README.md, 01-fitxa-inventari-tracabilitat.md, 02-uml-actual-final.md, 03-proves-i-riscos.md.
* Històric preservat: documentacio-pendent-validacio/06-fitxes-funcionals/uc-063.md; documentacio-pendent-validacio/07-uml-integrat/uc-063-crear-intencio-redsys.md.
* Fonts contrastades: original/web/pagina_efectuar_pagament_automatic.php; original/web/PagamentCursAutomatic.php; original/web/realitzaPagamentAutomatic.php; codi-drive/pay-prisma-cat-canvis-verifactu/SifRedsysCourseIntentClient.php i pagina_efectuar_pagament_automatic.php; sif/public/api/redsys/{course-intent.php,group-intent.php,gift-intent.php,intents/create.php}; sif/src/Service/{RedsysPaymentIntentService.php,RedsysCoursePaymentIntentService.php,RedsysPackPaymentIntentService.php,RedsysGroupPaymentIntentService.php}; sif/src/Repository/RedsysPaymentIntentRepository.php; sif/database/migrations/2026_06_19_000002_create_redsys_payment_intent.sql; sif/tests/Integration/RedsysPaymentIntentTest.php.

## Decisions de classificació

| Àrea | Determinació |
| --- | --- |
| original/ | IMMMUTABLE; referència de codi original, no prova de desplegament |
| sif/ | CONSERVAR sense moviments/còpies; UC-063 reutilitza nucli existent |
| codi-drive/ | CONSERVAR per contrast i procedència, sense migració massiva |
| web/ | NO TRASLLADAR fins auditar PR #227 i dependències, instruccions de desplegament i canal runtime |
| intranet/, intranet-alumne/, intranet-tutor/ | Cap trasllat justificat al tall UC-063 |
| documentacio-pendent-validacio/ | Històric sense alterar |
| documentacio/04-casos-us/UC-063/ | Incorporar contrast/documentació sense marcar E2E verificat |

## PR, proves i gates

* #27 MERGED; codi curs integrat prèviament.
* #227 DRAFT i no mergeable, solapament amb API i repositori, més còpia de web.
* #240 DRAFT i no mergeable, solapament endpoint general i grup.
* #211 DRAFT i no mergeable, callback UC-003.
* #267 DRAFT i mergeable, fencing worker encara sense acceptació d'aquesta UC.
* GitHub Actions de main: run 37874491012 (UC-111) fallida; logs inacessibles (404); estat UC-063 no inferible.
* No es van executar proves PHP/MySQL/E2E d'UC-063 en aquesta sessió: NO PROVAT. Cap canvi de producció.
* **Bloqueig de lliurament:** concurrència DS_ORDER no reproduïda; consistència de canals, identitat web, factura prèvia i paritat d'entorn pendents; PR solapades.

## Estat final al tall

| Etiqueta | Valor |
| --- | --- |
| DOCUMENTAT | SÍ, auditoria estàtica parcial i traçable |
| IMPLEMENTAT | Components SIF i adaptadors localitzats a main/codi-drive |
| PROVAT | NO en aquesta sessió |
| VERIFICAT | ESTÀTIC per peces inventariades; no E2E |
| DESPLEGAT | NO VERIFICAT |
| ENTREGA UC-063 | **BLOQUEJADA PARCIALMENT**; documentació revisable, no acceptació productiva |

No convertir una revisió estàtica en prova de sistema ni declarar cap PR aliena com a fusionada sense evidència explícita.
