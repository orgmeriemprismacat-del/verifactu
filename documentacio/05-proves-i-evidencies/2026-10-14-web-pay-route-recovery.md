# Correcció de rutes i recuperació WEB–PAY · 14/10/2026

## Abast i autorització

Encàrrec explícit de Meriem en el fil d'auditoria: «corregeix i continua».
Aplicació tècnica dels contractes WEB/PAY existents; no és una nova decisió fiscal
ni una autorització d'activació o desplegament.

Base contrastada: `78e6878c15b86092f80fc294c69df74a97a77d6c`, arbre
`b67889ed369c932ac3bc1830112b423cca759050`. Es preserven les integracions
PACK/GRUP i el drenatge V1 posteriors al primer tall de l'auditoria.
Branca: `fix/web-pay-routes-recovery-20261014`.

Fonts: [AGENTS](../../AGENTS.md), [registre de decisions](../../00-control/01-governanca/registre-decisions.md),
[protocol DEC-GOV-2026-10-11-01](../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md),
[contracte WEB/PAY](../../web/README.md) i
[casos aparcats](../../00-control/02-planificacio/registre-casos-aparcats-i-descartats.md).
UC-014a TALLER continua aparcada: #842 tancada sense fusió, #779 en seguiment.
No s'implementen alta, cobrament, factura ni worker de TALLER.

## Correccions implementades en aquesta branca

| Defecte contrastat en codi | Correcció i límit |
| --- | --- |
| Sis punts d'entrada invoquen `PrismaPayUrls` sense carregar-la | Include explícit abans de l'HTML a `index.php`, catàlegs CURS/PACK i detalls CURS/PACK/TALLER. Es preserva l'HTML i els assets. |
| PostLoad de CURS/PACK/TALLER envia dues consultes a WWW fix | Helper WEB del mateix entorn i paràmetres codificats per jQuery. Es conserva el mètode legacy GET: això NO certifica ni endureix tots els handlers. |
| El butlletí PostLoad conté una expressió PHP/JS com a URL literal | URL real del helper i `data: {correu, comprova}`. |
| Una fallada de consulta deixa l'indicador de càrrega bloquejat | Timeout i avís textual d'estat desconegut; cap reenviament automàtic i sense buidar les dades del formulari. |
| PACK pot continuar renderitzant després d'un token nou malformat | Rebuig terminal, cookie anterior invalidada, arrays i sobrellargada rebutjats; origen i host del mateix entorn. |
| Fragment PACK nou malformat deixa visible l'operació anterior | POST de rebuig i bloqueig del GET sensible mentre es fa el traspàs del fragment. |
| Càrregues AJAX PAY fallen sense alternativa | Recuperació explícita limitada a set GET existents; estats transitoris permeten recarregar informació; 4xx d'autorització no reutilitzen l'autorització. Mai s'autorepeteix una mutació. |
| Retorn REGAL OK afirma que s'ha cobrat sense consultar SIF | Els quatre retorns mostren un estat no acreditat i adverteixen de no pagar de nou. No depenen de metadades MySQL per mostrar l'avís. |
| Retorn REGAL demana dos CSS antics inexistents | Referències a CSS actuals de retorn i 404; no s'afirma paritat visual completa. |
| PACK demana JSON-LD aliè no exposat al router PAY | Petició retirada, sense ampliar l'allowlist PAY. |

Els bundles públics PostLoad tenen versió `routes-20261014`. El helper i els
scripts PAY continuen servits pel gateway privat amb `no-store`; no s'introdueix
cap dependència de runtime nova ni s'utilitza un manifest FTP com a evidència.

## Proves executades localment

Entorn: PHP 8.4.24 CLI i Node 22.16.0, fitxers originals contrastats amb SHA Git.
Els dobles de prova són sintètics. No hi ha credencials, connexions MySQL, SMTP,
Redsys ni peticions externes.

