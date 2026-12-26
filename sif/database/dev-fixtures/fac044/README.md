# FAC-044 · SQL sobre SIF DEV, no migració

Substitueix la mostra alternativa de #2309/#2316. No executar els antics SQL d'intra_dev. La ruta normal consulta el SIF amb el seu ACL, flags, HMAC i CSRF habituals. No hi ha cap mode mostra.

1. Executar 00-preflight-web.sql a web_dev; ha de donar zero files. Els onze identificadors es reserven exclusivament a aquesta prova, no són matrícules WEB creades.
2. Executar 01 a sif_dev, canviar @actor si el login exacte és diferent i @web_ids_lliures a 1 només després del preflight. Executar dins la mateixa sessió SQL; comprovar preflight_ok=1 i 11 casos, COMMIT només si totes les sentències han tingut èxit; ROLLBACK si error. No reexecutar: la col·lisió impedeix sobreescriure. Amb phpMyAdmin usar una sola execució amb COMMIT al final després de comprovar el preflight separadament.
3. Executar 02 i obrir la ruta habitual. El permís de cada cas és només lectura; els flags transitoris no canvien.
4. 03 retira només la visibilitat de la mostra; no elimina moviments ni historial. Per eliminar físicament una mostra intacta cal revisar dependències en DEV abans de fer-ho.

Cobertura: AUTHORIZED, IN_PROGRESS, DECISION_REQUIRED, REVIEW, CANCELLED, REQUESTED, ENTITLEMENT_REVIEW; PARTIAL, COMPLETED i FISCAL_REVIEW són **casos negatius** deliberats, sense settlement/ACK ni factura. COMPLETED va a incidències, no a completades, perquè la projecció real exigeix prova de conciliació. No falsifiquem el journal fiscal o econòmic, ACK, factura ni justificants.

Les reserves obertes no confirmades tenen un CHARGE fictici per transferència i un lot EXTERNAL_ALLOCATION real a SIF, sense moviment bancari extern, ni vinculació fiscal, ni matrícules WEB. Aquest lot serveix per revisar la llista, imports, detall, cerca i ACL. No permet validar el circuit econòmic complet: calen matrícules i cobraments DEV dedicats, titularitat i factures emeses pel propietari real, i per completar cal UC028 i ACK WEB canònic. No habilitar escriptura de la mostra ni apuntar-la a matrícules d'alumnes reals. No es creen dades a intra_dev, ni taules persistents, ni cues, flags, avisos o devolucions. Les arrels fictícies es mantenen aïllades; revisar també els jobs DEV abans de carregar.


**Lot operatiu:** [SQL WEB/SIF i instruccions](README-operatiu-web-sif.md). No reutilitzeu els IDs elevats del lot visual com a IDs AUTO_INCREMENT de WEB; el lot operatiu crea les seves pròpies matrícules i IDPAG reals.
