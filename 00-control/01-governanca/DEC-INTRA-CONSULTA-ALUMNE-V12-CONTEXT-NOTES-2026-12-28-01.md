# DEC-INTRA-CONSULTA-ALUMNE-V12-CONTEXT-NOTES-2026-12-28-01

Data 28/12/2026. Abast sol·licitat per Meriem: pantalla principal de Consulta alumne (AL-001, AL-002, AL-005), V12 i original; mode transitori, cap flag activat. No modifica les decisions fiscals, ni els interiors dels modals.

**Decisió tècnica:** validar la forma de la resposta HTML de la fitxa abans de muntar-la: una única fitxa normal o de recuperació nativa, referència DNI històrica exacta i àncora WEB positiva. No considerar un HTTP 200 ni el text de l'etiqueta de cerca com a prova d'identitat. Mantenir la verificació autoritativa al servidor, RBAC, CSRF, POST de lectura, invalidació de navegació i reintent explícit. Les lectures principals tenen timeout de 25 segons; no aplicar-lo als escriptors.

**Observacions:** la maqueta V12 conserva una targeta pròpia; l'original llegeix observacions visibles. GESTIÓ continua essent propietària del diari i WEB acredita la identitat. Distingir lectura completa (inclòs buit verificat), no disponible i límit excedit. Permetre reconsulta de l'apartat sense perdre la resta de la fitxa; no habilitar edició sobre història incompleta o en recuperació només lectura. Una resposta no confirmada d'escriptura requereix una reconsulta completa; no reenviar automàticament ni buidar un esborrany incert per una lectura limitada. CSS encapsulat, paleta acordada i plegat normal de la targeta parcial.

**Alternatives descartades:** mostrar qualsevol HTML amb status satisfactori; reutilitzar observacions llegades menys acotades; fer passar un error o límit per un històric buit; activar flags per recuperar la lectura. No s'incorporen dades de simulació de la maqueta.

**Traçabilitat:** [evidència i passos DEV](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-28-consulta-alumne-v12-context-notes.md). Complementa l'àncora i l'àmbit natiu i la recuperació de lectures previs. Implementació i proves sense BD; verificació visual/HTTP/MySQL real pendent. Cap GO ni canvi de mode.
