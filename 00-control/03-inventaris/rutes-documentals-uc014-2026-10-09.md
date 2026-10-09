# Revisió de dependències documentals del workflow UC-014 — 2026-10-09

**Objectiu:** evitar que el reanomenament ja efectuat de la documentació històrica impedeixi activar els controls d'UC-014 quan canvien els seus fitxers. **No és una certificació de les GitHub Actions.**

## Rutes verificades a `main`

Els fitxers `documentacio-pendent-validacio/06-fitxes-funcionals/uc-014.md` i diversos `documentacio-pendent-validacio/07-uml-integrat/uc-014-*` són presents. La nova `documentacio/` encara no té cap fitxa d'UC-014 validada en el tall.

## Canvi acotat

Al workflow `.github/workflows/uc014-sif-checks.yml`, tant a `pull_request.paths` com a `push.paths`:

- Conservar els dos patrons antics sota `documentacio/` per compatibilitat temporal.
- Afegir els dos patrons equivalents a `documentacio-pendent-validacio/` (rutes històriques reals).
- Afegir `documentacio/04-casos-us/UC-014/**` i `documentacio/05-proves-i-evidencies/UC-014/**` per contemplar la futura documentació vigent sense copiar fitxes no validades.

No es modifica cap `run`, job, versió PHP, fitxer de `sif/`, fitxa funcional ni còpia de `original/`.

## Validació

La substitució ha passat les comprovacions estructurals següents sobre el contingut del workflow:

- Hi havia dues aparicions de cada patró antic (push i PR), que s'han conservat.
- Els patrons històrics i futurs nous tenen exactament dues aparicions cadascun.
- El canvi afecta exclusivament llistes `paths` en els dos triggers.

**Pendents:** execució i resultat real del workflow a GitHub; escaneig complet de totes les referències documentals i scripts. Les Actions es consideren no fiables fins a tenir evidència d'una execució del commit concret. Una coincidència del filtre només indica que el workflow podria disparar-se.

## Concurrència

El PR #227 d'UC-014 té múltiples canvis funcionals, però al tall consultat no modificava `.github/workflows/uc014-sif-checks.yml`. Altres PR (UC-009, UC-006, UC-010 i UC-015) **sí** modifiquen els seus workflows respectius; per això no s'han tocat en aquest lot. Cal resoldre aquelles dependències junt amb la integració dels seus PR, no sobrescriure-les a cegues.

Aquesta és una correcció documental/CI aïllada. No es desplega res ni s'afirma estat de producció.
