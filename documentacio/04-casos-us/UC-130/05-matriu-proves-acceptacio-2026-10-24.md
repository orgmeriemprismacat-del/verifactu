# UC-130 — Matriu de proves d'acceptació (24/10/2026)

**DECISIÓ POSTERIOR ACORDADA 24/10/2026 — PRIMER COBRAMENT PARCIAL BLOQUEJA UC-130.** Des del **primer cobrament real confirmat** d'una matrícula/obligació del grup, encara que sigui una fracció, el grup comercial s'ha de mostrar bloquejat i no editable; impedir al backend afegir/retirar, modificar pactes/imports comercials i confirmar esborranys. Consulta i historial continuen; **les fraccions pendents sí es poden continuar cobrant** mitjançant les UC econòmiques autoritzades sense reobrir l'editor. Intent PENDING ≠ cobrament confirmat, però resultat incert = bloqueig preventiu i conciliació. **SUPERADA PER** [DEC-UC130-BLOQUEIG-PRIMER-COBRAMENT-CONFIRMAT-2026-10-24-04](../../../00-control/01-governanca/DEC-UC130-BLOQUEIG-PRIMER-COBRAMENT-CONFIRMAT-2026-10-24-04.md) l'anterior «pagament parcial pendent / només bloqueig provisional»; les referències antigues es conserven com a històric. Correccions postcobrament via UC fiscal propietària, **PENDENT VALIDACIÓ FISCAL**. Decisió documentada en la PR #1301, encara NO a main ni implementada.


**DECISIÓ POSTERIOR APROVADA — D130-11 (24/10/2026):** La responsable ha confirmat la recomanació de **confirmar conjuntament els canvis de participants i els preus**. Tot canvi es prepara en un únic esborrany; el preview mostra membres i imports abans/després; només una confirmació expressa i autoritzada publica una nova versió comercial coherent. El commit de membres comercials i preus dins el mateix servei/BD és **tot o res**, amb validació de permisos/versions, locks, import en cèntims, cobertura SIF, idempotència i auditoria. **No es declara atomicitat distribuïda** amb l'alta acadèmica UC-107, WEB o PAY/SIF: si UC-107 havia creat una matrícula i falla l'adscripció comercial, conservar-la i reconciliar-la, sense facturar ni cobrar per la proposta. Grup pagat de només lectura; parcial/incert fail-closed. **SUPERADA PER** [DEC-UC130-CONFIRMACIO-CONJUNTA-2026-10-24-03](../../../00-control/01-governanca/DEC-UC130-CONFIRMACIO-CONJUNTA-2026-10-24-03.md) qualsevol anotació antiga D130-11 com a pendent, recomanació o no aprovada. La nova decisió és en la PR #1301, **no a main**; no hi ha implementació transaccional certificada.


