# UC071 · DEV V9.29: permís físic del diari d'avisos (30/12/2026)

**Abast:** AL-010/AL-011, només Canvi de curs. `main` consultat: `0abd9a8fc0ba1bda2e1f5f3fda1e11e6c068b775`; V9.29 integrada a #2864. Evidència de navegador DEV autenticada; sense dades personals, secrets ni escriptures.

## Reprova real

- Recurs servit: `/js/alumnes-canvi-curs.js?ver=9.29-uc071` (V9.29 real a DEV).
- Inscripció impagada de gener 2027 → curs/edició de febrer 2027, selecció dinàmica, 72,00 € pendents, despeses 0, motiu «Primer canvi».
- «Continuar per previsualitzar»: operatiu. Revisió accessible. Confirmació desactivada amb el missatge «El compte WEB existent no té algun dels permisos necessaris sobre el diari d’avisos d’INTRANET DEV. Referència: UC071 · NOTICE_2 · 1142.»
- Aquest resultat supera el bloqueig de sessió V9.28 en aquesta prova. El codi identifica la prova nativa següent (EXPLAIN amb paràmetres, no DML):

```sql
UPDATE intra_dev.intra_course_change_notice_2007
SET progress=?,revision=revision+1
WHERE event_id=? AND scope_sha256=? AND manifest=? AND revision=?
```

El servidor denega aquesta operació al compte WEB canònic; no s'ha pogut acreditar la resta de qualificació que segueix després de NOTICE_2 (inclòs NOTICE_1). No és una tarifa buida ni una credencial addicional absent. No s'ha confirmat cap canvi, ni generat cobrament, factura, canvi Moodle, ni enviat correu. Execució terminal, execució privada PAY/SIF, recuperació i enviament SMTP: **NV/NO GO**.

## Resolució operativa proposada, no executada

[Decisió de reutilització del compte WEB](../../../00-control/01-governanca/DEC-INTRA-UC071-WEB-REUSE-2026-12-30-01.md) i [propietat de la taula INTRA](../../../00-control/01-governanca/DEC-INTRA-TABLE-OWNERSHIP-2026-12-28-01.md): mantenir el mateix compte existent, la taula en INTRA i la validació/ACK atòmics amb el diari WEB. No eliminar la guarda, no moure la taula ni crear comptes. La configuració de credencials no crea permisos SQL.

Si l'administració del hosting permet assignar permisos acotats a l'usuari **existent**, identificar la seva parella real usuari/host al panell; en una sessió autoritzada del compte WEB es pot consultar `SELECT CURRENT_USER();` i `SHOW GRANTS FOR CURRENT_USER();` (no cal revelar el resultat complet ni contrasenyes). Contrast de permisos mínims del **diari d'avisos**, a l'esquema DEV, sense afegir privilegis globals:

```sql
-- Plantilla per a l'administrador autoritzat; NO executar literalment.
-- Substituir les dues etiquetes pel principal existent verificat.
GRANT SELECT ON `intra_dev`.`intra_course_change_notice_2007`
  TO '<USUARI_WEB_EXISTENT>'@'<HOST_EXISTENT>';
GRANT INSERT (`event_id`,`manifest`,`progress`,`revision`,`scope_sha256`)
  ON `intra_dev`.`intra_course_change_notice_2007`
  TO '<USUARI_WEB_EXISTENT>'@'<HOST_EXISTENT>';
GRANT UPDATE (`progress`,`revision`)
  ON `intra_dev`.`intra_course_change_notice_2007`
  TO '<USUARI_WEB_EXISTENT>'@'<HOST_EXISTENT>';
```

Són els permisos del diari que ja recull la [plantilla de perfil](../../../sif/database/permissions/transitional-dedicated-web-writers.sql.example), aplicables al principal reutilitzat si l'administradora ho autoritza i només si manquen. No afegir DELETE, DDL, GRANT OPTION ni permisos sobre tota INTRA. No canviar el perfil COURSE_CHANGE_SIF ni l'allocator IDPAG. L'error observat només acredita la denegació UPDATE; els altres drets s'han de contrastar, no donar per absents.

Si el hosting no permet accés a aquesta taula des del principal WEB existent, cal una decisió expressa d'arquitectura abans de substituir l'atomicitat acordada; no fer fallback a dues connexions/commits sense garanties. La verificació següent és repetir previsualització per comprovar tots els probes, després una execució DEV acotada autoritzada amb verificació WEB/PAY/SIF/Moodle, historial i correus. No activar flags, desplegar, executar grants ni migracions en aquesta PR.

## Estat

V9.29 desplegada a DEV (recurs i diagnòstic observats), selecció/càlcul/revisió verificats en el cas indicat. **Canvi de curs complet: pendent.** PR només documental; cap canvi funcional o visual, prova automàtica nova, ni operació de negoci.
