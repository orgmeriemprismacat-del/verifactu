# UC-014 · Handoff POST token → identitat BD (candidat NO ACTIVAT) — 10/10/2026

> **Port sobre `main` (11/10/2026):** el token de #449 ja està integrat; aquest guard POST és un component inactiu, no està connectat a cap endpoint HTTP, i els resultats PHP de la branca original no acrediten un desplegament ni els tests del nou HEAD.

**Naturalesa:** addenda funcional/tècnica amb codi executable **no connectat**, base apilada sobre [PR #449](https://github.com/orgmeriemprismacat-del/verifactu/pull/449) (HEAD de partida `9cd91ef0946a8456f5a5d5209a359d883cf50b74`). Aquesta addenda **no prova** que la pàgina de checkout ni el pont `pay.prisma.cat` estiguin actualitzats, i no habilita Redsys.

## 1. Diferència concreta, codi i ubicació

| Pas | Font contrastada | Decisió |
| --- | --- | --- |
| P-CUR-02 formulari targeta (W01) | PR #227 `codi-drive/web-actual/PagamentCursAutomatic.php::__mostrarPagamentTargeta()` lín. 432–483: emet `checkout_token`, `idPag` i import | Candidat històric; **NO traslladar** 603 línies senceres a `web/` sense diffs i contracte HTTP |
| P-CUR-03 receptor web | PR #227 `codi-drive/web-actual/pagina_efectuar_pagament_automatic.php` lín. 37–66: `CourseCheckoutToken::verify` + `JasomNovicePaymentGate::assertCanPrepare` | Normalitzar identificadors *abans* de cridar BD; verificar el resultat autoritatiu *després* |
| P-CUR-03 receptor pay | PR #227 `codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_automatic.php` lín. 97–126 i 252–265: token + gate + intenció SIF a CUTOVER | Definir una ubicació/desplegament únic del contracte abans de modificar el callback/checkout del servidor |
| Política acadèmica/econòmica | MAIN `codi-drive/pay-prisma-cat-canvis-verifactu/inc/JasomNovicePaymentGate.php` blob `d7daf9db7b6adaa4821fda660bf5367c1ae03c35`; `assertCanPrepare` i `authorizeEnrollment` | **Reutilitzar la UC-111**: import server-side, estat de descompte, `JASOM`, fraccionament i saldo |
| Token canònic candidat | PR #449 `web/CourseCheckoutToken.php`, blob `29e6da71b943837fe7c6d281931829a1bdcde12b` | Reutilitzat, sense còpia duplicada ni nova implementació HMAC |

**Nou candidat propi:** `web/CourseCheckoutPostGuard.php`, blob Git `e94da56d903ffac3cfd7cea1fa97e6c0c1015845`. Crida pública `CourseCheckoutPostGuard::authorize(string $method, array $post, callable $authorizeFromDatabase): array`. Només permet `POST`, token string vàlid, `idPag` positiu canònic igual al token, i posterior decisió BD que retorni **el mateix IDPAG, el mateix ID_INSC i import positiu de dues decimals**. Retorna únicament el resultat validat pel callback, no les dades del navegador. Un `idPag` amb zeros a l'esquerra, truncament, conversió d'enters, arrays o overflow es rebutja abans de la consulta BD.

**Fitxer de prova:** `web/tests/uc014_course_checkout_post_guard_test.php`, blob Git `d8d501b59a56e760cf5610cb459fd07f4d62718e`. S'ha provat també la compatibilitat real amb `JasomNovicePaymentGate::authorizeEnrollment()` a través d'una còpia temporal byte-a-byte del blob MAIN `d7daf9db7b6adaa4821fda660bf5367c1ae03c35`; no s'ha modificat `codi-drive/`.

## 2. Semàntica i limitacions

- El token signat **NO equival a autorització**. El callback injectat ha de rellegir una única inscripció en BD, els drets de l'actor, el preu i el saldo, i retornar una decisió server-side. Aquest guard compara identitats i forma de l'import; **no substitueix la política acadèmica/econòmica**.
- **NO implementat encara al receptor HTTP:** bootstrap de sessió, rol o permís concret, CSRF/same-origin aplicable, protecció davant replays de navegador, rate-limit, missatges d'error homogenis, control de hosts i secrets de `web/pay`. No equiparar la signatura HMAC del token a CSRF.
- **NO implementat aquí:** intenció Redsys SIF, idempotència compartida (#293), worker/fencing (#340), factura prèvia (#156), callback/fiscalitat/outbox, ni proves de dues BD o preproducció.
- No moure `original/`, `codi-drive/`, `sif/` ni duplicar helpers en dos entorns. Un canvi de consumer requereix identificar com es comparteix el codi immutable entre web i pay (còpia de paquet traçada per hash o desplegament compartit), sense declarar cap runtime com a verificat.

## 3. UML FINAL candidat: P-CUR-02 / P-CUR-03 (no representa MAIN)

```plantuml
@startuml
title UC-014 P-CUR-02/03 · Handoff POST FINAL candidat (NO ACTIVAT)
actor "Comprador" as Buyer
participant "Pantalla web CURS\n(W01 no integrada)" as Web
participant "Receptor pay/web\n(W02 no integrat)" as Page
participant "CourseCheckoutPostGuard" as Guard
participant "CourseCheckoutToken" as Token
participant "JasomNovicePaymentGate\n(UC-111)" as Gate
database "BD acadèmica" as DB
participant "API SIF CURS\n(intenció)" as SIF
Web -> Token : issue(IDPAG, ID_INSC)
Token --> Web : token HMAC 30 min
Web --> Buyer : formulari token + import sol·licitat
Buyer -> Page : POST
Page -> Guard : authorize(method, post, gate)
Guard -> Token : verify(token)
alt token/mètode/IDPAG incorrecte
  Guard --> Page : PAYMENT_NOT_AVAILABLE
  Page --> Buyer : error genèric (sense BD/TPV)
else token i IDPAG correctes
  Guard -> Gate : assertCanPrepare(DB, post)
  Gate -> DB : llegir inscripció/saldo/estat
  DB --> Gate : dades autoritatives
  Gate --> Guard : idpag, enrollment_id, payment_amount
  alt identitat o import BD incorrectes
    Guard --> Page : PAYMENT_NOT_AVAILABLE
    Page --> Buyer : error sense TPV
  else resultat autoritatiu concordant
    Guard --> Page : checkout aprovat de BD
    Page -> SIF : crear intenció signada (CUTOVER i permisos)
    SIF --> Page : DS_ORDER + import verificat
  end
end
@enduml
```

```plantuml
@startuml
title UC-014 P-CUR-03 · Decisió guard FINAL candidat (NO HTTP)
start
:Rebre mètode i POST;
if (POST i token string?) then (sí)
  :Validar MAC, TTL i IDs signats;
  if (token vàlid i idPag canònic concordant?) then (sí)
    :Cridar política autoritativa de BD;
    if (idpag, id_insc i payment_amount concordants?) then (sí)
      :Retornar només decisió BD;
      stop
    else (no)
      :Rebutjar sense Redsys;
      stop
    endif
  else (no)
    :Rebutjar ABANS de consultar BD;
    stop
  endif
else (no)
  :Rebutjar ABANS de consultar BD;
  stop
endif
@enduml
```

**ACTUAL MAIN:** el helper i el guard **no** són a `main`; aquesta representació és només **FINAL candidat**. Els UML ACTUAL de pantalla segueixen sent els de [02-uml-actual-final.md](./02-uml-actual-final.md), fins que hi hagi codi de pàgina integrat.

## 4. Proves i evidència

Execució local **PHP 8.4.24** sobre fitxers amb SHA Git coincident amb els fitxers de la PR:

```sh
php -l web/CourseCheckoutToken.php
php -l web/CourseCheckoutPostGuard.php
php -l web/tests/uc014_course_checkout_post_guard_test.php
php web/tests/uc014_course_checkout_post_guard_test.php
```

- `php -l`: **3/3 PASS** (inclou el helper de la PR #449).
- Unitats del nou guard **9/9 PASS, 0 FAIL**: POST normal i únic retorn autoritatiu; altres mètodes; token absent/array; IDs manipulats/aliases/overflow; token alterat; resposta BD amb IDPAG diferent; inscripció diferent; imports zero/malformats; contracte real UC-111 pur. En errors d'entrada abans de BD es comprova amb spy que el callback **no s'ha cridat**.
- **No executat:** HTTP real, PDO/MySQL, CI verda, E2E Redsys, render PlantUML, desplegament. GitHub Actions pot fallar abans de runner: [issue #235](https://github.com/orgmeriemprismacat-del/verifactu/issues/235).

## 5. Gates de merge i estat

**Branca apilada sobre #449**, i #449 continua DRAFT. Per tant, **aquesta PR també ha de ser DRAFT i no fusionar-se a `main`** mentre no es decideixi la distribució del helper i el consumidor real.

**PROVAT (local)**: tokens i guard, sense BD real. **DOCUMENTAT**: contractes W01/W02/W03 i els dos UML FINAL candidat. **PENDENT**: endpoints web/pay, validacions contextuals de sessió/CSRF/host, proves E2E i revalidació de `main`. **DESPLEGAT**: NO VERIFICAT.
