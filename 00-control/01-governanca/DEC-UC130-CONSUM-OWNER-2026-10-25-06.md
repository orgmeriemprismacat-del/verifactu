# DEC-UC130-CONSUM-OWNER-2026-10-25-06

Estat: proposta tècnica implementada per a revisió; no és autorització operativa ni aprovació fiscal nova.

Origen: encàrrec UC130 i petició expressa de continuar la implementació i preparar el que falta, 25/10/2026. Regles funcionals: decisions UC130 -01/-02/-03/-04 de #1301, encara en branca; política de confirmació fiscal i fraccionament existents. Dossiers d’implementació: [Intranet #1315](https://github.com/orgmeriemprismacat-del/verifactu/blob/feat/uc130-commercial-workbench-20261024/documentacio/04-casos-us/UC-130/19-consum-economic-consentiment-i-enllacos-2026-10-25.md), [consumidor històric #1318](https://github.com/orgmeriemprismacat-del/verifactu/blob/feat/uc130-owner-course-consumer-20261025/documentacio/04-casos-us/UC-130/20-owner-course-consumer-2026-10-25.md) i [reconciliació posterior23](../../documentacio/04-casos-us/UC-130/23-revisio-tecnica-integracio-local-2026-10-25.md).

Es prepara un consumidor del handoff comercial dins del servei canònic CURS de l'owner, amb una PR acompanyant basada en #976. No es copia l'owner complet a #1315 ni es canvia el creador GRUP per adaptar artificialment tots els IDPAG a un de sol. El constructor de la prova UC130 és privat i només es genera després de relectures de l'estat comercial i de WEB; les dades del navegador no poden esdevenir una prova econòmica de confiança.

El consentiment fiscal inicial es persisteix al SIF amb la política canònica i una confirmació expressa actual. Aquesta persistència resol el primer enllaç sense exigir un intent anterior ni renovar consentiments antics. La Intranet verifica també l'ACL econòmica existent i empra un PDO de l'owner diferent del lector comercial. Les signatures i capacitats tenen venciment curt i no autoritzen un cobrament.

La coordinació conserva requestId, hash i resultats parcials recuperables. No promet atomicitat entre servidors; el reús i la conciliació dels intents són responsabilitat del servei existent. La projecció WEB segueix el contracte congelat de SIF i l'atribució exacta per matrícula, conservant els imports històrics i identificadors d'origen.

Alternatives descartades: quedar-se en un outbox que ningú consumeix; crear un segon emissor fiscal; actualitzar `A_PAGAR`; agrupar IDPAG històrics; acceptar ACK del navegador; reconstruir un consentiment fiscal antic amb data nova; atribuir moviments només per coincidència d'IDPAG.

Abast: codi, candidates SQL, proves locals, manifest additiu i paquet revisable. Pendent: revisió del consumidor per l'owner, coherència amb #1099, validació d'entorn, càrrega del protocol global -05 i acceptació autoritzada de hosting. El límit fiscal postcobrament no canvia. No merge ni operació autoritzats.