```sh
node web/tests/web_pay_route_recovery_runtime_test.cjs
node web/tests/web_pay_route_recovery_frontend_test.cjs
```

Resultat runtime: **42 renderitzacions PHP i 15 casos HTTP loopback PASS**.
Inclou 6 plantilles reals en DEV/PRE/PROD; 4 retorns GET/POST en els 3 entorns,
amb metadades absents; PACK amb cookie antiga i token buit, array, malformat,
sobrellarg, origen incorrecte, retorn al path net i recàrrega. El token de prova
sintàcticament vàlid NO acredita la verificació criptogràfica, reserva o cobrament.

Resultat frontend: **106 casos de recuperació, 27 peticions dels PostLoad reals
i 4 fragments PACK PASS**. Verifica reintent manual únic, errors tardans,
errors d'autorització sense reintent (408/429 són transitoris), aïllament d'entorns, cap reintent de POST o GET no autoritzat,
cap reflexió de `responseText`, fragments malformats i cap sortida a producció
des de TEST. DOM/AJAX simulats; no és un E2E de navegador o banc.

Sintaxi: **19 fitxers PHP/JS/CJS PASS**, incloent la dependència PHP del helper.
El fatal inicial `Class "PrismaPayUrls" not found` es va reproduir sobre
`index.php` original, sense injectar aquesta classe des de les metadades.

Les dues proves s'afegeixen al runner existent
`.github/scripts/run-channel-route-checks.sh`. Sintaxi Bash comprovada; el runner
complet i GitHub Actions no s'han executat localment en aquest lot.

## Pendents que aquesta correcció NO dona per resolts

1. **Retorn autoritatiu SIF:** falta correlació segura navegador–intenció i adaptador
   autenticat per consultar els serveis canònics. Les pantalles ara són prudents,
   però NO passen automàticament de pendent a confirmat. No s'han executat
   callbacks, workers, facturació, documents o reintents econòmics.
2. **Llista d'espera:** `web/ajax/enviarLlistaEspera.php` continua absent.
   La referència `codi-drive/web-actual/ajax/enviarLlistaEspera.php`, blob
   `b1599c61e2602d7cd95d2c2f2f26351766591dae`, envia quatre correus síncrons,
   importa configuració antiga i no ofereix custòdia/idempotència.
   No es copia sense adaptar. El nou client mostra l'error; no inventa una reserva
   ni afirma que s'ha enviat el missatge.
3. **Tokens i recàrrega:** la comprovació MAC/TTL existent es preserva, però
   aquests tests no certifiquen caducitat/revocació contra dades reals.
   La cookie de confirmació PACK continua sent única; no es declara resolt
   l'aïllament de dues pestanyes PACK vàlides. Errors funcionals retornats amb
   HTTP 200 requereixen un contracte diferenciat del fallback HTTP.
4. **Dependències secundàries:** revisió pendent del formulari campus del header
   PAY, altres JSON-LD i codi de butlletí no executable a PAY. No ampliar CSP ni
   endpoints per dissimular aquestes absències.
5. **Pàgines de només lectura:** els seus guards continuen intactes. Un catàleg
   informatiu no equival a un circuit d'inscripció recuperat; tampoc prova que
   tots els altres circuits d'aquella família siguin inexistents.
6. **TALLER aparcat:** cap canvi en `ajax/enviarInscripcioTaller.php`, checkout,
   callback, fiscalitat, migracions o flags. Els canvis al detall són només
   bootstrap i dependències compartides.
7. Hosting, Apache/TLS, MySQL, navegadors reals, versions PHP del hosting i
   integració de tots els canals encara s'han de contrastar.

## Estat independent

DOCUMENTAT: sí. IMPLEMENTAT: en aquesta branca. PROVAT: localment dins l'abast
anterior. VERIFICAT al hosting: no. DESPLEGAT: no. FUSIONAT: no en aquest lliurament.
NO-GO per declarar complet el circuit WEB–PAY–SIF o habilitar producció.
