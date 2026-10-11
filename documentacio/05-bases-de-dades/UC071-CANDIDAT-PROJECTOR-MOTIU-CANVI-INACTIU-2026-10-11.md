# UC-071 · Projector de motiu de canvi de curs incorporat com a candidat (11/10/2026)

Origen: PR #554. Aquest lot incorpora **únicament** `intranet/CourseChangeReasonProjector.php` i un test PHP de normalització, sense handlers ni crides automàtiques.

## Contracte de dades
- Entrada de SIF amb `status=COMPLETED`, `uuid_event` canònic, `source_enrollment_id` / `target_enrollment_id` positius **diferents**, `reason`, `actor_id`, `correlation_id` i `reason_code` opcional.
- `normalize()` és una funció pura i falla tancat si l'estat no és final, els IDs no són vàlids o els textos són absents/fora de límit.
- `persist(mysqli, event)` està **sense caller actiu**. Si en el futur s'invoca, requereix `motiu_canvi.SIF_UUID_EVENT` amb clau UNIQUE, transacció INTRA, verificació del registre repetit i rollback si el mateix UUID canvia de contingut. Ni el PHP ni un segon sistema estableixen cap FK entre BDs.
- `ANTIBUG=0` és marcador llegat sense taxonomia reconeguda, no el motiu ni l'actor original. El motiu i l'actor han de provenir de l'operació original SIF, mai de l'operador que reintenta.

## Límits i passos abans d'activar
1. Executar els diagnòstics read-only d'`intra_dev` ja integrats a `main` via #595, comparar amb l'estat real i confirmar camps/índex de `motiu_canvi`.
2. Aplicar només la migració **additiva apropiada després de revisió física** i reproduir MySQL en base descartable. No fer greenfield ni `DROP` sobre una BD poblada.
3. Executar `php -l intranet/CourseChangeReasonProjector.php` i `php intranet/tests/test-uc071-course-change-reason-projector.php` i proves de transacció, concurrència i payload conflictiu.
4. Integrar l'endpoint d'INTRA i les respostes originals SIF de la resta de #554 només després de verificar `COMPLETED`, actor, permisos, CSRF, retries i incidències de divergència.
5. Validar E2E WEB/INTRA/SIF i PRE abans de producció. **No hi ha emmagatzematge ni registre administratiu actiu amb aquest lot.**

Aquest lot és **parcial**. La PR #554 continua oberta per migracions, endpoint, serveis i proves integrades. No executar el `persist()` fins que la BD compleixi el contracte.
