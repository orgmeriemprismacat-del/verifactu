## UC-111 · A111-03 — Mutació LEGACY sense SMTP (candidat transaccional, NO CUTOVER)

**Data:** 09/10/2026 · **Base inicial:** `main@c87108f8420071bd2427594c2cd5c130f2c3378e`. **Estat:** DESENVOLUPAT / NO CONNECTAT / NO DESPLEGAT / PENDENT PROVA MySQL 8.

### Fonts i límits

- Original de treball a `codi-drive/intranet-actual/Intranet.php`, blob `daf685915414f923cec6becf07a20b127d52ee2f`, mètode `sendMsgValidatCurosProfessorNovell()`: actualitza `recent_titulat` i dispara dos `MailSMTPComvive` abans de la projecció SIF; PR #309 documenta el bloqueig P0.
- PR #335 **fusionada**: `intranet/LegacyNoviceValidationLookup.php`, lector coherent amb `ConnexioWeb` i `parametres-connexio-web.php`; encara no connectat al handler en main.
- PR #300 **fusionada**: `intranet/NoviceValidationRequestMemo.php` pur, només una memòria de sessió, no registre durable.
- PR #327 **DRAFT**: validació post-projecció i encolament al SIF, encara sense integració MySQL.
- PR #290 **DRAFT / NO MERGE**: handler antic que conserva la crida a `sendMsgValidatCurosProfessorNovell()` i per tant conserva SMTP prematur. No alterar ni fusionar fins que #311 es tanqui.

### Peça desenvolupada

`intranet/LegacyNoviceDecisionWriter.php`, mètode `apply(mysqli $webDb, int $idInsc, int $verificat): array`: amb una **connexió WEB dedicada** proporcionada per la capa autenticada, inicia transacció, selecciona una sola fila JASOM amb `LIMIT 2 FOR UPDATE`, exigeix estat 0/1/2, retorna REUSED sense escriure quan la decisió ja coincideix, rebutja decisions oposades amb 409 i fa `UPDATE ... WHERE VALIDAT = 0` amb comprovació d'una única fila afectada. Commit o rollback explícits.

**No** importa `MailSMTPComvive`, no envia missatges, no fa cap call SIF, no obre passarel·la de pagament, no genera dret promocional ni modifica `original/` o `codi-drive/`.

### UML · DESENVOLUPAT

```plantuml
@startuml
title UC-111 A111-03 · nou writer legacy INERT / NO CUTOVER
actor "Coordinador autenticat FUTUR" as C
database "BD WEB / recent_titulat" as W
participant "LegacyNoviceDecisionWriter" as L
C -> L : apply(connexioWeb, idInsc, verificat)
L -> W : BEGIN
L -> W : SELECT r.VALIDAT JOIN inscripcions JASOM FOR UPDATE
alt una fila i estat pendent (0)
 L -> W : UPDATE VALIDAT=1/2 WHERE VALIDAT=0
 alt affected_rows=1
  L -> W : COMMIT
  L --> C : UPDATED
 else canvi concurrent
  L -> W : ROLLBACK
  L --> C : 409
 end
else mateixa decisió
 L -> W : COMMIT
 L --> C : REUSED
else estat oposat, desconegut o fila duplicada
 L -> W : ROLLBACK
 L --> C : 409
end
note over C,W
NO SMTP / NO SIF / NO grant.
Falta coordinador durable i prova real MySQL.
end note
@enduml
```

### QA real i pendents

| Validació | Resultat |
| --- | --- |
| `php -l` del writer en PHP 8.4.24, blob Git exacte `b2228533264d90439ee3cd4d79cda455644e312a` | PASS |
| Mock de `mysqli` sense servidor (PHP 8.4.24 `-n`) | **18 PASS, 0 FAIL**; aprovar/denegar/reuse/409/rowcount/rollback/validació |
| Test `intranet/tests/uc111-legacy-decision-writer-structural-test.php` | Creat, **pendent d'executar sobre checkout real** (21 contractes estructurals) |
| Dos operadors, dues connexions i conflictes amb MySQL 8 | **NO EXECUTAT** |
| Integració amb coordinador/journal SIF | **NO IMPLEMENTADA** |
| Notificacions post-projecció via outbox, destinatari privat i templates | **DRAFT #327**, no connectats |
| PHP HTTP + CSRF/rol/actor/requestId | **NO EXECUTAT** |
| Producció/desplegament | **NO VERIFICAT**, cap canvi remot |

### Contracte FINAL i gates obligatoris

1. Reutilitzar el writer només amb `ConnexioWeb` nova i dedicada, no reaprofitar una transacció oberta. Verificar esquema, índex i unicitat `recent_titulat.ID_INSC` en preproducció, més permisos.
2. Abans d'aplicar la decisió, autenticar secretaria, validar rol, CSRF, `idInsc`, prova documental i requestId. Crear `journal` durable lligat a actor+inscripció+decisió, amb idempotència entre sessions.
3. Un cop fet commit legacy, cridar el projector SIF. Si falla, marcar `PENDING_RECONCILIATION` sense cap correu; el conciliador ha de recuperar la projecció sense repetir email ni canviar la decisió.
4. Després de confirmar estat SIF/legacy, encolar una sola vegada dos avisos a la infraestructura `notification_outbox`, i lliurar-los només via worker privat amb revisió dels SMTP `SENDING` amb resultat incert.
5. Provar injectant fallada abans/durant/després de commit, projecció i SMTP. No permetre que el handler nou cridi el mètode vell d'enviar correus.

**IMPORTANT:** aquest writer serialitza només els seus propis callers que fan servir el mateix lock de fila; el codi legacy encara pot escriure en paral·lel per altres vies. No proclamar atomicitat de dues BD ni que les notificacions estiguin migrades.

## Integració del component sense activació (11/10/2026)

`LegacyNoviceDecisionWriter` s'incorpora com a classe preparatòria **sense invocacions des dels handlers de producció**. Per si sola només conté una API transaccional i no envia SMTP, no atribueix beneficis ni escriu al SIF. L'execució real requereix un coordinador durable, l'actor autenticat, connexió WEB correcta i proves MySQL de concurrència amb dades descartables. La presència a `main` no és un GO de cutover ni de desplegament.
