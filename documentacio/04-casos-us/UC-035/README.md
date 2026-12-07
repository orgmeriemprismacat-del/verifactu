# UC-035 · Consultar registre, cadena i estat AEAT

**Implementació completada en la candidata de la PR #1394, inclosa la dependència UC045/059 per a l'auditor temporal del recorregut.** La lectura interna i l'accés restringit tenen camins executables, consumidors, persistència, recuperació i proves identificats.

**Certificació canònica DESENVOLUPAMENT COMPLET: pendent d'integració a main, que no està autoritzada.** La [DEC-GOV-UC-DEV-2026-10-16-01](../../../00-control/01-governanca/DEC-GOV-UC-DEV-2026-10-16-01.md) exigeix codi i dependències integrats per certificar. Aquesta distinció no deixa una manca de codi amagada com a prova d'entorn, ni presenta la branca com a main.

## Documents vigents

- [Recorregut complet i auditor temporal](07-acces-auditor-i-complecio-2026-10-28.md).
- [Proves finals i límits](08-proves-complecio-2026-10-28.md).
- [Commits publicats, verificació de blobs i CI](09-publicacio-complecio-2026-10-28.md).
- [Contracte del lector v2](04-desenvolupament-canal-intern-2026-10-28.md), vigent amb les ampliacions d'accés i traça del document 07.
- [Autorització de l'encàrrec i concreció de la dependència](../../../00-control/01-governanca/EXEC-UC035-DESENVOLUPAMENT-2026-10-28-03.md).

## Funcionalitat desenvolupada

| Requisit UC035 | Implementació i límit explícit |
| --- | --- |
| Cerca | UUID, ID de registre, número exacte, període DATE_CREATED i estat AEAT individual |
| Història | Tots els registres per factura amb paginació; alta, anul·lació i subsanació separades |
| Detall | Integritat local, evidència sanejada dels bytes congelats, cues/intents i resposta AEAT |
| Cadena global | Verificació exhaustiva dins un únic snapshot per a lectura interna autoritzada; només PASS complet pot marcar full_chain_verified |
| Auditor temporal | Compte Intranet verificat, concessió de factures exactes, dates, rol propi, secret independent i revalidació a cada accés |
| Revocació/caducitat | Control al servidor, versió i locks; no depèn d'un worker ni d'ocultar botons |
| Exportació | JSON de la consulta/pàgina seleccionada, permís específic, motiu, selecció exacta i auditoria confirmada abans del lliurament |
| Historial d'accés | Concessions, lectures, exportacions i denegacions atribuïdes, consultables per la gestora |
| Errors/recuperació | Rebuig tancat, cursor caducat/alterat, versió obsoleta, duplicat, resposta perduda, fallada SQL/auditoria/commit i resposta UI tardana |
| Paquet i descoberta | Dependències canòniques al manifest PAY, pàgines/bridges/actius Intranet i inserció additiva al menú existent |

## Fronteres de lectura

Hash fiscal local, Huella AEAT, transport i acceptació individual són evidències diferents. SENT no implica ACCEPTED. Un DEAD_LETTER històric no acredita que continuï bloquejant scheduling: el nou front UC031 pot haver certificat un successor.

Els BIGINT es conserven com a cadenes decimals exactes. Les anomalies de dades no es descarten silenciosament ni es transformen en identitats vàlides. El cap global i les identitats alienes no s'exposen a una concessió parcial.

La consulta no emet, rectifica, anul·la, subsana ni reintenta. No modifica factures, registres, cobraments, cues, intents o outbox. El lector escriu els journals de seguretat/accés; la gestió de concessions escriu només les seves dues taules i l'auditoria. No envia notificacions.

## Abast de les dependències

L'increment resol la porció UC045/059 necessària per UC035. No converteix aquest grant en dret a PDF UC080 ni implementa el paquet/custòdia/exportació íntegra per període UC037/084. L'export UC035 declara SELECTED_QUERY_PAGE i les continuacions pendents.

Les dues races ja reproduïdes al JS compartit del panell UC009 continuen documentades amb el front #975; la nova UI UC035 no consumeix aquell JS. Els productors, remissió i recuperació UC031/054/077 mantenen els seus executors canònics.

## Històric conservat

[Contracte v1](00-contracte-v1-historic-2026-10-28.md) · [Contracte intern v2](00-contracte-v2-intern-historic-2026-10-28.md) · [Auditoria inicial](01-auditoria-consolidacio-2026-10-28.md) · [Proves v1](02-proves-configuracio-2026-10-28.md) · [Publicació v1](03-publicacio-i-ci-2026-10-28.md) · [Publicació v2](05-publicacio-desenvolupament-2026-10-28.md) · [Proves v2](06-proves-desenvolupament-2026-10-28.md).

Les afirmacions antigues de manca de cerca/export/global/grants tenen referències SUPERADA PARCIALMENT PER. Les proves antigues es conserven atribuïdes als seus SHA; no acrediten automàticament les fonts noves.

## Entorn posterior

Flags OFF, llistes de rols i secrets buides a l'exemple. DDL de concessions versionada però no executada. MySQL/concurrència, navegador real, comptes/menú, permisos, HTTPS/HMAC, rellotges i hosting requereixen qualificació posterior.

Es conserva l'ajornament exprés: completar compra, pujada del codi per la responsable i accés posterior. No s'ha fet merge, desplegament, FTP, migracions de BD d'aplicació, concessions reals ni activació de flags.
