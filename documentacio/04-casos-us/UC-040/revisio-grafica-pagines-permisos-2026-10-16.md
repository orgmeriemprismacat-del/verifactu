# UC-040 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-040.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-040-backup-restauracio.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `DISSENY_PARCIAL`. Lectura estàtica parcial, 1 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

Preparar còpia consistent i inventari, restaurar en entorn aïllat i reconciliar integritat i efectes externs són requisits; BackupRestoreEvidenceRepository consulta/qualifica evidència, no executa backup/restore.

Hi ha 1 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [BackupRestoreEvidenceRepository::findByUuid()](../../../sif/src/Repository/BackupRestoreEvidenceRepository.php#L9). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `SUPORT_PHP_I_LIMITS_FINAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `SUPORT_PHP_I_LIMITS_FINAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `SUPORT_PHP_I_LIMITS_FINAL`.

## 3. Pàgines i permisos per frontera

### sif/public/sif/versions/actions.php

[Codi local](../../../sif/public/sif/versions/actions.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** Panell amb sessió pròpia i llançament autenticat; el servei aplica els rols de lectura/gestió.

**Sessió/CSRF:** actions.php comprova POST i X-CSRF-Token contra sessió; index.php gestiona el llançament.

**Abast/autorització:** No atribuir el TTL de VersionPanelSession a IncidentPanelSession. Comprovar rol per acció al servei.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [23](../../../sif/public/sif/versions/actions.php#L23) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [37](../../../sif/public/sif/versions/actions.php#L37) | `$actor = $session->actor();` |
| [38](../../../sif/public/sif/versions/actions.php#L38) | `$session->assertCsrf((string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));` |

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [BackupRestoreEvidenceRepository](../../../sif/src/Repository/BackupRestoreEvidenceRepository.php#L7) | [findByUuid](../../../sif/src/Repository/BackupRestoreEvidenceRepository.php#L9), [auditSummary](../../../sif/src/Repository/BackupRestoreEvidenceRepository.php#L23), [isAcceptable](../../../sif/src/Repository/BackupRestoreEvidenceRepository.php#L55) | `50bcc68527fb7a1482ae0361274442b88097e33e951b0e27b60c48ed7fae4163` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
