# DEC-INTRA-CONSULTA-ALUMNE-V12-AMBIT-MATRICULES-2026-12-27-01

**27/12/2026 · Aprovació:** Meriem sol·licita explícitament revisar i corregir la pantalla principal de Consulta alumne respecte a V12 i l'original, integrar a main i conservar el mode transitori sense activar cap flag.

**Motiu:** els lectors antics de grups poden comparar DNI segons la col·lació WEB, solapar cursos actius/acabats el dia de finalització o ometre una inscripció si falta el catàleg d'edicions. El llistat de coincidències també podia comptar registres desapareguts entre dues lectures.

**Abast AL-001/AL-002:** cercar identitats exactes diferenciades; contrastar l'àncora i les matrícules amb el lector WEB natiu, deduplicar les presentacions i conservar el criteri original de visibilitat i de morositat. La data final inclusiva manté el curs a actius aquell dia. Si no es verifica una edició, mostrar només les referències WEB exactes a tots els registres/altres, amb consulta informativa independent i sense crear elegibilitat econòmica. Si falla la lectura, conservar la recuperació explícita de només lectura; no inferir dades. Si l'àncora canvia, demanar repetir cerca. Recompte real del llistat i reintent segur de la fitxa parcial. Estils encapsulats amb la paleta V12 acordada.

**Alternatives descartades:** modificar els escriptors llegats, suprimir filtres originals, assumir equivalència de DNI per col·lació, ocultar matrícules sense catàleg o habilitar accions de pagament sobre una fila parcial. No s'alteren ACL/CSRF, gates, fonts d'autoritat, modals de negoci ni la configuració d'entorn. Sense canvis d'esquema ni activació.

**Traçabilitat:** [evidència tècnica i proves](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-27-consulta-alumne-v12-ambit-matricules.md). Validació visual/HTTP i MySQL real a DEV pendent, no GO de release.
