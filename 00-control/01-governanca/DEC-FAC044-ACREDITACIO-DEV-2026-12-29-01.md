# DEC-FAC044-ACREDITACIO-DEV-2026-12-29-01 · Consulta econòmica i acreditació real

**Data:** 29/12/2026. **Aprovació:** Meriem demana verificar el desplegament #2718,
acreditar escriptors i titularitat i integrar amb main sense activar flags.
Confirma explícitament mantenir l'acreditació real per a operacions econòmiques
(no simular-la). Es conserva DEC-FAC044-PROJECTION-OWNER-2026-12-28-01.

## Evidència DEV observada, no simulada

Consulta d'alumne: onze inscripcions carregades. La matrícula IA ID 125459
mostra cobrament WEB de 80 € i un lot SIF de 80 €, amb 80 € reservats al
circuit de devolucions. Això **no certifica** 80 € disponibles ni el titular.
El saldo disponible continua indeterminat. El log de PAY comunicat per
Meriem és `SIF_STUDENT_WALLET_READ_REVIEW reason=OWNER_PERMISSIONS_UNSAFE
ref=3ca0b91eaddb7534` (01:14). Confirma que no existeixen el manifest
privat CUR010, els inventaris, els casos NDJSON ni el propietari de
transferència opcional. No s'ha escrit cap moviment, certificat o expedient.

## Implementació

- Manté els permisos exigits al fitxer de configuració PHP i al directori
  privat: el runtime no pot escriure-hi. Diagnòstic intern segur per component
  (`DIRECTORY_UNSAFE`, `DIRECTORY_WRITABLE`, `FILE_WRITABLE`, etc.).
- La qualificació FAC044 registra el motiu fix precís i no dona per vàlids
  uns casos NDJSON arbitraris encara que coincideixi l'empremta. CUR010
  manté la seva política de runtime i de qualificació ja aprovada.
- La consulta, **només** si no existeix el propietari opcional de
  transferència (no si existeix però és insegur o invàlid), reutilitza
  les aprovacions de rebuts gestionats amb font signada i la custòdia
  comptable actual V1/V2/V3, amb les comprovacions canòniques de cada
  lot/membre. No crea consentiment de destí.
- Protecció nativa limitada a matrícula individual activa amb un
  `CURS_PAYMENT` real i cobrament confirmat; el total contractual congelat
  ha de coincidir amb preu WEB, edició, identificadors i rebut.
  Totes les operacions confirmades trobades han de coincidir. No
  s'infereix protecció dels casos X/C, grups o absència de cotització;
  continuen requerint decisió o font real independent. La branca de
  retenció nativa existent queda intacta.
- El preflight PAY DEV existent ofereix una comprovació FAC044 darrere
  del mateix token i host. Utilitza connexions existents, comprova dues
  sessions físiques, esquema i release, qualificació i contenció d'un
  mutex aleatori **no comercial**. No acredita cap escriptor real ni
  titular: torna explícitament NOT_TESTED_BY_THIS_DIAGNOSTIC.
- No hi ha DDL, canvi de credencials, flags, ACL, assentament, factura,
  ni efecte econòmic/fiscal. No canvia la maqueta.

## Contracte privat d'acreditació

Els artefactes previs `cur010-php-admission-proof.json`,
`cur010-php-admission-<canal>.json` i
`cur010-php-admission-writer-cases.ndjson` continuen sota `private/config`,
privats i només de lectura pel runtime. Amb el directori 0550 i el PHP 0440
(on el grup de PHP tingui lectura), els fitxers d'evidència poden ser 0400
amb l'accés de lectura correcte. No substituir ni crear una aprovació
artificialment. El revisor ha de confirmar els inventaris desplegats,
els tests i les exclusions, no un simple scan de repositori.

Cada inventari de canal, a més de la informació operativa existent, declara
`fac044_writers` com una llista de registres amb `group` i `entrypoint`
identificable, inclosos els accessos exclosos. Cada entrada exigeix exactament
un registre NDJSON de `scope=FAC044`, `channel`, `group`, `entrypoint`,
`inventory_sha256`, `server_uuid`, `pay_release_sha256`, `observed_at`
(epoch dins dels set dies previs a la revisió), `evidence_sha256` i
`evidence_ref` (referències al registre de prova real sota custòdia).
Per a `CONTENTION_VERIFIED`: dues sessions diferents,
`contender_blocked=true`, `contender_after_release=true`,
`business_effects=false`, `lock_family` CURS/UC014/WEB_CANCEL i
`contender_request_ref`. Per a `EXCLUDED`: exclusió documentada
READ_ONLY/DISABLED/REMOVED/ACCESS_REVOKED; SQL extern només DISABLED o
ACCESS_REVOKED. Calen els grups FAC044_REFUND, FAC044_TRANSFER, CUR010,
UC071, INTRANET_MONEY, PAY_CALLBACKS, WEB_PAYMENTS provats amb contenció
real; CRONS, EXTERNAL_SQL, ALUMNE i TUTOR han de quedar inventariats i
verificats o exclosos amb evidència. Manté la secció `fac044_projection`
del manifest original i la seva empremta exacta. La validació de format i
vincles no substitueix la verificació del revisor dels originals.

## Estat

**IMPLEMENTAT i PROVAT sense BD:** 21 casos nous de validació de testimonis
i cotització, 19 casos propietari natiu, 164 assercions wallet i prova de
fence compartit. Les dades de test són sintètiques, no aprovacions.
**DEV real:** #2718 desplegada segons Meriem; consulta verificada però
disponibilitat no acreditada (permisos i evidències pendents). **NV** per
al nou candidat fins a FTP i preflight. Sense accés al servidor, no es
poden certificar els processos desplegats, l'exclusió real de SQL extern,
les aprovacions comptables ni la titularitat de rebuts històrics.


**Complement 29/12/2026:** [verificació real després de #2754 i correcció de cobertura](DEC-FAC044-VERIFICACIO-PERMISOS-DEV-2026-12-29-01.md). Cal inventariar i observar o excloure explícitament cada parella grup/canal (CUR010, FAC044_REFUND, FAC044_TRANSFER, UC071 entre INTRANET i PAY; WEB_PAYMENTS entre WEB i PAY), no només una entrada per grup. La prova viva d'almenys una entrada dels grups obligatoris continua exigida. No es redueixen els requisits de l'acreditació ni es certifica cap cas amb una prova aïllada.

**Complement aprovat 29/12/2026:** [perfil FAC044 amb esquema WEB original](DEC-FAC044-ESQUEMA-WEB-ORIGINAL-2026-12-29-01.md). Queda substituïda l'exigència FAC044 dels índexs estrictes per la nova empremta específica amb verificació exacta de l'abast real; CUR010 estricte segueix intacte. La sessió INTRANET està restaurada, el saldo segueix REVIEW de procedència. No s'ha acreditat cap escriptor ni titular amb el diagnòstic.
