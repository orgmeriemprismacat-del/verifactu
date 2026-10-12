# Quarta passada de PR antigues — 12/10/2026

Continuació de DEC-PR-HYGIENE-2026-10-12-01 per «CONTINUA». Base de contingut llegida: `793d6002b0e7d08ef171b457b4eb1e244c9c4f69`. Sense canvi fiscal ni activació de runtime.

## Troballa i correcció de governança

El registre canònic de main contenia literalment `<<<<<<< HEAD`, `=======` i `>>>>>>> df8eb6f2e2575074623eb43093a9f71838945ce4` entre DEC-QR-LOCAL-2026-10-12-01 i DEC-PR-HYGIENE-2026-10-12-01. Eliminats només els tres delimitadors, conservant íntegrament els dos textos. Commit `6aa23968229ece5dc656e7d4f340fedf434e5b72`. La cerca de conflictes de GitHub no va retornar resultats; no es presenta com a escàner exhaustiu de tot el repositori.

## Decisions de consolidació

| PR | Dictamen i evidència |
|---|---|
| #381 | Tancar després d'arxivar el document absent. Recuperació via #677 merged, commit ce6fa0706fb942978e7a0e4afe1a6902487429cc. Test de contracte idèntic; tots els afegits de workflow, tests MySQL i runner presents literalment a main. Afegits funcionals del processor presents; només comentaris diferents. Guard abans de begin/send, HOLD fiscal/tècnic separats i proves de zero intent/HTTP presents. No reexecutats aquí. |
| #366 | Consolidar en #541 i tancar després de recuperar el seu únic document absent. 11 blobs funcionals/proves exactes a #541; els 3 altres fitxers (config/workflow/runner) contenen tots els afegits del patch de #366. Actualitzar #541 amb el document font i traça; conservar DRAFT/NO-GO i branques originals. |
| #541 | CONSERVAR. A main són absents productor FiscalCorrectionClassifier, classify-correction.php i les seves proves. #677 només recupera el delta de guard/worker; no substitueix tota #541. |
| #156 | CONSERVAR. Dossiers han canviat de lloc i existeixen diferències; servei RedsysCoveredInvoicePaymentService i 2 proves són absents en les rutes inspeccionades. Reconciliar amb handlers de cobertura actuals abans de tancar. |
| #578 | CONSERVAR, font molt parcialment absorbida. 189 mapatges: 86 blobs idèntics a ruta canònica inicial, 92 diferents i 11 absents. Fallback comprovat: PayPackEditionSummary segueix exactament a web/checkout-support/ (87 identitats amb doble comprovació). Resten 10 absències, incloent tokens GroupedPayment*, stage-pay-checkout i tests d'inventari/staging; no afirmar que tot sigui complet. Checkout actual i privadesa tenen canvis posteriors: no reaplicar en bloc la branca. |

## Límits

Contrast de SHA de blobs i patch, no execució PHP/MySQL/browser/AEAT ni desplegament. Per #381 s'ha inspeccionat l'ordre de guard i l'existència de totes les línies de prova afegides; aquests tests no s'han executat aquí. Els NO-GO de runtime es mantenen. #700/#701 i el treball actual es preserven.

## Mapatge complet #578

