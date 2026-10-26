'use strict';
// Source tripwires only: no PHP evaluation, mysqli, HTTP or native test run.
// Prepared native CLI: node intranet/tests/uc087-summary-read-failclosed-static.cjs
module.exports = function summaryReadFailclosedContract(read) {
    const filename = 'intranet/UC116DiscountSummaryReader.php';
    const source = read(filename);
    let checks = 0;
    function inspect(text) {
        const active = text.replace(/\/\*[\s\S]*?\*\//g, '').replace(/^\s*\/\/.*$/gm, '');
        const predicates = [
            [(active.match(/!\$stmt->bind_param\(/g) || []).length === 3, 'parameter binding checked on all three reads'],
            [(active.match(/!\$stmt->execute\(\)/g) || []).length === 3, 'execution checked on all three reads'],
            [(active.match(/!\$stmt->store_result\(\)/g) || []).length === 3, 'stored results checked on all three reads'],
            [active.includes("'UC116_WEB_READ_UNAVAILABLE', 503"), 'query failure is unavailable'],
            [active.includes('$expected = $stmt->num_rows;'), 'stored row count retained'],
            [active.includes('!is_int($expected) || $expected < 0 || $expected > $limit + 1'), 'bounded look-ahead count checked'],
            [active.includes('if (!$stmt->bind_result('), 'result binding failure rejected'],
            [active.includes('while (($fetched = $stmt->fetch()) !== null)'), 'only null ends the cursor'],
            [active.includes('$fetched !== true || $seen >= $expected'), 'false or excess row rejected'],
            [active.includes("'UC116_WEB_READ_FETCH_FAILED', 503"), 'fetch error is unavailable'],
            [active.indexOf('++$seen;') < active.indexOf('if (count($rows) < $limit)'), 'look-ahead rows counted without being displayed'],
            [active.includes('if ($seen !== $expected)'), 'premature EOF rejected'],
            [active.includes('if ($stmt->errno !== 0)'), 'terminal error status rejected even at expected count'],
            [active.includes("'UC116_WEB_READ_INCOMPLETE', 503"), 'partial list is unavailable'],
            [active.indexOf('if ($seen !== $expected)') < active.indexOf('return $rows;'), 'completeness precedes return'],
            [active.includes('WHERE DNI=? ORDER BY ID DESC LIMIT 21'), 'exact document search limit preserved'],
            [active.includes('WHERE TIPUS_DESC IN (5,6,7,8) AND ID<? ORDER BY ID DESC LIMIT 51'), 'historical predicate/cursor preserved'],
            [active.includes("$this->readRows($stmt, 20)") && active.includes("$stmt->num_rows > 20"), 'search exposes only twenty rows'],
            [active.includes("$this->readRows($stmt, 50)") && active.includes("$stmt->num_rows > 50"), 'history exposes only fifty rows'],
            [active.includes("'UC116_WEB_INSCRIPTION_MISSING_OR_AMBIGUOUS', 409"), 'normal missing/ambiguous detail remains conflict'],
            [!active.includes("'dni' =>") && !active.includes("'DNI' =>"), 'document not added to returned rows'],
        ];
        for (const [ok, label] of predicates) if (!ok) throw new Error('UC087 summary source contract: ' + label);
        return predicates.length;
    }
    checks += inspect(source);
    let mutations = 0;
    for (const changed of [
        source.replace('!$stmt->execute()', '$stmt->execute()'),
        source.replace('!$stmt->store_result()', '$stmt->store_result()'),
        source.replace('while (($fetched = $stmt->fetch()) !== null)', 'while ($stmt->fetch())'),
        source.replace('$fetched !== true || $seen >= $expected', '$seen >= $expected'),
        source.replace('if ($seen !== $expected)', 'if (false)'),
        source.replace('if ($stmt->errno !== 0)', 'if (false)'),
    ]) {
        if (changed === source) throw new Error('Missing mutation target');
        let rejected = false;
        try { inspect(changed); } catch (_) { rejected = true; }
        if (!rejected) throw new Error('Source contract accepted a read-failure regression');
        ++mutations;
    }
    return {checks, mutations_rejected: mutations, passed: true, execution: 'PHP source only; no PHP or database execution'};
};
if (typeof require !== 'undefined' && require.main === module) {
    const fs = require('node:fs'), path = require('node:path');
    const root = path.resolve(__dirname, '..', '..');
    console.log(JSON.stringify(module.exports(file => fs.readFileSync(path.join(root, file), 'utf8'))));
}
