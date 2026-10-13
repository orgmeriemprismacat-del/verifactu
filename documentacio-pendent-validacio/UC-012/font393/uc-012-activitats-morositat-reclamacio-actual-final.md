# UC-012 — activitats ACTUAL/FINAL per morositat, reclamacions i cobrament

**Revisió:** 08/10/2026. **ACTUAL** = baseline legacy observable al codi auditat; **FINAL** = contracte objectiu. La branca `fix/uc-012-entrega-2026-10-08` ja implementa bona part del FINAL darrere de `SIF_DEBT_CLAIM_LIFECYCLE_ENABLED`, però no es considera desplegat ni `VERIFIED` sense CI/MySQL i E2E/preproducció.

[Fitxa funcional](../06-fitxes-funcionals/uc-012.md) · [UML integrat](uc-012-morositat-reclamacio.md) · [UC-024 cobrament](uc-024-registrar-cobrament-reclamacio.md) · [UC-095 estat acadèmic](../06-fitxes-funcionals/uc-095.md) · [UC-096 pròrroga](../06-fitxes-funcionals/uc-096.md)

## P01 · Intranet — primera reclamació de pagament

### ACTUAL
```plantuml
@startuml
title UC012 P01 ACTUAL - Primera reclamacio
start
:Carregar pagina facturacio-primera-reclamacio-pagament.php;
:AJAX mostrarMain i buscarRegistresReclamacio.php;
:Intranet.php consulta candidats amb deute;
:Operador marca una o mes inscripcions;
:POST idInsc a updDadesPrimeraReclamacio.php;
:__updateSendMsg_Facturacio_Primera_Reclamacio(idInsc);
:Carregar inscripcio, curs, IDPAG i dades de contacte;
:Generar URL de pagament legacy xifrada;
:Actualitzar camps de reclamacio de la inscripcio;
:Enviar correu SMTP directament;
if (SIF_CLAIM_PAYMENT_UI_ENABLED == 1?) then (Si)
 :claim-payment-sif.js afegeix Registrar cobrament;
endif
stop
@enduml
```

### FINAL
```plantuml
@startuml
title UC012 P01 FINAL - Primera reclamacio governada
start
:Carregar deute canonic, pagador, venciment i prorroga;
:Autoritzar actor i abast al backend;
if (Ja no hi ha deute o hi ha prorroga vigent?) then (Si)
 :Registrar NO_CHANGE o reprogramacio;
 stop
endif
:Crear/reutilitzar expedient de reclamacio;
:Persistir decisio i event operacional;
:Crear notificacio idempotent a outbox amb plantilla versionada;
:Commit;
:Worker envia al destinatari autoritzat;
:Registrar resultat de lliurament o retry;
:Factura fiscal original resta immutable;
stop
@enduml
```

## P02 · Intranet — recordatori de pagament final de curs

### ACTUAL
```plantuml
@startuml
title UC012 P02 ACTUAL - Recordatori final de curs
start
:Carregar facturacio-recordatori-pagament-final.php;
:AJAX buscarRegistresRecordatorisPagament.php;
:Consultar cnsCursosRecordarPag i cnsAlumnesRecordarPag;
:Mostrar A_PAGAR, PAGAMENT, pendent, reclamat i data_reclamacio;
:Operador marca files;
:POST idInsc a updDadesRecordatoriPagament.php;
:updateSendMsg_Facturacio_Recordatori_Pagament(idInsc);
:Actualitzar reclamat/pag_observacions;
:Resoldre alumne, grup o responsable d'entitat;
:Generar URL legacy /pagament o /pagaments;
:Enviar correu SMTP;
if (Feature flag cobrament SIF?) then (Si)
 :Permetre Registrar cobrament sobre la fila;
endif
stop
@enduml
```

### FINAL
```plantuml
@startuml
title UC012 P02 FINAL - Recordatori revalidat
start
:Recarregar ledger SIF, pagador i venciment;
:Comprovar prorroga i avisos previs;
if (Deute extingit?) then (Si)
 :Tancar/cancel-lar avis pendent;
 stop
endif
if (Recordatori encara exigible?) then (No)
 :Reprogramar sense enviar;
 stop
endif
:Registrar decisio de recordatori amb REQUEST_ID/CORRELATION_ID;
:Encolar notificacio idempotent;
:Commit;
:Worker envia i conserva evidencia;
stop
@enduml
```

## P03 · Intranet — reclamació final i baixa

### ACTUAL
```plantuml
@startuml
title UC012 P03 ACTUAL - Reclamacio final i baixa
start
:Carregar facturacio-reclamacio-final.php;
:AJAX showMePeopleLastClaimPay.php;
:Mostrar pendent, reclamat, certificat i tipus;
:Operador marca files;
:POST idInsc a updLastClaimPay.php;
:updateSendMsg_LastClaimPay(idInsc);
if (CERTIFICAT == no aprovat?) then (Si)
 :updateSendMsg_LastClaimPay_noApprove;
 :Pot donar baixa de Moodle;
 :Actualitzar inscripcio/baixa/morositat;
 :Enviar correus tutor i alumne/responsable;
else (No)
 :updateSendMsg_LastClaimPay_approve;
 :Aplicar branca legacy corresponent;
endif
stop
@enduml
```

