# DEC-MIG-SIF-STRUCTURED-BRIDGES-2026-12-31-01

Data: 31/12/2026. **Acord de Meriem pels ponts:** conservar-los quan la factura original i el pont són inequívocs, encara que no hi hagi matrícules associades; permetre la forma de pagament NULL quan no existeixi realment a les fonts. No implica autorització d'escriptura ni de pagament.

L'inspector del tercer manifest informa 293 rectificatives amb DETAILS estructurat de quatre camps, 194 ponts (127 sense membres però amb mètode original, 55 amb membres però sense mètode original utilitzable i 12 amb ambdues mancances). No són necessàriament 487 factures úniques ni candidats aprovats.

Quart lector disjunt dels tres manifestos anteriors:
- DETAILS es conserva literalment només amb les quatre claus exactes, historical_only true, IDs enters GESTIO originals i rectificatius que coincideixen amb les factures acreditades, i SHA-256 amb format vàlid. El SHA no és prova de cobrament. Original prèviament inclòs, verificat al destí, metadades verificades en represa.
- Pont únic, document i família inequívocs, mètode GESTIO acreditat o mètode DEV existent si GESTIO realment no en conté; discrepàncies no resoltes en revisió. NULL només si ambdós camps existeixen i són buits. No inventar matrícules; comprovar IDs exactes de membres i empremtes disponibles.
- No modificar ni substituir família/IDPAG historics per valors actuals. Proposta pendent de validació específica: conservar les relacions divergents només amb prova inequívoca individual. No aplicar automàticament als 252 vincles on coincideixen família/IDPAG de GESTIO i WEB DEV ni als 1.235 vincles divergents.
- Mateix executor INITIAL_DOCUMENTS; no transformar ni reescriure plans anteriors. No activar flags, emetre factures, PDFs o pagaments, ni executar migracions. GO condicionat a segellat, verificació real, preflight, autorització i conciliació de cada pla, en ordre.
