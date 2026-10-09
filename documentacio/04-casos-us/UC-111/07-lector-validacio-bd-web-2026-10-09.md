# UC-111 · A111-03 — Corregir la procedència del lector de VALIDAT (BD WEB)

**Data:** 09/10/2026. **Base:** `main@2235b2d2f86e6960253caf463a55180f4eaeddea`.  
**Estat:** lector read-only desenvolupat per a l'overlay `intranet/`; **no invocat pel `main` actual, no desplegat, producció NO VERIFICADA**.

## Contrast del codi per fitxer, consulta i acció

| Peça | Localització / bloc | Evidència |
| --- | --- | --- |
| **Font històrica de desenvolupament** | `codi-drive/intranet-actual/LegacyNoviceValidationLookup.php`, blob `7b4785f52a0fd71cbd59a8edcddd83aeccb78d1f` | `status(idInsc)` consultava `recent_titulat` via `parametres-connexio-intranet.php`. |
| **Connexió del writer** | `codi-drive/intranet-actual/ConnexioWeb.php`, blob `052103d697b65c2836695a35acfb3344ad756d9f` | `__construct()` fa `include('parametres-connexio-web.php')`. |
| **Mutació de la secretaria** | `codi-drive/intranet-actual/Intranet.php`, blob `daf685915414f923cec6becf07a20b127d52ee2f`, `sendMsgValidatCurosProfessorNovell()` des de la línia ~16592 | `new ConnexioWeb()` i SQL `UPDATE recent_titulat SET VALIDAT=? WHERE ID_INSC=?`, definit a la matriu de consultes ~línia 1142. |
| **Nou lector de l'overlay** | `intranet/LegacyNoviceValidationLookup.php` | Llegeix explícitament `parametres-connexio-web.php`, limita a CURS='JASOM', retorna exactament 0/1/2; errada, absent o múltiple → abortar. |
| **Caller preparat però blocat** | `intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php` en PR #290, **NO main** | `(new LegacyNoviceValidationLookup())->status(idInsc)` abans del possible email+update legacy. Depèn de fitxers no promoguts i de bloqueig #311. |

**Limitació de prova:** no hem llegit el contingut privat dels dos fitxers `parametres-connexio-*.php` perquè no estan seguits per Git; per tant no podem demostrar que apunten a bases físiques diferents. Sí queda demostrat que els noms de configuració i el camí de connexió del lector i el writer eren diferents. Aquesta modificació alinea la font; cal confirmar credencials, permisos i esquema a preproducció.

## UML · lectura DESENVOLUPAT / FINAL previst

```plantuml
@startuml
title UC-111 · A111-03 · lector d'estat coherència BD
participant "Handler secretaria (PR #290 DRAFT)" as H
participant "LegacyNoviceValidationLookup" as L
database "BD WEB / recent_titulat JOIN inscripcions" as DB
H -> L : status(idInsc)
L -> L : validar idInsc > 0
L -> DB : SELECT VALIDAT WHERE ID_INSC=? AND CURS='JASOM' LIMIT 2
alt exactament una fila i VALIDAT 0/1/2
 DB --> L : estat
 L --> H : 0/1/2
else nul, duplicat, estat desconegut o configuració absent
 L --> H : excepció (fail closed)
end
note over H,DB
No envia cap email, no canvia dades ni projecta SIF.
El handler s'ha de redissenyar per evitar SMTP prematur (#311).
end note
@enduml
```

## QA i proves executades

- Helper PHP 8.4.24 `php -l`: **PASS**. El blob local coincideix exactament amb el blob Git `7c57f830dd5e901e2d453348b63cce09834f5db7`.
- Sense configuració privada: identificadors 0 i negatius → `InvalidArgumentException` abans d'IO; valor positiu → `RuntimeException` sense connectar.
- Simulació **sense MySQL real** amb `mysqli` fals: 8 comprovacions **PASS**, incloent estats 0/1/2, fila absent, duplicats, estat invàlid, recursos tancats. És una prova de comportament del helper, no una integració.
- Test de regressió estàtica incorporat: `php intranet/tests/uc111-novice-lookup-source-test.php`; comprova 11 contractes sobre els fitxers reals del checkout. **Encara no executat complet sobre un checkout amb `Intranet.php` d'1,48 MB**.
- **PENDENT:** `mysqli` i accés a BD WEB de test; esquema `recent_titulat`, estat/rol, concurrència, HTTP, SIF, CI, preproducció.
- El codi llegat fa SMTP abans del SIF i continua bloquejat per [issue #311](https://github.com/orgmeriemprismacat-del/verifactu/issues/311) i [PR #290](https://github.com/orgmeriemprismacat-del/verifactu/pull/290). [PR #327](https://github.com/orgmeriemprismacat-del/verifactu/pull/327) aporta l'outbox postprojecció però encara és DRAFT.

## Criteris d'integració

Aquest lector és una peça **inerta i només de consulta** fins a la promoció explícita del handler i la configuració privada; no crea dret, factura, pagament, SMS, correu ni concessió. No canviar ni copiar `original/`, `codi-drive/`, `sif/` ni fitxers secrets. Integració segura al circuit real només amb preflight i test de BD.
