> **CONTROL DE VIGÈNCIA (14/10/2026) — SUPERADA PER [Matriu canònica P1 WEB–PAY–SIF](../../../00-control/05-qualitat-i-cobertura/matriu-canonica-p1-web-pay-sif-2026-10-14.md) quant a estats de PR i cobertura de pantalles.** #743 (CURS), #756 (GRUP), #777 (REGAL) i #788 (PACK/GRUP) estan fusionades a main; PACK i REGAL tenen pantalla de confirmació però els flags i els fluxos particulars segueixen NO-GO. Conservar tot el text següent com a foto datada del 12/10 i no com a acceptació E2E.

# UC-014 — Matriu de confirmació fiscal per canal

Data: 12/10/2026. Decisió aprovada: DEC-PAY-BILLING-CONFIRM-2026-10-12-01 (registre main i #713).
Abast: operacions de pagament online a PAY. Estat de desplegament: NO-GO.

## Estat del codi i gates

| Canal | Estat | Falta per tancar |
| --- | --- | --- |
| CURS SIF 1/1 | #743 fusionada main | Verificació PHP/MySQL/Redsys/AEAT/FTP, factures prèvies |
| GRUP SIF | #743/#756 integrades main | Verificació abast de totes les inscripcions, fraccions i replay |
| REGAL SIF | Branca feat/uc014-billing-gift-consolidated-20261012 (concilia #761 + #767) | E2E, fiscalitat, callbacks V1 pendents i titularitat de fons |
| PACK | No implementada confirmació per tots els destinataris | Congelar cobertura per inscripció i recipient real, fraccionament, factura prèvia |
| TALLER | Legacy; #753 només enduriment parcial | Migrar intent/callback/worker al SIF i afegir confirmació fiscal autoritativa |
| CURS 0/0 i altres legacy | Pendent | Eliminar nous intents que salten confirmació després de tall, mantenir callbacks antics per drenatge |
| Transferència/intranet | No necessita pantalla PAY | Confirmar dades operatives del cobrament i destinatari fiscal abans de facturar |

## Contracte de sistema comú

1. Pàgina de pagament -> confirmació fiscal visible i editable -> guard server-side -> intent Redsys -> callback signat -> SIF, amb snapshot immutable.
2. Confirmació sense cobrament ni emissió: token HMAC, CSRF, sessió privada, nonce i TTL; SIF comprova import, inscripcions/operació i destinataris contra dades autoritatives.
3. Pagador declarat = identitat procedent del canal; no és una acreditació del titular bancari. Destinatari fiscal separat; PDF/QR/AEAT conserva el de l'intent emès.
4. PACK: no reduir diverses factures o destinataris a una identitat fiscal inventada. Grup: preservar responsables i distribució per ordre d'inscripció.
5. Un import canviat, baixa, nova assumpció de deute, revocació, factura prèvia, intent REVIEW, replay incompatible o callback tardà bloqueja l'emissió automàtica inadequada.
6. Intents i factures existents són immutables; la correcció fiscal requereix el circuit rectificatiu legal pertinent. Un CHARGE preexistent no es recrea.
7. REGAL només es pot activar amb SIF_REDSYS_GIFT_CUTOVER_ENABLED=1 i SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED=1, amb verificació prèvia; exemples d'entorn mantenen 0.

## Gates mínims per cada canal

- Proves pures PHP i Node en CI/local i php -l; la responsable només disposa de FTP al servidor, sense executar-hi Bash.
- MySQL 8, dues sessions concorrents, rollback, idempotència, doble clic, caducitat, import canviat, salt directe del formulari, cookies cross-subdomini i intents REVIEWS.
- Redsys sandbox de principi a fi, callback tardà V1/V2, factura fiscal, PDF/QR, AEAT, proves de no filtració de dades fiscals i recorregut de cancel·lació/revocació.
- Paquet FTP DEV/TEST real, claus WEB/PAY consistents i evidències per URL/versió. Sense activació PRE/PROD fins a GO acreditat.

Seguiment d'implementació transversal: #777 REGAL, #778 PACK, #779 TALLER, #780 legacy. Deutes i canvis de pagador: #741, #702, #679. Seguretat TALLER: #753.

**Estats diferenciats:** DOCUMENTAT no vol dir CODI COMPLET; CODI EN BRANCA no vol dir FUSIONAT; FUSIONAT no vol dir PROVAT, DESPLEGAT ni GO.
