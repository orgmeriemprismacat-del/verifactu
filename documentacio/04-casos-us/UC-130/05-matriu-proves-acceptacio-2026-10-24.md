# UC-130 — Matriu de proves d'acceptació (24/10/2026)

**Estat actual d'aquest document: totes NO EXECUTADES.** És criteri de verificació futura, no certificació d'implementació. Preserva GI-01..GI-13 de la fitxa 01, afegeix proves de pantalles i navegació. PR #1310 conté **28 unit tests PASS del preview pur** però això NO converteix GI-01..GI-13 en PASS.

| Cas | Operació / dada | Expectativa | Tipus |
|---|---|---|---|
| GI-01 | Crear grup administratiu amb 3 matrícules mateix curs | Grup amb ID comercial propi, preview sense mutació econòmica | HTTP+DB |
| GI-02 | Afegir membre i salt de tram en un curs | Recalcular automàticament totes les files afectades, abans intacte | HTTP+tarifes |
| GI-03 | Empresa amb cursos/edicions A, B, C | Càlcul per pacte/condició de cada curs; no tram transversal | unit+DB |
| GI-03A | Quatre pactes de 75 EUR i cinquè membre | Conservar pacte vigent; alternativa visible | UI+unit |
| GI-03B | Descartar/caducar proposta amb pacte | Zero mutacions de pactes, A_PAGAR o SIF | DB |
| GI-03C | Confirmar nou pacte sense cobertura fiscal | Autorització, versió, motiu, nou estat comercial; sense fiscal mutada | HTTP+DB |
| GI-04 | Descartar proposta de grup | Preus, membres efectius i intents intactes; cap SMTP | DB |
| GI-05 | Confirmar proposta completa vàlida | Un commit comercial, traçabilitat i idempotència | MySQL |
| GI-06 | Dues confirmacions concurrents | Un guanyador; altra 409 i zero sobrescriptura | MySQL 2 connexions |
| GI-07 | Factura/cobrament o DS_ORDER antic | Sense sobreescriure import, document o snapshot; derivació a revisió | SIF |
| GI-08 | A_PAGAR diferent de preu per fracció | Diferenciar preu brut, saldo WEB i saldo SIF | UI+SIF |
| GI-09 | Dos receptors fiscals en un grup | Separar preparacions; no pagament multireceptor | SIF/UC088 |
| GI-10 | Permís insuficient/CSRF fallit | 401/403, cap dada privada ni escriptura | HTTP auth |
| GI-11 | Replay mateix requestId/payload diferent | Mateix resultat o conflicte; mai duplicat | MySQL |
| GI-12 | Matrícules amb IDPAG diferents | Conservació d'IDs i mapping grup comercial | DB |
| GI-13 | Error DB, lector SIF o tarifa | Fail-closed, cap transacció parcial | errors |
| GI-14 | Cerca grups per empresa/responsable | Paginació, permís, resultats acotats, redacció de PII | UI+HTTP |
| GI-15 | Crear grup amb inscripció duplicada | Rebuig o política acordada, cap membre duplicat | unit+DB |
| GI-16 | Crear amb 1 o 2 membres | Respectar D130-05, NO copiar mínim WEB 3 per defecte | unit |
| GI-17 | Afegir matrícula d'altre curs/edició | Validar places/eligibilitat UC107 i generar proposta | UC107 |
| GI-18 | Retirar del grup una matrícula pagada | No donar de baixa curs ni emetre devolució per defecte | SIF/UC016b |
| GI-19 | Clicar Recalcular manual | Preview fresc server-side, mai canviar preus efectius | UI+HTTP |
| GI-20 | Modificar imports pactats a mà | Motiu, autoritat, revisió de versió; pacte antic fins a confirmar | auth+DB |
| GI-21 | PREVIEW amb tarifa desconeguda | Avisos i proposta incompleta, botó Confirmar deshabilitat | UI+unit |
| GI-22 | Inici pagament amb proposta no confirmada | No crear DS_ORDER ni CHARGE | HTTP+SIF |
| GI-23 | Preparar pagament ja confirmat | Transferència al circuit UC112/016, dades fiscals revalidades | E2E |
| GI-24 | Diferent receptor i mateix IDPAG històric | Separació per receptor, sense modificar IDPAG original | E2E |
| GI-25 | Fallada després de commit, replay | Journal retorna estat real; sense notificació duplicada | MySQL |
| GI-26 | Altres actors i membres privats | Control d'accés per grup/empresa, no filtrar documents | security |
| GI-27 | Imports de la captura: 80+80+120 | 280 EUR només total de valors visibles; no afirmar saldo SIF | UI |
| GI-28 | Dues sessions, proposta caducada | 409, regenera snapshot, no aplica antiga | HTTP+concurrència |
| GI-29 | Altres PR obertes i canvi de main | Confirmar diffs propietaris #1287/#976/#1099/#1310 abans de tocar fitxers | revisió |
| GI-30 | Desplegament parcial i asset absent | Error controlat, no pagament ni preu mutat | hosting |

**Proves de nivell:** (1) revisió estàtica / lint; (2) test unitari pur amb mocks; (3) integració MySQL 8; (4) navegador/HTTP amb sessió/CSRF i visual; (5) E2E DEV amb PAY/SIF, notificacions i concurrència. Registrar per cas SHA de codi, dades sintètiques, comanda, resultat PASS/FAIL/NO EXECUTAT, logs i responsable. Sense confiar en Actions fallides; no extrapolar cobertura d'una classe a una UI real.

**Proves ajornades explícitament:** verificació d'entorn/hosting, FTP, migracions i activació fins a autorització; transaccions fiscals i mètode bancari segons UC propietàries; qualsevol cas postcobrament sense validació fiscal.
