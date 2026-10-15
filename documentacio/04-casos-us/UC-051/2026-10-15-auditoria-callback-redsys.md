# UC-051 — Callback Redsys denegat, duplicat, tardà o contradictori

**Tall verificat:** `main@6f72def5b5b638e0582733a174190da7717bd9c6` (15/10/2026). **Estat:** PARCIALMENT IMPLEMENTAT; NO-GO de certificació E2E/hosting. Aquesta consolidació documental no certifica execució de tests ni desplegament.

## Regla vigent i precedència

Aplicar DEC-REDSYS-2026-10-12-01 i DEC-REDSYS-REVIEW-FIRST-2026-10-12-01, descrites a [Callbacks caducats](../../03-contractes-i-integracions/REDSYS-CALLBACKS-CADUCATS-2026-10-12.md), i les decisions canòniques del registre. La fitxa [uc-051.md](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-051.md) i l'[UML integrat històric](../../../documentacio-pendent-validacio/07-uml-integrat/uc-051-callback-redsys-anomal.md) són antecedents que s'han de revalidar: les afirmacions antigues «sense control EXPIRES_AT» i «duplicat sempre reencuat» queden **SUPERADES PER** el receptor integrat després de #660 i #698. No s'esborra l'històric.

## Recorregut executiu inspeccionat al SHA

1. `sif/public/api/redsys/callback.php`: només POST; carrega configuració i PDO, verifica signatura i merchant mitjançant `RedsysSignatureValidator`. Les notificacions comprovades amb clau V1 retirada van a quarantena; no al worker fiscal modern.
2. S'adquireix secció crítica per `DS_ORDER`; `RedsysSignedCallbackEvidenceRepository::archiveVerified` conserva evidència signada en commit separat abans del processament canònic. Fallades conegudes d'intenció absent, mismatch o contradicció provoquen `REVIEW` i incidència amb motiu tipificat. La resposta HTTP final depèn de `JsonResponse`; no s'ha verificat la recepció real pel banc.
3. `RedsysCallbackService` compara import, divisa i terminal amb `redsys_payment_intent` sota `FOR UPDATE`. Primera autorització amb intenció no `PENDING`, caducada o `EXPIRES_AT` malformat: `redsys_notifications.REVIEW`, intenció `REVIEW`, incidència idempotent, **cap job**. `EXPIRES_AT=NULL` històric no constitueix caducitat.
4. Denegació bancària: notificació `ERROR`, cap job automàtic. Primera autorització coherent i vigent: notificació `VALIDATED` i `redsys_callback_queue` encolada. Duplicat de contingut equivalent: preserva notificació i consulta job existent **sense recrear-ne un d'absent**. Contradicció de la mateixa `DS_ORDER`: rollback del receptor i incidència; la capa HTTP conserva l'evidència prèviament arxivada.
5. `sif/scripts/process-redsys-callback-queue.php`, `RedsysCallbackWorker` i `RedsysCallbackDispatcher` són el límit posterior de la UC-051, no una prova que una factura, CHARGE, assignació, document, correu o AEAT s'hagin completat. Les sortides terminals requereixen UUID i comprovació específica per UC-003/052 i canal. La conciliació de CSV i operacions d'altres DS_ORDER no queda resolta per deduplicació d'ordre.

## Fronteres obertes

- Un callback amb signatura i import vàlids no prova, per si sol, que una inscripció continuï essent elegible ni que la mateixa venda no hagi estat coberta mitjançant factura d'empresa o una altra DS_ORDER. S'ha d'acreditar la relectura/serialització de cobertura **abans d'efectes fiscals** per cada handler; no afirmar guard transversal executat només perquè el receptor retorna `VALIDATED`. Depèn de UC-006/021 i dels fronts de conciliació/worker. No implementar un segon guard competidor aquí.
- Un reintent denegat i un nou intent acceptat amb DS_ORDER diferent no són un duplicat. REVIEW preserva un possible ingrés i exigeix conciliació; no implica automàticament factura ni devolució.
- L'endpoint actual arxiva el payload signat abans de detectar incompatibilitat; la seva classificació exacta i les incidències han de revalidar-se amb SQL i permisos reals. No publicar PAN/CVV, signatures completes ni credencials.
- Projecció WEB, SMTP/outbox, PDF/QR, AEAT i recuperació de worker pertanyen a UC consumidores: cap efecte d'aquests es declara verificat per aquesta fitxa.

