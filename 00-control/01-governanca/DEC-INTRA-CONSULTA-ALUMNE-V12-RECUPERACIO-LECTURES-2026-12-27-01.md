# DEC-INTRA-CONSULTA-ALUMNE-V12-RECUPERACIO-LECTURES-2026-12-27-01

**27/12/2026 · Aprovació:** Meriem demana explícitament corregir els pendents funcionals i estètics de la pantalla principal de Consulta alumne i integrar amb main mantenint el mode transitori i sense activar cap flag.

**Motiu:** una fitxa o un llistat fallits deixaven sense recuperació contextual; un llistat amb un document històric no admès podia fallar en bloc. La recuperació nativa podia mostrar duplicats o estats no consultables i no seguia la presentació V12 del tipus/estat de matrícula.

**Abast AL-001/AL-002:** conservar la intersecció de filtres i el límit original de 2.000 resultats. Excloure de les referències seleccionables només els documents fora del contracte literal existent, comptar-los explícitament sense exposar-los, no normalitzar-los ni modificar WEB. Verificar recompte, unicitat i pertinença exacta del llistat rebut; si el retorn no és verificable no mostrar files accionables. Permetre reintentar un READ i tornar al llistat original en cas d'error de fitxa. Evitar duplicar la capçalera de cerca. En recuperació nativa, verificar àncora i IDs, aplicar el criteri original de visibilitat, distingir zero de fallada i presentar tipus/estat acreditats amb els colors V12. CTA de consulta amb selector separat, no elegibilitat monetària ni inferència de catàleg/certificació/morositat.

**Alternatives descartades:** normalitzar documents suposadament equivalents, restaurar dades anteriors després d'un error, obrir escriptors o inferir estat econòmic a partir de la vista parcial. No alterar regles de negoci, ACL/CSRF, gates, runtime, modals de negoci ni esquema de DB.

**Traçabilitat:** [evidència tècnica de recuperació](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-27-consulta-alumne-v12-recuperacio-lectures.md) i inventari AL-001/AL-002; acceptació MySQL/HTTP i visual DEV pendent.
