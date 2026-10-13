# Factura abans de cobrar, consulta i documents — #703/#816

13/10/2026. DRAFT / NO-GO runtime. Base 9b09f4cc19d3391e014735906cc41259dc509e86; fonts #703 7bf4e096dcd8e99e8df2b5f28ef51a629ed5efd1, #816 877ecce1ccde71bdfb541ca89ffa6dd760b95325.

49 paths font:37 blobs exactes (23 #703 et14 #816),11 adaptats/reconciliats i1 client compartit preservat de main. El delta d'operacions UC004 d'aquest client es manté en un fitxer nou específic: intranet/SifUc004DocumentClient.php. Diff53 paths amb aquest client, runner nou et dossier/manifest/log. Els manifestos/dossiers anteriors es conserven com a fotos datades, no acreditacions actuals de hosting.

## Compatibilitat amb consulta actual

SifInternalDocumentClient és EXACTE a main: no se substitueixen el gate UC001, la ruta de download existent o el límit de20MiB. Uc001ReadChannelGate també roman exacte; la seva allowlist no s'amplia. El client específic UC004 conserva status/download per UUID amb HMAC, rebutja identitats/rols amb caràcters de control, secret curt i keyId invàlid; només ruta exacta /api/factures/before-payment-document.php. Destí HTTPS pay-dev en development i pay-test en test, port443 normal; HTTP loopback exclusivament test amb flag exacta1. PRE/PROD/entorn absent són no qualificats. El target es revalida abans de transport; redirects bloquejats i límit20MiB preservat. Aquest guard tècnic no aprova pins/secrets ni activació.

Les crides UC004 i les seves proves es reconcilien amb el nou nom. El client antic no es restaura ni s'afegeix una operació nova al canal UC001. Config actual de main amb path documental additiu; InvoiceReadRepository conserva la lectura de famílies/ancestres, estat PDF i conciliació de main. Sessió/bootstrap actuals preservats per hash.

## Entrades inactives i gates

Pàgina UC004, cinc AJAX i API before-payment-document retornen incondicionalment503 JSON abans de dependències/sessió/config, sense flag de bypass. Assets de pàgina same-origin; cap menú activat. La resta del cos és candidata pendent de sessió/rol/CSRF, dependències, ledger/emissió i ACL real. No és un overlay desplegable aïlladament.

#715 conserva FULL/MINIMAL, paginació/volum, sessions i deltes #219. #724/#736 conserven deltes #144/#221 i factura d'empresa/cross-channel. No deduir absorció d'aquestes fonts històriques de la cobertura dels dos heads consolidats. La UI P06, el client específic i el canal UC001 encara necessiten verificació conjunta. Cap criteri fiscal nou.

PDF crash de #696 continua BLOQUEJAT/NO EXECUTAT; eina fora del public, no invocada. Exigeix release/config DEV completa i després TEST exclusiu sif_test_pdf_crash buit, sense workers, token/custòdia privats. No relaxar a DEV compartit/PRE/PROD. Loopback HMAC de la font #703 adaptat a guard estricte, però NO EXECUTAT en aquesta passada; el runner complet run-uc004-p06.sh també pendent. QR, PDF real i durabilitat de disc separats.

## Evidència local

PHP8.3.6:208 comprovacions PASS:20 accés/client,14 projecció PDF/contracte API estàtic,18 resposta documental,37 cerca,46 input preview/confirm,6 simulacióJS,16 sessió,8 repositori SELECT-only,43 frontera/target (21 entrades CLI i22 guards del client).40 lint PHP, sintaxiJS/CJS i bash-n PASS.55 blobs font/main/base exactes i9 dependències de main amb SHA; els14 paths #816 íntegres. No MySQL, HTTP real, navegador real, generació/crash PDF, AEAT, SMTP, SQL/DDL, FTP o hosting. DOCUMENTAT/IMPLEMENTAT a candidata; PROVAT local acotat; VERIFICAT integritat i seguiment; DESPLEGAT no.

Fonts #703/#816 es tanquen després de revalidar coverage, heads/refs i ascendència, mantenint branches. DEC-PR-HYGIENE-2026-10-12-01; cap merge funcional de la candidata a main ni GO de cutover.
