# UC-001 · Registre de reconciliació i portes de lliurament — 2026-10-09

**Baseline d'inspecció:** `main@3951b6a0d2e4513b7b65e92f855929c87371e8f8`.
**Branca:** `audit/uc-001-canonical-reconcile-2026-10-09`.
**Font canònica en elaboració:** `documentacio/04-casos-us/UC-001/`.
**Classificació:** AUDITORIA DOCUMENTAL ACTUALITZADA / CORE IMPLEMENTAT / TESTS DEL HEAD NO EXECUTATS / PROD NO VERIFICADA / NO-GO DE PRODUCCIÓ.

## Decisions

- `original/` immutable: cap fitxer alterat.
- `codi-drive/` resta contrast/procedència, no és prova de producció i no es promociona indiscriminadament.
- `sif/` es manté al lloc. No duplicar serveis, repositoris ni scripts.
- `web/`, `intranet/`, `intranet-alumne/` i `intranet-tutor/`: no copiar candidats fins diff semàntic, dependències, proves i contractes d'UC compartides.
- `documentacio-pendent-validacio/` és història, no sobreescriure ni interpretar com a estat actual.
- `documentacio/04-casos-us/UC-001/` centralitza fitxa, inventari, matriu de traçabilitat, UML i evidències amb les limitacions expressades.

## PR ja contrastades

| PR | Estat de GitHub verificat | Decisió |
| --- | --- | --- |
| #145, #178 | merged | Nucli i invariants ja integrats; no tornar a implementar |
| #207 (F-112) | merged | Mapper AEAT únic |
| #225 (F-114) | merged | Guard de cobertura parcial quan hi ha `uuid_operation` |
| #226 (F-115) | merged | Gate de cutover; activació real NO VERIFICADA |
| #228 (F-116) | merged | Eina read-only; execució E2E pendent |
| #244 (F-107) | merged | Any fiscal separat de l'acadèmic |
| #220 | closed, not merged | Supersedida per #244 |
| #229 | open, draft i divergent; compare main: ahead 319 / behind 176 | **NO MERGE**, conté molts canvis fora de l'àmbit |

## Evidències i bloquejos

- `InvoiceService::issueInvoice` i els repositoris/mappers inspeccionats a `main@3951b6a`: implementació observable en Git, no runtime de producció.
- `original/intranet/js/alumnes-factura.js` vs `codi-drive/intranet-actual/js/alumnes-factura.js`: SHA diferents, 755 vs 1266 línies; consumidors UC-005/007.
- `original/intranet/ajax/alumnes/guardarDadesFactura_Factures.php` i `anularFactura_Factures.php` difereixen de les còpies desenvolupades que afegeixen guards; encara **NO PROMOGUTS** a `intranet/`.
- GitHub Actions: run `37870888932` a main (UC-111) i `37808056050` a #229 (SIF PHP MySQL) fallen amb `steps: []`; no consta execució d'una suite UC-001 al head actual.
- Falten MySQL 8 real, concurrència/lifecycle, rutes i permisos de preproducció, manifest de deploy, evidència d'AEAT i QR/PDF, promoció segura d'UI, i acceptació formal.
- No fer servir una PR documental per autoritzar funcionalitat o desplegament.

## Propera porta per a UC-001

La PR de documentació només és integrable després de revisar que el diff afegeix únicament documentació pròpia, que els enllaços interns resolen, que els diagrames tenen sintaxi/render correcte i que no hi ha conflictes amb main. Aquest gate documental és **separat** del gate de funcionalitat SIF i PREPROD.

**Referència de detall:** `documentacio/04-casos-us/UC-001/README.md`.
