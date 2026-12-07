# UC076 — candidata reconciliada amb main762

## SHA, propietat i abast

Main fixat `76261957de7c39f780273b360e017fcf69965779`. Arbre
`56c87bf25ab71241ae3ee478e5baf60634085fa7`, reconstruït localment amb els 170
blobs del delta main i verificat contra GitHub amb comparació de zero fitxers.
Font UC074/075/076 #1316 `8e888c791caeab0a881b5202a217b3f07411905b`;
comuna #1333 `3eb803f4afe9c1358d36ea2b6d21f5762ed3db10`.

Es continua la mateixa #1332. El tall publicat anterior
`703df9af3ed023a955e3f28f481996277bef7bcc` conserva la implementació preparada
d'identitat i les 68 proves sobre main cf062; es preserva en una branca d'arxiu
abans d'actualitzar #1332 amb lease exacte. No es fusiona ni desplega cap PR.
Els SHA/arbres de codi i resultats nous s'enregistren a l'evidència d'aquest tall.

## Canvis i procedència

Es preserva tot el nou main UC077/UC044: worker, cua, excepció de no-enviament,
alertes, reconciliació, notificacions, manteniment de relacions, configuració,
SQL i proves. S'afegeix selectivament el delta propietari UC074/075/076 i els
consumidors comuns, inclòs el suport d'identitat PRE/PROD **preparat i inactiu**.
L'única composició de prova compartida conserva el context de test UC075 i les
millores AEAT de main; cap substitució per una versió antiga de servei.

La comprovació física ha reproduït una omissió del manifest de main: set fonts
UC044 ja integrades no estaven declarades (cinc classes/contracte, endpoint i
migració). S'afegeixen **només les set entrades del manifest**, amb els bytes
canònics intactes. No s'executa la migració ni es reimplementa el mantenidor.
El manifest final és additiu respecte de main: **1.110 SIF / 128 WEB / 678
WEB-runtime**, 890 fonts PHP/SQL crítiques sense absències.

Original/codi-drive i arbres de BD són idèntics a main762. El SQL nou de main
s'hereta com a fitxer versionat; no hi ha DDL aplicat per aquest lot.
Config SIF i runtimes aliens són exactes de main. La config UC074 i el helper
nou d'identitat mantenen OFF, allowlists buides i aprovacions efectives absents.

## Procedència i comprovador canònics

Main ha canviat el comprovador UC009 per mantenir el manifest històric immutable
i validar l'arbre actual amb el ledger existent de candidata UC077. Es conserva
**el comprovador i el loader exactes de main**, sense modificar enums, guards,
CLI, bases històriques, aprovacions o workflows.

Es conserva el manifest històric UC009 byte-exacte de main. S'actualitzen les
vinculacions de l'únic ledger de candidata existent, les fonts de release i els
comptadors. `base_main_sha=cf062...` és la base històrica exigida per aquell
contracte; `uc076_composition_2026_10_26.canonical_main` identifica main762 com a
base real d'integració. No es confonen les dues identitats.

L'enum legacy `UC077_ADAPTED` continua sent una etiqueta de l'esquema vigent,
no una atribució de totes les adaptacions a UC077. Cada fila especifica
`adaptation_owner`, motiu i blob de main revisat; les adaptacions UC076 són de
#1332 i les fonts de main són heretades. No es crea un altre manifest/validador
competidor ni s'afebleixen els 190 vincles històrics.

Comprovació actual, com al workflow canònic:
`php documentacio/05-proves-i-evidencies/UC-009/check-integrated-manifest.php --uc077-candidate`.
L'execució del gate global #1309 continua ajornada; aquesta ordre és només
el comprovador de fitxers, sense DB o xarxa.

## Recorregut i límits

[Entrada comuna](08-entrada-comuna-2026-10-26.md) → selecció autoritzada i POST
opac → identitat al mateix entorn → [consumidor i contracte fiscal](03-implementacio-reconstruccio-snapshot-2026-10-26.md)
→ aprovació UC074 → writer únic → registre/control/cadena/cua/audit → recuperació
→ worker main actual. Variant: registre incorrecte / factura immutable correcta.
Incerta/UNKNOWN no genera reenviament cec ni substitució d'operació. Document,
notificació, remissió i acceptació AEAT continuen separats.

[Identitat PRE/PROD preparada](10-preparacio-identitat-pre-prod-2026-10-26.md):
mateixos connectors/bootstrap i credencials/rols rellegits; només perfils de BD
acordats, grup de fonts revisat, pins existents i HTTPS al PAY del mateix entorn.
Calen configuració/autorització efectives abans de qualsevol activació. No s'ha
activat ni qualificat PRE/PROD, ni substituït el format legacy d'autenticació.

**SUPERADA PARCIALMENT PER aquest tall** la reconciliació pendent amb el main
UC077/UC044 indicat al dossier10. Es preserven els talls anteriors, amb resultats
fixats al seu arbre. El codi del recorregut suportat i la dependència d'identitat
són implementats en candidata; no es declara la UC integrada o operativament acabada.

**Codi provat `797c24c821554e26ced49af74ef62ee190a942b5`: 77/77 runners PASS,
111 lints, inspector950 PHP, 190 binds i1.916 fonts de release PASS.** Builder
local2.724 fitxers, readyToActivate=false, cap runtime absent.

[Proves noves, ordres i estat separat](../../05-proves-i-evidencies/UC-076/2026-10-26-main762/README.md).
Pendents: revisió/integració autoritzada, causes/rols/política i validació fiscal
aplicables, configuració i aprovació de fonts/credencials/orígens, seguretat legacy,
CI i proves d'entorn. NO EXECUTAT / AJORNAT: #1309, MySQL/concurrència/durabilitat,
login/RBAC/hosting, HMAC/TLS entre servidors, AEAT/PDF/QR/SMTP. Sense merge,
FTP, desplegament, migració o activació efectiva.