| Ruta font | Ruta main inspeccionada | Blob font | Blob main | Estat |
|---|---|---|---|---|
| .github/workflows/pay-domain-tests.yml | .github/workflows/pay-domain-tests.yml | d9eb08e0e89f9106153f5c459b42756c8a95dcbc | 57d4a14ae38a030f0de349809a33f41583f53ebf | DIFERENT |
| documentacio/05-bases-de-dades/SEPARACIO-WWW-PAY-2026-10-11.md | documentacio/05-bases-de-dades/SEPARACIO-WWW-PAY-2026-10-11.md | f888886fef1e691dec1133b8a18669999275b7c1 | e7afbf2c468ab7fd770ad600ffe46c5f6d2432e4 | DIFERENT |
| documentacio/05-proves-i-evidencies/historic/PR568-SEPARACIO-WWW-PAY-2026-10-11.md | documentacio/05-proves-i-evidencies/historic/PR568-SEPARACIO-WWW-PAY-2026-10-11.md | adba1816fac613d7e5ca8c49aa18539fb17279a9 | ABSENT | ABSENT / revisar fallback |
| sif/README.md | sif/README.md | 08f421179f9aed527072a564daf3a0f3678e61c1 | 86847e678a5d08b7f38179a020994cedd8f721e4 | DIFERENT |
| sif/checkout-legacy/PagamentCursAutomatic.php | web/PagamentCursAutomatic.php | c1d5998e59cc27a426254ac88b3ce3310c92faaf | a60eec36f338a75593bae4d9c25b874f4a5881c1 | DIFERENT |
| sif/checkout-legacy/PagamentGrupAutomatic.php | web/PagamentGrupAutomatic.php | 2e8499530f6c51ae3ce8783377335684ba101ade | 25e0b9ed1e999ee7b947299651938a23f9b03b83 | DIFERENT |
| sif/checkout-legacy/PagamentRegalAutomatic.php | web/PagamentRegalAutomatic.php | 3cee4812c722d68a97e49b5c703c51b91e69ad87 | 3cee4812c722d68a97e49b5c703c51b91e69ad87 | IDÈNTIC |
| sif/checkout-legacy/PagamentTallerAutomatic.php | web/PagamentTallerAutomatic.php | b5b60888779906ae2a6a10b611238bc6a5e3e9b1 | b5b60888779906ae2a6a10b611238bc6a5e3e9b1 | IDÈNTIC |
| sif/checkout-legacy/README.md | web/README.md | 9e3b1d6d3e1020e86a94fdafe8d9b75682f473a9 | c61e2f8e749193506f104e12f91e23be7d832bb1 | DIFERENT |
| sif/checkout-legacy/ajax/mostrarErrorEfectuarPagamentAutomatic.php | web/ajax/mostrarErrorEfectuarPagamentAutomatic.php | 5d98ec13223f3f503a0c38a201107e56980d19e1 | 5d98ec13223f3f503a0c38a201107e56980d19e1 | IDÈNTIC |
| sif/checkout-legacy/ajax/mostrar_confirmacio_bescanvia.php | web/ajax/mostrar_confirmacio_bescanvia.php | ad1b26363201903a7ed8693e406d031a8a527beb | 7ccb457d09a8765a972f973ced41c29519e6aaea | DIFERENT |
| sif/checkout-legacy/ajax/mostrar_confirmacio_inscripcio_automatic.php | web/ajax/mostrar_confirmacio_inscripcio_automatic.php | 86f6b39c855ea275095418c1ef9b597831f0b6c5 | 86f6b39c855ea275095418c1ef9b597831f0b6c5 | IDÈNTIC |
| sif/checkout-legacy/ajax/mostrar_confirmacio_inscripcio_tastet_automatic.php | web/ajax/mostrar_confirmacio_inscripcio_tastet_automatic.php | 254b2b121546b99c1ccd5f8d6f40a89ba45ae21c | 661f91b59bd00ddfc9d4a2bc66bd8501b1543ec8 | DIFERENT |
| sif/checkout-legacy/ajax/mostrar_confirmacio_regal_pagament_automatic.php | web/ajax/mostrar_confirmacio_regal_pagament_automatic.php | 111d72d82469a6adee48dad561f32dea3097b31c | 111d72d82469a6adee48dad561f32dea3097b31c | IDÈNTIC |
| sif/checkout-legacy/ajax/mostrar_confirmacio_taller_automatic.php | web/ajax/mostrar_confirmacio_taller_automatic.php | 14088cb5d3cba96bf9882ce0962de26e51319a51 | 14088cb5d3cba96bf9882ce0962de26e51319a51 | IDÈNTIC |
| sif/checkout-legacy/ajax/mostrar_footer_2.php | web/ajax/mostrar_footer_2.php | ec552c11d1539692a469bedbe6ebf99a7972f829 | 759bfacf705a0526ddda4558a8527e6ec54fd101 | DIFERENT |
| sif/checkout-legacy/ajax/mostrar_header_2.php | web/ajax/mostrar_header_2.php | f00c3651bccfaad11050351368bd4c960ae69935 | 273579385b297029c3f9842836312f75822bf627 | DIFERENT |
| sif/checkout-legacy/ajax/mostrar_pagina_confirmacio_pagament_grup_automatic.php | web/ajax/mostrar_pagina_confirmacio_pagament_grup_automatic.php | 2b33f649adcda4d9b0ae13a00c97511cbf69f6fa | 2b33f649adcda4d9b0ae13a00c97511cbf69f6fa | IDÈNTIC |
| sif/checkout-legacy/ajax/mostrar_pagina_pagament_automatic.php | web/ajax/mostrar_pagina_pagament_automatic.php | e2fec9acb36ca979cd75ea19cc2b81e97096a450 | e2fec9acb36ca979cd75ea19cc2b81e97096a450 | IDÈNTIC |
| sif/checkout-legacy/ajax/mostrar_pagina_pagament_grup_automatic.php | web/ajax/mostrar_pagina_pagament_grup_automatic.php | a74d0daa9b08f1f405a4a63e477b0df057116e8f | a74d0daa9b08f1f405a4a63e477b0df057116e8f | IDÈNTIC |
| sif/checkout-legacy/ajax/mostrar_pagina_pagament_regal_automatic.php | web/ajax/mostrar_pagina_pagament_regal_automatic.php | 3f5521c3c7b9616b064c04633aed8c879219ffff | 3f5521c3c7b9616b064c04633aed8c879219ffff | IDÈNTIC |
| sif/checkout-legacy/inc/payMeta.php | web/inc/payMeta.php | a32d8c27894b9e902bef09bb66fd124fba81d0c5 | ABSENT | ABSENT / revisar fallback |
| sif/checkout-legacy/js1619773569/mostrarConfirmacioBescanvia.min.js | web/js1619773569/mostrarConfirmacioBescanvia.min.js | fa4d2ab1da9cd2bb8d39d625a217ce70c757f5a4 | 4cd3c4e05d3b813bca3db12f069364fba0450cb6 | DIFERENT |
| sif/checkout-legacy/js1619773569/mostrarConfirmacioInscripcioAutomatic.min.js | web/js1619773569/mostrarConfirmacioInscripcioAutomatic.min.js | 578921eb1a8fc30af41dffde3345f721fb667fd1 | 261a815cb5a66796c46f121554f9b24aa38a63a7 | DIFERENT |
| sif/checkout-legacy/js1619773569/mostrarConfirmacioInscripcioTastetAutomatic.min.js | web/js1619773569/mostrarConfirmacioInscripcioTastetAutomatic.min.js | ca84b30f57232037c4b277567b7cf2bd61da7755 | 767f2d567dbb23d4e898a22fae5943c1dab7c67a | DIFERENT |
| sif/checkout-legacy/js1619773569/mostrarConfirmacioPagamentGrupAutomatic.min.js | web/js1619773569/mostrarConfirmacioPagamentGrupAutomatic.min.js | 9e754fcea7706238f3fba9cde39883d117743b65 | d5894e0099519e68e07637198e96626f7474129d | DIFERENT |
| sif/checkout-legacy/js1619773569/mostrarConfirmacioRegal.min.js | web/js1619773569/mostrarConfirmacioRegal.min.js | 853d70464738e5ff923e7dce8cfbfcc821c15936 | a6711aaf9e6c95acbcd21e8be54619b527027ae8 | DIFERENT |
| sif/checkout-legacy/js1619773569/mostrarConfirmacioTallerAutomatic.min.js | web/js1619773569/mostrarConfirmacioTallerAutomatic.min.js | 3055c826417c60fe70df9044c812c3f0f0cd936d | 87b48b38c9e860eaac12706c0ecc28bb4c64f536 | DIFERENT |
| sif/checkout-legacy/js1619773569/mostrarEfectuarPagamentAutomatic.js | web/js1619773569/mostrarEfectuarPagamentAutomatic.js | 01c7f50af9950eebda2b629ee5ea0877bed598c6 | 01c7f50af9950eebda2b629ee5ea0877bed598c6 | IDÈNTIC |
| sif/checkout-legacy/js1619773569/mostrarEfectuarPagamentGrupAutomatic.min.js | web/js1619773569/mostrarEfectuarPagamentGrupAutomatic.min.js | 296bc4d48ccfd9dcf0409d690895a027a9c5afbb | 296bc4d48ccfd9dcf0409d690895a027a9c5afbb | IDÈNTIC |
| sif/checkout-legacy/js1619773569/mostrarEfectuarPagamentRegal.min.js | web/js1619773569/mostrarEfectuarPagamentRegal.min.js | 41b7796b611bf83b8f81540c516d19a7f1987e7b | 28536937436dc9f8c02291bdc05dab47904789ed | DIFERENT |
| sif/checkout-legacy/js1619773569/mostrarEfectuarPagamentTallerAutomatic.js | web/js1619773569/mostrarEfectuarPagamentTallerAutomatic.js | 01c7f50af9950eebda2b629ee5ea0877bed598c6 | 01c7f50af9950eebda2b629ee5ea0877bed598c6 | IDÈNTIC |
| sif/checkout-legacy/js1619773569/mostrarPagamentAutomatic.min.js | web/js1619773569/mostrarPagamentAutomatic.min.js | 0bba743e4808340fb364c485176ab3de3e57586c | f084395bba4e5825e20ae8f06eaaebe9faa8a85f | DIFERENT |
| sif/checkout-legacy/js1619773569/mostrarPagamentGrupAutomatic.min.js | web/js1619773569/mostrarPagamentGrupAutomatic.min.js | 3a6e06f7948746487cf3e8c2ed69d5a21f03054d | 9903bb415a26c6a4762f0b3bfdc64486b0404a50 | DIFERENT |
| sif/checkout-legacy/js1619773569/mostrarPagamentRegal.min.js | web/js1619773569/mostrarPagamentRegal.min.js | 36dde5b210cd94ea31c388a1f5a81c13779ff586 | db9c329dcce772813773a033f98bf99b3185f34e | DIFERENT |
| sif/checkout-legacy/js1619773569/mostrarRespostaKoPagamentAutomatic.min.js | web/js1619773569/mostrarRespostaKoPagamentAutomatic.min.js | 5a9922219051ecc007c6064ee02f4bb007b6eb40 | 10afe846a4920ae99c8827e246f913de661057e1 | DIFERENT |
| sif/checkout-legacy/js1619773569/mostrarRespostaOkPagamentAutomatic.min.js | web/js1619773569/mostrarRespostaOkPagamentAutomatic.min.js | 5a9922219051ecc007c6064ee02f4bb007b6eb40 | 10afe846a4920ae99c8827e246f913de661057e1 | DIFERENT |
| sif/checkout-legacy/js1619773569/mostrarRespostaPagamentRegal.min.js | web/js1619773569/mostrarRespostaPagamentRegal.min.js | 2bd9bb41a5f1ef2dea2e8538405def4cd2db022a | 7845eebf85d2495c79d9c8b1c118ab491a491f65 | DIFERENT |
| sif/checkout-legacy/pagina_confirmacio_bescanvia.php | web/pagina_confirmacio_bescanvia.php | 4e265c3233a8f483534cb3bd38e3e681ac909326 | 53e00cabd8122dbc1c817b61ce12bd19da850770 | DIFERENT |
| sif/checkout-legacy/pagina_confirmacio_descompte_grup.php | web/pagina_confirmacio_descompte_grup.php | 7abde2694665129591a3280353c33eef3b7b4121 | 58969ab2c61332d75f3b8a04f36579782e4e5ac2 | DIFERENT |
| sif/checkout-legacy/pagina_confirmacio_grup_automatic.php | web/pagina_confirmacio_grup_automatic.php | 57e14b8626fc0e040aee8b100f0270d6f081774e | 0b271ca23e8cbffe474bf14cb799a20939b1787c | DIFERENT |
| sif/checkout-legacy/pagina_confirmacio_inscripcio_automatic.php | web/pagina_confirmacio_inscripcio_automatic.php | 3fb90bfd4f63758bb83877855147c21877c76061 | ca1003dc9f274121a6943a3227e5f464773e216b | DIFERENT |
| sif/checkout-legacy/pagina_confirmacio_regal_automatic.php | web/pagina_confirmacio_regal_automatic.php | 808609a23841cedd0cdb434edd094b8dfc37cbcd | 7672047d61f7a854fd342e2067c221568f3f2421 | DIFERENT |
| sif/checkout-legacy/pagina_confirmacio_taller_automatic.php | web/pagina_confirmacio_taller_automatic.php | fc1eead89d866bbc64f94060b3533f16808b3ea6 | 2826bbf7161003fb40a48fef1002fb44233455c0 | DIFERENT |
| sif/checkout-legacy/pagina_confirmacio_tastets_automatic.php | web/pagina_confirmacio_tastets_automatic.php | 2103283e2c43067fa18cc6c62824d8e6a0e4feee | 115d5d8144efcaeca32676a331c73497785c2a55 | DIFERENT |
| sif/checkout-legacy/pagina_efectuar_pagament_automatic.php | web/pagina_efectuar_pagament_automatic.php | 71c581701e42d62032981b52881f3da568f9ea7e | 418bbc242f8dfb777d96a34e8ff51822da2ae65c | DIFERENT |
| sif/checkout-legacy/pagina_efectuar_pagament_grup_automatic.php | web/pagina_efectuar_pagament_grup_automatic.php | 89b299525a79e3b745ebe5349e61898e4bccea62 | 43a859664765c0295b480c4ee5123c2efb97e1e8 | DIFERENT |
| sif/checkout-legacy/pagina_efectuar_pagament_regal_automatic.php | web/pagina_efectuar_pagament_regal_automatic.php | 50e25296b76596e065e447a71d9c144dcd24dc94 | a7179132600e4f79e38f770a75c24c689bc57561 | DIFERENT |
| sif/checkout-legacy/pagina_efectuar_pagament_taller_automatic.php | web/pagina_efectuar_pagament_taller_automatic.php | 7d13c2eaa8d02992a7a4284c564cc11a99a0a509 | 1493fc5299d2ed63973a5a3ca5fa74e1677043b4 | DIFERENT |
| sif/checkout-legacy/pagina_pagament_automatic.php | web/pagina_pagament_automatic.php | 0fd1c2b47353ef391af60ee71987378a6239e295 | 9b6b960d6fafae037d828c2c0c5cd77b7ef1ed6d | DIFERENT |
| sif/checkout-legacy/pagina_pagament_grup_automatic.php | web/pagina_pagament_grup_automatic.php | fde4427317d343a2a7dffae0d1751c6dd139a6f1 | ca7d06f58fbc68a34e7a72663bd247a6d89fae49 | DIFERENT |
| sif/checkout-legacy/pagina_pagament_regal_automatic.php | web/pagina_pagament_regal_automatic.php | 733338d6461748347f05ae966ec4706293fb5c77 | d47922ab46d6056094cb9582ccafa8dea2f658eb | DIFERENT |
| sif/checkout-legacy/realitzaPagamentAutomatic.php | web/realitzaPagamentAutomatic.php | 44b16e25b1ba5f5e1055775de21f8f3b6cacfaab | 25dec43354acb7d369650c93e8800129b2ee87d4 | DIFERENT |
| sif/checkout-legacy/realitzaPagamentGrupAutomatic.php | web/realitzaPagamentGrupAutomatic.php | 0aa10edcfbfb25b399c214f8bb5e0449b37d30f9 | 70f056a5e9b6565a8979225381436db830a00bc4 | DIFERENT |
| sif/checkout-legacy/realitzaPagamentRegalAutomatic.php | web/realitzaPagamentRegalAutomatic.php | 5d2e11d58b40d856ee0dfbcf4a2980b390b6fc51 | d4dad40cad3fb1f8cf353a477ddd7187050fabb4 | DIFERENT |
| sif/checkout-legacy/realitzaPagamentTallerAutomatic.php | web/realitzaPagamentTallerAutomatic.php | e5f5fc9a914c84b4bbc28a5f2c0154b908f80ca2 | 8e1c8ea3ad85189d7a3dfcce10a27afe4b723f23 | DIFERENT |
| sif/checkout-legacy/respostaKoPagamentAutomatic.php | web/respostaKoPagamentAutomatic.php | 226d4cb5c92245cb33c249932ffd1847b2c6c164 | 7ed08d43e790bdc5c1ad0e75392bc5cb8c18dd8f | DIFERENT |
| sif/checkout-legacy/respostaKoPagamentRegal.php | web/respostaKoPagamentRegal.php | f6ef8e046e6b97bac11023c961da387afd1fa158 | 2390fc2ea1d4c548fb2e6e37ca4434e9cdec575f | DIFERENT |
| sif/checkout-legacy/respostaOkPagamentAutomatic.php | web/respostaOkPagamentAutomatic.php | b7a730d3c243031d332ed4565f2d67fbf3d68ad8 | 40022abde094d8dd9019f8102f085deb933fd789 | DIFERENT |
| sif/checkout-legacy/respostaOkPagamentRegal.php | web/respostaOkPagamentRegal.php | 10950e63d683b0d80d52fd080ae4e709964f5025 | adb6e7c2234b650f5f09b94def7ebabcc683a296 | DIFERENT |
| sif/config/pay-domain.runtime-secrets.example.ini | sif/config/pay-domain.runtime-secrets.example.ini | bd70e8deb5fc199bee65677dbd7bacb8ed8e4790 | ed016d4a07fb4a11ba2f70eac73fb08349140348 | DIFERENT |
| sif/config/pay-web-routes.php | sif/config/pay-web-routes.php | 498e6ef79c7b2ea40a64cf192f433a68f31fb687 | 3199751f6944e09d3594ce1fd5b1283f79adab12 | DIFERENT |
| sif/public/pay-web.php | sif/public/pay-web.php | a196c1ff39f2797995a416d4fa4fce7a3752d6a2 | 214670facd2555b4b0634e57a538e129427a0206 | DIFERENT |
| sif/scripts/audit-pay-runtime-includes.php | sif/scripts/audit-pay-runtime-includes.php | 7e919a2cdedd894d996fca00bd5f966d189aa2f8 | 7e919a2cdedd894d996fca00bd5f966d189aa2f8 | IDÈNTIC |
| sif/scripts/preflight-pay-domain.php | sif/scripts/preflight-pay-domain.php | 36c3173af32814683816045bac424ccb4d24cbad | a862d60dd1f36b52b2ccfe49c5f24d8f6256e1d7 | DIFERENT |
| sif/scripts/stage-pay-checkout.php | sif/scripts/stage-pay-checkout.php | d86d9cd76e71a9fa6afc1316ddfba4ebb456eee8 | ABSENT | ABSENT / revisar fallback |
| sif/src/Http/PayWebRouter.php | sif/src/Http/PayWebRouter.php | b0dc1b51bad2b81bef2fbcbb8cdb5469d689b35d | e42530883f92c8ba022413105f3c6c932c2d2344 | DIFERENT |
| sif/src/Service/PayCheckoutIncludeAudit.php | sif/src/Service/PayCheckoutIncludeAudit.php | 9e39773cfe871a3d7aafa99acf75da65d0caa931 | d8697af09dfbe92714723d2bcfbc1930bcf2e249 | DIFERENT |
| sif/src/Service/PayCheckoutRemoteScriptAudit.php | sif/src/Service/PayCheckoutRemoteScriptAudit.php | 520e4536d5b14359d161ba0f70707019e9246fee | 520e4536d5b14359d161ba0f70707019e9246fee | IDÈNTIC |
| sif/tests/Integration/PublicWebMutationAuthorizationTest.php | sif/tests/Integration/PublicWebMutationAuthorizationTest.php | 0441056fa7d62dfa2a3dd48e6233a24d290a0caf | 83fbfa7132fd608f4a21b7f7b1d4df46797bc981 | DIFERENT |
| sif/tests/Unit/PayCheckoutIncludeAuditTest.php | sif/tests/Unit/PayCheckoutIncludeAuditTest.php | 2a1d6a35b72d5554ff4c90e0300ea76436d71036 | 23c935602718380050562e1318a54e2dd5cf0e3b | DIFERENT |
| sif/tests/Unit/PayCheckoutRemoteScriptAuditTest.php | sif/tests/Unit/PayCheckoutRemoteScriptAuditTest.php | e0dd2d5d2955e463893471fbce5b960ea4d808a7 | e0dd2d5d2955e463893471fbce5b960ea4d808a7 | IDÈNTIC |
| sif/tests/Unit/PayPackEditionSummaryTest.php | sif/tests/Unit/PayPackEditionSummaryTest.php | c3910336ee3658c1995b3bc2caaf5cbaf1d7436b | be7f7e333febbd36961e039d9cf3d11963c4ecc1 | DIFERENT |
| sif/tests/Unit/PayWebRouterTest.php | sif/tests/Unit/PayWebRouterTest.php | 8b20d461277d4bb538d7269c91877fcf844cfda8 | fcc3edc9edb10460678412cb23d76885151f1712 | DIFERENT |
| sif/tests/Unit/PrismaPayUrlsTest.php | sif/tests/Unit/PrismaPayUrlsTest.php | 127e387d5c833dded6000dbec36550bd94955a25 | b0317f4a1a366ed58fff5985719fd35ca9e41b70 | DIFERENT |
| sif/tests/run-pay-domain-tests.php | sif/tests/run-pay-domain-tests.php | 8f2360eb89dec9275d3741cdc03644cf8236c9b0 | 5274518f3b461f1b5dcbf06fd52a6c73ddb6a250 | DIFERENT |
| web/DescompteAmic.php | web/DescompteAmic.php | b369fbefe64edaf1f510ce01819128b074ccbb9b | 08d418174fa679128184131cafb177442ccc2a90 | DIFERENT |
| web/DescompteGrup.php | web/DescompteGrup.php | bffa9e6171c6cfe57b24e330a0ef3c8175d9726d | 904f997e086e0abca3a6006084d4241adcdac8a5 | DIFERENT |
| web/README.md | web/README.md | c32adf4debe710d51224f4cf2892b3a21c3b8487 | c61e2f8e749193506f104e12f91e23be7d832bb1 | DIFERENT |
| web/RegalCurs.php | web/RegalCurs.php | 9b29085629f46a3d2609df03e4e683e7421bf547 | ade39e844ca3874d5bf4fa8fa8a9e6a2ff32b5e7 | DIFERENT |
| web/ajax/enviarInscripcio.php | web/ajax/enviarInscripcio.php | 6529410a3e5fbc23f0b52c98c1b5e72be8618b31 | 2888bf6f43e8eebab6f14116a1d4469cde46aa65 | DIFERENT |
| web/ajax/enviarInscripcioAfiliat.php | web/ajax/enviarInscripcioAfiliat.php | 6aa8be0d4b454618fe02c4a34ee0cb71bdd2b04c | 6aa8be0d4b454618fe02c4a34ee0cb71bdd2b04c | IDÈNTIC |
| web/ajax/enviarInscripcioPack.php | web/ajax/enviarInscripcioPack.php | 6cd8c4225ba7134362591759f6c8895534572cd2 | 6cd8c4225ba7134362591759f6c8895534572cd2 | IDÈNTIC |
| web/ajax/enviarInscripcioTaller.php | web/ajax/enviarInscripcioTaller.php | 5be10887abf622e18432f9dea0b1115f51e62e53 | 5be10887abf622e18432f9dea0b1115f51e62e53 | IDÈNTIC |
| web/checkout-support/ConnexioBBDD_PreparedStatment.php | web/ConnexioBBDD_PreparedStatment.php | bd0b05e6bfabd748a024fb8ecc2b69720e6327d0 | e39e9aff328944191f76028ce79559291d43de89 | DIFERENT |
| web/checkout-support/Curs.php | web/Curs.php | 6b21d2478e8e5903c129442be505dde6d1e4897d | 7b51928bbd3fc401f069f0a082644a6c43762eb9 | DIFERENT |
| web/checkout-support/Date.php | web/Date.php | e18781122f5eff55b3e409006881203443d46a3f | e18781122f5eff55b3e409006881203443d46a3f | IDÈNTIC |
| web/checkout-support/Edicio.php | web/Edicio.php | be0177b534644eba1a94046af64ae938d5648a23 | a2a8b70110406b0e071ccd6fead6f607268330cc | DIFERENT |
| web/checkout-support/GiftCheckoutToken.php | web/GiftCheckoutToken.php | b18e01604a693c96afe28df3288a4b655c99cbaa | b18e01604a693c96afe28df3288a4b655c99cbaa | IDÈNTIC |
| web/checkout-support/GiftLegacyLinkToken.php | web/GiftLegacyLinkToken.php | 3b952a0a80245a90d42316fa094b48c37b0b3fbc | 3b952a0a80245a90d42316fa094b48c37b0b3fbc | IDÈNTIC |
| web/checkout-support/Imatge.php | web/Imatge.php | d93f9a769b22c62cfcdf1cae64c1cf1a69fb9004 | d93f9a769b22c62cfcdf1cae64c1cf1a69fb9004 | IDÈNTIC |
| web/checkout-support/Mail.php | web/Mail.php | ffb50cc264b400e8453690a607def8a58c40689d | 4bf262cd1371fc4f7c5c58208038566f759d4c06 | DIFERENT |
| web/checkout-support/MailSMTP.php | web/MailSMTP.php | 6ba846e6877db35217f6bce24e7f1175c7c25d93 | 6ba846e6877db35217f6bce24e7f1175c7c25d93 | IDÈNTIC |
| web/checkout-support/MailSMTPComvive.php | web/MailSMTPComvive.php | 8fd9d1f625a2045cdd628df88b906d6d7f6894df | 8fd9d1f625a2045cdd628df88b906d6d7f6894df | IDÈNTIC |
| web/checkout-support/Numero.php | web/Numero.php | 6881e3409a0519325f407af0beecca0fecdda8e6 | 6881e3409a0519325f407af0beecca0fecdda8e6 | IDÈNTIC |
| web/checkout-support/PHPMailerAutoload.php | web/PHPMailerAutoload.php | eaa2e30349bb1d221ae88846e05361e83e610731 | 2f9985006a2dfd6459c50c1aab9d5af11f56aa35 | DIFERENT |
| web/checkout-support/PagamentRegal.php | web/PagamentRegal.php | 4b75b78af74d8cdb250780254d491397312752ec | 4b75b78af74d8cdb250780254d491397312752ec | IDÈNTIC |
| web/checkout-support/PaginaConfirmacioTastet.php | web/PaginaConfirmacioTastet.php | 31d2f5540c89c172636157e9d62e584b7b5be0e1 | 31d2f5540c89c172636157e9d62e584b7b5be0e1 | IDÈNTIC |
| web/checkout-support/PayPackEditionSummary.php | web/PayPackEditionSummary.php | 65f112de02e946ec299b405cad8f95beddf1407f | ABSENT | ABSENT / revisar fallback |
| web/checkout-support/Perfil.php | web/Perfil.php | 0b88002605eaa10930a0ac04e05367dd74d67c2b | 0b88002605eaa10930a0ac04e05367dd74d67c2b | IDÈNTIC |
| web/checkout-support/Template.php | web/Template.php | 0ee8d5c0e2ddc28db5bfd8166bb3622d5d44d864 | 0ee8d5c0e2ddc28db5bfd8166bb3622d5d44d864 | IDÈNTIC |
| web/checkout-support/Text.php | web/Text.php | 8d3f616a789ab929f572b23fc566b4bf8ca35b7b | 8d3f616a789ab929f572b23fc566b4bf8ca35b7b | IDÈNTIC |
| web/checkout-support/Uc108ConfirmationToken.php | web/Uc108ConfirmationToken.php | 588dd6c8ded4247dfde4dc1a32f2feae20877a4f | 51c2bc51f7d68cc36dabf311388d7035a53caaad | DIFERENT |
| web/checkout-support/Url.php | web/Url.php | 09eab07d6e466a75106bc32aa22c05f1a984f3f9 | 09eab07d6e466a75106bc32aa22c05f1a984f3f9 | IDÈNTIC |
| web/checkout-support/Video.php | web/Video.php | 07ab746c97df7441116f254e7365429ad9b0d098 | 07ab746c97df7441116f254e7365429ad9b0d098 | IDÈNTIC |
| web/checkout-support/class.phpmailer.php | web/class.phpmailer.php | 5579589894547f395c506bbc55fcac49ee77dcd5 | 6fc5b36b3f0be313aaefb660b83b7cea0aa59bc8 | DIFERENT |
| web/checkout-support/class.smtp.php | web/class.smtp.php | 81a85d08a28edb101504e368c558858709d87e3b | 6fc5b36b3f0be313aaefb660b83b7cea0aa59bc8 | DIFERENT |
| web/checkout-support/inc/GroupedPaymentAccessToken.php | web/inc/GroupedPaymentAccessToken.php | d9f2225cb5c3d84b36fa1165652098baee98ddfe | ABSENT | ABSENT / revisar fallback |
| web/checkout-support/inc/GroupedPaymentLegacyCompatibility.php | web/inc/GroupedPaymentLegacyCompatibility.php | 347a0ab408c93f3caf8a82763f65b389e38e564f | ABSENT | ABSENT / revisar fallback |
| web/checkout-support/inc/GroupedPaymentTokenPolicy.php | web/inc/GroupedPaymentTokenPolicy.php | a3a562a84cd43968bea8572a6a324c7396779d13 | ABSENT | ABSENT / revisar fallback |
| web/checkout-support/inc/JasomNovicePaymentGate.php | web/inc/JasomNovicePaymentGate.php | d7daf9db7b6adaa4821fda660bf5367c1ae03c35 | 0923a78875ec33d4db8867884d75973123ecded4 | DIFERENT |
| web/checkout-support/inc/LegacyPaymentToken.php | web/inc/LegacyPaymentToken.php | f1732d7394f522e6dfbc6a3deae3ec14471d15da | f1732d7394f522e6dfbc6a3deae3ec14471d15da | IDÈNTIC |
| web/checkout-support/inc/PackConfirmationToken.php | web/inc/PackConfirmationToken.php | bd7b9e85e6f7e8503952bb90765c0a90521bdf21 | bd7b9e85e6f7e8503952bb90765c0a90521bdf21 | IDÈNTIC |
| web/checkout-support/inc/PackPaymentGate.php | web/inc/PackPaymentGate.php | 00487684f073185c4c13136d1155c936092e7b2a | 00487684f073185c4c13136d1155c936092e7b2a | IDÈNTIC |
| web/checkout-support/inc/SifPaymentIntentClient.php | web/inc/SifPaymentIntentClient.php | 92cfc8cf05d3e21fcef95b82ee4905db71938b2b | 92cfc8cf05d3e21fcef95b82ee4905db71938b2b | IDÈNTIC |
| web/checkout-support/inc/SifRedsysGroupIntentClient.php | web/inc/SifRedsysGroupIntentClient.php | bdebf2b329dd01e6265bf7f3c355517c4ac6ee81 | bdebf2b329dd01e6265bf7f3c355517c4ac6ee81 | IDÈNTIC |
| web/checkout-support/inc/apiRedsys.php | web/inc/apiRedsys.php | d1bd132bfb63ebd8abcd7658c62e28570f2096fa | d1bd132bfb63ebd8abcd7658c62e28570f2096fa | IDÈNTIC |
| web/checkout-support/inc/buscarPaginaStmt.php | web/inc/buscarPaginaStmt.php | e1f5a88eee1400ed01428d31de8a3dc71e50e9e3 | e1f5a88eee1400ed01428d31de8a3dc71e50e9e3 | IDÈNTIC |
| web/checkout-support/inc/missatgesError.php | web/inc/missatgesError.php | c669d678a790ce0cdc87da8c8cb55f0fe39f7561 | c669d678a790ce0cdc87da8c8cb55f0fe39f7561 | IDÈNTIC |
| web/checkout-support/templates/dades/dadesAlumneCentre.php | web/templates/dades/dadesAlumneCentre.php | 9c8ebb23358196e4a7b8e97f0628b454fb784a68 | 9c8ebb23358196e4a7b8e97f0628b454fb784a68 | IDÈNTIC |
| web/checkout-support/templates/dades/dadesAlumnesCentre.php | web/templates/dades/dadesAlumnesCentre.php | 9a4cd8bcf42f25e00a61d68b03c26a9a9088c6eb | 9a4cd8bcf42f25e00a61d68b03c26a9a9088c6eb | IDÈNTIC |
| web/checkout-support/templates/dades/dadesContacteCentre.php | web/templates/dades/dadesContacteCentre.php | 3bb9ef8b8a4144dabc6d9df9edbaa78a0a38e25e | 3bb9ef8b8a4144dabc6d9df9edbaa78a0a38e25e | IDÈNTIC |
| web/checkout-support/templates/dades/dadesCursCentre.php | web/templates/dades/dadesCursCentre.php | b816fa775f8cca4a738e325d2460cac0a9850668 | b816fa775f8cca4a738e325d2460cac0a9850668 | IDÈNTIC |
| web/checkout-support/templates/dades/dadesNecesariesAlumnesDescompteGrup.php | web/templates/dades/dadesNecesariesAlumnesDescompteGrup.php | 0dfffa53c5d63a01dbb1edaadd51712585211481 | 0dfffa53c5d63a01dbb1edaadd51712585211481 | IDÈNTIC |
| web/checkout-support/templates/dades/dadesNecesariesContacteDescompteGrup.php | web/templates/dades/dadesNecesariesContacteDescompteGrup.php | 612d35124f9ab24600f55522cf472479a77e3c31 | 612d35124f9ab24600f55522cf472479a77e3c31 | IDÈNTIC |
| web/checkout-support/templates/dades/dadesNecesariesInscripcio.php | web/templates/dades/dadesNecesariesInscripcio.php | 622e8521fc75c84e43ab21b3d6959e1e623a3cbc | 622e8521fc75c84e43ab21b3d6959e1e623a3cbc | IDÈNTIC |
| web/checkout-support/templates/dades/dadesNecesariesPack.php | web/templates/dades/dadesNecesariesPack.php | 5e23728cd689512dbf328e789d09519c71b81825 | 5e23728cd689512dbf328e789d09519c71b81825 | IDÈNTIC |
| web/checkout-support/templates/dades/dadesNecesariesRegal.php | web/templates/dades/dadesNecesariesRegal.php | 4b170405ee06061a5bab13a7d448dc195a763689 | 4b170405ee06061a5bab13a7d448dc195a763689 | IDÈNTIC |
| web/checkout-support/templates/dades/pagaments/dadesComanda.php | web/templates/dades/pagaments/dadesComanda.php | db6f98b855b10f6b29708cda7e66819155133ad3 | db6f98b855b10f6b29708cda7e66819155133ad3 | IDÈNTIC |
| web/checkout-support/templates/dades/pagaments/dadesComandaNoPagament.php | web/templates/dades/pagaments/dadesComandaNoPagament.php | 8229d3c488b9eacd6d643acf4dab2dde1e75d07b | 8229d3c488b9eacd6d643acf4dab2dde1e75d07b | IDÈNTIC |
| web/checkout-support/templates/dades/pagaments/missatgeTextManeresPagar.php | web/templates/dades/pagaments/missatgeTextManeresPagar.php | ca7dbda1ceb75f65e003260990955e7b70b700ea | ca7dbda1ceb75f65e003260990955e7b70b700ea | IDÈNTIC |
| web/checkout-support/templates/dades/pagaments/missatgeTextManeresPagar2.php | web/templates/dades/pagaments/missatgeTextManeresPagar2.php | 3f23bb64c608a997a153d08e25242479d5887739 | 3f23bb64c608a997a153d08e25242479d5887739 | IDÈNTIC |
| web/checkout-support/templates/dades/pagaments/textManeresPagarVersioWebTargeta.php | web/templates/dades/pagaments/textManeresPagarVersioWebTargeta.php | a14c1436a93760514278630d4844f80d2995546a | a14c1436a93760514278630d4844f80d2995546a | IDÈNTIC |
| web/checkout-support/templates/dades/pagaments/textManeresPagarVersioWebTransferencia.php | web/templates/dades/pagaments/textManeresPagarVersioWebTransferencia.php | e1de3357a75aee536c669546d3b0825a482d2d4b | e1de3357a75aee536c669546d3b0825a482d2d4b | IDÈNTIC |
| web/checkout-support/templates/dades/requadreDadesCurs_DescompteGrup.php | web/templates/dades/requadreDadesCurs_DescompteGrup.php | 6e9fe943dbfaf817ea4f7e2eb06c150f8ef25637 | 6e9fe943dbfaf817ea4f7e2eb06c150f8ef25637 | IDÈNTIC |
| web/checkout-support/templates/dades/requadreDadesPersonals.php | web/templates/dades/requadreDadesPersonals.php | 36495a1f5d496d410d5cdd023e7ae79e719cf162 | 36495a1f5d496d410d5cdd023e7ae79e719cf162 | IDÈNTIC |
| web/checkout-support/templates/dades/requadreDadesPersonalsCurs.php | web/templates/dades/requadreDadesPersonalsCurs.php | 6479a4271123adabd8f121a09d90f6149c16910b | 6479a4271123adabd8f121a09d90f6149c16910b | IDÈNTIC |
| web/checkout-support/templates/dades/requadreDadesPersonalsProfessionals.php | web/templates/dades/requadreDadesPersonalsProfessionals.php | c9de45c5bbe43031735e46bbfb8d0d8c989717f8 | c9de45c5bbe43031735e46bbfb8d0d8c989717f8 | IDÈNTIC |
| web/checkout-support/templates/inscripcions/enviamentAlumnesDescompteGrup.php | web/templates/inscripcions/enviamentAlumnesDescompteGrup.php | 5429ca8f6fce325e8216840353e7df4f5865694a | 5429ca8f6fce325e8216840353e7df4f5865694a | IDÈNTIC |
| web/checkout-support/templates/inscripcions/enviamentBescanvia.php | web/templates/inscripcions/enviamentBescanvia.php | 42bc05f1f64da40866795d72d6c24c74fc1430aa | 42bc05f1f64da40866795d72d6c24c74fc1430aa | IDÈNTIC |
| web/checkout-support/templates/inscripcions/enviamentContacteDescompteGrup.php | web/templates/inscripcions/enviamentContacteDescompteGrup.php | 52e2b0c72168ce8539b611c2b5026749f6e2fd7a | 52e2b0c72168ce8539b611c2b5026749f6e2fd7a | IDÈNTIC |
| web/checkout-support/templates/inscripcions/enviamentInscripcio.php | web/templates/inscripcions/enviamentInscripcio.php | 5eba1ebf7aa2dc0b2896978f1e0a681a9fd2486b | 5eba1ebf7aa2dc0b2896978f1e0a681a9fd2486b | IDÈNTIC |
| web/checkout-support/templates/inscripcions/enviamentInscripcioAmbDescompte.php | web/templates/inscripcions/enviamentInscripcioAmbDescompte.php | a0bd78de08416f7cba01c01700326bf405866fd1 | a0bd78de08416f7cba01c01700326bf405866fd1 | IDÈNTIC |
| web/checkout-support/templates/inscripcions/enviamentInscripcioCurt.php | web/templates/inscripcions/enviamentInscripcioCurt.php | 116ed6e44fe5e00aa16685037e8d0046f7873f0e | 116ed6e44fe5e00aa16685037e8d0046f7873f0e | IDÈNTIC |
| web/checkout-support/templates/inscripcions/enviamentPack.php | web/templates/inscripcions/enviamentPack.php | c1c47c2b0e7e9494efddd8c1f929bdd4190783a2 | c1c47c2b0e7e9494efddd8c1f929bdd4190783a2 | IDÈNTIC |
| web/checkout-support/templates/inscripcions/enviamentPackCurt.php | web/templates/inscripcions/enviamentPackCurt.php | 0e3d25e6b141febedac04b9bdb545140692f0519 | 0e3d25e6b141febedac04b9bdb545140692f0519 | IDÈNTIC |
| web/checkout-support/templates/inscripcions/enviamentRegal.php | web/templates/inscripcions/enviamentRegal.php | 83b521d979cda85571f8d941cc5c42d28e38bbe3 | 83b521d979cda85571f8d941cc5c42d28e38bbe3 | IDÈNTIC |
| web/checkout-support/templates/inscripcions/enviamentRegalCurt.php | web/templates/inscripcions/enviamentRegalCurt.php | 2dd882c31d9e372afcf068ab18c97e2c57d3742f | 2dd882c31d9e372afcf068ab18c97e2c57d3742f | IDÈNTIC |
| web/checkout-support/templates/inscripcions/enviamentUSOC.php | web/templates/inscripcions/enviamentUSOC.php | d069e69e70a07a184f989a81fb20fd60b36bc40d | d069e69e70a07a184f989a81fb20fd60b36bc40d | IDÈNTIC |
| web/checkout-support/templates/inscripcions/enviamentUSOCCurt.php | web/templates/inscripcions/enviamentUSOCCurt.php | 6bb999aa791b631714cce6c1032bc218e08d43a9 | 6bb999aa791b631714cce6c1032bc218e08d43a9 | IDÈNTIC |
| web/checkout-support/templates/inscripcions/usoc/enviamentInscripcioAmbDescompte.php | web/templates/inscripcions/usoc/enviamentInscripcioAmbDescompte.php | 01ab27f3781807556cdefafd81ff6ddf19ea7aa2 | 01ab27f3781807556cdefafd81ff6ddf19ea7aa2 | IDÈNTIC |
| web/checkout-support/templates/vistes/inputText.php | web/templates/vistes/inputText.php | c8130624b4922b7495bce1d7fd1b4341dba032cc | c8130624b4922b7495bce1d7fd1b4341dba032cc | IDÈNTIC |
| web/checkout-support/templates/vistes/paginaPagamentError.php | web/templates/vistes/paginaPagamentError.php | d7993c935649d1a19966935f33e48889dd3cefab | d7993c935649d1a19966935f33e48889dd3cefab | IDÈNTIC |
| web/checkout-support/templates/vistes/paginaPagamentVistaFooter.php | web/templates/vistes/paginaPagamentVistaFooter.php | 0982812c4b493f3e1d2b389863b0673ad074db44 | 0982812c4b493f3e1d2b389863b0673ad074db44 | IDÈNTIC |
| web/checkout-support/templates/vistes/paginaPagamentVistaHeader.php | web/templates/vistes/paginaPagamentVistaHeader.php | 6477b3d54d159d7f107f9d5df32a803e61839006 | 6477b3d54d159d7f107f9d5df32a803e61839006 | IDÈNTIC |
| web/checkout-support/templates/vistes/paginaPagaments/curs.php | web/templates/vistes/paginaPagaments/curs.php | 13508c6723c91b21b5fa534a4d6a693d7cb448d5 | 13508c6723c91b21b5fa534a4d6a693d7cb448d5 | IDÈNTIC |
| web/checkout-support/templates/vistes/paginaPagaments/grup.php | web/templates/vistes/paginaPagaments/grup.php | 929d3133840b0d2c8da1c1a64787c8832a85c00a | 929d3133840b0d2c8da1c1a64787c8832a85c00a | IDÈNTIC |
| web/checkout-support/templates/vistes/paginaPagaments/html/inputDNI.php | web/templates/vistes/paginaPagaments/html/inputDNI.php | 4e9f2ebe08a71f4d7407c58556a7056b0e189e95 | 4e9f2ebe08a71f4d7407c58556a7056b0e189e95 | IDÈNTIC |
| web/checkout-support/templates/vistes/paginaPagaments/html/inputFraccionat.php | web/templates/vistes/paginaPagaments/html/inputFraccionat.php | 522482a9a8cb37fb795c6fa247cb176edf6af8b2 | 522482a9a8cb37fb795c6fa247cb176edf6af8b2 | IDÈNTIC |
| web/checkout-support/templates/vistes/paginaPagaments/html/inputNom.php | web/templates/vistes/paginaPagaments/html/inputNom.php | 31a4f251101cd922fb2cdf43c275235e8b972e5b | 31a4f251101cd922fb2cdf43c275235e8b972e5b | IDÈNTIC |
| web/checkout-support/templates/vistes/paginaPagaments/pack.php | web/templates/vistes/paginaPagaments/pack.php | b38a41eacd8920b5641a2b8b34f01f54b60230a1 | b38a41eacd8920b5641a2b8b34f01f54b60230a1 | IDÈNTIC |
| web/checkout-support/templates/vistes/paginaPagaments/regal.php | web/templates/vistes/paginaPagaments/regal.php | c5aa76f85f0364d06a014ebda9a0760740e2de49 | c5aa76f85f0364d06a014ebda9a0760740e2de49 | IDÈNTIC |
| web/inc/PrismaPayUrls.php | web/inc/PrismaPayUrls.php | c4b3e08a3a62d4402d2d86bf84533be45d109b5a | f430a9e5b4630ab2e2c471cad641d47792e8945e | DIFERENT |
| web/inc/PublicWebMutationAuthorization.php | web/inc/PublicWebMutationAuthorization.php | 6276f68724b8293c2e5a6edf245287edc479d9a1 | 46458d8c279afbfd5da71dae5d24fb591cafac22 | DIFERENT |
| web/js1619773569/lazysizes.min.js | web/js1619773569/lazysizes.min.js | 510a292e1deb510d8425ed948a8f353979a69f78 | 510a292e1deb510d8425ed948a8f353979a69f78 | IDÈNTIC |
| web/js1619773569/mostrarBescanvia.min.js | web/js1619773569/mostrarBescanvia.min.js | e2271e5aae2f5087431cb496cb296c9469c168a0 | f68991700c9a99eb46a1490a8c2d091c3ffbf331 | DIFERENT |
| web/js1619773569/mostrarInscripcioPack.min.js | web/js1619773569/mostrarInscripcioPack.min.js | afcd8fadb8bc6e234bc0454e9c22a21847769575 | 24a4c2744250cd2b3ab0e1af53582d4a6f4e7353 | DIFERENT |
| web/js1619773569/mostrarInscripcioTaller.min.js | web/js1619773569/mostrarInscripcioTaller.min.js | 8c0766ad81d7fe9bc3eaa8108a770e425438922a | e4084d7f089d7b9639437c767da09d548885e56d | DIFERENT |
| web/js1619773569/mostrarInscripcions.min.js | web/js1619773569/mostrarInscripcions.min.js | 29d384c5dae180d5f385c0022c6a63304876d1a2 | 2adee6760301c743dd18ca8f6310f0ca94d65358 | DIFERENT |
| web/js1619773569/mostrarInscripcionsAfiliats.min.js | web/js1619773569/mostrarInscripcionsAfiliats.min.js | 5cc1deaf3a7e5e9544730464b8d365b4523798e1 | ec25692ba9e0b097287f77575c28248f8b06ff33 | DIFERENT |
| web/js1619773569/mostrarInscripcionsDescomptesUsoc.min.js | web/js1619773569/mostrarInscripcionsDescomptesUsoc.min.js | 6fc0000cad8a6a35976e25d56b2b39a6c5f55430 | 4b7a07f8498599cc4e7d8052b418be0d4cac50ec | DIFERENT |
| web/js1619773569/mostrarRegal.min.js | web/js1619773569/mostrarRegal.min.js | 84354c1741b77d52f03f1c2a701d100f3d800391 | 0c09e166634d202f77725105266de6a1e64b342c | DIFERENT |
| web/js1619773569/obrirTancar.min.js | web/js1619773569/obrirTancar.min.js | 4ba105f0171d42a49a125eaab6edb1ff8f6a60bc | 4ba105f0171d42a49a125eaab6edb1ff8f6a60bc | IDÈNTIC |
| web/js1619773569/prisma-pay.js | web/js1619773569/prisma-pay.js | cf6f6a447376fdf951531d18134ed9c0567103f0 | 438701c732a1c6efc5d0b7fe19c26448f9015d51 | DIFERENT |
| web/legacy-content/EdicioPack.php | web/EdicioPack.php | db892041c0782bef55ad1b923888904242f325bf | 1f03318350e543ee69d9d79da47d33d5f762b01c | DIFERENT |
| web/pagina_bescanvia.php | web/pagina_bescanvia.php | dd1c3df56e342765c173758b874eaada1c22cd95 | e7411d6be129e994a292fbf0d9f964db0ef1b96a | DIFERENT |
| web/pagina_inscripcio_afiliats.php | web/pagina_inscripcio_afiliats.php | b9faee662830818b71552e498305c9cc1829f43c | 4a75986d227da9bad4dd48c78e6069d454d51ede | DIFERENT |
| web/pagina_inscripcio_pack.php | web/pagina_inscripcio_pack.php | 88112658544f97c3e880b90e1b9acdc51f7e9f9d | 994d1245a35452f89fb224ced63785eb8e9deefb | DIFERENT |
| web/pagina_inscripcio_taller.php | web/pagina_inscripcio_taller.php | 0ecfb7e2d5349872d88b5a678035d17673e3f7a3 | 8814cd4fa97ec7db9988a5f4f6924daa2f756f57 | DIFERENT |
| web/pagina_inscripcions.php | web/pagina_inscripcions.php | cf670ca3c80e41113ed175fbe6292fa7ac6fe066 | a06b1b6681b630e8329bf0ced16de50bbb11bf83 | DIFERENT |
| web/pagina_inscripcions_tastets.php | web/pagina_inscripcions_tastets.php | 507a3747356154aeb3fd97cf8ddb60c293e49539 | e15b44801f85002a3abbe4618960ee5c2d61b59c | DIFERENT |
| web/pagina_regal.php | web/pagina_regal.php | 2a622a0d5dfd682db54da1eb4769d464bf9b402a | 9945c3c736bed914d52a5b5127aed0c743e899a1 | DIFERENT |
| web/sql/auditoria_packs_checkout_pay.sql | web/sql/auditoria_packs_checkout_pay.sql | f1572fc930683cf7ed0246a2ab3c857ed3ddc2e4 | ABSENT | ABSENT / revisar fallback |
| web/tests/pay_domain_frontend_test.cjs | web/tests/pay_domain_frontend_test.cjs | 40523d885485ca52532d006a59bb868ea4865ce8 | d3b49cf722e56c84e7f20bd43c2e9dc414843e3a | DIFERENT |
| web/tests/pay_domain_http_test.cjs | web/tests/pay_domain_http_test.cjs | a36b70be3581564130e918a9963acfa01661078f | 418e5d806790a4016ab57bb11bdf1af2813704a6 | DIFERENT |
| web/tests/pay_domain_source_contract_test.cjs | web/tests/pay_domain_source_contract_test.cjs | 77f1c0b7bd9601dfbaa5fab70c8cd8175acab5ef | ABSENT | ABSENT / revisar fallback |
| web/tests/pay_domain_staging_test.cjs | web/tests/pay_domain_staging_test.cjs | f994b313a54b4fd7f247a6f36e9ec9709b5f7e98 | ABSENT | ABSENT / revisar fallback |
| web/tests/pay_fontawesome_inventory.cjs | web/tests/pay_fontawesome_inventory.cjs | 655de3e38903262778d33043bd0bc038d70a36e3 | ABSENT | ABSENT / revisar fallback |
| web/tests/uc108_frontend_contract_test.js | web/tests/uc108_frontend_contract_test.js | d66f6b94610843816261d1becf93c0d96bd5d66d | e61d9f20668c8fb767535f9c11b673c2c72d74df | DIFERENT |

