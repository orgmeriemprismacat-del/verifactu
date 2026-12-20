# DEC-PAY-INVITACIONS-TRANSITORI-2026-12-20-01

**Data:** 20/12/2026. **Estat:** instrucció funcional expressa de Meriem; implementació tècnica candidata en branca, QA i desplegament pendents.

## Decisió i abast

- Qualsevol nova invitació de pagament ha d'utilitzar el circuit nou, sense distingir l'any de matrícula. Una URL antiga recuperable identifica l'IDPAG existent, mai crea una nova inscripció, i només redirigeix al circuit vigent després de comprovar abast, deute, revocació i OTP.
- Es manté DEC-PAY-ACCESS-OTP-2026-11-14-01: no exposar dades fiscals ni autoritzar pagaments abans de la verificació del destinatari vigent.
- **SUPERADA PARCIALMENT** DEC-WEB-PAY-HASH-DIRECTE-2026-11-05-01 només pel format de nova emissió V1/gp2 en el circuit transitori compatible: PACK/GRUP mantenen el sufix de ruta i la caducitat, amb gp3 lligat al producte i entorn. Els enllaços antics no es converteixen per l'any.
- Es mantenen responsabilitat i titularitat dels diners, gestor del pagador, mandats acordats, IDPAG, Redsys i V5. No habilitar saldos, moneder, consentiments obligatoris nous, flags, migracions, deploy ni merge en aquesta tasca.

## Disseny tècnic candidat

CURS: ci2, localitzador signat i durador sense autorització de cobrament, fragment intercanviat pel servidor; v1 curt després d'OTP. No usar keyEncriptar per signar ci2. Una rotació existent només permet la invitació cp2 vigent, mai ci2 ni CBC antics. TALLER: ti2 separat, únicament amb l'OTP DEV existent; no habilita SIF bancari ni amplia el gate de PRE. PACK/GRUP: gp3 amb claus ja existents separades per producte i entorn; conserva TTL de gp2 i la ruta directa. REGAL manté el seu circuit v2 propi i identificador regal.ID (no IDPAG acadèmic).

Es descarta reutilitzar CBC per invitacions noves dels circuits migrats: dependència de clau legacy i risc de replay; també es descarta canviar motor compartit, gestionar un saldo o introduir una taula nova de versions. Quan falti clau, gate, abast únic o autorització, no degradar silenciosament a una invitació insegura.

## Límits i traçabilitat

La compatibilitat TALLER PRE/PROD i l'autorització multiversió PACK/GRUP no s'amplien sense proves i criteri propi. La clau CBC antiga únicament es recupera quan encara hi ha una clau activa única: no recuperar claus històriques ni inventar IDPAG. L'OTP no demostra cobrament; la intenció i callback econòmics existents segueixen sent les autoritats.

[Evidència, matriu de proves i NO-GO](../../documentacio/05-proves-i-evidencies/PAY/2026-12-20-pay-otp-invitacions-auditoria.md).