**ACTUALITZACIÓ APROVADA 24/10/2026 · DEC-UC130-GRUPS-PERMISOS-PREUS-PAGAMENT-2026-10-24-02 (només PR #1301, NO main):** Secretaria i Gestió poden fer totes les operacions de la UC-130. Es poden seleccionar inscripcions existents i fer altes noves via UC-107. El grup ordinari pertany a una empresa/entitat, pot començar amb 1 participant i una matrícula no pot estar en dos grups comercials actius. Tarifa per trams/descomptes de **cada curs per separat**, sense comptador multiservici; excepció de preu negociat **per matrícula**, amb motiu, autor, import i vigència. «Modificar imports» inclou **preu comercial** (proposta/confirmació) i **pendent de cobrament** (via UC econòmica, sense escriptura fiscal directa). Des d'Intranet s'han de consultar/generar enllaços i gestionar transferències/cobraments manuals via UC existents. **Grup PAGAT: només lectura, botons d'edició deshabilitats i POST de mutació rebutjat al servidor**. Amb pagament parcial/incert, bloqueig preventiu fins a criteri aprovat. **D130-11 CONFIRMADA després: decisió -03 de confirmació conjunta de membres i preus (SUPERADA PER).** Qualsevol nota inferior que indiqui el contrari està **SUPERADA PARCIALMENT PER** la decisió nova. Canvis postcobrament: **PENDENT VALIDACIÓ FISCAL**.

**Nous criteris GI-31..40 a verificar — NO EXECUTAT:** GI31 igualtat d'accions Secretaria/Gestió sota rols reals; GI32 alta d'un grup de 1 persona; GI33 mateix ID_INSC concurrent a dos grups actius rebutjat; GI34 cursos A/B amb trams/descomptes independents; GI35 pacte individual amb motiu/autor/import/vigència; GI36 grup PAGAT desactiva botons i rebutja POST forçat però conserva lectura; GI37 parcial/incert bloqueja mutacions provisionalment; GI38 preu comercial vs ajust de saldo pendent per UC separada; GI39 consultar/generar enllaços, transferència i manual via UC propies sense duplicats; GI40 confirmació conjunta de membres i imports **JA APROVADA, PROVA NO EXECUTADA**. GI01..30 continuen NO EXECUTAT.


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

## GI-40 (ACTUALITZAT) i proves GI-41..GI-46 — D130-11 APROVADA

| ID | Cas | Resultat esperat | Estat |
|---|---|---|---|
| GI-40 | Esborrany amb alta/retirada i recalcul | Una sola confirmació de composició + preus dins del domini comercial, sense desfasament | NO EXECUTAT |
| GI-41 | Error SQL/validació després d'iniciar confirmació | Rollback de tots els membres i imports comercials efectius (estat anterior íntegre) | NO EXECUTAT |
| GI-42 | Dues sessions confirmen versions diferents | Una confirmació vigent, altra 409 + nou preview, sense escrits parcials | NO EXECUTAT |
| GI-43 | Replay requestId mateix hash i hash diferent | Mateix resultat o 409; cap duplicat de membres, pactes, esdeveniments o correus | NO EXECUTAT |
| GI-44 | Nova matrícula UC-107 persisteix i falla l'adscripció | Matrícula sense grup efectiu, reanudació/conciliació; no factura/CHARGE ni rollback distribuït inventat | NO EXECUTAT |
| GI-45 | Grup ja pagat o parcial/incert | UI bloquejada i backend refusant confirmació conjunta | NO EXECUTAT |
| GI-46 | Pacte excepcional amb tarifes per curs diferents | Preu pactat vigent i alternativa fins a confirmació conjunta; cap tram transversal | NO EXECUTAT |

**El resultat anterior GI-40 «pendent de decisió» queda SUPERAT PER DEC-UC130-CONFIRMACIO-CONJUNTA-2026-10-24-03.** L'execució real segueix NO EXECUTADA.

## GI-47..GI-54 — decisió de primer cobrament (tots NO EXECUTAT)

| Cas | Condició | Resultat esperat | Estat |
|---|---|---|---|
| GI-47 | Un grup de 3 té primera fracció de 0,01 € confirmada | Tota edició de membres i preus del grup bloquejada | NO EXECUTAT |
| GI-48 | Grup mixt, una sola matrícula cobrada, altres pendents | Grup complet bloquejat, sense edició parcial per línia | NO EXECUTAT |
| GI-49 | Membres amb IDPAG històrics diferents, un cobrament confirmat | Detectar cobertura SIF de tots els membres, no només un IDPAG | NO EXECUTAT |
| GI-50 | UI deshabilitada i POST forçat / CSRF vàlid | Backend retorna bloqueig sense cap mutació comercial | NO EXECUTAT |
| GI-51 | Grup bloquejat amb fraccions per cobrar | Cobrament restant via UC propietària, sense reobrir editor ni doble CHARGE | NO EXECUTAT |
| GI-52 | DS_ORDER PENDING, callback tardà o SIF caigut | No declarar PAGAT prematurament, bloqueig preventiu i conciliació | NO EXECUTAT |
| GI-53 | Confirmació concurrent amb primer cobrament | No s'aplica una versió comercial desfasada; locks + revalidació + resultat consistent | NO EXECUTAT |
| GI-54 | Factura emesa sense pagament confirmat / rectificació posterior | No confondre factura amb cobrament; tractament fiscal separat | NO EXECUTAT |
