# UC076 — preparació del canal compartit d'identitat PRE/PROD

**SUPERADA PARCIALMENT PER** [la composició sobre main762](11-reconciliacio-main-762-2026-10-26.md) la reconciliació pendent d’aquest document; se’n conserven fonts i proves del tall cf062.

## Problema, abast i fonts

Continuació de la implementació demanada per la responsable, sense autorització
de desplegament o activació. El pendent de codi es trobava a
`InvoiceReadDatabaseConnection::connectarBD()` i `Uc001ReadChannelGate`: només
admetien DEV/TEST. Activar només UC076 no podia completar el recorregut PRE/PROD.

Fonts revisades: main `76261957de7c39f780273b360e017fcf69965779`, candidata
#1332 `d2e7c35fcc01d9a89e602ddd300f976eb0dfbabd`, font #1316
`fa0ceb6a6aea62718d22cac01f4bc6eb63b1ed32`, comuna #1333
`3eb803f4afe9c1358d36ea2b6d21f5762ed3db10`. La candidata continua basada en
main cf062; els resultats anteriors continuen fixats al seu arbre, sense atribuir
la integració dels avanços posteriors de main a aquella còpia.

Consultades #1015, #999, #936, #877, #1159, #1176 i #1337. Cap dels seus deltes
revisats modifica els fitxers de connexió/gate que cal adaptar aquí. #1159/#1176
continuen tenint menú PRE i altres dependències pròpies; aquest lot no els
completa ni activa. No es crea un bootstrap d'autenticació alternatiu.

La correspondència de BD i PAY és la ja acordada a
[ENVIRONMENTS](../../../sif/config/ENVIRONMENTS.md), secció de frontera estricta
del 15/10: PRE `web_pre`/`intra_pre` i PAY-PRE; PROD `gestio`/`intranet_prisma`
i PAY. La futura `web` no es tria fins al cutover autoritzat.

## Codi i límits d'activació

- `IntranetIdentityEnvironment` prepara els dos perfils sobre els connectors
  de només lectura existents. Només es consideren PRE/PROD amb
  `SIF_INTRANET_PREPARED_IDENTITY_ENABLED=1`, **OFF per defecte**.
- Exigeix aprovació externa exacta del grup de quatre fonts de connexió, via
  `SIF_INTRANET_APPROVED_IDENTITY_CONNECTIONS_SHA256`. `sourceDigest()` calcula
  identitat de codi públic: no aprova ni activa res. El grup conté helper,
  connector base i adaptadors WEB/INTRA. Si qualsevol fitxer canvia, el digest
  anterior deixa de ser admès.
- Revalida també els tres pins existents de bootstrap i contextos de lectura
  modern/llegat. No els omple, no n'inventa valors aprovats ni reescriu sessions.
- Valida **ambdues** destinacions abans d'obrir la primera connexió: nom físic
  exacte, DSN MySQL sense opcions/duplicats ambigus, port/charset, usuari i
  contrasenya explícits i contrasenyes WEB/INTRA diferents. Els errors són
  genèrics, sense retornar configuració o secrets.
- `Uc001ReadChannelGate` conserva flags i pins existents; PRE/PROD exigeixen
  també la preparació anterior i HTTPS443 al PAY exacte del mateix entorn.
  Cap HTTP, host estranger, query, userinfo o port alternatiu.
- `Uc076SubsanationConfig` aplica la mateixa frontera abans de carregar sessió
  als entrypoints natius: la flag fiscal sola no basta. Rols, causes, CSRF,
  aprovació UC074 i writer fiscal continuen com abans.
- `InvoiceReadDatabaseConnection` reutilitza el mateix SELECT preparat, guard
  de SQL i driver; no afegeix cap writer. DEV/TEST mantenen els noms i contractes
  anteriors. Bootstrap, credentials/rols autoritatius i permisos de menú es
  continuen rellegint al mateix recorregut.

[Plantilla inactiva, sense secrets o pins aprovats](uc076-identity-channel.example.ini).
No és configuració instal·lada ni un fitxer que el runtime carregui automàticament.
Les credencials continuen a la configuració privada autoritzada del servidor.

## Procedència i recorregut

Helper nou, sense homòleg a original/codi-drive; els tres fitxers adaptats són
canònics actuals. Es conserven les seves millores DEV/TEST i SELECT-only.
No es modifica `inc/comprovarSessio.php`, `ConnexioWeb.php`, `ConnexioIntranet.php`,
original, codi-drive, writers antics, secrets o SQL. El manifest de dependències
nova i les proves identifiquen el delta, base i hashes.

Entrada comuna/nativa → gates i fonts revisades → parella BD del mateix entorn
→ bootstrap existent → credencial i rols actuals → permisos de menú → actor
server-side → SIF del mateix entorn → selecció/proposta/aprovació/execució UC076
ja implementades. Les operacions UNKNOWN i el context de factura es preserven.
Les proves d'identitat no envien cap comanda fiscal ni generen PDF/notificació.

## Proves i estat

`php -n intranet/tests/test-uc076-identity-environments.php`: **79 comprovacions
PASS**, connectors/bootstrap/contextos i autorització PHP reals, transport
mysqli simulat i sessions locals. Permet exercitar el codi de connexió complet
sense obrir MySQL o xarxa. No acredita driver/SQL/transaccions d'un servidor real.
Composició `eba9b7a00c9841f9f32ffa87ef16dfd2ff766a1b`: **68/68 runners PASS**,
112 lints, 190 pins i inspector940 PHP PASS. Font propietària #1316
`8e888c791caeab0a881b5202a217b3f07411905b`.
[Evidència, ordres i límits](../../05-proves-i-evidencies/UC-076/2026-10-26-identitat-pre-prod/README.md).

**SUPERADA PARCIALMENT PER aquesta implementació preparada** la manca de suport
PRE/PROD de la dependència d'identitat descrita als dossiers 05–09. No supera
els gates OFF, l'aprovació de fonts/causes/rols, la revisió de seguretat del
format legacy, la integració a main o la validació d'entorn. UC076 continua
limitada a registre incorrecte / factura immutable correcta.

NO EXECUTAT / AJORNAT: activació efectiva, credencials/BD/ACL/hosting reals,
MySQL/concurrència/durabilitat, HMAC/TLS entre servidors, AEAT/PDF/SMTP i gate
#1309. No es declara suport desplegat ni UC076 acabada. Cap merge, FTP,
desplegament, migració o canvi de flags efectius.
