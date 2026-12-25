# DEC-INTRA-FAC044-SIF-DEV-2026-12-25-01 — Expedients de prova en el SIF real

**ACORDADA expressament per Meriem, 25/12/2026:** eliminar la vista alternativa, no crear taules de prova a intra_dev i usar les taules reals de sif_dev. Integració a main amb mode transitori i flags intactes. Supera [DEC-INTRA-FAC044-EXEMPLES-DEV-2026-12-25-01](DEC-INTRA-FAC044-EXEMPLES-DEV-2026-12-25-01.md) i [DEC-INTRA-FAC044-EXEMPLES-SQL-2026-12-25-01](DEC-INTRA-FAC044-EXEMPLES-SQL-2026-12-25-01.md).

- Es retira la ruta alternativa, font, estils i proves específiques de #2309/#2316; es restaura exactament la ruta normal anterior, amb shell comú, ACL i gates.
- [SQL manuals DEV](../../sif/database/dev-fixtures/fac044/README.md) no són migracions. 11 casos ficticis marcats, ACL de lectura, historial, reserves i arrels CHARGE/lot fictícies en SIF reals; zero taules persistents noves. Preflight de col·lisions WEB/SIF, sense devolució, factura, notificació, ACK ni escriptura de configuració.
- Parcial/completat sense prova de conciliació i revisió fiscal sense factura són casos negatius: no s'inventa cap registre fiscal o prova WEB. Es conserva la projecció real, que no mostra completada una operació sense ACK.
- Limitació: la mostra no crea matrícules WEB ni facturació; no valida l'execució econòmica. Calen arrels WEB/SIF amb titularitat i circuit fiscal DEV, UC028 i ACK real del circuit. No s'autoritza cap flag ni s'escriu al hosting.
- Alternativa rebutjada: pantalla/taules de mostra a intra_dev, falsa conciliació o factures SQL. No es pot eliminar físicament una mostra antiga en una BD no inspeccionada.
- Proves: projecció V5 i V5.3 Node PASS, PHP WASM lint 2/2 PASS. MySQL 8 real, HTTP, migració i FTP NV. 