## Matriu addicional #381/#541/#366/#156

| PR | Ruta | Blob font | Blob main | Estat |
|---|---|---|---|---|
| #381 | .github/workflows/uc005-rectification.yml | 224eb896322a3f4199084c63eb8b57daf3182724 | cc1f974b6a2e2ba7c0b0403ae53be7df9310864b | DIFERENT |
| #381 | documentacio/04-casos-us/UC-005/08-gate-worker-aeat-candidat-2026-10-09.md | 288928448d6fd3b45df23e09729455d9d5248b60 | ABSENT | ABSENT |
| #381 | sif/src/Service/FiscalQueueProcessor.php | 0d27652466b8472f9e6d9d5605baea63150b42df | 4f0e52916def2356de34888830f3bfb5fc8c9263 | DIFERENT |
| #381 | sif/tests/Integration/FiscalQueueProcessorTest.php | 4d01f5d18ba189e6ca0d13cc8eddbb4254b1b889 | 0fa74a5376f3dace4ec9ec3fdf4a120f5b8f655b | DIFERENT |
| #381 | sif/tests/Unit/RectificationQueuePreflightContractTest.php | 042dbb9113ab4e520630947f18ab398a3ba129ab | 042dbb9113ab4e520630947f18ab398a3ba129ab | IDÈNTIC |
| #381 | sif/tests/run-uc005-tests.php | 573e971315c44d4005526cd16881f9b90b0c66c2 | 4b78067a29a6302684af02bce92c6e243459a905 | DIFERENT |
| #541 | .github/workflows/uc005-rectification.yml | 36a94df89633e4d0fa1b2ecebe8cfb872b40aa09 | cc1f974b6a2e2ba7c0b0403ae53be7df9310864b | DIFERENT |
| #541 | documentacio/04-casos-us/UC-005/13-invariant-enllac-fiscal-autorreferenciat-2026-10-10.md | 951d031aecbe07e9f1c55db4e6a49008ce6c213f | ABSENT | ABSENT |
| #541 | documentacio/04-casos-us/UC-005/README.md | 6988bfc2a186831efb632845f68f01a74c0e1912 | b78668f89fb85f33ef90ae422632f95035614188 | DIFERENT |
| #541 | documentacio/05-proves-i-evidencies/UC-074/guard-r2-r5-prova-php-pur-2026-10-10.md | 0f95b6112642ff52727993319d2541cecd383c6b | ABSENT | ABSENT |
| #541 | sif/config/sif.php | 78c66cc20263f8c62faaae86ff5f128a9eeff66c | 47983148b3ec1652a584aa28dfc816b610738bd3 | DIFERENT |
| #541 | sif/public/api/factures/classify-correction.php | 4cbe6479d36c63261ddfc2b5cdee63dd1d220202 | ABSENT | ABSENT |
| #541 | sif/public/api/factures/rectify.php | 713129d0cefd8af883018f7603d34fedb100a416 | 5cb7831d7e0d4b2eb98e65a5c0a233e7fd1572ae | DIFERENT |
| #541 | sif/src/Repository/FiscalCorrectionDecisionRepository.php | 13ec3287b613e59f77fb8395cf9188f855958797 | 0fd170b9010d979b7942465ccf27cd92f055e368 | DIFERENT |
| #541 | sif/src/Service/FiscalCorrectionClassifier.php | 361a5c17df62575ea628edc23cb969613bdddd01 | ABSENT | ABSENT |
| #541 | sif/src/Service/FiscalCorrectionDecisionResolver.php | d33f6db945fd614a5381a8c3e552aee125c3496d | 8aefb545e08f97e9ee0b82700abe2d17cd2c563d | DIFERENT |
| #541 | sif/src/Service/FiscalQueueProcessor.php | 0d27652466b8472f9e6d9d5605baea63150b42df | 4f0e52916def2356de34888830f3bfb5fc8c9263 | DIFERENT |
| #541 | sif/src/Service/RectificationCommandService.php | 09e8732457f9847745f3f1dc84ebc792922d2be9 | 5c6e82e7a476a878b5bf5f9fa3d4d93e8d1be60e | DIFERENT |
| #541 | sif/src/Service/RectificationSourceAeatSendGuard.php | c6d9c202d0b3b54ea420bc15a21fcd1b3475d67f | c74813024619fd63d7e7b52d84396f3466a24e64 | DIFERENT |
| #541 | sif/tests/Integration/FiscalCorrectionClassificationHttpEndpointTest.php | 8632bafa15f6495319c0ec968c9d496b1a9ba502 | ABSENT | ABSENT |
| #541 | sif/tests/Integration/FiscalCorrectionClassifierTest.php | ed567bc52ae98d71c98e097f0d7ba3c49c652751 | ABSENT | ABSENT |
| #541 | sif/tests/Integration/FiscalCorrectionUc005EndToEndTest.php | 9b87bf7efd4b8cfc73bbee69e466e8b8dddfa34b | ABSENT | ABSENT |
| #541 | sif/tests/Integration/FiscalQueueProcessorTest.php | 4d01f5d18ba189e6ca0d13cc8eddbb4254b1b889 | 0fa74a5376f3dace4ec9ec3fdf4a120f5b8f655b | DIFERENT |
| #541 | sif/tests/Unit/FiscalCorrectionDecisionResolverFakePdoTest.php | 2fc3f17ffc7883257da841746c0ee0e03bb86836 | ABSENT | ABSENT |
| #541 | sif/tests/Unit/RectificationQueuePreflightContractTest.php | 042dbb9113ab4e520630947f18ab398a3ba129ab | 042dbb9113ab4e520630947f18ab398a3ba129ab | IDÈNTIC |
| #541 | sif/tests/Unit/RectificationSourceAeatSendGuardFakePdoTest.php | 76d98efafea18aaa9a55b142ed4fb936778bceb6 | 67b01a098bd028da88636c636ad02ee03eaf91c5 | DIFERENT |
| #541 | sif/tests/run-uc005-resolver-fakepdo-unit.php | 04cc1f84512edaf4b22d24d3edcac5c50b54950f | ABSENT | ABSENT |
| #541 | sif/tests/run-uc005-tests.php | 8ca5b21d87fb3ae1ddb59a248c21ea9b44e698e6 | 4b78067a29a6302684af02bce92c6e243459a905 | DIFERENT |
| #366 | .github/workflows/uc005-rectification.yml | 6c74597179cce34844ce02bf88528cad1d141c21 | cc1f974b6a2e2ba7c0b0403ae53be7df9310864b | DIFERENT |
| #366 | documentacio/04-casos-us/UC-005/06-productor-uc074-candidat-2026-10-09.md | 10b1870b64ba3a0d3e115449638a1b9bf52a41e4 | ABSENT | ABSENT |
| #366 | sif/config/sif.php | 0f4adb91c2bafe010ad21e25225a9ea614753c59 | 47983148b3ec1652a584aa28dfc816b610738bd3 | DIFERENT |
| #366 | sif/public/api/factures/classify-correction.php | 4cbe6479d36c63261ddfc2b5cdee63dd1d220202 | ABSENT | ABSENT |
| #366 | sif/public/api/factures/rectify.php | 713129d0cefd8af883018f7603d34fedb100a416 | 5cb7831d7e0d4b2eb98e65a5c0a233e7fd1572ae | DIFERENT |
| #366 | sif/src/Repository/FiscalCorrectionDecisionRepository.php | 13ec3287b613e59f77fb8395cf9188f855958797 | 0fd170b9010d979b7942465ccf27cd92f055e368 | DIFERENT |
| #366 | sif/src/Service/FiscalCorrectionClassifier.php | 361a5c17df62575ea628edc23cb969613bdddd01 | ABSENT | ABSENT |
| #366 | sif/src/Service/FiscalCorrectionDecisionResolver.php | d33f6db945fd614a5381a8c3e552aee125c3496d | 8aefb545e08f97e9ee0b82700abe2d17cd2c563d | DIFERENT |
| #366 | sif/src/Service/RectificationCommandService.php | 09e8732457f9847745f3f1dc84ebc792922d2be9 | 5c6e82e7a476a878b5bf5f9fa3d4d93e8d1be60e | DIFERENT |
| #366 | sif/tests/Integration/FiscalCorrectionClassificationHttpEndpointTest.php | 8632bafa15f6495319c0ec968c9d496b1a9ba502 | ABSENT | ABSENT |
| #366 | sif/tests/Integration/FiscalCorrectionClassifierTest.php | ed567bc52ae98d71c98e097f0d7ba3c49c652751 | ABSENT | ABSENT |
| #366 | sif/tests/Integration/FiscalCorrectionUc005EndToEndTest.php | 9b87bf7efd4b8cfc73bbee69e466e8b8dddfa34b | ABSENT | ABSENT |
| #366 | sif/tests/Unit/FiscalCorrectionDecisionResolverFakePdoTest.php | 2fc3f17ffc7883257da841746c0ee0e03bb86836 | ABSENT | ABSENT |
| #366 | sif/tests/run-uc005-resolver-fakepdo-unit.php | 04cc1f84512edaf4b22d24d3edcac5c50b54950f | ABSENT | ABSENT |
| #366 | sif/tests/run-uc005-tests.php | d020fa120c363ea1b3b36b53b224696b8ae945c3 | 4b78067a29a6302684af02bce92c6e243459a905 | DIFERENT |
| #156 | documentacio/06-fitxes-funcionals/README.md | ad769717e541a46da84a76a4fbf0a3d5d2b1e2e0 | 25e3be7bf966c2e3825a529fda45c29254834b2a | DIFERENT |
| #156 | documentacio/06-fitxes-funcionals/uc-003.md | 56dfe8f171293c1edd1288cc8c6b02a3cd6178f5 | ABSENT | ABSENT |
| #156 | documentacio/07-uml-integrat/README.md | 67de6c40c36451c710978e0abc7ada9f4d8fd8c0 | b90fe44f775e06838b89f88a9acbca1b6d79666c | DIFERENT |
| #156 | documentacio/07-uml-integrat/uc-003-activitats-actual-final.md | 576e74c96463ba26fd7c351e33cb0b1cdaa74b06 | ABSENT | ABSENT |
| #156 | documentacio/07-uml-integrat/uc-003-auditoria-tracabilitat-2026-10-03.md | e5c71f9d1413e3044065047abf6b8c833c95c669 | ABSENT | ABSENT |
| #156 | documentacio/07-uml-integrat/uc-003-classes-actual-final.md | a985ac15710b1fc251c3ba49e9f5ff8dc0e674ca | ABSENT | ABSENT |
| #156 | documentacio/07-uml-integrat/uc-003-inventari-codi-php-js-actual-final-2026-10-03.md | 5d3825b6f1900eceb0d3c716354637c7b1b0b97b | ABSENT | ABSENT |
| #156 | documentacio/07-uml-integrat/uc-003-processar-cobrament-redsys-asincron.md | 1e7ad6d8b01719ddf1ea8304d281be093068460e | ABSENT | ABSENT |
| #156 | documentacio/07-uml-integrat/uc-003-sequencies-actual-final.md | 2e827650e86b0b2e1f53354e28403cedfe27358b | ABSENT | ABSENT |
| #156 | sif/database/migrations/2026_10_04_000033_add_invoice_origin_guard.sql | 890f4cb314a04de38b4e904128b8a5449610a687 | ABSENT | ABSENT |
| #156 | sif/scripts/preflight-invoice-before-payment-from-legacy.php | 4ab4a87c48a98e7cddfae888fbf6d9794d60a769 | 32939c45f67164004fd011fbf343e7434594e418 | DIFERENT |
| #156 | sif/scripts/preflight-invoice-before-payment.php | c93750da85dd930e64eee9386431af3c4030a617 | c7d51d4209261c8e898d687e74dcf3ccfa83d348 | DIFERENT |
| #156 | sif/scripts/preflight-redsys-callback-queue.php | a7966318a0e9c0c676f385a96bfc4db6702df39e | e0ed16221d5b453543bee9c68ab0314d1bed34e1 | DIFERENT |
| #156 | sif/scripts/preflight-redsys-course.php | 5d311b80a56478472e7946df2f479534f4ff2c3e | 8560ffd4d609563046467b2e61e69c0cd6515066 | DIFERENT |
| #156 | sif/scripts/preview-redsys-course.php | a26e63de0634582c730759142199c941b70ed184 | 5db2c02d51aac6d26ebc8a5fcdbc92f8804fd7eb | DIFERENT |
| #156 | sif/scripts/process-redsys-callback-queue.php | 4372f9088a3f387176d6f2b5b1ac8904a8a96089 | 6de03459298300277eb72bcb16d9b5560b4dbf3c | DIFERENT |
| #156 | sif/scripts/process-redsys-course.php | 856a324afec60225c7bbac87de670ae13e3c9aee | 4170dc0545c73bcb6645464c0169bbbd47a2f524 | DIFERENT |
| #156 | sif/src/Repository/InvoiceBeforePaymentCoverageRepository.php | 45828fa5f8aeaad421349893e1336e51d83d7632 | fd530d7a0d6fbf72572cdd23ee87e4f3d96f83cd | DIFERENT |
| #156 | sif/src/Repository/LegacyCourseSnapshotRepository.php | 18d715a2cbd486cd329a18116fe536f16f68d00e | 0ec04672530b2f73e73ba5065bd5d6a22577728d | DIFERENT |
| #156 | sif/src/Repository/RedsysCallbackQueueRepository.php | 6b1a06db966647f70530fcc7e6253cbf5ddfaf74 | 23d49386d24a9155891e7e88c3e187fc70b435d6 | DIFERENT |
| #156 | sif/src/Service/CourseEnrollmentFundAllocationService.php | 667026a9412f774e465fea9a8b60cc76b4393820 | ba6ffd9bd3038674282daeb505ddd13505a7236c | DIFERENT |
| #156 | sif/src/Service/InvoiceService.php | 527faa9ba97c7e71335a437d15e8eea651db62a4 | bcbfb826a4a5f9e7bfce9386098facb9f4b97df7 | DIFERENT |
| #156 | sif/src/Service/PaymentService.php | ad6c439a3eaf9a370dd9655ae068454d7fa49fdc | 7688c46987764e4b2bb23aaf5e269755c61aa20e | DIFERENT |
| #156 | sif/src/Service/RedsysCallbackWorker.php | f6755957048c50c35d7b3f65a29ce4e2e8f251a0 | 1f98f973feb9e4025bca17912829970a1106435f | DIFERENT |
| #156 | sif/src/Service/RedsysCourseInvoiceService.php | 77c9834295edfdfe29b3544dba0d8394456e2254 | fe1dabfcd694cc8cdea72980c795b6af461d4b2b | DIFERENT |
| #156 | sif/src/Service/RedsysCoveredInvoicePaymentService.php | 5ecf1ac2b3f13b0efd28e9e65fe27c9745786942 | ABSENT | ABSENT |
| #156 | sif/tests/Integration/InvoiceBeforePaymentLegacyScriptsTest.php | fa7723adc7c986b68e39d756f4e149c3294ad37b | 89ebefcb8e9607209e41c1c697677b7e3681a5fc | DIFERENT |
| #156 | sif/tests/Integration/InvoiceBeforePaymentPreflightScriptTest.php | 03ecc0bc60b32ad9c547e4dbc324083277ec36ee | ccc717979e223018d2b78fbdcc9334a0c4640007 | DIFERENT |
| #156 | sif/tests/Integration/InvoiceBeforePaymentServiceTest.php | 3af0a07cd32ba47cc34942f82c4da97703ae215e | 87bb7dd31fe4b9ae6203a77c1ff2dd2a44cb3d50 | DIFERENT |
| #156 | sif/tests/Integration/RedsysCallbackWorkerTest.php | 41bab2d101c9e97013ee58258dc2def8a89a3061 | b3dcd232e4724158737bd06fc969224639373a81 | DIFERENT |
| #156 | sif/tests/Integration/RedsysCourseCoveredInvoicePaymentTest.php | 7b6d2974fa795cf682c27e3d3671e4eea815c17a | ABSENT | ABSENT |
| #156 | sif/tests/Integration/RedsysCourseInvoiceServiceTest.php | 1f4b6d5e0af2e1023a576ca6a79f9c6ee4a6798e | e6c03f1b2ad6c4f8cf9f314944630ea38bbe5568 | DIFERENT |
| #156 | sif/tests/Integration/RedsysCoursePreflightScriptTest.php | b24322daabcea16af04c2f9da376a63fca391d97 | 02ff95799b27a80422cfd3b1d9f919f398dc0805 | DIFERENT |
| #156 | sif/tests/Integration/RedsysCoursePreproductionBoundaryTest.php | 07973675cbf3455671421325fb40e252ef817a13 | 0b6887d58494391315fa91dd2f362288a5cf0972 | DIFERENT |
| #156 | sif/tests/Integration/RedsysCoursePreproductionScriptTest.php | 5490a44099a2092df99369bb7365a8383feafcd3 | bb1fce4d13a0a4f98696722e2085fc3e82131640 | DIFERENT |
| #156 | sif/tests/Integration/RedsysCoursePreviewScriptTest.php | 55c9f7bd42e86d2e3a349b1ec0e23a5b49e27741 | 539d0a6c435f9fc087e7aa8dc8a5602ea79e2797 | DIFERENT |
| #156 | sif/tests/Integration/RedsysCoveredInvoiceWorkerContractTest.php | 32183f7c9ab4c641e4292b31ec85554cc7fe5e9c | ABSENT | ABSENT |

