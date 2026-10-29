# UC-011 — Frontera privada de les fonts i de la sortida per lots (29/10/2026)

**Estat:** correcció tècnica de seguretat a la candidata #870, no decisió fiscal nova.
**Comparació:** `main@bb95be488c51ab96be01252af434f083fad696b6`,
`#870@7563c3b4605cc8a6db2c9bed32eb896e47ba635f`.
La PR #1410 conserva els DDL, l'execució i el ledger de migracions.

## Defecte reproduït

`rebuild-uc011-student-economic-history.php` comprova la ruta
`realpath()` del CSV i del manifest. Un symlink situat en una altra ruta
que apunta a un CSV privat perd la traça d'on s'ha exposat: el validador
accepta la destinació com a privada encara que la ruta d'entrada pugui
estar dins un DocumentRoot. El control original no comprovava
`is_link()` ni el camí de pares de la ruta rebuda.

`privateDirectory()` executava `mkdir()` abans de verificar que el
directori està fora del checkout i del DocumentRoot. Per tant un flag
`--write-private` erroni podia crear una carpeta en aquest arbre i
només després retornar error.

**Reproducció local:** PHP 8.4, fixture temporal amb CSV privat i
enllaç simbòlic directe: les comprovacions antigues amb `realpath`,
`is_file` i `is_readable` donen admès, i `is_link(input)` és cert.
Aquesta és una reproducció del predicat de validació, no una
execució de l'importador ni una escriptura fiscal.

## Correcció publicada

La mateixa classe `Uc011HistoricalStudentEconomyBatchRunner` ara:
- valida la ruta literal **abans** de resoldre-la: només absoluta,
  sense components buits, `.` o `..`, fora de checkout/DocumentRoot;
- rebutja qualsevol component de ruta que sigui un enllaç simbòlic,
  inclosos els directoris pare;
- comprova `realpath` a les fonts i revalida el destí després del
  `mkdir`, però **no executa el mkdir** si el predicat previ falla;
- conserva el contracte privat de sortida i no llegeix noms/DNI fora
  dels fitxers d'entrada previstos.

Això segueix la frontera de privadesa ja existent als CLI de preview i
trial de la UC-011 i no requereix una segona eina de migració.

## Regressions

`sif/tests/run-uc011-student-economic-batch-no-db.php` incorpora
escenaris de symlink directe del CSV, symlink en una carpeta pare,
symlink a carpeta de sortida, `../` i comprovació explícita que
una sortida prohibida no ha creat cap directori en el checkout.

Fixtures amb informació sintètica, sense BD; no requereixen credencials
ni connexió de facturació.

## Verificació local acotada d'aquest lot

**Executat en PHP 8.4.24:** fitxer temporal de prova amb una còpia exacta
dels quatre mètodes privats nous/modificats (font sintètica i arrel temporal,
sense accés a dades reals). `php -l`: PASS; **8/8 comprovacions PASS**:

- CSV normal privat acceptat; symlink directe rebutjat;
- symlink a directori pare d'un CSV rebutjat;
- creació segura fora del checkout permesa;
- ruta de sortida relativa i amb `../` rebutjades;
- directori pare symlink rebutjat sense crear cap subdirectori;
- destí dins del checkout rebutjat sense executar `mkdir`.

**Abast del resultat:** són els predicats de camí executats aïlladament;
no s'ha executat el fitxer complet `rebuild-uc011-student-economic-history.php`,
ni les 16 regressions del runner del repositori sobre el HEAD, ni MySQL8.
No atribuir `16/16 PASS` a cap prova encara pendent.

**Estat:** implementació i regressions versionades. La prova PHP
integral sobre el checkout publicat, MySQL8, concurrència en
filesystem de producció i E2E continuen pendents; cap afirmació de
PASS no executat. No s'ha creat cap factura, CHARGE, DDL ni AEAT.

**NO-GO:** cap importació fiscal, backfill real, desplegament, activació
o merge.
