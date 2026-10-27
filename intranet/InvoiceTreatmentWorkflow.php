<?php
declare(strict_types=1);

/** Channel orchestration only. Classification, money and source checks belong to SIF. */
final class InvoiceTreatmentWorkflow
{
    public static function dispatch(string $uuid, array $input, array &$state, callable $view, callable $gateway, bool $canExecute): array
    {
        $action = $input['action'] ?? null;
        $allowed = match ($action) {
            'propose' => ['action', 'uuid_factura', 'billing', 'facts'],
            'approve', 'confirm' => ['action', 'uuid_factura', 'confirmed', 'view_token'],
            'context', 'status', 'load_approved' => ['action', 'uuid_factura'],
            'preview' => ['action','uuid_factura','view_token'],
            default => throw new InvalidArgumentException('Unknown treatment action', 422),
        };
        if (array_diff(array_keys($input), $allowed) !== [] || ($input['uuid_factura'] ?? null) !== $uuid) {
            throw new InvalidArgumentException('Invalid treatment request', 422);
        }
        // Repeat per-object authorization on every action, including recovery.
        $invoiceView = self::response($view($uuid));
        if (($invoiceView['invoice']['uuid_factura'] ?? null) !== $uuid) throw new RuntimeException('Invoice mismatch', 502);
        if (in_array($action,['approve','preview','confirm'],true)
            && (!is_string($input['view_token'] ?? null) || !is_string($state['view_token'] ?? null)
                || !hash_equals($state['view_token'],$input['view_token']))) {
            throw new RuntimeException('Review changed in another tab; reload status',409);
        }
        if (in_array($action, ['context', 'status'], true)) {
            $request = ['action' => 'proposal_status', 'uuid_factura' => $uuid];
            if (($state['context_kind'] ?? '') === 'APPROVED_RECTIFICATION') {
                $request = ['action' => 'approved_rectification_context', 'uuid_factura' => $uuid,
                    'classification_event_uuid' => $state['approved']['decision_event_uuid']];
            }
            $reply = $gateway($request);
            if ($request['action'] === 'proposal_status' && ($reply['_http_status'] ?? 200) === 403) {
                // An executor need not also be a UC074 approver. Read an already
                // approved context through the separate UC005 scope instead.
                $fallback = ['action'=>'approved_rectification_context','uuid_factura'=>$uuid];
                if (isset($state['approved']['decision_event_uuid'])) {
                    $fallback['classification_event_uuid'] = $state['approved']['decision_event_uuid'];
                }
                $reply = $gateway($fallback);
            }
            $remote = self::response($reply);
            self::accept($state, $remote);
            $decision = $invoiceView['fiscal_correction_decision'] ?? null;
            if (isset($state['approved']['decision_event_uuid']) && is_array($decision)
                && ($decision['event_uuid'] ?? '') === $state['approved']['decision_event_uuid']
                && ($decision['executed'] ?? false) === true) {
                $state['phase'] = 'COMMITTED';
                $state['execution'] = $decision['execution'] ?? null;
            }
            return self::publicState($state, $canExecute);
        }
        if (($state['phase'] ?? '') === 'UNKNOWN') throw new RuntimeException('Check execution status first',409);
        if (($state['phase'] ?? '') === 'COMMITTED' && !in_array($action,['propose','load_approved'],true)) return self::publicState($state,$canExecute);
        if ($action === 'load_approved') {
            self::accept($state,self::response($gateway(['action'=>'approved_rectification_context','uuid_factura'=>$uuid])));
            return self::publicState($state,$canExecute);
        }
        if ($action === 'propose') {
            if (($state['phase'] ?? '') === 'UNKNOWN') throw new RuntimeException('Check execution status first', 409);
            if (!is_array($input['billing'] ?? null) || !is_string($input['facts'] ?? null)) {
                throw new InvalidArgumentException('Recipient facts are required', 422);
            }
            $remote = self::response($gateway(['action' => 'propose_recipient_correction',
                'uuid_factura' => $uuid, 'billing' => $input['billing'], 'facts' => $input['facts']]));
            self::accept($state, $remote);
            return self::publicState($state, $canExecute);
        }
        if ($action === 'approve') {
            if (($input['confirmed'] ?? false) !== true || !isset($state['proposal_uuid'])) {
                throw new InvalidArgumentException('Confirm the server proposal first', 422);
            }
            self::accept($state, self::response($gateway(['action' => 'approve_proposal', 'uuid_factura' => $uuid,
                'proposal_uuid' => $state['proposal_uuid'], 'confirmed' => true])));
            return self::publicState($state, $canExecute);
        }
        if (!$canExecute) throw new RuntimeException('Rectification UI is disabled', 403);
        if (!isset($state['approved']['correction'], $state['approved']['decision_event_uuid'])) {
            throw new RuntimeException('An approved proposal is required', 409);
        }
        $approved = $state['approved'];
        $request = ['action' => $action, 'uuid_factura' => $uuid,
            'correction' => $approved['correction'], 'classification_event_uuid' => $approved['decision_event_uuid']];
        if ($action === 'confirm') {
            if (($input['confirmed'] ?? false) !== true || ($state['phase'] ?? '') !== 'PREVIEWED'
                || !is_string($state['fingerprint'] ?? null)
                || ($state['preview_expires_at'] ?? 0) < time()) {
                throw new RuntimeException('Explicit confirmation of a current preview is required', 409);
            }
            $request['expected_fingerprint'] = $state['fingerprint'];
            // If the response is lost, refresh status; never auto-submit another confirm.
            $state['phase'] = 'UNKNOWN'; $state['view_token'] = bin2hex(random_bytes(32));
        }
        if ($action === 'preview') {
            $state['phase'] = 'APPROVED'; unset($state['fingerprint'],$state['preview_expires_at'],$state['preview']);
        }
        $remote = self::response($gateway($request));
        if ($action === 'preview') {
            if (!is_string($remote['fingerprint'] ?? null)
                || preg_match('/^[a-f0-9]{64}$/D', $remote['fingerprint']) !== 1
                || ($remote['uuid_factura_rectificada'] ?? null) !== $uuid) {
                throw new RuntimeException('Invalid rectification preview', 502);
            }
            $state['phase'] = 'PREVIEWED'; $state['view_token'] = bin2hex(random_bytes(32)); $state['fingerprint'] = $remote['fingerprint'];
            $state['preview_expires_at'] = time() + 300;
            $state['preview'] = ['totals' => $remote['totals'] ?? null, 'fiscal_effect' => $remote['fiscal_effect'] ?? null];
        } else {
            if (($remote['uuid_factura_rectificada'] ?? null) !== $uuid || !self::uuid($remote['uuid_factura'] ?? null)) {
                throw new RuntimeException('Invalid rectification result', 502);
            }
            $state['phase'] = 'COMMITTED';
            $state['execution'] = ['uuid_factura_rectificativa' => $remote['uuid_factura'],
                'num_visible' => $remote['num_visible'] ?? null, 'document_status' => $remote['document_status'] ?? null];
            unset($state['fingerprint']);
        }
        return self::publicState($state, $canExecute);
    }

