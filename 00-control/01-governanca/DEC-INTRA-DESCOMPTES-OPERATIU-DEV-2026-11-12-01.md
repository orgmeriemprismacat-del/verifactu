> **SUPERADA PARCIALMENT PER [DEC-INTRA-DESCOMPTES-PANTALLA-ORIGINAL-2026-11-12-02](DEC-INTRA-DESCOMPTES-PANTALLA-ORIGINAL-2026-11-12-02.md):** Meriem demana restaurar les taules originals i traslladar l’històric a Dades/Històric. Es conserva el contracte d’autorització i els circuits existents. #1673 ja es va integrar a `1dd2f8c9773cd227a108371496d49ef1f02b03c3`; la descripció inferior és el tall històric anterior a aquella fusió.

# DEC-INTRA-DESCOMPTES-OPERATIU-DEV-2026-11-12-01

**Data:** 12/11/2026 (Europe/Madrid). **Decisió:** ACORDADA per Meriem.

## Sol·licitud i abast

La responsable demana: «intra-dev Consulta de descomptes no disponible o no autoritzada. prepara'l perque es pugui fer servir ja».
Es reprèn la PR #1673, encara no integrada, preservant la instrucció expressa
del 10/11: els permisos del personal provenen de `apartats.ROLS_VISUALITZAR`
i `apartats.ROLS_EDITAR`, sense una segona llista de rols per UC.

L'abast és preparar i integrar la correcció de codi per a INTRA DEV i les
fronteres SIF necessàries. No canvia imports, descomptes, classificació fiscal,
regles de concessions documentals, custòdia ni la validació manual dels casos.

## Regla implementada

1. La sessió existent es revalida; la fila exacta de `/alumnes/validar-descomptes/`
   concedeix consulta i, separadament, edició. Una política absent o duplicada
   no concedeix accés. Cap privilegi implícit per nom de rol o SUPERADMIN.
2. INTRANET signa una afirmació d'accés només després de consultar l'ACL. SIF
   torna a llegir l'usuari i `apartats` a `intra_dev`, de manera que una revocació
   entre les dues peticions s'aplica immediatament. Aquesta afirmació només
   cobreix les accions enumerades de Secretaria, no cobraments ni emissió fiscal.
3. Es conserva la concessió individual per expedient per als justificants.
   Les persones amb només consulta no veuen ni poden executar decisions.
4. La pantalla reutilitza el menú i els recursos visuals de la intranet. Les
   exclusions històriques del menú no anul·len l'ACL d'aquest apartat.
5. La cua de docent novell té consulta pròpia, CSRF independent d'USOC i
   recuperació amb el mateix identificador. La mutació WEB requereix un writer
   explícit, limitat a WEB-DEV i a les taules transaccionals del circuit.
6. La configuració privada es carrega abans dels flags; tenir accés al menú
   no activa automàticament un servei ni concedeix accés documental.
7. Els workers d’avisos recuperen el perfil SMTP original de Secretaria des
   de WEB.params, amb redirecció QA de DEV i cron privat. No s’altera el
   contracte de destinatari/cos ni es declara enviat un correu pendent.

## Alternatives descartades

- Afegir rols de Meriem a llistes d'entorn o retornar èxit sense consultar `apartats`.
- Restaurar el monòlit, els escriptors GET o els enllaços públics als justificants.
- Utilitzar les credencials de lectura com a fallback d'un writer no configurat.
- Donar per enviat un correu perquè la notificació és a la cua.

## Traçabilitat i estat

Continua `DEC-INTRA-DESCOMPTES-APARTATS-2026-11-10-01` i la PR #1673.
La restricció d'aquell lliurament que el limitava a auditoria queda **SUPERADA
PER aquesta continuació** pel que fa al codi ara completat i provat. Les
limitacions funcionals no resoltes es consignen explícitament al procediment
de desplegament; no es transformen en una afirmació de paritat global.

**DOCUMENTAT / IMPLEMENTAT:** aquest conjunt de canvis.
**PROVAT:** 411 comprovacions locals i sintaxi de 47 PHP / 8 JS correctes;
[procediment, resultats i límits](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-DESCOMPTES-POSADA-EN-SERVEI-2026-11-12.md).
**VERIFICAT AL HOSTING / DESPLEGAT:** no acreditat; la consulta HTTP inicial
de la ruta va reproduir el text d'error, sense disposar d'una sessió autenticada.

Fonts de rols a DEV: `usuaris.ROLS`. El mode normalitzat del laboratori només
és admès per `IntranetRbacAuthorization::assertLabMode()` en TEST; no s'unifiquen
ni s'amplien les assignacions de dues fonts diferents.
