# DEC-INTRA-FAC036-DEMO-2026-12-29-01 — recorreguts imprescindibles

**Acord de Meriem, 28/12/2026.** Preparar la demostració del 29/12 amb els recorreguts ordinaris de FAC-036, sense canviar el mode transitori, cap flag, cap ACL de BD ni executar operacions fictícies. No equival a autoritzar el desplegament, l'AEAT, l'emissió o el cobrament sense evidència.

- Oferir la proposta pendent de cobrament al mateix assistent de compra simple; conservar l'accés UC004 per seleccionar altres inscripcions. La proposta NONE no porta referència ni import de cobrament i no és un moviment.
- Les previsualitzacions de FAC-036 a DEV han d'utilitzar les connexions WEB/INTRA d'observació ja acreditades per PAY i l'ACL de secció, amb sessió de només lectura; els terminals d'escriptura mantenen el seu propietari, HMAC, gates, locks, idempotència i admissió. PRE/PROD no canvien.
- Validar decimals i imports dels conceptes abans de demanar la proposta; conservar els controls canònics del SIF. Les respostes d'error de PAY tenen correlació sense dades fiscals, credencials, SQL ni paths interns; INTRA registra la referència de PAY. Els errors SQL d'infraestructura continuen bloquejant, ara amb 503 i referència.
- Factura independent amb servei prestat i cobrament parcial: si l'import rebut no cobreix la factura sencera, emetre sense donar d'alta moviment i registrar el rebut real sobre la factura emesa, no duplicar factura ni declarar diners no acreditats. No es relaxa l'emissió atòmica independent cobrada íntegrament.
- Ajornar explícitament combinacions excepcionals multifiscals, particions sobreposades i reassignació de fons consumits. No eliminar ni relaxar la protecció ja existent.

[Guia de desplegament, verificació i casos ajornats](../../documentacio/07-operacio-i-desplegaments/FAC036-DEMO-ESSENCIAL-2026-12-29.md). 29 programes de prova Node i 74 programes PHP WASM locals sense errors després de recuperar dependències del repositori; no s'han executat HTTP/SMTP/Redsys/MySQL DEV ni emès factures reals. NO GO operatiu fins a verificació física; cap DDL nou.
