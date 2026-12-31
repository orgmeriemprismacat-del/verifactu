# DEC-MIG-SIF-REFERENCIES-ORIGINALS-2026-12-31-01

**ACORDADA expressament per Meriem, 31/12/2026.** Les vinculacions històriques amb factura tenen forma de pagament a la factura original de GESTIO; conservar les referències de línia i DS_ORDER com en els traspassos històrics anteriors. Preparar-ho amb la mateixa migració per lots.

## Motiu, abast i alternatives
- El pont WEB pot tenir FORMA_PAGAMENT nul per disseny; recuperar el valor de GESTIO.factures.forma_pagament quan manca, si existeix i és representable. No deduir el mètode ni interpretar-lo com un cobrament, liquidació o evidència bancària. Si ja consta un valor al pont, conservar-lo; casos sense membres, font o valor vàlid queden en revisió.
- Preservar DS_ORDER literal del vincle DEV acreditat per num_comanda original (permet zeros de prefix en ordres numèriques) i resolució de la línia per ORDRE dins la mateixa factura. Mai copiar el PK auto-increment de DEV a PROD. No crear vincles addicionals ni relaxar la validació de membres, identitat, família, totals o cobraments.
- Alternativa descartada: buidar les referències originals per encaixar en l'esquema anterior o repetir tota la migració. Complement independent dels casos TRANSFER_LINK_EXTRA i TRANSFER_BRIDGE_REVIEW ja segellats, sense repetir identitats INVOICE/BRIDGE del pla anterior. Un pont nou és compatible amb una factura anterior, però no una segona factura.
- Mateix coordinador i panell per lots INITIAL_DOCUMENTS; comprovació del pla anterior, índexos i absència d'intersecció, nou manifest i permisos, journal i represa canònics. Mantenir l'execució actual i el seu codi de hosting intactes fins que finalitzi. No flags, correus, pagaments, AEAT, PDFs ni numeració fiscal nova.

Ampliació de DEC-MIG-SIF-REGISTRES-SENSE-PDF-2026-12-31-01, sense substituir els seus controls. En el diagnòstic parcial compartit (165/478 pàgines) s'observen 24.103 ponts amb mètode absent (76 també sense membres), i 8.897 factures amb referència de línia i DS_ORDER. Comptatges provisionals; no són aprovacions ni imports.

**IMPLEMENTAT i PROVAT localment:** vegeu [procediment i límits](../../sif/private/migration/lots/SIF-DEV-RELATIONS-SUPPLEMENT.md). **PENDENT** desplegament i verificació amb MySQL/hosting, tancament de la cohort, comprovació i autorització de cada lot. No s'ha executat cap migració. No hi ha nova decisió fiscal.
