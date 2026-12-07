<?php

declare(strict_types=1);

// Local audit only. Explicit opt-in from the UC009 checker, never runtime config.
return static function (string $repo, string $historicalBytes, array $historical): array {
    $layer = json_decode((string) file_get_contents($repo . '/documentacio/04-casos-us/UC-077/2026-10-26-candidate-provenance.json'), true, 512, JSON_THROW_ON_ERROR);
    if (($layer['schema'] ?? null) !== 'UC077_CANDIDATE_PROVENANCE_V1'
        || ($layer['base_main_sha'] ?? null) !== 'cf062bcf0260d551f0c0f2d6dfd4471adfbc718c'
        || ($layer['historical_manifest_sha256'] ?? null) !== hash('sha256', $historicalBytes)
        || ($layer['approval'] ?? null) !== 'PROPOSED_PENDING_REVIEW'
        || !is_array($layer['historical_files'] ?? null)
        || !is_array($layer['release_sources'] ?? null)
    ) {
        throw new RuntimeException('Invalid candidate provenance identity or historical manifest binding');
    }
    $old = [];
    foreach ($historical['files'] as $row) { $old[$row['path']] = $row['candidate_blob_sha']; }
    foreach ($historical['additional_integration_file_blobs'] as $path => $sha) { $old[$path] = $sha; }
    if (count($old) !== count($layer['historical_files'])) {
        throw new RuntimeException('Candidate provenance omitted a historical source');
    }
    $hashFile = static function (string $path) use ($repo): string {
        if ($path === '' || str_contains($path, "\0") || str_contains($path, '\\')
            || str_starts_with($path, '/') || preg_match('~(?:^|/)\.\.(?:/|$)~', $path)
            || str_starts_with($path, 'original/') || str_starts_with($path, 'codi-drive/')
        ) { throw new RuntimeException('Unsafe candidate provenance source'); }
        $full = $repo . '/' . $path;
        $real = realpath($full);
        if ($real === false || !str_starts_with($real, $repo . DIRECTORY_SEPARATOR)
            || !is_file($real) || is_link($full)
        ) { throw new RuntimeException('Missing or unsafe candidate source: ' . $path); }
        // Reject directory symlinks too, including links inside the repository.
        $cursor = $repo;
        foreach (explode('/', $path) as $part) {
            $cursor .= '/' . $part;
            if (is_link($cursor)) { throw new RuntimeException('Symbolic candidate source: ' . $path); }
        }
        $bytes = file_get_contents($real);
        if (!is_string($bytes)) { throw new RuntimeException('Unreadable candidate source'); }
        return sha1('blob ' . strlen($bytes) . "\0" . $bytes);
    };
    foreach ($old as $path => $sha) {
        $entry = $layer['historical_files'][$path] ?? null;
        if (!is_array($entry) || ($entry['historical_blob_sha'] ?? null) !== $sha
            || !is_string($entry['reason'] ?? null) || trim($entry['reason']) === ''
            || !in_array($entry['action'] ?? null, ['UNCHANGED', 'MAIN_INTEGRATED', 'UC077_ADAPTED'], true)
            || !is_string($entry['base_main_blob_sha'] ?? null)
            || preg_match('/^[a-f0-9]{40}$/D', $entry['base_main_blob_sha']) !== 1
            || (($entry['action'] ?? null) === 'MAIN_INTEGRATED' && $entry['candidate_blob_sha'] !== $entry['base_main_blob_sha'])
            || !is_string($entry['candidate_blob_sha'] ?? null)
            || !hash_equals($entry['candidate_blob_sha'], $hashFile($path))
            || (($entry['action'] === 'UNCHANGED') !== ($entry['candidate_blob_sha'] === $sha))
        ) { throw new RuntimeException('Candidate historical binding differs: ' . $path); }
    }
    $deployment = json_decode((string) file_get_contents($repo . '/sif/config/pay-domain-deployment.json'), true, 512, JSON_THROW_ON_ERROR);
    $sources = [];
    foreach (['sifFiles' => 'sif', 'webFiles' => 'web', 'webRuntimeFiles' => 'web'] as $section => $channel) {
        foreach ($deployment[$section] as $path) { $sources[$channel . '/' . $path] = true; }
    }
    $expectedPaths = array_keys($sources); $actualPaths = array_keys($layer['release_sources']);
    sort($expectedPaths); sort($actualPaths);
    if ($expectedPaths !== $actualPaths) { throw new RuntimeException('Candidate release source set differs'); }
    foreach ($layer['release_sources'] as $path => $sha) {
        if (!is_string($sha) || !hash_equals($sha, $hashFile($path))) {
            throw new RuntimeException('Candidate release source changed: ' . $path);
        }
    }
    $snapshot = $layer['inventory'];
    foreach (['sifFiles', 'webFiles', 'webRuntimeFiles'] as $section) {
        if (($snapshot[$section] ?? null) !== count($deployment[$section])) {
            throw new RuntimeException('Candidate inventory count differs');
        }
    }
    echo '[PASS] UC077 explicit candidate provenance: ' . count($old) . ' historical bindings, '
        . count($sources) . " release sources; technical review only, approval pending\n";
    return $layer;
};
