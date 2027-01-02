# DEC-PAY-INVITACIONS-TRANSITORI-2026-12-20-01

**Actualització 21/12/2026 — SUPERADA PARCIALMENT** per [DEC-PAY-AJORNAMENT-TALLER-I-SECRETARIA-2026-12-21-01](DEC-PAY-AJORNAMENT-TALLER-I-SECRETARIA-2026-12-21-01.md): TALLER queda ajornat, es retira ti2 i es conserva el circuit original. La interfície agrupada FAC-021 i l'expiració immutable s'incorporen a la candidata. Les referències a TALLER i absència d'UI que segueixen són l'històric del 20/12, no el contracte vigent.

**Data:** 20/12/2026. **Estat:** instrucció funcional expressa de Meriem; implementació tècnica candidata en branca, QA i desplegament pendents.

## Decisió i abast

- Qualsevol nova invitació de pagament ha d'utilitzar el circuit nou, sense distingir l'any de matrícula. Una URL antiga recuperable identifica l'IDPAG existent, mai crea una nova inscripció, i només redirigeix al circuit vigent després de comprovar abast, deute, revocació i OTP.
- Es manté DEC-PAY-ACCESS-OTP-2026-11-14-01: no exposar dades fiscals ni autoritzar pagaments abans de la verificació del destinatari vigent.
- **SUPERADA PARCIALMENT** DEC-WEB-PAY-HASH-DIRECTE-2026-11-05-01 només pel format de nova emissió V1/gp2 en el circuit transitori compatible: PACK/GRUP mantenen el sufix de ruta i la caducitat, amb gp3 lligat al producte i entorn. Els enllaços antics no es converteixen per l'any.
- Es mantenen responsabilitat i titularitat dels diners, gestor del pagador, mandats acordats, IDPAG, Redsys i V5. No habilitar saldos, moneder, consentiments obligatoris nous, flags, migracions, deploy ni merge en aquesta tasca.

## Disseny tècnic candidat

CURS: ci2, localitzador signat i durador sense autorització de cobrament, fragment intercanviat pel servidor; v1 curt després d'OTP. No usar keyEncriptar per signar ci2. Una rotació existent només permet la invitació cp2 vigent, mai ci2 ni CBC antics. TALLER: ti2 separat amb OTP DEV i gates existents, sempre Redsys sandbox; no habilita SIF bancari a TALLER, PRE ni PROD. PACK/GRUP: gp3 inicial i gp4 quan Secretaria substitueix, amb claus ja existents separades per producte i entorn; conserva TTL de gp2 i la ruta directa. REGAL manté el seu circuit v2 propi i identificador regal.ID (no IDPAG acadèmic).

Es descarta reutilitzar CBC per invitacions noves dels circuits migrats: dependència de clau legacy i risc de replay; també es descarta canviar motor compartit, gestionar un saldo o introduir una taula nova de versions. Quan falti clau, gate, abast únic o autorització, no degradar silenciosament a una invitació insegura.

## Límits i traçabilitat

**Ampliació tècnica candidata sol·licitada en la continuació «acaba amb la implementacio». SUPERADA PARCIALMENT** la limitació anterior de versió PACK/GRUP i de clau retirada. La paritat PRE continua pendent per TALLER: la publicació de dues classes heretades ha estat bloquejada per contingut sensible preexistent; no es republiquen ni se'n canvia el contingut. PACK/GRUP propaguen la versió directament des dels productors p2/g2; TALLER conserva el seu renderer i gate DEV. No es canvia cap flag. Els reemplaçaments PACK/GRUP tenen versió del journal existent `payment_access_audit`; gp4 i handoff p2/g2 vinculen producte, IDPAG i versió. Comandes signades `READ/ROTATE/REVOKE` amb rol de revocació vigent, CAS, lock OTP i invalidació transaccional dels reptes; no hi ha nova taula, canvi del gestor ni de titularitat. Un READ és recuperació després de resposta incerta; un CAS obsolet no escriu. El servidor revalida versió, abast, contacte i caducitat abans dels propietaris CURS/PACK/GRUP i no modifica aquells serveis econòmics. Una intenció bancària ja iniciada no es cancel·la pel canvi d'invitació.

Claus CBC retirades: només una clau conservada a `params` i explicitada per empremta SHA-256 a `SIF_HISTORICAL_RETIRED_KEY_SHA256_ALLOWLIST` (buit per defecte, màxim 64), una coincidència criptogràfica, sense secrets nous ni recuperació automàtica. Una clau desapareguda o ambigüitat no permet recuperar IDPAG. L'OTP segueix obligatori; CBC antic no vincula criptogràficament l'IV i només es tracta com a localitzador. En REGAL la URL canònica manté clau activa. L'OTP no demostra cobrament.

Alternatives descartades: activar PRE/PROD, reutilitzar v1/gp2 revocat, modificar el gestor o els imports, restaurar la clau eliminada, crear una taula econòmica o invalidar una ordre de banc ja emesa. El nou endpoint agrupat queda disponible per al client administratiu autoritzat; la UI de Secretaria no s'ha modificat. Cal provar ACL, MySQL, PHP, HTTP i Redsys abans d'ús.

[Evidència, matriu de proves i NO-GO](../../documentacio/05-proves-i-evidencies/PAY/2026-12-20-pay-otp-invitacions-auditoria.md).

**SUPERADA PARCIALMENT PER [DEC-PAY-CURS-INVITACIONS-PROD-2026-12-31-01](DEC-PAY-CURS-INVITACIONS-PROD-2026-12-31-01.md)**: candidata CURS PROD amb opt-in separat desactivat, sense activació; TALLER i altres productes conserven les seves limitacions.

**SUPERADA PARCIALMENT PER [DEC-PAY-INVITACIONS-OPAQUES-PERMANENTS-2027-01-02-01](DEC-PAY-INVITACIONS-OPAQUES-PERMANENTS-2027-01-02-01.md)** només format de nova emissió i caducitat de noves invitacions agrupades; controls, entorns i lectors previs preservats.

**SUPERADA PARCIALMENT PER [DEC-PAY-OTP-MASCARA-TOTS-CIRCUITS-2027-01-02-01](DEC-PAY-OTP-MASCARA-TOTS-CIRCUITS-2027-01-02-01.md)** només la resposta neutra després d'una sol·licitud OTP acceptada per SMTP per a un localitzador íntegrament autenticat. CBC i errors romanen neutres; la resta de controls es manté.
