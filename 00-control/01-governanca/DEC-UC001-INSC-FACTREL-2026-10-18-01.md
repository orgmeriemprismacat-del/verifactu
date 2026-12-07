# DEC-UC001-INSC-FACTREL-2026-10-18-01 — Absència legítima de factura i de pagament al registre d'inscripció legacy

> **AMPLIADA PER [DEC-UC001-FACTREL-COMPARTIDA-2026-10-18-02](DEC-UC001-FACTREL-COMPARTIDA-2026-10-18-02.md), ACORDADA EL 18/10/2026:** es confirma que `factures.factura_relacionada` té **la mateixa semàntica** que aquesta columna d'inscripcions i que `abc`, `-7` i els números fora de rang són invàlids (503). Queden **SUPERADES** les frases històriques d'aquest document que impedien l'extensió a factures o deixaven pendent el tractament de valors malformats. La regla d'inscripcions continua vigent i el diagnòstic MySQL es manté com a verificació posterior.


**Data d'aprovació:** 18/10/2026 (Europe/Madrid).  
**Estat:** ACORDADA expressament per la responsable del projecte en el xat d'auditoria UC-001 del 18/10/2026.  
**Font d'aprovació:** confirmació explícita: «NULL, 0 o cadena buida a inscripcions.FACTURA_RELACIONADA implica l'absència de factura relacionada i l'absència d'haver pagat. Això no és un error».  
**Àmbit:** `WEB.inscripcions.FACTURA_RELACIONADA` legacy, consulta/guard compartit UC-001/UC-007 i classificació de dades històriques de la issue #444. No modifica el contracte de `factures.factura_relacionada`.

## Regla aprovada

En una fila existent d'`inscripcions`, quan `FACTURA_RELACIONADA` contingui exactament:

| Valor emmagatzemat | Significat funcional legacy | Acció de lectura |
|---|---|---|
| SQL `NULL` | No té factura relacionada i no consta pagament en el registre històric | Retornar absència de relació; cap error 503 per aquest motiu |
| `0` numèric / `'0'` textual | No té factura relacionada i no consta pagament en el registre històric | Retornar absència de relació; cap error 503 per aquest motiu |
| `''` cadena buida | No té factura relacionada i no consta pagament en el registre històric | Retornar absència de relació; cap error 503 per aquest motiu |

Aquests marcadors són **estats de negoci esperats**, no dades corruptes; no s'han de convertir en incidència, migració de sanejament, bloqueig artificial ni `503`. Una referència positiva no és, per si sola, prova universal de cobrament: correspon verificar-la contra el SIF i els registres de pagament aplicables.

**Frontera fiscal important:** que el registre històric indiqui «no pagat» **no acredita absència de cobraments SIF confirmats posteriors**, ni autoritza per si sol una nova factura o un segon càrrec. `SifLegacyInvoiceMutationGuard::assertLegacyEnrollmentAllowed()` manté obligatòriament la **primera consulta per `INSCRIPCIO` al SIF** abans d'examinar `FACTURA_RELACIONADA`. En els tres casos no cal fer una segona consulta SIF per número de factura relacionada perquè no existeix aquesta relació legacy. La conciliació amb `payment_transaction`, `payment_allocation` i els altres circuits queda sota les regles de cada UC.

## Límits i casos no aprovats per aquesta decisió

- **No s'estén** la interpretació a `factures.factura_relacionada`, que és una altra columna amb usos històrics diferents.
- Aquesta regla **no declara legítims** valors com `abc`, `-7`, números fora de rang o lectures SQL fallides. La seva classificació i el diagnòstic real continuen a la [issue #444](https://github.com/orgmeriemprismacat-del/verifactu/issues/444), sense inventar una aprovació.
- No es canvia què significa una fila d'inscripció absent, ni una factura emesa abans del cobrament (UC-004), ni pagaments parcials, devolucions o rectificatives.
- No es generalitzen cadenes de només espais, valors binaris estranys ni altres codificacions no esmentades expressament.
- L'absència d'enllaç històric no reemplaça les garanties transaccionals, la comprovació de cobertura o el registre fiscal SIF.

## Procedència i motiu

Al codi `original/intranet/Intranet.php` hi ha una cerca d'inscripcions amb `FACTURA_RELACIONADA IS NULL OR FACTURA_RELACIONADA = ''` (font de procedència versionada, no executable actual). La responsable confirma addicionalment `0` com a marcador vàlid i el seu significat de no haver pagat. L'alternativa **descartada** és tractar aquests tres valors com a dades corruptes i retornar 503 per la seva mera presència: impediria consultes/operacions legítimes de matrícules històriques pendents. L'alternativa de deduir estat fiscal universal a partir d'aquest camp també queda descartada; el SIF és la font autoritativa dels cobraments/ factures que gestiona.

## Implementació, proves i traçabilitat

- **Comportament preexistent conservat:** `intranet/SifLegacyInvoiceMutationGuard.php::legacyEnrollmentRelation()` / `legacyRelation()` retorna `null` per `NULL`, `0` i `''`. No s'introdueix un nou `503`.
- **Regressió proposta a la PR propietària [#1015](https://github.com/orgmeriemprismacat-del/verifactu/pull/1015):** fixture MySQLi que distingeix «fila existent amb NULL» d'«absència de fila», verificació explícita de quatre representacions i prova del flux públic per comprovar que sempre fa la consulta SIF per `INSCRIPCIO`, sense segona cerca si no hi ha relació.
- **Integrador [#939](https://github.com/orgmeriemprismacat-del/verifactu/pull/939):** ha de recollir la versió propietària sense recuperar mètodes de mutació fiscal legacy ni activar cap flag.
- **Dossiers afectats:** `documentacio/04-casos-us/UC-001/43-guard-lectures-mysqli-fail-closed-2026-10-16.md`, `44-preflight-relacions-legacy-2026-10-17.md` i el dossier d'integració 45.
- **SUPERADA PARCIALMENT PER DEC-UC001-INSC-FACTREL-2026-10-18-01:** només l'afirmació antiga dels dossiers 43/44 i de la issue #444 segons la qual faltava decidir si `NULL`, `''` i `0` d'`inscripcions.FACTURA_RELACIONADA` eren absència legítima. La resta de l'anàlisi de valors malformats, `factures.factura_relacionada`, perfils de dades i controls SIF **no** queda superada.

**DOCUMENTAT:** candidat en branca fins a integració a `main`.  
**IMPLEMENTAT:** la semàntica original ja estava present; tests addicionals preparats en branca.  
**PROVAT/VERIFICAT:** no atribuir un PASS al nou HEAD sense executar les suites; dades MySQL, HTTP, concurrència i entorn pendents.  
**DESPLEGAT:** NO. Cap DDL, FTP, pagament, factura, secret o flag alterat per aquesta decisió.
