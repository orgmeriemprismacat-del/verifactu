# UC-076 — consolidació de l'entrada comuna sobre main cf062

**SUPERADA PARCIALMENT PER** [la preparació d’identitat PRE/PROD](10-preparacio-identitat-pre-prod-2026-10-26.md) la manca de codi d’aquesta dependència. Es conserven els SHA i resultats d’aquest tall; l’activació i l’entorn continuen pendents.

## SHA i abast

- Main revisat: `cf062bcf0260d551f0c0f2d6dfd4471adfbc718c`, amb #1297 i #1336 integrades.
- Font UC-074/075/076 #1316: `fa0ceb6a6aea62718d22cac01f4bc6eb63b1ed32`.
- Font comuna #1333: `3eb803f4afe9c1358d36ea2b6d21f5762ed3db10`. Preserva el nou increment UC005 `3278c3e854edbda0258063f21e18cfb0b0f4a031`, publicat durant la feina.
- Productor general #1296 observat a `a00494e5add99ebae0158dedba7fb972e7f64c55`: continua al seu front, no es pressuposa integrat ni es reimplementa.
- Candidata existent #1332 anterior: `3f625546769caf5e87f1ee2fbb9f56db82f64f42`; es conserva a `archive/uc075076-before-common-entry-20261026` abans de reposar aquesta mateixa PR sobre main amb lease exacte.

Els commits publicats s'han creat amb l'API GitHub i els arbres s'han contrastat
amb els checkouts locals; la matriu conserva ambdues identitats. Cap merge propi.
La història anterior, decisions i proves de cada tall continuen disponibles.

## Regla, recorregut i recuperació

[Contracte detallat d'entrada](08-entrada-comuna-2026-10-26.md) i [backend](03-implementacio-reconstruccio-snapshot-2026-10-26.md).
La variant segueix sent **registre incorrecte / factura immutable correcta**.

`factura-tractament.php` → consulta autoritzada → selecció UC076 amb CSRF de
propòsit → nova lectura SIF amb actor/rols del servidor → token temporal de
sessió → POST a `uc076-registre-subsanacio.php` sense dades a URL → prepare
vinculat a la mateixa factura → preview canònic → aprovació humana UC074 →
execució única → registre/control/cadena/cua/audit → consulta/recuperació i
worker AEAT canònic. La selecció no classifica, aprova ni executa.

Origen, CSRF, sessió, permisos, actor, identitat, caducitat i estats pendents
es revaliden al servidor. Errors 403/409/422/503 i respostes perdudes no generen
reintents automàtics. Una operació UC005 UNKNOWN impedeix el traspàs també
amb POST directe; una UC076 anterior incerta/aprovada pendent es conserva.
El client ignora respostes tardanes després de canviar de factura.

La reconciliació conserva el nou context UC005 de rectificació ja aprovada,
el descart dirty corregit pel propietari i la protecció de components retirats.
UC076 funciona encara que el context de lectura UC005 estigui indisponible.
No s'atribueix a aquesta candidata el productor general #1296 ni l'execució
fiscal completa UC005: les proves comunes usen respostes SIF sintètiques.

Documents i notificacions mantenen el circuit existent. Seleccionar una factura
o executar aquesta subsanació no acredita PDF, acceptació AEAT o correu enviat.
`SENT` i `ACCEPTED`/`REJECTED` continuen separats. La regla UC054 confirmada a
main manté tres intents totals per defecte, retry tècnic limitat i revisió quan
el resultat remot és incert. UC008/recovery de main es preserva sense activació.

## Consolidació i procedència

[Fonts del nou increment](2026-10-26-entrada-comuna-fonts.json) i [matriu actual de fitxers](2026-10-26-consolidacio-comuna-fonts.json).

| Família | Resultat |
| --- | --- |
| Backend i consumidor UC076 | Font propietària #1316, amb context nou; mateix writer, aprovació i recuperació. |
| Pantalla comuna i dependències de lectura/workflow | Promoció selectiva #1333; cap classificador competidor ni eines d'auditoria alienes. |
| Codi Drive/original | Comparació conservada al dossier inicial; fitxers nous sense homòleg, wrappers fiscals antics substituïts. Diferència no implica defecte. Arbres immutables i sense delta d'aquest lot. |
| UC008, worker/incidències i BD | Main actual íntegre; lifecycle només adapta la capacitat de prova UC075. No s'executa la migració integrada per l'altre front. |
| Manifest PAY | Unió additiva: 1.099 SIF / 128 WEB / 678 WEB-runtime; 880 fonts PHP/SQL crítiques. |
| Checker UC009 | Mateixos guards i 190 pins; repins explícits del manifest, main/worker/test i registre, amb motiu. Cap gate afeblit. |
| Configuració | Preexistent exacta de main; config UC074 nova exacta de la font, OFF/llistes buides per defecte. Cap flag efectiu activat. |

**SUPERADA PARCIALMENT PER aquest tall** la manca de derivació comuna UC076
indicada a 05/06/07 i l'absència de composició amb main cf062. Es preserven
els seus SHA, resultats i límits històrics; cap prova anterior es reaprofita com
si hagués corregut sobre el nou arbre.

## Proves i lliurament

[Evidència nova, ordres, SHA/arbre i resultats](../../05-proves-i-evidencies/UC-076/2026-10-26-entrada-comuna/README.md).
**Codi publicable provat `72890bc63fbc075789e8535941e6e61d7e7aa6a3`**, arbre
`1e8bef5efde1549c483fb509ecae049326efeb41`, idèntic al checkout net local
`7169f8eddec55ada770b0b506eec0c0529dc3bcb`. **62/62 runners PASS, 108 lints
PASS, 190 pins PASS, inspector 940 PHP sense absències/errors.** Builder local:
2.713 fitxers seleccionats, `readyToActivate=false`, zero dependències absents.

Es diferencien inspecció estàtica, serveis reals amb SQLite/PDO en memòria,
HTTP PHP amb sessió/CSRF/HMAC de loopback i Chromium amb HTTP sintètic. La prova
comuna PHP/Chromium va reproduir un dirty fals en buidar fets; s'ha corregit
al mateix front i la contraprova passa, mantenint el guard independent UNKNOWN.

**Pendents de codi:** consolidació del bootstrap compartit PRE/PROD al seu front;
productor/política general UC074 i altres variants fora de la suportada. Les
causes/rols efectius, política/versionat i validació fiscal aplicables continuen
pendents de decisió/configuració; els valors sintètics no són política productiva.

**NO EXECUTAT / AJORNAT:** gate global #1309, MySQL/concurrència/durabilitat,
login/RBAC/hosting reals, HMAC/TLS entre servidors, AEAT TEST/certificat,
PDF/QR/SMTP i proves E2E de l'entorn. El Chromium local no acredita hosting.
CI es consulta separadament; cap PASS remot inferit dels resultats locals.

**IMPLEMENTAT I PROVAT LOCALMENT EN CANDIDATA; NO INTEGRAT A MAIN / NO DESPLEGAT.**
No es declara UC076 acabada. Sense merge, desplegament, FTP, migracions de BD,
activacions de flags o enviaments reals.