## Inventari de consolidació (main vs origen)

| Fitxer / font | Estat al tall | Observació |
| --- | --- | --- |
| `sif/public/api/redsys/callback.php` | **Ja consolidat** | Verificació + evidència signada/quarantena; manca E2E HTTP |
| `sif/src/Service/RedsysCallbackService.php` | **Ja consolidat** | Caducitat, REVIEW i replay sense segon enqueue |
| `sif/src/Repository/RedsysNotificationRepository.php` | **Ja consolidat** | Compara hash i camps de notificació per DS_ORDER |
| `sif/src/Repository/RedsysCallbackQueueRepository.php` | **Ja consolidat** | Cua i consulta de job; worker s'audita a UC-052 |
| `sif/src/Repository/RedsysPaymentIntentRepository.php` | **Ja consolidat al receptor** | Contrastar transició REVIEW i SQL d'entorn |
| `sif/src/Repository/RedsysSignedCallbackEvidenceRepository.php` | **Ja consolidat al receptor** | Journal signat independent |
| `sif/tests/Integration/RedsysCallbackTest.php` | **Ja consolidat com a font de prova** | No acredita execució al present tall |
| `documentacio-pendent-validacio/06-fitxes-funcionals/uc-051.md` | **Substituït com a descripció executable** | Conservar com a font històrica; cap promoció literal |
| `documentacio-pendent-validacio/07-uml-integrat/uc-051-callback-redsys-anomal.md` | **Pendent de revalidació** | Alguns límits de caducitat/replay ja no descriuen main |
| `codi-drive/` i `original/` | **Pendent de determinar per aquest subconjunt** | No s'han localitzat homòlegs directes amb els noms del receptor canònic; no s'infereix absència de lògica legacy d'altres noms |

## Proves i qualificació

**Revisió estàtica:** PASS parcial per a receptor, repositori de notificació, endpoint i contracte de caducitat; inspecció del codi de `main` als SHA citats. **Proves PHP/MySQL executades en aquesta auditoria:** NO EXECUTAT. Existeix `php sif/tests/run-redsys-callback-review-tests.php`, que requereix BD de test i obre un lock; no executar-lo sobre `sif_dev` ni sobre cap BD amb dades. Les 65 proves històriques de #660 no substitueixen una execució sobre aquest SHA. **CI, HTTP Redsys, concurrència real, recuperació, SMTP, fiscalitat i hosting:** NO EXECUTAT / NO VERIFICAT.

**Bateria pendent en BD efímera:** signatura invàlida, merchant incorrecte, ordre absent, import/divisa/terminal mismatch, denegació, replay idèntic queued/processed, replay contradictori, primera autorització expirada/REVIEW, entrada V1 retirada, journal persistent després de rollback, errors de journal/incidència, ordre amb intent de l'empresa previ, baixa/canvi de curs i dues DS_ORDER amb mateix IDPAG. Verificar una única factura/CHARGE/assignació quan el worker acaba; cap efecte fiscal en REVIEW.

## PR i dependències

#660/#698 són antecedents del control de caducitat/REVIEW ara observable a main. #852 i #681 són fronts de dependència per cobertura i revocacions: **no copiar-ne funcionalitat ni considerar-la integrada sense revisar SHA i estat de fusió**. Les PR que modifiquen handlers/worker compartits es reconcilien abans de crear un patch competidor. Aquest lot documenta el perímetre de UC-051 sense modificar les vies econòmiques o fiscals.
