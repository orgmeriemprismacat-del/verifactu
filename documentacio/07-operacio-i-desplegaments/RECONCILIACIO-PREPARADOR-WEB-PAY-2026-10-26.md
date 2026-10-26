# Reconciliació del preparador WEB/PAY — 26/10/2026

## Abast i origen

Encàrrec de Meriem: «pots solucionar-ho?», després de detectar que parts de la
preparació FTP descrivien el codi del 12/10. Base revisada:
`main@c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`.
Decisió: `DEC-REL-WEBPAY-RECONCILIACIO-2026-10-26-01`, al registre canònic.

Es corregeixen els scripts de preparació, inventaris i proves associades.
No s'importen implementacions de PR obertes ni es modifica el manifest de
transferència, el runtime PHP/JS de negoci, `.htaccess`, flags o migracions.

## Defectes i comportament resultant

1. L'auditoria antiga exigia 24 pàgines preparades i 5 handlers inexistents.
   `pagina_descompte_grup.php` existeix a main des de
   `00663c269d280a53e2915551edafd52827b5b34b` (#886, 14/10), i Apache ja
   separava el seu guard directe dels altres quatre. Ara es distingeixen
   **24 staged / 4 absents / 1 existent exclosa**, sense comptar presència
   com a implementació completa del recorregut GRUP.
2. El patró d'entrada `pagina_*.php` també rebutjava `pagina.php`, malgrat
   estar declarada entre les 24 pàgines. S'accepta explícitament aquest nom
   sense admetre altres noms o camins.
3. El constructor FTP exigia de nou 24/5 i comprovava el límit de rutes
   després de copiar els fitxers. Ara consumeix el contracte d'inventari
   reconciliat i el comprova abans de generar la sortida.
4. `inventory/dependencies.json` copiava un inventari de procedència del
   12/10. Ara descriu els mateixos fitxers, destins i SHA-256 del manifest
   generat en aquesta execució, amb commit i estat de les fonts. La
   procedència antiga es conserva al repositori com a història.
5. `--expect-source-commit=<SHA>` rebutja un checkout diferent o modificat
   abans de construir i torna a comprovar-lo al final. Sense aquesta opció,
   es conserva el comportament anterior de registrar la identitat i els
   canvis locals, sense afirmar que coincideixin amb un commit exigit.
6. Les fixtures del test del generador bàsic es posen al dia amb les
   dependències privades GRUP/PACK ja exigides pel codi actual. Es mantenen
   els casos negatius d'inspectors, fonts absents, secrets i guies invàlides.

## Límit GRUP explícit

`pagina_descompte_grup.php`, `js1619773569/mostrarDescompteGrup.min.js` i
`css1619773569/descompte-grup.min.css` existeixen a main i no figuren a la
llista de transferència revisada. La pàgina també referencia recursos
generals absents de `web/` (`manifest.json`, icona Apple i favicon).
La seva inclusió conjunta requereix reconciliació amb UC118 #1287 i
UC016 #1099, preservant els canvis concurrents. Aquesta reparació no els
promociona parcialment per obtenir un resultat verd.

La comprovació d'inventari pot ser correcta mentre `fullWebCodeComplete`
continua sent `false`. El paquet manté el perímetre anterior del circuit
revisat; no substitueix tota la WEB ni tanca els casos d'ús pendents.

## Proves executades i límits

- `node sif/tests/web-pay-ftp-preparation.test.cjs`: **12/12 PASS**. Scripts
  Node reals, configuracions actuals i arbre sintètic; inspectors PHP i
  lector de rutes substituïts explícitament per dobles de procés. Inclou
  inventari vell, estat desconegut, omissions, promoció indeguda, guards,
  hashes de sortida, SHA equivocat i fonts modificades.
- `node web/tests/pay_domain_release_safety_test.cjs`: **31/31 PASS** amb
  fixtures sintètiques i dobles d'inspector; no executa l'aplicació PHP.
- `node web/tests/web_full_release_route_plan_test.cjs`: **PASS estàtic**
  amb els fitxers canònics necessaris descarregats del SHA revisat.
- `node web/tests/web_remaining_unresolved_routes_test.cjs`: **PASS estàtic**.
- `node web/tests/web_release_route_coverage_test.cjs`: **PASS amb fixture**.
- Sintaxi Node dels scripts modificats i `git diff --check`: **PASS**.

L'entorn no disposa de PHP CLI ni d'un checkout íntegre per executar els
inspectors reals. **No s'ha generat un paquet de codi real per a FTP**: les
sortides de prova són sintètiques, es retiren en acabar i no són lliurables
de desplegament. El resultat no acredita PHP, MySQL, Apache, Redsys, SMTP,
AEAT o validació al hosting. Aquestes comprovacions d'entorn es faran
després de preparar i pujar la versió corresponent a DEV.

**Estat:** correcció implementada i provada localment en l'abast indicat;
pendent d'integrar a main i de construir el paquet real amb PHP disponible.
Cap desplegament executat.
