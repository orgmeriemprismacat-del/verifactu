# UC071 — publicació nativa de la preparació signada

Data: 31/12/2026. Abast: AL-011 (execució); AL-010 (previsualització) sense canvi funcional.

## Observació i límits

- Meriem ha confirmat que `intranet/private/course-change-runtime.php` no és a DEV. A `main` també retorna 404 en el tall revisat (`8fdf0226000190041a965c2fc73e4c2f9d38520d`).
- No confondre confirmació de la intenció i execució. El preflight WEB/INTRA ja havia permès la revisió impagada a DEV, però no s'ha verificat un canvi complet. Les inscripcions amb diners no conciliats continuen en revisió.
- El runtime de l'operació exigeix fences reals i acreditació independent (pagaments, callbacks tardans, escriptors manuals/bancaris i destinació/IDPAG). La seva absència és un bloqueig operatiu; no s'incorpora un proveïdor buit ni evidència fictícia.
- També mancava a main el transport `sif/private/config/course-change-preparation-publisher.php` requerit pel procés `prepare-pending` existent.

## Implementat

- El procés existent pot carregar el nou publicador privat natiu per a un desplegament compartit que ja disposi d'accés al codi i al magatzem privat INTRA. Es reutilitza `TransitionalCourseChangeNativeAdapters`, sense un nou endpoint, usuari de BD, flag o execució shell.
- El publicador verifica el paquet amb la clau pública de preparació de SIF i delega a la classe INTRA, que verifica de nou amb la clau pública INTRA existent; confirma el digest del paquet realment publicat. La classe INTRA concentra la mateixa validació d'intake per al transport natiu i el CLI existent. Cap clau privada ni artefacte real d'alumne a Git.
- L'accés al magatzem privat manté la verificació canònica, permisos, lock estable, revocació, immutabilitat i persistència originals. Si els desplegaments estan aïllats, no es prova ni es força accés a l'altre compte. En aquest cas cal el transport del propietari corresponent.
- No s'ha modificat el shell, HTML V9, càlcul, pagaments, ni els propietaris de WEB/INTRA/PAY/SIF/Moodle.

## Proves i següent pas

- PASS: `node sif/tests/course-change-preparation-publisher-no-db.cjs` (contracte estàtic, sense BD).
- Afegida regressió PHP aïllada amb clau de prova efímera i magatzem temporal: signatura incorrecta, clau INTRA no coincident, actor diferent, event prohibit, idempotència i immutabilitat. No executada en l'entorn de treball (PHP CLI absent).
- **DEV NV:** publicar paquet real verificat amb el propietari de les evidències, confirmar ACK i seguir la mateixa sol·licitud. Falta el proveïdor local d'execució i els productors independents efectius, inclòs el canal de recuperació SIF. No demanar que l'operadora executi Bash; cal automatització al servei propietari.
- No GO per execució completa. Mode transitori, flags i controls fiscals sense canvi. Cap migració/desplegament real executat en aquesta intervenció.