### FINAL
```plantuml
@startuml
title UC012 P03 FINAL - Reclamacio separada de baixa academica
start
:Carregar deute canonic i expedient;
:Registrar reclamacio final si compleix regles;
:Encolar comunicacio;
if (Cal decisio academica?) then (Si)
 :Derivar a UC-095/UC-124 amb estat academic independent;
endif
if (Cal baixa?) then (Si)
 :Derivar al cas de baixa i classificar impacte economic/fiscal;
endif
:No revocar Moodle, certificat ni factura com a efecte lateral de reclamar;
:Correlacionar totes les decisions;
stop
@enduml
```

## P04 · Intranet — control de morosos d'entitat

### ACTUAL
```plantuml
@startuml
title UC012 P04 ACTUAL - Morosos d'entitat
start
:Carregar Control de morosos;
:GET showMePeopleEntityClaimPayDefaulter.php;
:Consultar cnsAlumnClaimEntMoros;
:Mostrar pendent i ultima reclamacio;
if (Han passat almenys 30 dies?) then (Si)
 :Habilitar reclamar;
else (No)
 :Deshabilitar fins complir termini;
endif
:POST idInsc a updEntityClaimPayDefaulter.php;
:updateSendMsg_EntityClaimPayDefaulter;
:Actualitzar reclamat/pag_observacions;
:Enviar al responsable de l'entitat;
stop
@enduml
```

### FINAL
```plantuml
@startuml
title UC012 P04 FINAL - Deute d'entitat
start
:Resoldre factura, pagador legal i participants;
:Calcular saldo des de payment_allocation;
:Aplicar politica de reclamacio versionada;
if (Avis exigible?) then (Si)
 :Registrar expedient/event sense crear deutes individuals;
 :Encolar comunicacio al responsable autoritzat;
endif
:Participants academics no es converteixen en deutors per defecte;
stop
@enduml
```

## P05 · Intranet — morós aprovat sense certificat

### ACTUAL
```plantuml
@startuml
title UC012 P05 ACTUAL - Aprovat sense certificat
start
:GET showMePeopleAlumnNoCertClaimPayDefaulter.php;
:Consultar cnsAlumnClaimAlumnNoCertMoros;
:Mostrar pendent, data de reclamacio i observacions;
if (Data reclamacio absent?) then (Si)
 :Mostrar error NO HI HA DATA DE RECLAMACIO;
elseif (Han passat 30 dies?) then (Si)
 :Habilitar nova reclamacio;
else (No)
 :Bloquejar temporalment;
endif
:POST idInsc a updAlumnNoCertClaimPayDefaulter.php;
:Actualitzar reclamat/pag_observacions;
:Enviar a alumne o responsable;
stop
@enduml
```

### FINAL
```plantuml
@startuml
title UC012 P05 FINAL - Deute i certificat com dimensions separades
start
:Carregar estat economic i estat academic per separat;
:Aplicar politica de reclamacio al deute;
:Registrar notificacio al pagador correcte;
:Passar estat economic com input a la regla de certificat si escau;
:No canviar certificat directament des de UC-012;
stop
@enduml
```

## P06 · Intranet — morós amb certificat / deute antic

### ACTUAL
```plantuml
@startuml
title UC012 P06 ACTUAL - Moros amb certificat o deute antic
start
:GET showMePeopleAlumnCertClaimPayDefaulter.php;
:Consultar cnsAlumnClaimAlumnCertMoros;
:Mostrar email, pendent, reclamat i data;
if (Han passat 30 dies?) then (Si)
 :Habilitar reclamar;
else (No)
 :Bloquejar temporalment;
endif
:POST idInsc a updAlumnCertClaimPayDefaulter.php;
:Actualitzar reclamat/pag_observacions;
:Enviar correu a alumne o responsable;
stop
@enduml
```

### FINAL
```plantuml
@startuml
title UC012 P06 FINAL - Reclamacio de deute antic
start
:Resoldre obligat al pagament i saldo SIF;
:Validar que el deute continua exigible;
:Aplicar politica versionada i termini;
:Registrar event de reclamacio;
:Encolar comunicacio idempotent;
:No retirar certificat emes ni reescriure estat academic historic;
stop
@enduml
```

## P07 · Intranet/SIF — registrar cobrament real d'una reclamació

