# EXEC-MIGRACIO-INTRANET-ANTIGA-FORA-CIRCUIT-2026-10-29-04

**Estat:** ACORDADA; reafirmació expressa de l'abast, no regla funcional nova.
**Data de registre:** 29/10/2026. **Font:** la responsable confirma que
«gestio.intranet [...] només es feia servir per una intranet antiga que no tenim
en aquest circuit i no té res a veure amb intranet_prisma i intra-dev» i que ja
estava acordat. Aquest registre fa durable la correcció sense atribuir una data
anterior no acreditada a la confirmació.

## Regla

`gestio.intranet` queda fora del paquet de migració actual WEB/GESTIO/INTRA/SIF.
No se'n copien usuaris, rols, passwords ni altres camps a cap destí; tampoc amb
password inert. No participa en derivacions RBAC ni prova identitat a INTRA.
`intranet_prisma.usuaris/rols/apartats/funcionalitats` continuen sent les fonts
independents aprovades per a `intra_dev` i els seus permisos.

Es conserva l'inventari de les 95 taules i els 903 camps, incloent els vuit camps
d'aquesta taula com a **EXCLUDE_OTHER_SYSTEM** amb custòdia original. No fer DROP,
DELETE ni buidat d'una taula antiga preexistent a GESTIO_DEV. El productor ha de
refusar reintroduir-la amb un mapa de PK antic i l'executor ha de rebutjar paquets
antics o manipulats que l'intentin aplicar, abans de connectar a MySQL.

**SUPERADA PARCIALMENT** la classificació COPY_AND_DERIVE i la projecció de password
inert de `gestio.intranet` als components/matriu de #1410 al tall `7bdf8cbc`.
La seva presència en el catàleg físic històric de 14 taules no prova que formi
part del circuit. La correcció no altera les altres taules administratives ni
els límits UC011, el ledger o les prohibicions de SQL a DEV/PROD.

## Estat i límits de qualificació

Un inventari complet i proves aprovades no certifiquen absència d'errors ni una
migració integral. La preparació de CSV/material de factures no executa el servei
UC011 ni acredita conciliació material. Els pendents de sèrie R, data_pagament,
proves originals i consumidors es documenten separadament i mantenen NO-GO global.
Cap factura històrica reemesa/modificada, cobrament, AEAT, hash fiscal nou,
desplegament o merge autoritzat per aquesta correcció.
