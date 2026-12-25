# DEC-UC004-CERCA-PREFIX-2026-12-25-01 — Cerca per prefix i càrrega estable

**Petició de Meriem, 25/12/2026:** DEV mostra «No s’han trobat inscripcions» amb tres caràcters i el missatge de processament mou el bloc; conservar l'estètica aprovada de #2295 i mostrar càrrega dins de resultats.

La captura mostra un prefix de DNI, no un DNI complet. El SELECT original `buscarInfoInscDniData` i el vigent feien `WHERE DNI = ?` mentre el validador acceptava 3–32 caràcters. Ampliació de cerca a prefix literal: normalitzar i validar abans de generar el patró `valor%`, paràmetre vinculat `LIKE ?`; no acceptar comodins aportats per usuari. Mantenir ConnexioWeb del mateix entorn, INNER JOIN curs, filtre de factura relacionada, ordenació recent, límit 500, gate DEV, ACL READ/EDIT, mateix origen i escapament HTML. No canviar elegibilitat ni cobertura a l'emissor. La cerca completa també és admesa i no implica que tots els registres siguin elegibles. Alternativa descartada: consulta global amb comodí inicial o desactivar el filtre fiscal per retornar registres.

La càrrega de cerca té una línia reservada a sota dels resultats (també quan són buits), sense missatge superior ni desplaçament del bloc; bloqueig temporal de botó i resultats, restauració en èxit/error i timeout. Altres consultes usen estat flotant no intrusiu. No interpretar noms que continguin «error» com a error de servidor; validar forma HTML. Evitar duplicats en selecció en repetir cerques superposades.

Node 11/11 offline, PHP WASM 12 comprovacions del validador i lint PASS. Sense prova de dades DEV, MySQL, navegador real o desplegament FTP. Cap flag activat, cap modificació de contracte fiscal, ACL, dades ni runtime-secrets.