### ACTUAL implementat
```plantuml
@startuml
title UC012 P07 ACTUAL - Claim payment SIF
start
:claim-payment-sif.js detecta tr[data-id-insc];
:Operador introdueix referencia externa, import, data i metode;
:POST + CSRF a registerClaimPaymentSif.php;
:Validar sessio, same-origin, permis de pagina i payload;
:Derivar claimCaseId = LEGACY-INSC:idInsc:fase;
:SifInternalClaimPaymentClient signa peticio;
:API /api/claim-payments/register.php autentica request i rol;
:Resoldre factura unica vinculada a la inscripcio;
if (Rebut extern ja existeix?) then (Si)
 :Validar mateixa factura, import i IDPAG;
 :Reutilitzar UUID_PAYMENT;
else (No)
 :Validar canal autoritatiu del rebut;
 :Comprovar baseline legacy == ledger SIF;
 :Bloquejar factura i calcular saldo pendent;
 :Registrar CHARGE + allocation CLAIM_PAYMENT;
endif
:PaymentActionGateway registra REQUESTED + SUCCEEDED/REUSED;
:Sincronitzar PAGAMENT legacy despres del commit SIF;
if (Sync legacy falla?) then (Si)
 :Retornar 409 payment_persisted + requires_reconciliation;
else (No)
 :Retornar cobrament i estat de sync;
endif
stop
@enduml
```

### FINAL
```plantuml
@startuml
title UC012 P07 FINAL - Cobrament i tancament d'expedient
start
:Executar flux ACTUAL segur de cobrament;
:Recalcular saldo canonic;
if (Saldo == 0?) then (Si)
 :Tancar expedient de reclamacio;
 :Cancel-lar avisos futurs de l'expedient;
else (No)
 :Mantenir expedient o reprogramar segons politica;
endif
:Correlacionar UUID_PAYMENT amb claim case;
:No crear factura nova ni registre AEAT pel cobrament;
stop
@enduml
```

## P08 · Recuperació i reconciliació

### ACTUAL
```plantuml
@startuml
title UC012 P08 ACTUAL - Reconciliacio SIF/legacy
start
:API ha confirmat o reutilitzat UUID_PAYMENT;
:Intentar syncAfterSifSuccess;
if (Legacy coherent?) then (Si)
 :Actualitzar PAGAMENT/observacio legacy;
 :Registrar SYNC_LEGACY SUCCEEDED;
else (No)
 :Rollback nomes de la transaccio legacy;
 :Registrar SYNC_LEGACY FAILED si es possible;
 :Retornar requires_reconciliation=true;
endif
:No duplicar CHARGE en un retry posterior;
stop
@enduml
```

### FINAL
```plantuml
@startuml
title UC012 P08 FINAL - Recuperacio operativa
start
:Detectar accions terminalment fallides o projeccions pendents;
:Recuperar per CORRELATION_ID / UUID_PAYMENT;
:Revalidar ledger SIF com a font economica;
:Reintentar nomes la projeccio o notificacio pendent;
:Fer read-back del legacy/desti;
if (Convergeix?) then (Si)
 :Registrar reconciliacio resolta;
else (No)
 :Obrir incidencia operativa amb evidencies;
endif
:Mai registrar un segon cobrament per reparar una projeccio;
stop
@enduml
```

## Cobertura i estat

| Pas | Baseline legacy | Implementat a la branca | Evidència executada pendent |
| --- | --- | --- | --- |
| P01 | Primera reclamació + SMTP directe | FIRST policy + case/event + outbox + request ID | CI/MySQL/E2E |
| P02 | Recordatori final | COURSE_END policy + duplicate guard + outbox | CI/MySQL/E2E |
| P03 | Final acoblat a baixa/Moodle | FINAL policy + writer econòmic neutral sense efectes acadèmics | E2E no-mutació |
| P04 | Morositat entitat + 30 dies | DEFAULTER + pagador entitat + outbox | E2E |
| P05 | Morós sense certificat | DEFAULTER + branca sense certificat | E2E |
| P06 | Morós amb certificat | DEFAULTER + branca amb certificat | E2E |
| P07 | Cobrament SIF | Pagament → case; saldo zero tanca, parcial conserva | CI/MySQL/preproducció |
| P08 | Sync legacy | Reconciliació sense segon CHARGE; delivery ambigu sense reenvio | E2E de fallades |

## Bloquejants d'entrega associats

1. Executar la suite SIF/MySQL sobre el commit de la branca; els workflows auditats no han arribat a executar passos.
2. Executar `preflight-debt-claim.php` a preproducció i conservar la sortida.
3. Validar flags, rols, URL/signatura interna, migracions i `extension_guard_mode`.
4. Executar E2E de doble clic/retry, timeout SMTP, pagament abans d'enviar, parcial/total, sync fallit i FINAL sense Moodle/baixa/certificat.
5. Només després d'aquesta evidència es pot passar d'`IMPLEMENTAT_NO_VERIFICAT` a `VERIFIED`.
