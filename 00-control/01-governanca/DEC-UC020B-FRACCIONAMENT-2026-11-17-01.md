# DEC-UC020B-FRACCIONAMENT-2026-11-17-01 — descompte documental i fraccionament compatibles

**Data de decisió:** 17/11/2026
**Estat:** ACORDADA FUNCIONALMENT, per la resposta expressa de la responsable del projecte «el que no entenc es perque ho prohibeix. ho podem habilitar?» a l'incident WEB-DEV de la UC020b.
**Afectació:** UC020b (tipus 5, 6, 7 i 8), WEB/UC107, UC116, PAY/SIF, UC014/fraccions.
**Autorització acotada:** s'autoritza el suport al fraccionament de la matrícula que sol·licita un descompte documental. No es concedeix el descompte ni es permet pagar abans de validació.

## Regla aprovada

1. Al formulari WEB, un alumne pot sol·licitar una tarifa documental dels tipus 5–8 i marcar pagament fraccionat.
2. La matrícula queda provisional amb `VALID_DESC=0`, `PAGAMENT=0.00`, `FRACCIONAT=1` (o 0 si no fracciona), mateix IDPAG canònic, sense reserva de plaça, pagament, emissió ni autorització Moodle.
3. El writer UC020b conserva la preferència en el rebut immutable i el SIF verifica el hash abans de l'staging; cap reintent amb el mateix token pot canviar de modalitat ni emetre una matrícula nova.
4. Secretaria valida manualment el justificant per UC116. Després de l'aprovació, l'accés ordinari a PAY aplica l'import net aprovat i les regles vigents de fraccions, destinataris fiscals, Redsys i factures. La modalitat de fraccionament no autoritza per si sola el cobrament.
5. Es mantenen les prohibicions de barrejar els tipus documentals amb altres tipus sensibles, promocions, saldo, Carnet Jove, USOC o docent novell sense decisions d'acumulació específiques; les validacions CSRF/HMAC, InnoDB, idempotència i control d'estat no es relaxen.

**SUPERADA PARCIALMENT:** l'exclusió de `pagFrac=yes` i del fraccionament del dossier UC020b/30 del 17/10/2026; la resta dels controls d'aquell document continuen vigents. La fitxa general DEC-FRAC-2026-10-11-03 ja contemplava els descomptes amb fraccions i es manté.

**Alternatives descartades:** mantenir el 409 per a tota sol·licitud fraccionada o desactivar la casella per als tipus 5–8, ja que impedeix registrar la preferència sense necessitat fiscal o comercial.

**Límit d'implementació i GO:** aquesta decisió dona permís funcional per programar i integrar el suport provisional a la matrícula. No és autorització de desplegament a DEV/PRE/PROD, activació de nous flags, cobraments, factures o canvis de règim fiscal. Requereix proves PHP, MySQL8, HMAC, HTTP navegador i el recorregut UC116→PAY→SIF→AEAT per verificar la liquidació de les fraccions. **PENDENT VALIDACIÓ FISCAL** del recorregut complet i la compatibilitat amb dades anteriors.

**Traçabilitat:** incident `a7f5a1c67bd35b7a`; PR [#1890](https://github.com/orgmeriemprismacat-del/verifactu/pull/1890); dossier [UC020b/77](../../../documentacio/04-casos-us/UC-020b/77-fraccionament-documental-409-proposta-2026-11-16.md); decisió preliminar [DEC-UC020B-FRACCIONAMENT-PENDENT-2026-11-16-01](DEC-UC020B-FRACCIONAMENT-PENDENT-2026-11-16-01.md).

## Estat d'integració, 17/11/2026

**INTEGRAT A MAIN:** PR [#1890](https://github.com/orgmeriemprismacat-del/verifactu/pull/1890) fusionada amb commit `a0a229fe34f847fabdfb35e249fb6ac6fd3b75dd`. **PROVAT PARCIALMENT:** 54/54 proves PHP 8.4.24 del guard i 22/22 assercions estàtiques de WEB/SIF; suites d'integració, MySQL, HTTP, Redsys i AEAT no executades. **DESPLEGAT:** no acreditat. Continua **NO-GO de cobrament prevalidació i de despliegament sense QA**.
