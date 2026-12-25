# DEV · tall CURS i fence transversal (25/12/2026)

[Decisió](../../00-control/01-governanca/DEC-SIF-DEV-TRES-FLAGS-2026-12-25-01.md) · base 971e982709fcb3472ca4a1bda08c83d785626348.

## Què es corregeix

- La petició de fence PAY depèn del tercer flag, no del master de factura manual. Qualificació lògica: els tres bits a 1 i AEAT/QR exactament 0. La porta específica de manual continua independent i OFF. Entrada parcial rebutjada, en lloc de fer fallback al projector sense lease.
- WEB i INTRA: tripwire comú també a DEV, perfil exacte de grants sobre web_dev, credencials per perfil, separació d'allocator i comprovació del lector compartit. PAY: readers i projectors UC002/UC023, UC047, Redsys, reclamacions, UC019 i shared projection validen els comptes; perfil shared limitat a PAGAMENT. No es dona DML a lectors.
- Mirall privat checkout PAY: wrappers i guards, bloqueig de legacy REGAL i TALLER sense crear una ordre nova, hashes del manifest actualitzats. GRUP legacy continua review-only.
- Preflight Redsys CURS admet DEV, auditor grants admet web_dev/intra_dev, plantilles SQL comentades i claus privades INTRA admeses. Cap valor ON afegit a cap runtime real.

## Seqüència (no executar només per haver fusionat codi)

1. Mantenir tots tres a 0 mentre es desplega el codi coordinat en WEB, PAY i INTRA. Validar hosts, HMAC, esquemes, migracions PREPARE/ACK, identitat i grants de cada compte; els lectors PAY són SELECT, WEB/INTRA compartits només el perfil LEGACY_SHARED. Els escriptors que no tenen propietari dedicat no queden autoritzats pel tripwire.
2. En finestra controlada, aturar noves ordres legacy i verificar el tall del checkout i el callback amb el banc; inventari d'ordres, TPV, callbacks, cues i incidències. En fase DRAIN el tall CURS pot ser 1 però DRAIN i fence han de continuar 0. No retirar el callback legacy abans de la conciliació. Si inventari buit, cal evidència real d'inventari buit.
3. Provar grants de cada compte amb `php sif/scripts/audit-transitional-db-grants.php web <perfil>` / `intranet reader`, credencial privada AUDIT_DB_* i SIF_ENV=development. Consultar `sif/database/permissions/transitional-dedicated-web-writers.sql.example` i `transitional-pre-prod.sql.example` (també DEV). No executar com un script. Fer proves negatives amb connexions distintes, triggers, procediments, sessions raw i workers, i validar el propietari de lease privat; cap atestació per flag sol.
4. Quan l'evidència sigui positiva, configurar coordinadament a cadascun dels tres runtime-secrets (WEB, PAY, INTRA):
```ini
SIF_REDSYS_COURSE_CUTOVER_ENABLED="1"
SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED="1"
SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV="1"
SIF_AEAT_ENABLED="0"
SIF_FISCAL_QR_ENABLED="0"
```
   No posar DRAIN=1 per fer proves si encara hi ha ordres legacy. No activar el flag manual si només es prova la frontera. Rols, productors especialistes i gates de negoci es mantenen.

## Credencials

INTRA: `SIF_TRANSITIONAL_<PERFIL>_DEV_USER/PASSWORD` per CERTIFICATE, EQUAL_CHANGE, INTRA_ALLOCATOR i USOC_CHANGE. WEB i PAY checkout privat: ENROLLMENT, ENROLLMENT_JOURNAL, GIFT_RESERVATION, GIFT_REDEMPTION, SENSITIVE_ENROLLMENT i WEB_ALLOCATOR segons ús. No compartir comptes ni contrasenyes. PAY conserva els comptes UC002, UC047, UC019, UC116, UC020b i els perfils SIF_CLAIM_WEB_WRITER_*, SIF_REDSYS_WEB_WRITER_*, SIF_TRANSITIONAL_WEB_WRITER_* independents. Comprovar els grants efectius de cadascun, no copiar secrets entre hosts.

## Límits i evidència

Sis proves PHP WASM locals: matriu 8 combinacions, tripwire, 42 perfils, shared lease, cross-channel lease, allowlist 280 claus. Proves de mirall i hashes per Node. No MySQL8/FTP/Redsys/HTTP reals ni grants aplicats. No es declara complet l'inventari d'escriptors raw ni operatius els propietaris especialistes de CUR010/FAC044 i tots els fluxos legacy no econòmics; cal acreditar-los i migrar els exclosos sense ampliar privilegis. NO-GO operatiu fins a inspecció física i proves creuades.
