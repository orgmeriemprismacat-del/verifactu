# DEC-INTRA-GESTIO-PRE-PROD-2026-12-25-01 — Connexió històrica GESTIÓ a PRE i PROD

**Acord exprés (25/12/2026, Meriem):** revisar les connexions GESTIÓ PRE/PROD, corregir pendents de codi i integrar main, mode transitori i cap flag.

## Fonts i regla de propietat

- [Catàleg d'entorns confirmat 10/10](../../documentacio/05-bases-de-dades/CATALEG-DEV-TEST-PRE-2026-10-10.md) i [separació acordada 11/10](../../documentacio/05-bases-de-dades/PROPOSTA-SEPARACIO-WEB-GESTIO-SIF-2026-10-11.md): `gestio.factures` roman font històrica PROD, `gestio_dev` és germana separada de `web_dev`; PAY PROD és BD `factures`, no la taula `gestio.factures`. WEB PROD transitori encara usa `gestio` amb el seu compte; la futura WEB `web` és un cutover separat i no es toca.
- PRE: s'ha verificat el contracte de paritat que indica `web_pre`, `intra_pre`, `sif_pre`, però **no acredita físicament un esquema GESTIÓ PRE**. No es dona per existent `gestio_pre`. El selector privat explícit ha de correspondre a un esquema GESTIÓ específic de PRE (nom `gestio_*pre*` amb segment `pre` i sense segments DEV/TEST/PROD). No s'admet reutilitzar DEV, PROD, ni WEB, INTRA o SIF. Si el nom aprovat no encaixa, revisió expressa abans de connectar.
- SUPERADA PARCIALMENT la limitació de codi PRE/PROD de [DEC-INTRA-CONNECTIONS-VENDOR-2026-12-25-01](./DEC-INTRA-CONNECTIONS-VENDOR-2026-12-25-01.md): la resolució queda implementada; PRE físic i credencials, permisos, pins i HTTP continuen pendents de verificació. El lector continua tancat si manca informació o aprovació.

## Implementació

1. `IntranetIdentityEnvironment` resol `SIF_LEGACY_HISTORY_DB` sota les mateixes aprovacions d'identitat PRE/PROD. PROD exactament `gestio`; PRE selector privat `SIF_LEGACY_HISTORY_DB_PRE_DATABASE` i DSN coincident, sense default. No es requereix configurar el lector històric per entrar a Inici ni fer consultes WEB/INTRA.
2. Compte i password històrics independents de WEB/INTRA/SIF i de perfils WEB legacy/GESTIÓ admin quan consten en el procés. Es manté la precedència atòmica de tot el grup (DSN, USER, PASSWORD i selector PRE). Validació de charset/host/port; diagnòstic constant sense valors ni SQL personal.
3. `ConnexioGestio` valida `SELECT DATABASE()` abans de lliurar connexió, imposa sessió de només lectura, tanca si falla. Es conserven la restricció de consultes SELECT preparades i el requisit de permisos MySQL SELECT-only (la sessió no substitueix els grants). Aplica també DEV/TEST, sense canviar-ne noms.
4. Consumidors UC001 (cercadors, llistat, detall/resum) i FAC001 TPV ja usen ConnexioGestio; corregida la lectura `factures.factura_relacionada` de `SifLegacyInvoiceMutationGuard`, que abans obria WEB. `inscripcions.FACTURA_RELACIONADA` continua a WEB. No canvien permisos, política de relacions, fiscalitat, mutacions ni talles. TPV complet via PAY inspecció es manté DEV-only pel seu gate existent; no ampliar-lo ni activar-lo en aquesta PR.
5. Preflight de pàgina UC001 inclou les dependències del nou lector; prova històrica apunta al codi canònic sota app i valida segregació. `ConnexioGestio.php` inclòs al hash d'identitat perquè les revisions de la frontera també hi quedin lligades.

Alternatives descartades: fallback automàtic a WEB o a PROD en PRE, usar compte escriptor, crear o poblar bases, canviar el cutover WEB, aprovar pins, activar flags o ampliar inspecció SIF TPV.

## Configuració privada (Intranet; no és configuració executada)

**PRE:** confirmar servidor i esquema històric genuïnament PRE; si es diu `gestio_pre` i s'ha verificat:

```ini
SIF_LEGACY_HISTORY_DB_PRE_DATABASE="gestio_pre"
SIF_LEGACY_HISTORY_DB_DSN="mysql:host=<host-gestio-pre>;dbname=gestio_pre;charset=utf8mb4"
SIF_LEGACY_HISTORY_DB_USER="<lector-gestio-pre>"
SIF_LEGACY_HISTORY_DB_PASSWORD="<secret-pre>"
```

**PROD:**

```ini
SIF_LEGACY_HISTORY_DB_DSN="mysql:host=<host-gestio-prod>;dbname=gestio;charset=utf8mb4"
SIF_LEGACY_HISTORY_DB_USER="<lector-gestio-prod>"
SIF_LEGACY_HISTORY_DB_PASSWORD="<secret-prod>"
```

Grup complet del mateix origen (procés o INI privat), no duplicar claus; `SIF_LEGACY_HISTORY_DB_PRE_DATABASE` és un selector de BD, **no un flag**. Si no consta un esquema PRE revisat, deixar el grup sense habilitar i no crear ni importar res per aquesta PR. No tocar `SIF_INTRANET_PREPARED_IDENTITY_ENABLED` ni altres flags. Pin candidat `SIF_INTRANET_APPROVED_IDENTITY_CONNECTIONS_SHA256=809a47595e66e53accdd45f1a7b78c81a137a03cd7fcb7f3ed7b3e1d74c98b53`, **no aprovat ni aplicat**; no copiar-lo automàticament ni modificar altres pins. Després de transferir els fitxers, contrastar hash i revisió abans de qualsevol aprovació.

[SQL diagnòstic SELECT-only](../../gestio/database/diagnostics/2026_12_25_history_pre_prod_readonly.sql) per phpMyAdmin: comprovar base seleccionada, la taula `factures` i 11 columnes necessàries. Confirmar els permisos efectius del compte SELECT sobre factures (cap DML/DDL); no executar grants ni migracions en aquesta tasca. Cap SQL de migració nou.

## Estat i evidències

61 comprovacions PRE/PROD offline (configuració, gates, separació comptes, connexió fixture amb esquema real i sessió lectura, grup atòmic), 112 comprovacions de relacions UC007, 8 llistat històric, 8 pins, 33 runtime privat, 281 claus inventariades, 14 regressions connexions/vendor. PHP WASM 8.5; sense MySQL/HTTP/FTP real ni CI remota. L'entorn de producció/QA no es certifica. No flags canviats, cap migració, credencial, servidor, dada ni emissió tocats.
