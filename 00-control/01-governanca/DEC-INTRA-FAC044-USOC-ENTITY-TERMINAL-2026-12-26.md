# DEC-INTRA-FAC044-USOC-ENTITY-TERMINAL-2026-12-26

**ACORDADA expressament per Meriem, 26/12/2026**: completar el circuit
d'autorització, rectificació i registre de devolucions de la quota de l'entitat
USOC des de Gestió de devolucions, integrar main en mode transitori i no activar
cap flag. Desenvolupament candidat DEV; verificació física NV, desplegament NV.

Continua DEC-INTRA-SPECIALIST-NOTICES-USOC-FAC044-2026-12-26. No s'altera
el productor UC013, la seva separació d'alumne/entitat, la relació USOC_ENTITY
ni la factura fiscal original. El propietari FAC044 requereix el journal
UC013 completat, accés a l'expedient, versió esperada i compte de factura
immutable sota FLOW. Reutilitza els flags i rols UC013/UC028/UC074/UC005 existents,
HMAC i CSRF. SIF és propietari monetari i fiscal; cap lot de matrícula, crèdit,
PAGAMENT WEB, autoexecució bancària o simulació.

* Decisió humana econòmica expressa: retorn zero, total o parcial, amb motiu i
  tractament documentat de la diferència. Si només restava revisió fiscal,
  no es crea una nova autorització monetària.
* Decisió fiscal independent: conservar la resolució UC013 prèvia, o resolució
  expressa sense efecte fiscal, o classificació UC074 amb tipus i mode explícits,
  fonament i fets documentats. UC005 previsualitza i confirma la rectificativa;
  la factura/relació i audit immutable permeten recuperar ACK sense reemetre.
  No es deriva tipus ni import fiscal de l'import del retorn. Els límits del
  motor fiscal existent es mantenen (substitució amb import final no nul;
  anul·lació íntegra via diferències negatives si el criteri fiscal ho autoritza).
* Pagament REFUND només amb evidència UC028 signada, importada i acreditada
  SETTLED, TPV o transferència. Entrada del justificant privat per empremta;
  previsualització vinculada a expedient/versió/operador/evidència. El contracte
  especialitzat exigeix que l'atestador identifiqui el titular directe ENTITY
  amb ref NIF:<NIF fiscal immutable en majúscules>, i els CHARGE originals
  exactes de la factura; el NIF tot sol no és prova de propietat. Aquest
  contracte és una decisió tècnica conservadora, no un nou criteri fiscal.
  Qualsevol rebut històric, propietat indirecta, crèdit o compte ambigu resta
  en revisió, sense inferència ni escriptor alternatiu.
* Confirmació atòmica de pagament, claims externs i event FAC044 amb import,
  UUID i hash d'evidència. Retorns parcials successius fins a l'autorització;
  no es registra dues vegades la mateixa referència. L'historial acredita SIF,
  no una projecció WEB. Les funcions genèriques de matrícula continuen denegades.
* La quota USOC continua limitada al DEV transitori qualificat, amb flags OFF
  segons configuració efectiva no modificada. No s'executen migracions, ni
  enviaments AEAT/SMTP, ni operacions reals durant aquesta implementació.

Alternatives descartades: sumar el saldo al de l'alumne; crear una factura o
devolució manual directa; decidir automàticament tipus fiscal; acceptar un
justificant sense atestació independent; tractar un REFUND com una transferència
bancària executada. Criteris fiscals concrets i justificacions són responsabilitat
del rol fiscal autoritzat (PENDENT VALIDACIÓ FISCAL dels supòsits).

Evidència local: 20 proves de decisió i abast de rebut sense BD
`sif/tests/usoc-entity-fac044-terminal-no-db.php` PASS; PHP WASM lint dels
fitxers modificats PASS, Node --check PASS. MySQL8, bloqueigs concurrents,
fiscal issuance/ACK recovery, rebuts signats reals, navegador, ACL i DEV/PRE/PROD
NV, a provar després de migració. Prova de recuperació: interrompre després
del COMMIT UC005 i abans de l'ACK FAC044; consultar exactament la mateixa
rectificativa. Repetir dos retorns parcials, rebut duplicat, altre titular,
altre invoice i canvi de saldo abans de confirmar; tot ha de fallar sense
moviment addicional quan no coincideix el compte. Provar resolució sense retorn
i tipus S/I davant fiscalitat acreditada. No GO operatiu amb aquesta PR sola.
