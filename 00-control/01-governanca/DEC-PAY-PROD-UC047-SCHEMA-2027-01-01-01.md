# DEC-PAY-PROD-UC047-SCHEMA-2027-01-01-01

**Acordada per Meriem, 01/01/2027.** Corregir el desplegament incomplet d'UC047 entre DEV i PROD perquè el cobrament existent pugui seguir la cua canònica, sense canviar flags, recobrar ni perjudicar la migració.

Evidència: bootstrap Redsys READY, worker fallava abans del claim a RedsysSharedWebSession::openProjection; inventari de WEB PROD mostra inscripcions i regal amb les columnes requerides però cap de les dues taules de resum UC047. L'inventari real de SIF PROD i l'estat de DEV encara no són verificats directament. No atribuir el problema a SMTP.

- Reutilitzar sense alteracions els tres SQL canònics de 2026-10-16 (PR #1227): WEB 000047 i SIF 000047/000048. Les taules WEB són operatives, buides en una instal·lació nova; no importar files DEV ni tocar factures històriques. El desplegament explícit de l'esquema és separat de RUN, del migrador fiscal i dels plans ja segellats.
- La preadmissió existent revisa taules i columnes UC047, inclosa SUPERSEDED_BY; en compte compartit comprova WEB amb el lector abans de preparar DML. Les connexions i gates originals continuen vigents. Informe RUN afegeix només identificadors de comprovació fixos, no missatges SQL, secrets o dades de negoci.
- No DDL automàtic al worker, no relaxar fence, no inventar estat bancari ni recrear un moviment/factura manual. La cua signada i la idempotència del DS_ORDER segueixen com a única via.
- [Procediment d'instal·lació i verificació](../../documentacio/07-operacio-i-desplegaments/PAY-PROD-UC047-SCHEMA-2027-01-01.md).
- Proves sense BD; desplegament MySQL, conciliació de cobrament, factura, PDF i correus pendents. No impacte funcional INTRANET.
