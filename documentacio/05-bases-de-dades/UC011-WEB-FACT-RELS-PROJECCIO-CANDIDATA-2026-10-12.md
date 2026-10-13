> **CONTROL DE VIGÈNCIA (14/10/2026) — estat de migració inicial `WEB.fact_rels` SUPERAT PER [Matriu canònica P1 WEB–PAY–SIF](../../00-control/05-qualitat-i-cobertura/matriu-canonica-p1-web-pay-sif-2026-10-14.md).** La responsable confirma migració feta de la taula WEB. Aquesta fitxa només descriu la **candidata de projecció read-only**: no acredita writer/reconciliació de les files existents, permisos individuals ni acceptació d'entorn. Conservar-la com a antecedent UC-011.

# WEB ⇄ SIF: projecció del grup de factura històrica, sense mutacions

**Data:** 12/10/2026 · UC-011 · Issue #561 · Branca sobre main.

## Implementat

- `sif/src/Service/WebSifInvoiceBridgePlanner.php`: genera únicament candidats `(FACTURA_RELACIONADA, SIF_UUID_FACTURA, TIPUS_DOCUMENT, IDEMPOTENCY_KEY)` a partir de document SIF confirmat, `fact_rels.SOURCE_TYPE=INSCRIPCIO/SOURCE_ID` i inscripcions WEB verificades. Mai concedeix dret de descarregar PDF ni efectuar pagament.
- `WebSifInvoiceBridgeReadService.php`: consulta SELECT a `sif_dev.factura`, `sif_dev.fact_rels` i `web_dev.inscripcions`. Exigeix un document històric únic `HISTORICAL/NO_VERIFACTU`, `SOURCE_CHANNEL=MIGRACIO`, procedència `HISTORIC_WEB_FACTURES` única, fonts per matrícula explícites i un sol àmbit `ANY/ENTITAT` per grup. No dedueix l'atribució de cada matrícula a partir del grup.
- `sif/scripts/preview-web-sif-invoice-projection-uc011.php`: CLI-only i només DEV, exigeix un UUID explícit i `WEB_BRIDGE_DEV_DSN` amb `dbname=web_dev`, usuari i contrasenya en entorn privat. El destí SIF ha de ser literalment `sif_dev`. No exposa DNI, noms, emails, imports, documents ni secrets.
- Tests purs `sif/tests/Unit/WebSifInvoiceBridgePlannerTest.php` i runner `sif/tests/run-web-sif-bridge-no-db.php`. Els tests del servidor es faran després del FTP, segons acord.

## Decisions conservadores

1. La candidatura **sempre** té `status=REVIEW_REQUIRED` i `ready_for_write=false`. No hi ha cap INSERT, UPDATE, DELETE, reemissió, creació de charge, callback Redsys ni enviament AEAT.
2. Un grup WEB amb membres de diferents anys acadèmics/entitats, grup absent, factura sense `INSCRIPCIO/SOURCE_ID` fiscal real, grup SIF contradient WEB o document fiscal no històric exigeix **revisió**.
3. `INVOICE` correspon a `F1/F2`, `RECTIFICATIVA` a `R1..R5` al SIF. El signe econòmic i si hi ha devolució es consulten al llibre fiscal/econòmic SIF; la projecció no els inventa.
4. La clau idempotent utilitza SHA-256 de grup + UUID + tipus, però és només una proposta estable, **no** equival a prova de propietat de la factura.
5. Dos SELECT fets sobre servidors o connexions independents **no** formen una instantània atòmica de WEB i SIF. Cal revalidar fonts, àmbit, factura i idempotència al futur writer transaccional abans de `VERIFIED`.
6. Una factura d'una de diverses persones d'un mateix grup no autoritza mostrar-la a totes les altres: les consultes individuals han de verificar `sif.fact_rels.SOURCE_ID` i permisos d'actor via API SIF.

## Següent fase, després d'integrar i pujar per FTP

- Executar sintaxi PHP i tests purs; comprovar `DATABASE()`, permisos SELECT-only, versions de l'esquema i indexació.
- Executar el preview d'1 UUID sintètic/revisat i després petits lots privats. Revisar els motius `REVIEW_REQUIRED`, anys/entitats duplicats, documents rectificatius i factura abans de cobrar.
- Desenvolupar i autoritzar el writer amb auditoria immutable, reconciliació SIF, restriccions d'unicitat/idempotència, locks i comprovació de payload abans d'activar-lo. Encara no s'ha incorporat un writer per evitar crear enllaços fiscals incorrectes.
- Cap GO PRE/PROD ni importació de factures històriques per haver fusionat aquest codi.

**Estat: implementació read-only preparat; SQL/FTP/MySQL/browser no executats.**
