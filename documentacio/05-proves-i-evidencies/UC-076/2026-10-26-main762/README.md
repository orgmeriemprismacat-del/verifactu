# UC076 — candidata sobre main762

**77/77 runners PASS, 111 lints PASS, inspector950 PHP PASS.** Comprovador
canònic: **190 vinculacions històriques i1.916 fonts de release PASS**.
Main `76261957de7c39f780273b360e017fcf69965779`; codi GitHub
`797c24c821554e26ced49af74ef62ee190a942b5`, arbre
`3a2117793203962e5cc0707fccbe7bbea8d9ce03`, idèntic al checkout net local
`8fb8f0db81b36eb88bb0a3ec6d0268560951f698`. Commit/API i commit local difereixen
en metadades, no en fitxers. Els commits posteriors són documentació/evidència.

[Ordres i resultats](results.json) · [Sintaxi](lint.json) ·
[Inspector](sif-inspector.json) · [Comprovador canònic](uc009-provenance.log) ·
[Omissió de manifest reproduïda](main-manifest-omission.json) ·
[Fronteres](final-boundaries.json) · [Runner executat](executed-runner.py.txt).

- Els 68 runners del tall anterior es tornen a executar al nou arbre: backend
  UC074/075/076, selecció/identitat/recuperació, comuna, HTTP/HMAC loopback,
  Chromium amb HTTP sintètic i regressions AEAT. Cap PASS transferit per inferència.
- Identitat preparada:79 comprovacions PASS; PHP/connectors/bootstrap/contextos
  reals i només driver mysqli simulat. Regressions compartides16/38/85/11/14 PASS.
- Nou main: cua UC077 SQLite15, procedència/negatius16, CLI14, tipus AEAT31 PASS.
  SQLite/PDO o filesystem sintètics; cap qualificació MySQL/AEAT.
- Closure de fonts UC044: CLI10/gates4/relacions13/mantenidor43/política11 PASS,
  amb PDO/transport sintètics. El lot només afegeix les set entrades PAY que
  faltaven; no toca la implementació canònica ni qualifica tot UC044.
- Comprovador i loader UC009/UC077 exactes de main, executats amb el mode
  canònic `--uc077-candidate`. Es mantenen tots els guards, 190 binds, paths,
  hashes de release i estat PROPOSED_PENDING_REVIEW. No hi ha aprovació operativa.
- Tres contractes UI estàtics i defaults UC074 OFF/llistes buides PASS.

Builder local canònic: **2.724 fitxers seleccionats**, readyToActivate=false,
containsSecrets=false, cap dependència absent; paquet no publicat. PHP8.4.27,
Node24.19 i Chromium segons el JSON. Docker network none/repo readonly per a
PHP/SQLite; HTTP comunes amb el wrapper de fixtures loopback descrit als talls
anteriors. Secrets/identitat/upstream de proves són sintètics.

L'API ha retornat els 170 blobs exactes del delta main; l'arbre reconstruït
s'ha comparat amb main762 i el resultat és zero fitxers. Original/codi-drive,
BD i configuració SIF són idèntics al main revisat. Els logs històrics crus
conserven espais finals originals; no es reescriu l'evidència per netejar-los.

[Fonts, recorregut, regla i pendents](../../../04-casos-us/UC-076/11-reconciliacio-main-762-2026-10-26.md).
CI s'observa separadament després de la publicació; cap PASS remot atribuït.
NO EXECUTAT / AJORNAT: global#1309, MySQL real/concurrència/durabilitat,
login/RBAC/hosting, HMAC/TLS entre servidors, AEAT/PDF/QR/SMTP i E2E d'entorn.
Activació/pins/credencials/orígens/causes/rols/política i validació fiscal pendents.
Sense merge, deploy, FTP, migracions o activacions efectives. UC076 en candidata,
no integrada a main ni declarada operativament acabada.

CI observat a `46068cc62677eaabec96e32fcf9a9a37c6c4b7d0`: **39 workflows FAILURE**. Set jobs inspeccionats UC009/UC044/UC077/UC054/SIF amb `steps=[]`; mostra de log404/BlobNotFound. Causa no exposada i cap error de codi executat acreditat; els77 PASS locals són evidència separada. [IDs i observació](ci-observation.json). No es fa rerun manual del gate ajornat. [22 fitxers crítics publicats verificats](published-files.json).
