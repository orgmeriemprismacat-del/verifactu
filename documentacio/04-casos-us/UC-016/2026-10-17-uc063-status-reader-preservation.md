# UC-016 / dependència UC-063 · Preservació del lector d'estat canònic (17/10/2026)

**Contracte de referència:** `main:sif/src/Service/RedsysCoursePaymentStatusService.php@9382c59182d32a516ba325e37f96e893ac961d36` (#1019 MERGED). La branca d'integració GRUP #976 conservava abans el blob `eb6c9b1e026c8592686b0b07f5cf101bdb2359b6` (lector antic de 204 línies); l'actualització selectiva d'aquest únic fitxer recupera el **blob exacte de main de 400 línies**, sense substituir el worker, el manifest ni les decisions de GRUP.

## Per què era imprescindible

L'antic lector no tenia els guards d'identitat canònica `assertLiteralOrder`/`requireCanonicalIdpag`, concordança `SIGNATURE_VALID`, import congelat/banc EUR-terminal-resposta, enllaç de job `UUID_INTENT/NOTIFICATION_ID` i `RESULT_JSON.ok=true` amb UUIDs de cobrament/factura. Una fusió de la classe antiga sobre main podria provocar falsos CONFIRMED/REJECTED/PROCESSING davant de rebut fals, alias de col·lació o job contradictori. Aquesta nota **SUPERADA PER la preservació selectiva** només la descripció de la classe com a encara pendent de recuperar; no tanca la PR global GRUP.

## Proves i pendents

- **PASS de revisió estàtica:** blob candidat de la classe compartida exactament igual al de main; no cal mantenir una variant competidora.
- **NO EXECUTAT:** proves nadiues UC-063/UC-112 contra la branca #976 completa, MySQL, Redsys i conciliació GRUP/worker. El fitxer restaurat no certifica les altres dependències del manifest ni E2E.
- Després de qualsevol reconciliació posterior de #976, confirmar de nou que aquest blob no retrocedeix i provar status CURS/USOC, KO signat, quarantena journal, import/identitat i job terminal contradictori.

Estat: IMPLEMENTAT EN PR / PRESERVACIÓ CANÒNICA / NO MERGED / NO DEPLOYED. Cap DDL, bandera o migració executada.
