# DEC-UC004-EFACT-TRANSITORI-2026-12-24-01 — Casella E_FACT independent

**Estat ACORDADA · 24/12/2026 · Meriem.** Font: conversa de l'apartat Generar factura abans de pagar: «fes. pensa que la factura oridinaria i factura electroica ara es fara igual nomes tenim la diferencia pel parametre per marcar E_FACT I FACTURA ABANS DE PAGAR. ABANS_PAGAR sempre hauria de ser 1 i e_FACT si marquen que es factura electronica. llavors jo només faria la pregunta si es fara factura electronica i poder marcar-la».

## Contracte transitori

- FAC-009/FAC-037, UC004, #1982, #781. Mateix formulari/emissor/format PDF i canal actual per ambdues marques. Una sola pregunta opcional «Es farà factura electrònica?», desmarcada inicialment. No implica produir Facturae, enviar a FACe o certificar cap canal estructurat; feina futura separada.
- SIF força EMESA_ABANS_COBRAMENT=1, E_FACT=1 només si el valor enter signat és 1, ordinària 0; ESTAT_COBRAMENT=PENDING i cap CHARGE inicial. El client no determina la marca d'emissió prèvia.
- Contracte signat UC004-V3 exigeix e_fact enter 0 o 1, no coercions; V1/V2 antics segueixen sense marca electrònica, V3 impedeix que servidor antic ignori el camp. Preview i confirm retornen ambdues marques. Canviar la casella invalida el fingerprint i les respostes pendents. No es canvien claus d'idempotència ni el hash històric de les ordinàries (0 i absència canònics equivalents; 1 forma part del snapshot). No hi ha segona emissió pel canvi de marca.
- Es descarta internament un segon formulari/emissor, dos radios o fer servir E_FACT com indicador de cobrament/abans de pagar. Supera la part de modalitat documental doble de #1982 només en aquesta fase; no anul·la la futura integració electrònica real.
- Es preserven IDPAG, mateixa edició CURS/ANY/MES, fonts econòmiques, titularitat/deute, cap saldo disponible o moneder, devolucions V5, ACL/CSRF/HMAC, gates 503/410 i flags AEAT/QR, i la resta de funcionalitats. No es modifiquen els propietaris de PAY/passapagam, ni el gestor de pagador ni l'emissor manual independent. Cobrament posterior sobre UUID existent continua sota #781/#1233.
- PENDENT VALIDACIÓ FISCAL del moment d'emissió i qualificació/documentació electrònica real, QA MySQL/HTTP i verificació DEV; sense DDL, activació, merge, desplegament, correu real ni operació fiscal.

## Traçabilitat i proves

Base main 637df104422514088caa6f9bea155069f03fb265. Codi a formulari UC004, proxy/transport signat, validador SIF, preparació, builder, comandament i binding del repositori factura. El manifest PAY ja inclou tots els cinc fitxers SIF runtime afectats; no hi ha fitxers nous de runtime. [UC004](../../documentacio/04-casos-us/UC-004/README.md).

DOCUMENTAT / IMPLEMENTAT candidat; PROVAT parcialment (Node: 4 casos focals, 21 runtime seams i 15 boundary; sintaxi JS PASS). Prova PHP preparada `sif/tests/run-uc004-e-fact-no-db.php` inclou 0/1, inputs invàlids, V1/V2/V3, mateix identificador, hashes i binding simulat PDO. PHP CLI no disponible: no executada. DEV/PRE/PROD NV. Gates preservats.
