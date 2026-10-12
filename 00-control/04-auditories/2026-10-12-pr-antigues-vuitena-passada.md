# Vuitena passada de PR — privadesa PAY i icones

DEC-PR-HYGIENE-2026-10-12-01. Base observada main `90d562577df65b283eaba74b1995cb19bdfba7ae`. #700 integrada al merge `091c5750982862c9699f5a4df77d932e7b1c302a`; les fonts #666/#678 són candidates anteriors de la reconciliació, encara obertes. #612 prescriu un Kit remot contrari al contracte PAY vigent.

## Tractament

| Font | Tractament | Seguiment |
|---|---|---|
| #666 | Arxiu administratiu; 27 deltes diferents pendents de contrast | #726, main via #700 |
| #678 | Arxiu administratiu; la política es reconcilia eliminant loaders PAY | #726, main via #700 |
| #612 | Arxiu administratiu; no reinstal·lar Kit remot a PAY | #727, main i WEB #697 |
| #271 | CONSERVADA OBERTA; gp2/TTL/productors/cutoff pendents | #726 i mateixa candidata |

[Manifest dels 239 blobs font](historic/PR666-678-612-271-fonts-2026-10-12.json). Tancar fonts no tanca pendents funcionals o proves; no es declara absorció completa.

## Evidència

| Font | Rutes | Idèntiques a main | Absents | Diferents |
|---|---:|---:|---:|---:|
| #666 | 143 | 116 | 0 | 27 |
| #678 | 31 | 0 | 4 | 27 |
| #612 | 50 | 1 | 1 | 48 |
| #271 | 15 | 0 | 3 | 12 |

Comparació per SHA Git blob amb heads fixats i mapatge codi-drive/web-actual a web/. Absència al path no prova absència funcional. #666 inclou deltes econòmics heretats; aquesta passada no és una auditoria funcional de tots 143 fitxers.

## Troballes i recuperació

### PAY: completar verificació de #700 i reconciliar deltes preservats de #666/#678 — #726

#700 consta MERGED, merge commit 091c5750982862c9699f5a4df77d932e7b1c302a. La política, transport amb cookies/selector/303 i vendors locals són a main. Això no acredita hosting ni seguretat completa.

Contrast de blobs de totes les rutes de les fonts: #666 = 143 (116 idèntiques, 27 diferents, 0 absents); #678 = 31 (0 idèntiques, 27 diferents, 4 absents). No és auditoria funcional íntegra dels deltes econòmics heretats a #666.

- Revisar les 27 diferències de #666 sense regressió: checkout curs SIF, manifests complets, serveis fiscals/econòmics actuals, guards i proves. Els 3 consumers legacy de main tenen hardening incorporat a #700; no sobreescriure amb els antics.
- #678 té helper PayTrackingPolicy i dos tests absents de main. #700 decideix eliminar loaders de les plantilles PAY en comptes de condicionar-los, i no importar excepcions CDN/Kit. Cal verificar que cap plantilla WEB compartida pot entrar a PAY amb loaders, i traduir les proves host+entorn útils al gateway real, sense restaurar el helper antic com a única defensa.
- La decisió de #678 a documentacio/07-operacio no és el document canònic: PAY-ANALITICA-I-PRIVACITAT-2026-10-12.md ho és. Conservar procedència, no crear dues polítiques rivals.
- Executar les suites de release, PHP/Node/Playwright/Apache en la release actual; HAR redaccionat Chrome/Firefox/mòbil, CSP efectiva, consentiment acceptat/rebutjat, cookies antigues, dos tabs, SVG/AJAX/modals, rendiment.
- #271 es manté oberta: gp2/IV+payload/TTL, revocació/replay, productors fragment/POST, allowlist/cutoff legacy i reemissió encara pendents. La cookie HttpOnly és transport; el test pay_legacy_token_consumers_test documenta explícitament IV legacy no autenticat.
- Primer GET amb bearer pot arribar als logs abans del 303; falta procediment de redacció/custòdia i E2E Redsys/SIF/BD sense duplicació.

Criteri de tancament: cada diferència del manifest recuperada, demostrada equivalent o descartada amb decisió; evidències del SHA final i d'entorn vinculades. No heretar PASS dels tests històrics de #666.

### WEB/PAY: reconciliar icones i deltes de #612 amb recursos locals i política PAY — #727

#612 té 50 rutes: 1 blob idèntic (document de revisió), 48 diferents, 1 absent (test del Kit remot). La font prescriu Kit remot 4243633f4a a pàgines WEB/PAY i cache pay-3; main PAY usa Font Awesome 7.3.1 local i pay-privacy-1. La política DEC-PAY-PRIVACY-2026-10-12-01 prohibeix kits/CDNs executables a PAY: no restaurar literalment els carregadors/test antics.

- Contrastar cadascuna de les 18 retirades d'injeccions CSS, fletxes CSS del footer, compatibilitat v4/v5, 25 plantilles i retorns bancaris amb el main canònic.
- Distingir WEB pública i PAY: contracte d'icones WEB separat encara per reconciliar; #697 continua candidata activa de CMS/rutes. La presència de vendor local a PAY no prova tota la cobertura visual de WEB.
- Traduir el test de Kit remot a contracte de recursos locals per PAY; revisar cache-busting/release HTML+JS coherent sense substituir pay-privacy-1 per pay-3 antic.
- Chrome/Firefox/mòbil, SVG inserit amb AJAX, fletxes, Bootstrap/modal, CSS i mètriques LCP/CLS/INP pendents; mesurar compressió/subset del vendor. Configuració SaaS del Kit no és requisit del circuit PAY local.
- No copiar els bundles històrics damunt transport de tokens o loaders de privadesa de #700. Conservar lògica AJAX i guards SIF actuals.

Criteri de tancament: mapatge de deltes visual/JS/docs/tests amb font i evidència real; fonts preservades. No declarar totes les icones verificades només per hash o test estructural.

### #271 segueix oberta

La candidata de 15 rutes té productors i contracte gp2 en codi-drive; no està promocionada íntegrament a web/. Tres paths canònics absents: mostrarDescompteGrup.min.js, pagina_descompte_grup.php i GroupedPaymentAccessTokenBoundaryTest.php. Transport cookie/303 de #700 no completa signatura d'IV+payload, TTL, política de reemissió ni cutoff. No canviar TTL de negoci implícitament ni activar flags. Les fonts de 15 rutes també queden preservades al manifest, sense tancament.

## Verificació i límits

Metadades MERGED de #700, hashes de totes les fonts i manifest, caps/branches originals i estat de les PR rellegits. No s'han executat PHP/Node/MySQL/navegador en aquesta auditoria. Actualització documental de l'estat a main no afegeix PASS, activació o desplegament. #697/#696/#703/#711/#713/#719 i #271 es preserven.
