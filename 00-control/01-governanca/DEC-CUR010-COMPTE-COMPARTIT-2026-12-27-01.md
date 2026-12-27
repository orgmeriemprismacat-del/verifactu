# DEC-CUR010-COMPTE-COMPARTIT-2026-12-27-01 — Connexions existents amb compte compartit DEV

**ACORDADA expressament per Meriem el 27/12/2026:** «no puc tenir comptes dedicats. es el mateix access per tots» i «adapta CUR-010 perquè reutilitzi les connexions centralitzades existents sense exigir comptes dedicats ni duplicar credencials. integra-ho amb el main, mantenint el mode transitori, sense activar cap flag i sense simulacions.»

## Decisió i abast

**SUPERADA PARCIALMENT PER aquesta decisió** [DEC-CUR010-CONNEXIO-CENTRAL-2026-12-27-01](DEC-CUR010-CONNEXIO-CENTRAL-2026-12-27-01.md), exclusivament la provisió i comparació d'identitats dedicades CUR010. Comvive no permet a la responsable provisionar comptes separats. Reutilitzar els comptes existents del mateix entorn DEV: els controls de negoci del propietari CUR010 i l'aïllament de sessions es mantenen, però **no equivalen a aïllament de privilegis MySQL**. No s'autoritzen GRANT ni nous escriptors genèrics, ni canvis en UC006, FAC044, Moodle o PRE/PROD. Les autoritzacions dels propietaris invocats segueixen vigents; la qualificació transversal d'aquests fluxos continua pendent.

- SIF: bundle `SIF_DB_DSN/USER/PASSWORD` del fitxer privat existent de PAY-DEV, resolt al root PAY configurat; no copiar al runtime INTRA ni exportar variables PAY al procés. Es llegeix INI RAW, exigeix fitxer únic, canònic, privat i entorn development, cap fallback a credencials CUR010. No s'executa el loader PAY (que canviaria flags i política SMTP). Només es reté el bundle DB. Topologia plana o imbricada no ambigua; no s'admet un selector de fitxer PAY arbitrari heretat de l'entorn INTRA.
- WEB: bundle INTRA existent `SIF_LEGACY_DB_DSN/USER/PASSWORD`, sota el propietari de mutació CUR010 expressament autoritzat. Els connectors de consulta i les seves restriccions SQL no es modifiquen. Si el compte físic no té els permisos necessaris, l'escriptura no es podrà executar; no hi ha promoció automàtica de grants.
- Dues connexions PDO independents, no persistents, esquemes `sif_dev` i `web_dev`, comprovació real de DATABASE(), timezone, errors, transaccions, sessió i compte congelats en el lease. Coincidència de compte admesa; mateixa sessió física denegada. La lògica d'admissió, propietaris natius, HMAC, ACL i CSRF no canvia. No hi ha simulació ni fallback al mutador històric.
- Alternatives descartades: duplicar secrets PAY a INTRA, carregar el runtime PAY sencer, deduir el DSN de SIF a partir del de WEB, reactivar el mutador històric o treure el fence.

## Configuració DEV

Si ja existeix el bundle WEB a INTRA i el bundle SIF al runtime PAY, només cal conservar el root co-localitzat:

```ini
INTRA_COURSE_STATUS_SIF_ROOT="/furanet/sites/pay-dev.prisma.cat/web/htdocs"
```

Ruta física confirmada del host PAY en [ENVIRONMENTS.md](../../sif/config/ENVIRONMENTS.md); accés de PHP INTRA a aquest arbre i al runtime privat PAY **no verificat**. Si open_basedir o permisos del hosting ho impedeixen, no copiar secrets, ni afluixar el documentroot, ni inventar un DSN: caldrà un port privat autenticat de PAY. Els cinc valors CUR010 dedicats i pin antic són obsolets; l'allowlist els conserva per compatibilitat de lectura, però el propietari no els consumeix. Mantenir el flag d'execució i tots els prerequisits de fence, AEAT/QR i altres propietaris en els seus valors actuals. No introduir flags nous ni activar els existents.

## Evidència/estat

DOCUMENTAT i IMPLEMENTAT: aquesta PR, plantilla, contracte de lease i inventari. PROVAT: lint PHP WASM i tres suites offline (bridge real amb fitxers sintètics, allowlist, lease amb fixtures PDO). Compartició de compte/password admesa, sessions separades, rebuig de deriva de compte, arrel pública, DSN incorrecte, PAY no DEV, fitxer absent/ambigu, duplicat i override parcial; no s'importen secrets ni flags PAY. Mantingut el loader comú sense modificacions. VERIFICAT / DESPLEGAT: NO. MySQL8, grants, permisos fitxers, HTTP, migració, propietaris UC006/FAC044, Moodle i SMTP reals no acreditats. No canvis de flags, DDL, triggers, fiscalitat o dades. No GO operatiu derivat només del merge.
