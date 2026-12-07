# DEC-UC111-INTEGRACIO-DEPENDENCIES-2026-10-27-02

**Data:** 27/10/2026 (Europe/Madrid). **Estat:** ACORDAT l'encàrrec tècnic.
**Origen:** després d'identificar integració #1018, fronts de Secretaria/custòdia/
permisos i qualificació pendent, la responsable indica expressament **«fes»**.

## Abast autoritzat i forma d'integració

Consolidar el codi revisat de #1018, #915, #965, #1044 i #1046 a la mateixa
branca propietària #1109. Reutilitzar el graf/commits i els paths canònics
existents; cap client, transport, storage, journal o emissor competidor.
Resoldre els solapaments preservant el main vigent i documentar-ne procedència,
dependències, proves realment executades i límits. No fusionar cap PR a main.

**SUPERADA PARCIALMENT** la separació física de les dependències dins la candidata
quan el seu codi sigui revisat i integrat; no es dona per fusionada a main cap PR
oberta ni per desplegat el codi consolidat. «Sense duplicar fitxers» continua
significant una única implementació en el seu path, amb procedència conservada.

Es mantenen les decisions de saldo, identitat DNI/NIE, IVA EXEMPT/E1, UC106 i
UC087. L'encàrrec no aprova regles noves d'elegibilitat, permisos, retenció o
fiscalitat. Qualsevol contracte absent es documenta exactament, sense fabricar dades.

## Restriccions preservades

No merge a main, desplegament, migració/DDL executat, activació de flags,
correu real, Redsys, cobrament, factura o operació fiscal real. Proves offline i
fixtures sintètiques; els runners que creen esquemes no s'executen. El cutover
HTTP de Secretaria i gates dels altres fronts romanen inactius. La qualificació
de BD/transport/hosting real no se substitueix per assertions ni per un merge.

Alternatives descartades: seguir declarant el client absent després de l'encàrrec
d'integració, copiar variants paral·leles, importar branques sense revisar,
trepitjar main o activar un procés real per poder declarar-lo provat.

## Traça

Partida #1109 `2655681eb`; main `0d5b08197` incorporat a `9f5c0123e`.
Inventari de fonts i estats: `2026-10-27-inventari-integracio.json` al dossier UC111.
DOCUMENTAT abans/junt amb la integració; IMPLEMENTAT/PROVAT/VERIFICAT es registren
segons les evidències. HOSTING/DESPLEGAMENT no acreditats.
