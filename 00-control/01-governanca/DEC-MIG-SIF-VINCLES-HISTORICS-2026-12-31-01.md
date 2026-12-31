# DEC-MIG-SIF-VINCLES-HISTORICS-2026-12-31-01 · Cinquè pla

**ACORDADA per Meriem, 31/12/2026:** «prepara el cinquè pla de migració conservant les vinculacions històriques originals i integra-ho amb el main, sense activar cap flag ni modificar el quart pla que estic executant». No és autorització de DML, de pagament ni de desplegament.

Context: tercer manifest segellat amb 724 resultats TRANSFER_LINK_EXTRA; l'inspector observa 252 vincles amb família/IDPAG del vincle corroborats per GESTIO i WEB DEV, 1.235 amb IDPAG divergent, 146 d'altres orígens i 2 arrels històriques discrepants. Són observacions de vincles, no factures úniques ni candidats aprovats. Ampliar el tipus d'origen o substituir l'IDPAG per l'actual a cegues es descarta.

Contracte de la nova cohort:
- Factura original, coverage i arrel HISTORIC_WEB_FACTURES inequívocs, mateixa família fiscal acreditada, import, número, titular i totes les validacions anteriors. No alterar-la.
- Cada vincle INSCRIPCIO/ORIGIN conserva exactes SOURCE_ID, família i IDPAG (incloent NULL; zeros/valors invàlids es revisen), visibilitat 0, línia remapada per ORDRE i DS_ORDER literal verificat. Els membres s'acrediten per ID, DNI i família/IDPAG actuals concordants a GESTIO i WEB DEV; empremta completa de GESTIO i comprovació WEB PROD abans d'aplicar. Les metadades mutables de WEB DEV no substitueixen GESTIO.
- Família històrica absent es conserva si la matrícula confirma la família original; una família positiva diferent requereix coincidència de família i IDPAG del vincle amb la matrícula a ambdues fonts i referència de línia o ordre original. Un IDPAG antic positiu divergent requereix DS_ORDER original acreditat. No relaxar abans del pagament si no hi ha cap membre de la família original.
- Vincle d'un altre tipus/origen, arrel discrepant, absència de prova o discrepància de fonts queda en revisió amb recompte; no se suprimeix per traspassar parcialment el graf. No inventar cobraments ni associar una matrícula nova.
- Provats els quatre plans anteriors com a regressió; lector i coordinació separats, unió disjunta de quatre índexos i cadena de hashes. Verificació exacta de totes les relacions al commit i en represa.
- Els fitxers compartits nous s'instal·len a PAY DEV quan quart lector, compilador i coordinador hagin acabat. El quart manifest, evidències i plans existents no es reescriuen. Producció només quan no hi hagi un lot actiu, després de controls i autorització dels plans en ordre.

DOCUMENTAT/IMPLEMENTAT/PROVAT localment. VERIFICAT/DESPLEGAT al hosting: pendent. Cap canvi de numeració o classificació fiscal, flags, PDFs, cobrament o cadena fiscal. Els casos no demostrats queden en revisió. No afirmar completesa a partir dels recomptes. NO GO fins preflight.
