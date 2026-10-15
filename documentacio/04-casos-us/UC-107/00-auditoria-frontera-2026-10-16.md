# UC-107 — Auditoria de frontera i consolidació documental (16/10/2026)

**Estat: PARCIAL · NO-GO · NO VERIFICAT.** Aquesta és una auditoria inicial revalidada contra `main@e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7`, no una declaració d'execució completa del recorregut, ni una aprovació de política d'identitat. No s'ha fet merge, desplegament, migració ni activació de flags.

## Fonts i jerarquia

- `AGENTS.md` blob `c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3`; `00-control/01-governanca/registre-decisions.md`; `PROTOCOL-DECISIONS-2026-10-11.md`.
- Fitxa històrica `documentacio-pendent-validacio/06-fitxes-funcionals/uc-107.md`, blob `db9fc1ab54ce5fe85c0f83a9a61a61735b289b90`.
- UML històric `documentacio-pendent-validacio/07-uml-integrat/uc-107-detectar-inscripcio-duplicada.md`, blob `1d36394b010fa9193a1ccac7e1498f4821123ebf`.
- `web/ajax/inscripcioDuplicada.php`, blob `b023109f45ee7306273371e72f4312716e768fbd`, exactament igual al blob de `codi-drive/web-actual/ajax/inscripcioDuplicada.php`.
- `web/ajax/enviarInscripcio.php`, blob `e07c92e348e414e16296e76194e1a8450722facd`.
- `web/ConnexioBBDD_PreparedStatment.php`, blob `42776e8d4d7967203fdb254c3fdbac3ec254749d`.
- `web/InscripcioCurs.php`, blob `934c1a2519255e454e3fc452279817e98f2f4ac1`.
- PR relacionades #933 (UC-106, en branca), #886 (IDPAG, integrada segons registre de decisions), #888 (preu, integrada segons registre), #935 (UC-112 en branca), #874 (UC-014, en branca). Cal reconciliar-ne els heads i diffs abans de tocar fitxers compartits.

## Regla vigent i decisió absent

Objectiu funcional documentat: una mateixa persona/producte/edició no ha de provocar una alta i un efecte econòmic doble per reintent equivalent. **PENDENT DE DECISIÓ FUNCIONAL:** document/correu/identitat vinculant i estats acadèmics que permeten reobertura o una altra alta. No deduir identitat personal d'una coincidència de correu ni deduplicar per `IDPAG` (compartible per GRUP). La reserva persistent d'un **número IDPAG** (DEC-IDPAG-RESERVA-PERSISTENT) no és una reserva de plaça ni garanteix unicitat persona/edició. La fitxa/UML antics són antecedents amb revalidació parcial, **SUPERADA PER aquesta fotografia només la interpretació que el comparador AJAX ja equival a deduplicació transaccional**; no se superen regles funcionals.

## Traça comprovada i límits

1. `web/InscripcioCurs.php` ofereix modal de confirmació d'inscripció duplicada, però és UI, no guarda transaccional.
2. `web/ajax/inscripcioDuplicada.php` accepta GET o POST, consulta `inscripcions` amb `DNI/CURS/ANY/MES` i `INSC CURS` igual a `0` o `1`, i retorna el primer `ID` o cadena buida. És consulta sense lock de negoci, sense escriptura i sense correlació d'operació, intenció o cobrament. També pot revelar un identificador a un sol·licitant; permisos/privacitat HTTP pendents de prova.
3. `web/ajax/enviarInscripcio.php` conté un camí d'alta diferent: es comprova configuració DEV, s'invoca `reserveIdPag()` abans de preparar comunicació, i més endavant es fa `INSERT` a `inscripcions`. L'anàlisi del fitxer no ha acreditat una garantia comuna de lock/unicitat persona+producte+edició abans de l'alta. La reserva d'IDPAG és durable i separada de l'INSERT; si falla un pas posterior, el número reservat pot quedar consumit segons la decisió aprovada.
4. `web/ConnexioBBDD_PreparedStatment.php` implementa `reserveIdPag()` mitjançant `idpag_sequence` i named lock; el lock cobreix l'assignació numèrica, **no** la deduplicació acadèmica.
5. Els sistemes posteriors de Redsys (`DS_ORDER`) i factura/pagament tenen idempotències pròpies, però una alta amb `ID_INSC` o ordre diferent no queda protegida per aquestes claus per definició. Els errors de callback, cobrament efectiu, factura, outbox i recuperació E2E **no han estat executats ni acreditats en aquesta auditoria parcial**.

## Matriu de consolidació

| Fitxer | Estat | Motiu |
|---|---|---|
| `web/ajax/inscripcioDuplicada.php` | Ja consolidat byte a byte des de codi-drive; funcionalitat parcial | Igual blob; consulta sense lock, no executor UC-107 |
| `web/ajax/enviarInscripcio.php` | Adaptat respecte al llegat; no promotable en bloc | Ja conté IDPAG persistent i guardes DEV; falta verificar de manera completa tots els punts d'alta i reintents |
| `web/ConnexioBBDD_PreparedStatment.php` | Ja adaptat per reserva IDPAG, no resol UC-107 | Named lock només numèric; no ampliar-lo a una política acadèmica sense decisió |
| `web/InscripcioCurs.php` | Pendent de determinar per al flux sencer | Modal existent; cal seguir JS/callback real |
| Fitxa i UML històrics UC-107 | Preservats, no promocionats a cegues | Política de duplicats pendent i afirmacions de disseny que no són proves runtime |
| Detector transaccional de duplicats per persona/producte/edició | Funcionalitat no acreditada; implementació pendent de decisió | Definir estats, clau i concurrència abans de crear-lo |

## Proves i regressions pendents

**Revisió estàtica:** PASS d'identitat blob de l'endpoint `inscripcioDuplicada.php` entre WEB i codi-drive, i de lectura dels punts d'alta/assignació IDPAG esmentats. **Proves PHP/SQL/HTTP executades:** NO EXECUTAT. **MySQL concurrència, Redsys sandbox, SMTP, entorn DEV/PRE i E2E:** NO EXECUTAT. **GO:** NO-GO.

Casos a implementar/provar quan es determini la política i es reconciliïn fronts: mateix document+curs+edició amb dos clics i ordres diferents; mateixa edició amb identitats legítimament diferents però correu compartit; altra edició; cancel·lada/caducada; una alta i un cobrament; dues altes i un cobrament; dues altes i dos cobraments; retry després d'error de SMTP/INSERT; importacions i intranet; no duplicar notificacions; no reparar automàticament fets bancaris ni factures emeses. Els IDs de prova històrics DU-107-01..06 continuen com a disseny no executat.

## Dependències

UC-106 i UC-115 (reserva/aforament), UC-014 i UC-112 (alta, checkout, intenció/caducitat), UC-053/105 (conciliació) i DEC-IDPAG; no replicar cap canvi en fitxers propietat de #933, #935 o altres PR. Per tancar UC-107 cal inspeccionar el JS consumidor, tots els escriptors WEB/INTRANET/importacions, els headers HTTP/permís i les proves reals. Aquesta PR documental **no corregeix encara la cursa transaccional**, expressament bloquejada per la decisió funcional i la necessitat de coordinació amb els fronts d'alta.