    private static function accept(array &$state, array $remote): void
    {
        $phase = $remote['state'] ?? null;
        if (!in_array($phase, ['NONE', 'PROPOSED', 'APPROVED', 'EXPIRED'], true)
            || ($phase !== 'NONE' && !self::uuid($remote['proposal_uuid'] ?? null)
                && !($phase === 'APPROVED' && ($remote['context_kind'] ?? '') === 'APPROVED_RECTIFICATION'
                    && self::uuid($remote['approval_context_uuid'] ?? null)
                    && ($remote['approval_context_uuid'] === ($remote['decision_event_uuid'] ?? null))))) {
            throw new RuntimeException('Invalid canonical proposal state', 502);
        }
        $next = ['phase' => $phase];
        if ($phase === 'NONE') { $state = $next; return; }
        if (isset($remote['proposal_uuid'])) $next['proposal_uuid'] = $remote['proposal_uuid'];
        if (($remote['context_kind'] ?? '') === 'APPROVED_RECTIFICATION') $next['context_kind'] = 'APPROVED_RECTIFICATION';
        $next['expires_at'] = $remote['expires_at'] ?? null;
        $next['classification'] = $remote['classification'] ?? null;
        $next['facts'] = is_string($remote['facts'] ?? null) ? $remote['facts'] : null;
        $next['billing'] = $remote['billing'] ?? ($remote['correction']['billing'] ?? null);
        $next['totals'] = $remote['totals'] ?? ($remote['correction']['fiscal'] ?? null);
        if ($phase === 'APPROVED') {
            if (!self::uuid($remote['decision_event_uuid'] ?? null) || !is_array($remote['correction'] ?? null)) {
                throw new RuntimeException('Missing approved SIF snapshot', 502);
            }
            $next['approved'] = ['decision_event_uuid' => $remote['decision_event_uuid'], 'correction' => $remote['correction']];
            if (array_key_exists('execution', $remote)) {
                $execution = $remote['execution'];
                if (!is_array($execution)
                    || ($execution['decision_event_uuid'] ?? null) !== $remote['decision_event_uuid']
                    || !self::uuid($execution['audit_event_uuid'] ?? null)
                    || !self::uuid($execution['uuid_factura_rectificativa'] ?? null)
                    || !in_array($execution['result'] ?? null, ['SUCCEEDED','REUSED'], true)) {
                    throw new RuntimeException('Invalid correlated proposal execution',502);
                }
                $next['phase'] = 'COMMITTED';
                // The decision identifier stays private to this channel.
                $next['execution'] = array_intersect_key($execution,
                    array_flip(['audit_event_uuid','result','uuid_factura_rectificativa']));
            }
        }
        $state = $next;
    }
    private static function publicState(array &$state, bool $canExecute): array
    {
        $state['view_token'] ??= bin2hex(random_bytes(32));
        return ['ok' => true, 'context_kind' => $state['context_kind'] ?? 'RECIPIENT_PROPOSAL', 'view_token' => $state['view_token'], 'state' => $state['phase'] ?? 'NONE', 'can_execute' => $canExecute,
            'classification' => $state['classification'] ?? null, 'facts' => $state['facts'] ?? null, 'billing' => $state['billing'] ?? null,
            'totals' => $state['totals'] ?? null, 'expires_at' => $state['expires_at'] ?? null,
            'preview' => $state['preview'] ?? null, 'execution' => $state['execution'] ?? null];
    }
    private static function response(array $result): array
    {
        $status = $result['_http_status'] ?? 200;
        if ($status !== 200 || ($result['ok'] ?? false) !== true) {
            $reason = in_array($result['error'] ?? null,['UC074_SOURCE_TYPE_NOT_SUPPORTED','UC074_ORIGINAL_LINES_UNAVAILABLE','UC074_CONTACT_ONLY'],true)
                ? $result['error'] : 'Canonical fiscal request failed';
            throw new RuntimeException($reason, in_array($status, [401,403,404,409,422], true) ? $status : 502);
        }
        return $result;
    }
    private static function uuid(mixed $uuid): bool
    {
        return is_string($uuid) && preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $uuid) === 1;
    }
}
