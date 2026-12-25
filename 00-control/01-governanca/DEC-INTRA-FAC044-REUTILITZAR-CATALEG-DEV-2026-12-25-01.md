# DEC-INTRA-FAC044-REUTILITZAR-CATALEG-DEV-2026-12-25-01

**Acordada expressament per Meriem, 25/12/2026:** no cal inserir preu ni curs per a les matrícules fictícies FAC044; ja existeixen al WEB DEV. Supera la creació de catàleg fictici de #2323, no els controls fiscals ni l'ús de SIF real acordats a [DEC-INTRA-FAC044-SIF-DEV-2026-12-25-01](DEC-INTRA-FAC044-SIF-DEV-2026-12-25-01.md).

- SQL manual: seleccionar ID_CURS existents a WEB DEV, llegir tarifa ordinària vigent de preu via curs.ID_PREU i identitat ANY/MES/CURS; cap INSERT/UPDATE de preu, curs o cursos. Només vuit matrícules fictícies impagades i reserva monotònica IDPAG.
- Edició diferent i sense matrícules alienes per a anul·lació de curs; si no n'hi ha, aturar el lot de vuit i no afectar altres alumnes. No seleccionar automàticament edicions; no modificar la visibilitat del catàleg ni els fluxos d'aplicació.
- Rebutjada l'alternativa de duplicar curs/tarifa; les factures, rectificatives, justificants i ACK segueixen els propietaris reals. Mode transitori, flags i ACL intactes.
- [SQL/manual](../../sif/database/dev-fixtures/fac044/README-operatiu-web-sif.md). Canvi exclusivament al fixture QA, sense canvi funcional a la intranet. Revisió estàtica; MySQL/HTTP/FTP NV, sense execució al hosting.
