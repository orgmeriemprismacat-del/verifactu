# DEC-INTRA-ARQUITECTURA-COMUNA-2026-12-15-01 — Arquitectura comuna i modularització de la intranet

**Estat:** ACORDADA.  
**Aprovació:** Meriem, responsable del projecte, 15/12/2026, en la coordinació de CUR-010: «vale registra'l i seguim amb aquest apartat», després de concretar que es poden utilitzar controladors separats mantenint una base comuna amb Intranet.php i mostrarMain.php.  
**Abast:** intranet de gestió, recuperació i adaptació d'apartats originals i nous; aplicable a agents, PR i revisions. No implica autorització de fusió o desplegament.

## Regla

Conservar l'arquitectura comuna de la intranet original (sessió, menú, permisos, plantilla, Intranet.php i mostrarMain.php com a carregador compartit dels apartats que el requereixen), permetent-ne la modularització amb controladors, vistes i serveis específics. Recuperar i adaptar, no reconstruir sense necessitat.

- La passarel·la pública fixa, el shell actual i el controlador privat poden coexistir amb mostrarMain.php. Mantenir les rutes i contractes originals quan siguin compatibles.
- mostrarMain.php incorpora progressivament rutes revisades en una allowlist explícita; valida sessió i ACL exacta al servidor. No convertir-lo en un dispatcher arbitrari ni restaurar mutacions GET.
- Intranet.php manté els mètodes originals i pot delegar en vistes, lectors, serveis o controladors especialitzats; no és obligatori concentrar totes les regles de negoci en una sola classe. Cada funcionalitat té una sola implementació canònica de les seves regles.
- El JavaScript específic pot cridar endpoints específics després de carregar l'apartat. Cada endpoint valida independentment sessió, ACL, mètode i dades; POST/CSRF per mutacions, amb gates, confirmació, idempotència i traça quan correspongui.
- Preservar funcionalitats, dependències i controls SIF existents; no desfer sistemàticament controladors ja útils. Si una ruta requereix un punt d'entrada independent, justificar-ho per seguretat, contracte o necessitat funcional i conservar la base compartida aplicable.
- No copiar en bloc original/ ni codi-drive/. No eliminar codi, substituir millores de main o obrir rutes no revisades. PHP 8.5, separació pública/privada i entorns vigents. Respectar #2177: SIF autoritat monetària/fiscal, mode transitori, cap activació fiscal o enviament per aquesta decisió.

## Motiu i alternatives

Es descarta tant la reconstrucció sistemàtica de cada pantalla amb un circuit paral·lel com reactivar sense filtre el dispatcher legacy. L'alternativa acordada combina el carregador comú amb endpoints i serveis modulars. Els apartats ja recuperats es revisaran selectivament; la decisió no ordena una migració massiva ni invalida les implementacions existents.

## Traçabilitat i acceptació

- CUR-010: #2189 (pàgina i carregador), #2191 (consulta i mètode original), #2195 (gestor), #2194 (comunicacions), #2193/#2188 (anul·lació). Verificar no duplicació, ACL, rutes i integració. 
- Exemples existents: consulta de factures UC-001 combina mostrarMain.php i endpoints específics; altres apartats poden utilitzar shell compartit i controladors independents justificats.
- Relacionada amb DEC-INTRANET-CODI-COMPLET-2026-10-14-01 i DEC-INTRA-INVENTARI-2026-11-27-01. Aclareix que evitar la reactivació del dispatcher legacy general no impedeix recuperar el carregador segur per rutes explícites; no revoca els gates ni la decisió CUR-026.
- En cada PR: registrar origen/destí, reutilització, excepcions i inventari funcional. Proves de sessió/ACL, rutes, PHP, navegador i integració segons abast.
- DOCUMENTAT en aquesta branca; implementació i verificació per funcionalitat. No acredita QA, fusió, desplegament, migracions, flags ni autorització de mutacions.