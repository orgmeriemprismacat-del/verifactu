# DEC-INTRA-DEV-PRESENCE-2026-12-11-01 · Monitor d'accessos INTRANET-DEV

**ACORDADA expressament:** Meriem, 11/12/2026, aprovació del registre d'accessos, navegació, senyal visible, sortida i panell per planificar desplegaments.
**Motiu:** detectar sessions en ús abans de modificar DEV; no control horari, productivitat ni autorització de desplegament.
**Abast:** només intranet-dev / intra_dev. Cap modificació WEB, SIF, PRE o PROD. Alternativa descartada: logs de cada petició i connexió d'identitat amb privilegis d'escriptura. Sense IP, user agent, contrasenyes, identificadors PHP ni paràmetres d'URL.
**Implementació candidata:** ID tècnic aleatori per sessió, login explícit o primera detecció, senyal visible cada 60 s al shell compartit, sortida explícita i panell de consulta a Developer → Gestionar accessos, reutilitzant l'ACL i propietaris SUPERADMIN. Sense grants nous de rol. Connexió exclusiva a intra_dev amb server_uuid del scope privat, flag OFF, permisos mínims. Els llindars 2/10 minuts són indicadors, no prova que la persona estigui treballant. No ampliar el timeout d'autenticació de l'aplicació.
**Detalls proposats (no aprovació separada):** finestra de consulta 30 dies i màxim 100 sessions; retenció física de 30 dies pendent d'aprovar i informar l'equip. Panell a PROD i API interentorn ajornats. No habilitar a PRE/PROD.
**Estat:** codi candidat en branca, QA/SQL/hosting/FTP no verificats.
