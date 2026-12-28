# DEC-INTRA-FAC044-COMP-ACCOUNTING-MEMBER-2026-12-28-01

**Acordada (abast) per Meriem, 28/12/2026:** completar la lectura de les compensacions històriques indirectes i l'acreditació dels cobraments comptables compartits per membre, mantenir el mode transitori i no activar flags. Continuació de DEC-INTRA-FAC044-PROCEDENCIA-HISTORICA-LECTURA-2026-12-28-01 i DEC-INTRA-FAC044-MULTIORIGEN-LOTS-COMPARTITS-2026-12-27-01.

**Implementació:** (1) l'arribada indirecta conserva el lot de compensació atòmic, totes les arrels físiques i les aprovacions UC029, amb el graf antic reconciliat i l'àmbit actual de destinació; (2) format privat additiu `ACCOUNTING_RECEIPT_V2` que fixa la cobertura completa del rebut PACK/GRUP, IDPAG, tots els lots i assignacions fiscals i cens comercial; cada membre té una acreditació independent i vigent sota la mateixa custòdia comptable actual; (3) preparador privat sense signar sota la lease completa; (4) incorporar a manifest PAY l'adaptador de lectura històrica que faltava.

**Alternatives descartades:** inferir el titular a partir del DNI/IDPAG, del titular fiscal, de la primera arrel, d'una prorrata o d'una aprovació d'un germà; recrear una compensació, aprovar una evidència des de PAY, o estendre aquest lector a l'escriptor de devolucions/traspassos. V1 conserva el seu contracte i no autoritza V2. Cap nova regla fiscal ni nova autorització de debit.

**Estat:** codi i proves locals focalitzades; QA/DEV/PRE/PROD no validats ni desplegats. Cap flag, ACL, permís, cron efectiu o dada de negoci modificada. Sense prova original o titularitat UC029 actual, partició exacta o acreditació vigent del membre, REVIEW. La prova d'abast sense signar no és una acreditació. L'abast V2 és un rebut íntegrament atribuït als membres PACK/GRUP d'un mateix IDPAG; no tracta diversos expedients aliens com a una família.

[Proves i procediment privat](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-28-consulta-alumne-compensacio-comptabilitat-membres.md).
