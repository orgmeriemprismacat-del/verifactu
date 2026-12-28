# AL-021 · Aïllament de lectura i diagnòstic del gestor · 28/12/2026

Base immutable: `b42f1322dc9495d15bc420dfa9ead34a3289e7d7`. Complement de [l'evidència DEV observada](2026-12-28-pagador-verificacio-dev-bloqueig.md) i DEC-INTRA-2179-DEUTE-SIMPLE-20261218. Encàrrec: solucionar el bloqueig del gestor respectant l'abast transitori i els propietaris reals.

## Defecte corregit en el component específic

- El JavaScript del pagador modificava els camps `.v3-pending-value` i `.v3-pending-source` del panell de diners, tant abans de la petició com després d'una lectura del pagador. Això podia substituir el resultat independent, inclosa una lectura no acreditada, per un import WEB no conciliat. Ara el pendent WEB només es presenta al resum del pagador i no sobreescriu el panell compartit.
- La resposta READ de contacte distingirà denegació/conflicte d'indisponibilitat, sense exposar l'error intern del proveïdor ni dades personals. El client mostra missatge acotat i, en un 503, una referència de correlació només si compleix el format del controlador. Es mantenen la semàntica de resultat incert de SET/WITHDRAW_ACCESS/READ_RECEIPT i la recuperació exacta del resguard.
- Diagnòstic segur `INTRA_PAYER_V2_FAIL` amb etapes WEB_SCOPE, WEB_ELIGIBILITY, ECONOMIC_EVIDENCE, CONTACT_TRANSPORT i CONTACT_RESPONSE; classes/codis, sense DNI, IDPAG, SQL, imports ni credencials. L'assertMetadataEditAccess, ACL/OTP, abast WEB exacte, ordre únic, estat Inscrit [1], gates, confirmació i integracions existents es mantenen.

## Límit i causa del bloqueig DEV

El main ja incorpora DEC-INTRA-CONSULTA-ALUMNE-LECTURES-503-2026-12-28-01 (correcció transversal separada de les lectures, DEV candidata NV). No hi ha evidència que el hosting s'hagi actualitzat o de quina etapa causava l'error de detall Pagament en els casos revisats. El botó del pagador depèn de l'evidència econòmica completa i de `previewSource` (consulta opcional de curs/tarifa); aquesta darrera dependència pot ocultar l'accés quan el preu és ambigu o no disponible. El canvi de la crida al lector compartit requereix confirmar l'abast específic amb Meriem; no s'ha alterat aquest fitxer. Les dues matrícules observades a DEV són No inscrit [0]; l'escriptor SIF verifica `active=1` sota bloqueig. No s'ha ampliat l'elegibilitat ni simulat un cobrament o un saldo.
 
## Proves i resultat
 
- Node --check del JS PASS; `payer-v2-corrective.test.cjs` i `consulta-alumne-pay-invitation.test.cjs`, 12 blocs PASS (contractes estàtics i callbacks sense BD). Nova regressió de missatges/referències, absència de mutació de la projecció compartida i manteniment de regla activa.
- `intranet/tests/payer-v2-read-status.php` preparat per comprovar la classificació de resposta READ i la recuperació d'escriptura. PHP CLI no disponible en aquesta sessió; no executat. Sense prova de runtime PHP, MySQL, HTTP, visual Chromium, desplegament ni mutacions DEV.
- **NO GO operatiu:** desplegar només la candidata després d'una validació PHP i consultar una matrícula CURS individual Inscrit [1] amb IDPAG únic. Si persisteix el bloqueig abans del botó, obtenir `INTRA_DEV_ENROLLMENT_PAYMENT_READ_UNAVAILABLE` del hosting; si entra al gestor, contrastar les etapes `INTRA_PAYER_V2_FAIL` amb l'error del controlador. Cap activació de flag ni canvi d'esquema, propietaris, mandats, diners, PAY ni fitxers generals de Consulta alumne.
