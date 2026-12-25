# INTRA: tolerància de claus privades addicionals i diagnòstic DEV

**ID:** DEC-INTRA-RUNTIME-EXTRA-KEYS-2026-12-25-01
**Data:** 2026-12-25
**Estat:** ACORDADA expressament per Meriem («doncs fes aquests canvis i integra'ls amb el main, mantenint el mode transitori i sense activar cap flag»).
**Abast:** ACC-001, carregador INTRA, accés DEV. Sense canvis fiscals, SQL, ACL, sessió, dominis, ni secrets desplegats.

## Contracte
Una clau plana desconeguda, vàlida i única del fitxer privat no impedeix carregar les claus autoritzades. No s'importa mai al procés; s'avisa al log PHP privat, només nom acotat (20 avisos per càrrega, la resta recompte), mai valors. Es conserva l'allowlist existent i la precedència de l'entorn de procés. No es fan admissibles automàticament flags dels exemples que encara no ho eren, ni secrets de Moodle, ni variables de sistema. Els exemples són inventari, no activació. Es descarten tant el rebuig de tot el fitxer per claus addicionals com la importació indiscriminada. Els defaults i gates actuals es mantenen.

Els duplicats (també desconeguts), sintaxi no plana/malformada, valors de control i conflicte d'entorn continuen fallant abans de qualsevol exportació; SIF_ENV és obligatori. Fitxer privat, límits i aïllament es mantenen. Per a login DEV, els tres paràmetres DSN, USER i PASSWORD de cada lector consultat han d'estar presents i no buits. Al log privat s'indiquen els noms absents o la família de connexió i una categoria fixa; mai DSN, contrasenyes, SQL ni excepcions en brut. El JSON d'accés ara distingeix codis fixos de configuració/connexió; per a errors desconeguts conserva el 503 genèric amb etapa privada redaccionada. No es modifica el control d'accés a DEV/PRE/PROD ni l'autenticació.

Complementa DEC-ENV-INTRANET-SEPARATE-ROOTS-2026-10-30-02 i DEC-ENV-CODI-UNIC-MAIN-MULTIENTORN-2026-11-18-01. SUPERADA PER aquesta decisió només la regla anterior del carregador que rebutjava claus desconegudes ben formades; la prohibició d'importar secrets d'un altre canal es manté.

## Evidència i operació
- Codi: intranet/app/IntranetRuntimeEnvironment.php i IntranetDevAccess.php.
- Proves: `php intranet/tests/test-runtime-extra-keys-no-db.php` i `php intranet/tests/uc107_private_runtime_secretary_keys_no_db.php`, amb fixtures exclusivament sintètics. PHP natiu i HTTP/DB reals pendents; no es declara PASS sense execució.
- DOCUMENTAT i IMPLEMENTAT a la candidata; verificar integració per SHA/PR.
- VERIFICAT AL HOSTING / DESPLEGAT: NV. No es coneix el fitxer efectiu de DEV ni s'ha confirmat la causa concreta.
- Després de transferir els dos fitxers APP revisats a l'arrel privada d'INTRA DEV per FTPS, provar primer GET de login i després sessió/gestió; si falla, consultar codi JSON i log PHP privat. No activar flags; no mostrar logs o secrets al navegador. Si s'utilitza el comprovador temporal, els seus pins de fitxers requereixen reconciliació explícita; no eliminar la verificació.

**SUPERADA PARCIALMENT PER [DEC-INTRA-RUNTIME-ALLOWLIST-2026-12-25-01](DEC-INTRA-RUNTIME-ALLOWLIST-2026-12-25-01.md)** exclusivament pel que fa als noms exactes addicionals de consumidors revisats. No canvien la tolerància d'extras desconegudes, exclusions de secrets aliens, ni els controls de seguretat i diagnòstic.
