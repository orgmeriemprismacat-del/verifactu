# UC-017 — Gestió de regals INTRA DEV: menú i permisos

Seguiment #2033; decisió vigent DEC-UC017-PDF-REGAL-POSTPAGAMENT-2026-11-28-01. Candidata tècnica, sense nova aprovació de rols. Proposta de menú Facturació > Gestió de regals (pendent de confirmació). Ruta canònica ACL /regals-gestio.php, àlies de navegació /regals/gestio/. No crear un segon apartat per l'àlies.

- VIEW: consulta i descàrrega segons vigència, integritat i comprador acreditats. EDIT: reenviament requereix VIEW i EDIT, més el gate SMTP existent. La signatura HMAC porta únicament els rols numèrics coincidents amb l'ACL de l'acció; un rol aliè no pot satisfer l'allowlist SIF. Denegació per defecte.
- Migració DEV additiva amb ACL inicial buida, sense tocar permisos existents. No executar automàticament; confirmar ubicació del menú i IDs de rols amb la responsable. Gestionar permisos a l'administrador existent i configurar les dues allowlists privades del SIF amb els mateixos rols aprovats. No canviar el model RBAC ni flags.
- Sense accés implícit a fiscalitat, WEB, tècnics o superadmin. No habilitar PRE/PROD. La ruta real revalida sessió, CSRF, HMAC i ACL; el menú no autoritza.
- Pendents: cerca comprador/factura, estats de compra sense outbox, conciliació #2078, aprovació rols, proves PHP/MySQL/HTTP i SMTP. #2076 aparcada. No executar proves ni Actions en aquesta iteració, segons instrucció. No FTP, SQL real, flags ni SMTP.