## Preservació #366 → #541

| Ruta #366 | Blob font | Blob #541 | Estat |
|---|---|---|---|
| .github/workflows/uc005-rectification.yml | 6c74597179cce34844ce02bf88528cad1d141c21 | 36a94df89633e4d0fa1b2ecebe8cfb872b40aa09 | TOTS ELS AFEGITS DEL PATCH PRESENTS |
| documentacio/04-casos-us/UC-005/06-productor-uc074-candidat-2026-10-09.md | 10b1870b64ba3a0d3e115449638a1b9bf52a41e4 | ABSENT | RECUPERAR DOC |
| sif/config/sif.php | 0f4adb91c2bafe010ad21e25225a9ea614753c59 | 78c66cc20263f8c62faaae86ff5f128a9eeff66c | TOTS ELS AFEGITS DEL PATCH PRESENTS |
| sif/public/api/factures/classify-correction.php | 4cbe6479d36c63261ddfc2b5cdee63dd1d220202 | 4cbe6479d36c63261ddfc2b5cdee63dd1d220202 | IDÈNTIC |
| sif/public/api/factures/rectify.php | 713129d0cefd8af883018f7603d34fedb100a416 | 713129d0cefd8af883018f7603d34fedb100a416 | IDÈNTIC |
| sif/src/Repository/FiscalCorrectionDecisionRepository.php | 13ec3287b613e59f77fb8395cf9188f855958797 | 13ec3287b613e59f77fb8395cf9188f855958797 | IDÈNTIC |
| sif/src/Service/FiscalCorrectionClassifier.php | 361a5c17df62575ea628edc23cb969613bdddd01 | 361a5c17df62575ea628edc23cb969613bdddd01 | IDÈNTIC |
| sif/src/Service/FiscalCorrectionDecisionResolver.php | d33f6db945fd614a5381a8c3e552aee125c3496d | d33f6db945fd614a5381a8c3e552aee125c3496d | IDÈNTIC |
| sif/src/Service/RectificationCommandService.php | 09e8732457f9847745f3f1dc84ebc792922d2be9 | 09e8732457f9847745f3f1dc84ebc792922d2be9 | IDÈNTIC |
| sif/tests/Integration/FiscalCorrectionClassificationHttpEndpointTest.php | 8632bafa15f6495319c0ec968c9d496b1a9ba502 | 8632bafa15f6495319c0ec968c9d496b1a9ba502 | IDÈNTIC |
| sif/tests/Integration/FiscalCorrectionClassifierTest.php | ed567bc52ae98d71c98e097f0d7ba3c49c652751 | ed567bc52ae98d71c98e097f0d7ba3c49c652751 | IDÈNTIC |
| sif/tests/Integration/FiscalCorrectionUc005EndToEndTest.php | 9b87bf7efd4b8cfc73bbee69e466e8b8dddfa34b | 9b87bf7efd4b8cfc73bbee69e466e8b8dddfa34b | IDÈNTIC |
| sif/tests/Unit/FiscalCorrectionDecisionResolverFakePdoTest.php | 2fc3f17ffc7883257da841746c0ee0e03bb86836 | 2fc3f17ffc7883257da841746c0ee0e03bb86836 | IDÈNTIC |
| sif/tests/run-uc005-resolver-fakepdo-unit.php | 04cc1f84512edaf4b22d24d3edcac5c50b54950f | 04cc1f84512edaf4b22d24d3edcac5c50b54950f | IDÈNTIC |
| sif/tests/run-uc005-tests.php | d020fa120c363ea1b3b36b53b224696b8ae945c3 | 8ca5b21d87fb3ae1ddb59a248c21ea9b44e698e6 | TOTS ELS AFEGITS DEL PATCH PRESENTS |


## Execució verificada

#381 i #366 tancades. Document històric #381 versionat; document font #366 recuperat a #541 amb SHA exacte 10b1870b64ba3a0d3e115449638a1b9bf52a41e4. Únic canvi al seu head: document afegit en commit ab2ad45567ae7fb5b407155b282ed5d5934d7547. #541 segueix oberta DRAFT. Caps font i fitxers actuals del worker revalidats abans del tancament. Registre canònic rellegit: zero delimitadors de conflicte i ambdues decisions preservades.

Total acumulat de tancaments de l'auditoria: 12. Recompte remot final: 61 PR obertes. #578 i #156 segueixen pendents. Treballs actuals preservats; cap merge executable nou en aquesta passada.
