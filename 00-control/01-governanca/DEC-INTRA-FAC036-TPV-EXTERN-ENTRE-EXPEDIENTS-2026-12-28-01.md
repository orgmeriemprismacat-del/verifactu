# DEC-INTRA-FAC036-TPV-EXTERN-ENTRE-EXPEDIENTS-2026-12-28-01

Data: 28/12/2026. Aprovació d'abast: Meriem, conversa «Factura manual», emissió multifiscal entre diferents expedients i famílies sobre un únic cobrament i regularitzacions complexes; mode transitori, cap flag activat. Implementació parcial: no implica aprovació de casos fiscals nous ni acceptació a DEV.

## Abast i motiu

- El terminal privat de factura manual pot preparar un rebut extern TPV repartit entre diferents IDPAG de PACK/GRUP, amb vincles comercials i destinataris UC088 acreditats. S'exigeix repartiment explícit per inscripció, referència conjunta ordenada, prova bancària i comercial, mateixa arrel monetària i propietari acreditat.
- S'apliquen els propietaris fiscals de cada família: primer cobertura existent, després F1 residual si escau. Totes les particions, una única CHARGE sense IDPAG artificial, assignacions, evidència i lots es materialitzen en una transacció SIF. Es verifica el total global i cada família; correu només per noves factures. La projecció WEB és posterior al commit, reintentable des de custòdia, per IDPAG.
- Regularització complexa: vector d'assignacions actives errònies de cobraments TPV migrats acreditats, amb lots directes originals i inscripcions ordinàries de diferents expedients. No es canvien imports, documents fiscals, cobrament o lots originals. Es conserven les files anteriors i les proves a l'auditoria append-only dins la mateixa transacció abans de modificar/reutilitzar/eliminar files redundants de la projecció activa. Es recalcula l'estat econòmic dels documents i es comprova el total. La previsualització mostra abans/després; no es permet triar un nou destinatari.
- Alternativa descartada: duplicar cobraments per família, reconstruir notificacions Redsys, inferir titularitat, reescriure registres fiscals o relaxar gates. No s'afegeixen flags, DDL, rols o canvis de configuració; es reutilitzen custòdia, ACL i gates privats existents.

## Límits i evidència

- Encara no s'admet barreja de CURS, USOC (alumne/entitat), REGAL o arrels natives V7 amb PACK/GRUP en aquest terminal, ni regularització de lots consumits/gravats, titularitat discrepant, rectificatives, devolucions, crèdits o altres ingressos concurrents. Imports previs incompatibles sense evidència no es modifiquen. No es modifica el circuit existent d'aquests casos.
- Proves PHP de política sense BD: cross-family, multifiscal anterior i correcció migrada anterior PASS. Sintaxi PHP/JS: comprovada. Integració MySQL, HTTP, concurrència real, projecció WEB, cues/correu i desplegament DEV/PRE/PROD no validats. Pendent validació fiscal dels casos complexos.
- Ruta: /facturacio/factures/crear-factura-manual/ · FAC-036 · assistent de TPV extern i regularització. Codi: ManualExternalTpvCrossFamilyReceipt, ManualComplexMigratedAllocationCorrection, custòdia, projector i assistent JS. Estat: parcial; implementat en candidata, integració i desplegament es comproven separadament.
