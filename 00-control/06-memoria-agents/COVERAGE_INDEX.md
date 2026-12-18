# Índex de cobertura i recuperació de context — 18/12/2026

Inventari dels àmbits presents al snapshot, no inventari complet de funcionalitats ni estat actual. Font: #2199 i fitxers d'aquesta carpeta.

| Àmbit | Referències històriques | Font a consultar abans de treballar |
|---|---|---|
| Cobrament factura existent | UC002 #1218; #1214 | dossier UC002, PR i proves |
| Redsys asíncron | UC003 #340 #267 | sif/, cues i dispatcher |
| Devolucions i TPV | UC006/010/028, #2180/#2181/#2182 | contractes i PR actives |
| Històric fiscal | UC011 E_FACT / EMESA_ABANS_COBRAMENT | inventari migració |
| Compra curs | UC014 #105 #188 #523 #501 #526 | WEB/PAY/SIF i PDF |
| Regal | UC017 #2149 #2153 | decisions 08/12; no assumir pausa antiga |
| Alumne | UC020 #54 #1167 #903 | inventari intranet, #1956 |
| Factura manual | UC023 ManualFirstFractionAtomicHandoff | emissor F1, CHARGE i assignacions |
| UC047/058 | #1220 #969 #1020 | verificar estat real |
| Canvi de curs | UC071 #391; #2112 | contractes #2179/#2181/#2182 |
| Promocions | UC111/116/117 #1109 | saldo, caducitat, concessió |
| UC112 | #1096 | font bancària i recuperació |
| Multireceptor | #944 #852 #942 #945 #856 | PACK/GRUP, assignacions |
| Altres UC referenciades | 004,008,009,015,016,036,044,049,053,054,078,081,087,088,101,128 | dossiers UC; no inferir cobertura |
| Baixa econòmica | #2113 | FAC044, PAY, Moodle |
| Gestor pagador | #2179 | titularitat, deute, revocació |
| Infraestructura | DEV/TEST/PRE/PROD | sif/config/ENVIRONMENTS.md i runbooks |
| Fiscalitat | hash, QR, exempcions, rectificatives | registre canònic i normativa oficial |
| Seguiment | Trello 4/4a/4b/4c/4d | inventari viu i targetes; no font de decisió |

## Cobertura comprovada
SNAPSHOT.md conté les seccions de decisions, arquitectura, regles econòmiques, entorns, històric UC i organització. ARCHITECTURE, DECISIONS, BUSINESS_RULES, DEPENDENCIES, PROJECT_STATUS i HANDOFF tenen contingut no buit verificat per lectura GitHub. Les repeticions són extractes del snapshot, no fonts independents.

## Llacunes
- No s'ha recuperat el contingut complet dels xats antics ni totes les decisions del registre.
- No s'han auditat totes les UC, branques, fitxers, proves ni Trello.
- No s'ha confirmat normativa actual ni estat real d'entorns.
- No s'ha comprovat exhaustivament la cobertura de totes les decisions aprovades.
- No marcar aquestes llacunes com a funcionalitats pendents d'implementació: són pendents de verificació documental.

## Plantilla per incorporar informació recuperada
Data i font verificable; tema/UC; decisió o observació; estat d'aprovació; PR/SHA; document canònic; discrepàncies; evidència; pròxim pas. Si no hi ha font, marcar no verificat. No copiar secrets ni dades personals.
