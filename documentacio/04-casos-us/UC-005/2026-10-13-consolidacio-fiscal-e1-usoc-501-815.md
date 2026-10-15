# Consolidació fiscal, E1 i rectificatives USOC — #501/#815

13/10/2026. DRAFT / NO-GO runtime, PENDENT VALIDACIÓ FISCAL dels supòsits/callers. Base 96654ed1b041fae7198f56e07a310c2ee6c763ea; font #501 a2cca79b49782d47d288df00a09081ec6f7e8eca; font #815 569351addbc677a7e1afe5f48e435ef72aa01b0c.

85 paths font: 67 blobs exactes seleccionats (57 #815, 10 #501) i 18 paths actuals de main preservats. Els 18 blobs font #501 diferents d'aquests paths es preserven també EXACTES com a .txt a documentacio-pendent-validacio/UC-FISCAL-E1/font501/sif/...; no són fitxers d'execució ni es descarten. Manifest amb source paths, SHAs i destinacions. Diff de 89 paths amb aquestes 18 snapshots, runner nou, dossier, manifest i log.

## Protecció del main vigent

InvoiceService, InvoiceRepository, InvoicePayloadValidator, FiscalSnapshotFactory, builders manuals i before-payment, stagers/callers i proves actuals són EXACTES a main. No es restauren snapshots que perdien settleSharedConfirmedReceipt, issueCourseInstallmentInvoice, locks de pagament/Redsys, jobs PDF o precisió monetària. No es cableja el CommercialTaxSnapshotGuard de #501 a nous callers; el guard i quatre proves purs es conserven com a peces candidates. Els 38 tests del validador actual i cinc del builder manual passen, incloent absència d'inferència E1 i rebuig de subcèntims/floats.

Main exigeix causa explícita per EXEMPT i manté E1-E8 com a catàleg sintàctic; això no determina elegibilitat fiscal. La restricció E1 exclusiva de callers de #501 continua PENDENT DE RECONCILIACIÓ a #823. Els documents font de documentacio-pendent-validacio són procedència amb declaracions d'acreditació de la font, no una nova aprovació en aquesta higiene. Cal contrastar-les amb la governança/aprovacions aplicables abans d'assumir el criteri com a canònic o estendre'l als productes.

## Continuació #815

Els 57 paths #815 són exactes: UC074/rectificació, cancel·lació USOC, REFUND, guards/checkpoints i evidències anteriors. Worker AEAT, guard de totes les originals i dependències actuals de main es preserven per SHA. #734 continua OPEN amb delta F3 de #541; #739 manté refund i les altres candidates #223/#475 continuen separades. No afirmar que CONFIRMED intern acredita liquidació bancària. No activar flags/rols ni aplicar la migració lookup UC074. API/SQL/HTTP/SMTP no executats.

## Evidència i tancament

PHP 8.3.6: 142 comprovacions locals PASS (95 UC005/UC013/REFUND/guard de fonts, 38 validador main, cinc builder manual main i quatre snapshot fiscal font). 90 lint PHP i workflow YAML parse PASS. 151 blobs font/main/base exactes, 24 dependències main exactes; 18 snapshots exactes i 18 versions main preservades. No emissió, cobrament/devolució reals, MySQL, AEAT HTTP, SMTP, banc, DDL, FTP, hosting o desplegament. No nova elegibilitat fiscal ni aprovació de polítiques de caller.

#501: tancament ADMINISTRATIU amb deltes explícits a #823 OPEN; no absorció funcional completa. #815: tancament per cobertura exacta dels 57 paths al candidat conjunt. Heads, refs, ascendència i branches preservats després de revalidació. DEC-PR-HYGIENE-2026-10-12-01; no merge funcional de la candidata a main. DOCUMENTAT/IMPLEMENTAT a candidata, PROVAT local acotat, VERIFICAT integritat i seguiment, DESPLEGAT no.
