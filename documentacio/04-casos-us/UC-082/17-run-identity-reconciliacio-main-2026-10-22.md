# UC-082 — RunIdentity de #926 reconciliat amb main (22/10/2026)

**Tall verificat**: main `0f26c771c20e01863a66637d59e715ebeece1566`; HEAD anterior #926 `c6ebaaa49a3158c29a49a6f3156fe6d5890ec281` arxivat a `archive/uc082-926-before-main-reconcile-20261022-c6ebaaa4`.

El candidat #926 de quatre fitxers (RunIdentity, CLI offline, prova sintètica i README UC-082) s'ha reconstruït amb els mateixos blobs Git sobre l'arbre íntegre de main. Contrast amb l'ancestre `6f72def5b5b638e0582733a174190da7717bd9c6`: 300 fitxers retornats per compare de main, cap dels quatre paths #926 hi apareix. La branca anterior es conserva sense reescriure la procedència.

**Contracte:** identitat offline de dues captures i idempotència sense SQL ni permisos d'escriptura; no és l'orquestració de lots de #992, el gate econòmic #1027 ni la reparació UC-053 #918. `RunIdentity` és dependència privada requerida per #992 i el futur manifest PAY de #976, no es copia a DocumentRoot.

**Estat:** codi en PR #926 DRAFT, **no integrat ni desplegat**. PASS: inspecció de refs, SHA i comparació estàtica de camins. NO EXECUTAT: php -l i runner sobre el nou checkout, MySQL, dues fonts, integració de quatre PR, E2E, hosting/FTP, DDL o flags. Cap merge a main.
