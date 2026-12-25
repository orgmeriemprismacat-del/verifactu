<?php
declare(strict_types=1);

/**
 * Minimal, actor-bound recovery journal for the independent manual-invoice
 * entity editor. Stores only an opaque command UUID and SHA-256 digest, never
 * NIF, email, addresses or the original request body in the PHP session.
 *
 * A dispatched command cannot be replaced until an Intranet audit confirms
 * its durable result. No expiry/absence is proof that a COMMIT did not occur.
 */
final class ManualInvoiceEntitySessionJournal
{
    private const KEY = '_intra_manual_entity_command';
    private const TTL = 7200;

    public static function reserve(array &$session, string $actor, array $request): void
    {
        self::checkActor($actor);
        self::checkCommand($request);
        $id = strtolower($request['command_id']);
        $hash = self::digest($request);
        $prior = self::current($session, $actor);
        if ($prior !== null) {
            $stored = $session[self::KEY];
            if ($prior['state'] === 'DISPATCHED') {
                if ($stored['command_id'] !== $id
                    || !hash_equals($stored['request_sha256'], $hash)) {
                    throw new RuntimeException(
                        'Cal conciliar la comanda d’entitat original abans de començar-ne una altra',
                        409
                    );
                }
                return; // Idempotent replay of exactly the same command.
            }
            // A completed command cannot be redefined under its previous UUID.
            if ($stored['command_id'] === $id
                && !hash_equals($stored['request_sha256'], $hash)) {
                throw new RuntimeException(
                    'Identificador d’entitat completat reutilitzat amb dades diferents',409
                );
            }
        }
        $session[self::KEY] = [
            'actor' => $actor, 'command_id' => $id, 'action'=>$request['action'],
            'request_sha256' => $hash, 'at' => time(),
            'state' => 'DISPATCHED',
        ];
    }

    public static function complete(
        array &$session, string $actor, array $request, array $result
    ): void {
        self::checkActor($actor);
        self::checkCommand($request);
        $entry = $session[self::KEY] ?? null;
        if (!is_array($entry) || ($entry['actor'] ?? null) !== $actor
            || ($entry['command_id'] ?? null) !== strtolower($request['command_id'])
            || !is_string($entry['request_sha256'] ?? null)
            || !hash_equals($entry['request_sha256'], self::digest($request))) {
            throw new RuntimeException('La comanda d’entitat no coincideix amb la reserva', 409);
        }
        self::finish($session, $actor, (string) $request['command_id'], $result);
    }

    /** Complete only after matching the actor's immutable Intranet audit. */
    public static function reconcile(
        array &$session, string $actor, string $commandId, array $result
    ): void {
        self::finish($session, $actor, $commandId, $result);
    }

    public static function current(array $session, string $actor): ?array
    {
        $entry = $session[self::KEY] ?? null;
        if (!is_array($entry) || ($entry['actor'] ?? null) !== $actor
            || !in_array($entry['state'] ?? null, ['DISPATCHED','COMPLETED'], true)
            || !is_string($entry['command_id'] ?? null)
            || preg_match(
                '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
                $entry['command_id']
            ) !== 1
            || !is_string($entry['request_sha256'] ?? null)
            || preg_match('/^[0-9a-f]{64}$/D', $entry['request_sha256']) !== 1
            || !is_int($entry['at'] ?? null)
            || $entry['at'] > time()
            // A lost ACK is NOT resolved by elapsed time. Keep DISPATCHED
            // recoverable throughout the authenticated PHP session.
            || ($entry['state'] !== 'DISPATCHED'
                && time() - $entry['at'] > self::TTL)) {
            return null;
        }
        $out = ['command_id' => $entry['command_id'], 'state' => $entry['state']];
        if ($entry['state'] === 'COMPLETED') {
            $out['entity_id'] = $entry['entity_id'] ?? null;
            $out['revision'] = $entry['revision'] ?? null;
            if(isset($entry['contact_hash']))$out['contact_hash']=$entry['contact_hash'];
        }
        return $out;
    }

    private static function finish(
        array &$session, string $actor, string $commandId, array $result
    ): void {
        $entry = self::current($session, $actor);
        if ($entry === null
            || $entry['command_id'] !== strtolower($commandId)
            || !is_int($result['entity_id'] ?? null)
            || $result['entity_id'] < 1
            || !is_string($result['revision'] ?? null)
            || preg_match('/^[0-9a-f]{64}$/D', $result['revision']) !== 1) {
            throw new RuntimeException('No es pot acreditar el resultat d’entitat', 409);
        }
        if(($session[self::KEY]['action']??null)==='ADD_ENTITY_CONTACT'&&!isset($result['contact_hash']))
            throw new RuntimeException('Falta l’acreditació del responsable desat',409);
        if(array_key_exists('contact_hash',$result)){
            if(!is_string($result['contact_hash'])||preg_match('/^[a-f0-9]{64}$/D',$result['contact_hash'])!==1)
                throw new RuntimeException('Hash del responsable invàlid',409);
            $session[self::KEY]['contact_hash']=$result['contact_hash'];
        }else unset($session[self::KEY]['contact_hash']);
        $session[self::KEY]['entity_id'] = $result['entity_id'];
        $session[self::KEY]['revision'] = $result['revision'];
        $session[self::KEY]['state'] = 'COMPLETED';
        $session[self::KEY]['at'] = time();
    }

    private static function checkActor(string $actor): void
    {
        if ($actor === '' || strlen($actor) > 120
            || preg_match('/[\\x00-\\x1f\\x7f]/', $actor) === 1) {
            throw new InvalidArgumentException('Operador d’entitat invàlid', 422);
        }
    }

    private static function checkCommand(array $request): void
    {
        $allowed = ['action','command_id','entity_id','expected_revision','billing','contact'];
        if (array_diff(array_keys($request), $allowed) !== []
            || array_diff($allowed, array_keys($request)) !== []
            || !in_array($request['action'], ['CREATE_ENTITY','UPDATE_ENTITY','ADD_ENTITY_CONTACT'], true)
            || !is_string($request['command_id'])
            || preg_match(
                '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di',
                $request['command_id']
            ) !== 1) {
            throw new InvalidArgumentException('Comanda d’entitat invàlida', 422);
        }
    }

    private static function digest(array $request): string
    {
        return hash('sha256', json_encode(
            $request, JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES
        ));
    }
}
