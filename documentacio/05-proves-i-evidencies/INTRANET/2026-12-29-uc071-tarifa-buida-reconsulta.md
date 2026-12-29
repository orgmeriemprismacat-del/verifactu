# UC071 — Tarifa vigent sense import i reconsulta contextual V9.26 · 29/12/2026

**Abast:** AL-010/AL-011, [DEC-INTRA-CANVI-V9-PARITAT-2026-12-28-01](../../../00-control/01-governanca/DEC-INTRA-CANVI-V9-PARITAT-2026-12-28-01.md); complement de [smoke DEV 9.25](2026-12-29-uc071-smoke-dev-925.md). No nova regla fiscal ni import aprovat.

## Evidència de les dades i correcció

Meriem ha aportat el resultat de la consulta de només lectura a `intra_dev.params` (paràmetre `despeses-gestio`, vigència efectiva pel servidor). Cinc files vigents: TIPUS 15, 30, 40, 60 i 100; VALOR apareix buit en totes cinc, DATAI 2021-02-04 06:17:46, DATAF NULL. El resultat concorda amb l'avís INVALID reproduït en una matrícula de 40 h a DEV 9.25. No s'ha obtingut cap tarifa vàlida de producció ni es pot deduir que el valor buit signifiqui zero. L'evidència no verifica l'esquema efectiu, PHP desplegat ni l'escriptor WEB.

- El mateix lector canònic `IntranetTransitionalCourseChangePricing` classifica valor NULL, buit o només espais com a EMPTY (409), diferent de MISSING, AMBIGUOUS, INVALID i UNAVAILABLE. La vigència, la detecció exacta de durades duplicades, els cèntims i la qualificació econòmica no canvien. Un zero explícit verificat és vàlid tal com ja establia el parser. El resultat EMPTY no publica el contingut brut de la fila.
- V9.26 indica «La tarifa de gestió vigent del curs d’origen no té cap import configurat. Cal completar-la a Intranet.» quan correspon. Botó secundari «Torna a consultar la tarifa» només davant una incidència de tarifa per al tipus 4, amb el mateix estil acordat i sense alterar altres seccions. Reutilitza el lector de destí existent i la invalidació de la revisió amb la mateixa edició; cap escriptura, no es manté cap import/ajust d'una consulta antiga. Continuar bloquejat fins al resultat vàlid. Tipus de canvi sense noves despeses manté el càlcul ordinari. No canvia cap política de confirmació.
- A la pàgina compartida només es modifica la versió JS UC071. Comparada amb main recent, preserva les modificacions alienes de factures i Gestió de diners. No es canvien CSS, shell, propietaris ni ACL.

## Validació

**PROVAT:** Node check dels dos JS i `course-change-v9-read-review.cjs` / `course-change-v9-partition.cjs` PASS; regressió MISSING → EMPTY amb reconsulta del mateix destí, bloqueig fins a verificació i zero explícit vàlid. Són casos aïllats de test, no dades ni simulacions en producció. Proves de classificació PHP ampliades (NULL, buit i espais, format invàlid), no executades: PHP CLI no disponible a l'entorn de treball.

**DEV:** última prova autenticada 9.25; aquesta visita retorna 401, sessió caducada. 9.26 i PHP nous NV. El resultat SQL aportat per Meriem és evidència separada, no execució del candidat. Perfil d'escriptura WEB absent a la darrera prova, acreditació real FAC044 i Moodle, historial poblat i efectes de confirmació NV. No desplegat per aquesta PR.

## Següent pas sense Bash

Consultar el mateix paràmetre a la BD INTRA original autoritzada, des de phpMyAdmin, només lectura:

```sql
SELECT TIPUS, QUOTE(VALOR) AS valor_exacte, DATAI, DATAF
FROM params
WHERE PARAM = 'despeses-gestio'
  AND DATAI <= CURRENT_TIMESTAMP
  AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP);
```

Amb els imports reals confirmats, preparar només la correcció de les files vigents de DEV per l'operador autoritzat; no copiar secrets, no modificar producció, no assignar zeros ni imports per aproximació. Verificar a la configuració existent de hosting si el perfil dedicat `SIF_TRANSITIONAL_COURSE_CHANGE_INTRA_DEV_USER` i `SIF_TRANSITIONAL_COURSE_CHANGE_INTRA_DEV_PASSWORD` està configurat (sense publicar valors). El perfil real, grants estrictes i diaris requereixen qualificació del propietari; no substituir-los per un usuari de lectura ni activar flags.

NO GO operatiu fins a tarifa configurada, perfil i propietaris acreditats, desplegament autoritzat i proves DEV reals.
