<?php
declare(strict_types=1);

/** CUR-013. Read and render eligible recipients. */
final class PendingCourseNotices
{
    private const STUDENTS = <<<'SQL'
SELECT c.ANY, c.MES, c.CURS, c.NOM_CURS, c.DATAI,
       i.PAGAMENT, i.ENTITAT, i.ID, i.NOM, i.COGNOMS, i.CORREU, i.DATA_INSC, i.correu_pendent_inici_gen AS avisat
FROM curs c
LEFT JOIN inscripcions i ON i.ANY=c.ANY AND i.MES=c.MES AND i.CURS=c.CURS AND i.`INSC CURS`='0'
WHERE c.ESTAT='P' AND c.CURS NOT LIKE '%0%'
ORDER BY c.ANY, c.MES, c.CURS, i.COGNOMS, i.NOM, i.ID
SQL;

    private const TUTORS = <<<'SQL'
SELECT DISTINCT c.ANY, c.MES, c.CURS, p.DNI, p.NOM, p.COGNOMS, p.MAIL_PRISMA AS CORREU
FROM curs c JOIN aula a ON a.ID_AULA=c.ID_AULA
JOIN rel_cuho r ON a.ID_CUHO=r.id_cuho
JOIN honoraris h ON r.id_hono=h.ID
JOIN personal p ON h.DNI_TUTOR=p.DNI
WHERE c.ESTAT='P' AND c.CURS NOT LIKE '%0%' AND a.AULA='A' AND h.PERFIL='tutor' AND p.ESTAT=1
ORDER BY c.ANY, c.MES, c.CURS, p.COGNOMS, p.NOM
SQL;

    public static function read(ConnexioWeb $db, ?array $edition = null): array
    {
        $db->connectarBD();
        try {
            $groups = [];
            foreach ([self::STUDENTS, self::TUTORS] as $index => $sql) {
                if ($index && !$groups) break;
                if ($edition !== null) {
                    $sql = str_replace('ORDER BY', 'AND c.ANY=? AND c.MES=? AND c.CURS=? ORDER BY', $sql);
                }
                $stmt = $db->prepare($sql);
                if ($edition !== null && !$stmt->bind_param('sss', $edition[0], $edition[1], $edition[2])) {
                    throw new RuntimeException('CUR013_SCOPE_FAILED', 503);
                }
                $columns = $index
                    ? ['ANY','MES','CURS','DNI','NOM','COGNOMS','CORREU']
                    : ['ANY','MES','CURS','NOM_CURS','DATAI','PAGAMENT','ENTITAT','ID','NOM','COGNOMS','CORREU','DATA_INSC','avisat'];
                $values = array_fill(0, count($columns), null);
                if (!$stmt->execute() || !$stmt->bind_result(...$values)) {
                    throw new RuntimeException('CUR013_READ_FAILED', 503);
                }
                while (($fetched = $stmt->fetch()) === true) {
                    // mysqli reuses bound references on each fetch. Snapshot this recipient.
                    $row = [];
                    foreach ($columns as $position => $column) $row[$column] = $values[$position];
                    $key = serialize([$row['ANY'], $row['MES'], $row['CURS']]);
                    if (!$index) {
                        $groups[$key] ??= ['course'=>$row, 'students'=>[], 'tutors'=>[]];
                        if ($row['ID'] !== null) $groups[$key]['students'][$row['ID']] = $row;
                    } elseif (!empty($groups[$key]['students'])) {
                        $groups[$key]['tutors'][$row['DNI']] = $row;
                    }
                }
                if ($fetched === false) throw new RuntimeException('CUR013_FETCH_FAILED', 503);
                $db->closeStmt();
            }
            return $groups;
        } finally {
            $db->desconectarBD();
        }
    }

    private static function date(?string $value, bool $time = false): string
    {
        if (!$value || str_starts_with($value, '0000-')) return '—';
        $stamp = strtotime($value);
        return $stamp === false ? '—' : date($time ? 'd/m/Y H:i' : 'd/m/Y', $stamp);
    }

    public static function render(array $groups, string $channel = '', string $secret = '', string $reason = ''): string
    {
        if (!$groups) return '<p class="cur013">No hi ha cap curs pendent.</p>';
        $escape = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        ob_start();
        ?>
        <section class="cur013" data-channel="<?= $escape($channel) ?>">
          <div class="notice-tools">
            <label>Cerca una edició<input type="search" placeholder="Codi, curs, any o mes"></label>
            <label>Data límit per decidir l’inici<input type="date" required></label>
            <label>Hora límit<select required><option value="">Tria l’hora</option>
              <?php for ($h=8; $h<=18; ++$h): ?><option><?= sprintf('%02d:00', $h) ?></option><?php endfor; ?>
            </select></label>
          </div>
          <p>Revisa els destinataris de cada edició. <?php if ($channel === 'qa'): ?>Els correus només s’enviaran a la bústia de proves.
              <?php elseif ($channel === 'natural'): ?>Cada persona rebrà un correu individual quan confirmis l’enviament.
              <?php else: ?><?= $escape($reason ?: 'Enviament no disponible amb els permisos o la configuració actuals.') ?><?php endif; ?></p>
          <p role="status" data-count><?= count($groups) === 1 ? "1 edició" : count($groups)." edicions" ?></p>
          <?php foreach ($groups as $group):
              $course = $group['course']; ?>
            <details open data-year="<?= $escape($course['ANY']) ?>" data-month="<?= $escape($course['MES']) ?>" data-code="<?= $escape($course['CURS']) ?>">
              <summary><strong><?= $escape($course['CURS'].' · '.$course['NOM_CURS']) ?></strong>
                <span><?= $escape($course['MES'].' / '.$course['ANY']) ?> · Inici <?= self::date($course['DATAI']) ?></span>
              </summary>
              <?php if (!$group['students']): ?>
                <p>No hi ha alumnes per avisar.</p>
              <?php else: ?>
                <div class="notice-actions">
                  <span>Alumnes inscrits · <?= count($group['students']) ?></span>
                  <button type="button" data-all>Selecciona tothom</button>
                  <button type="button" data-none>Desmarca tothom</button>
                </div>
                <div class="notice-scroll">
                  <table>
                    <thead><tr><th>Destinatari</th><th>Perfil</th><th>Correu</th><th>Inscripció</th><th>Avís</th></tr></thead>
                    <tbody>
                    <?php foreach (['students'=>'Alumne', 'tutors'=>'Tutor/a'] as $type=>$label):
                        foreach ($group[$type] as $person):
                            $name = trim($person['NOM'].' '.$person['COGNOMS']);
                            $email = trim((string)$person['CORREU']);
                            $sent = (int)($person['avisat'] ?? 0) === 1; ?>
                        <tr>
                          <td><?= $escape($name) ?></td><td><?= $label ?></td>
                          <td><?= $escape($email ?: '—') ?></td>
                          <td><?= self::date($person['DATA_INSC'] ?? null, true) ?></td>
                          <td><?php if ($sent): ?>Ja avisat/da
                              <?php elseif ($channel && ($previous = PendingCourseDelivery::previous($course,$type,$person))): ?><?= $escape($previous) ?>
                              <?php elseif (!in_array($person['avisat'] ?? null,[null,'','0',0],true)): ?>Revisa l’estat
                              <?php elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)): ?>Revisa el correu
                              <?php else: ?><label><input type="checkbox" checked value="<?= $channel ? PendingCourseDelivery::token($course,$type,$person,$secret) : '' ?>" aria-label="Avisar <?= $escape($name) ?>"> Avisar</label>
                              <?php endif; ?></td>
                        </tr>
                    <?php endforeach; endforeach; ?>
                    </tbody>
                  </table>
                </div>
                <div class="notice-actions"><output></output>
                  <button type="button" data-review disabled>Revisa els destinataris</button>
                </div>
              <?php endif; ?>
            </details>
          <?php endforeach; ?>
          <dialog aria-labelledby="notice-title">
            <h2 id="notice-title">Destinataris de l’avís</h2>
            <p></p><ul></ul>
            <div role="status" data-progress></div>
            <?php if ($channel): ?><button type="button" data-send><?= $channel === 'qa' ? 'Envia a la bústia de proves' : 'Confirma i envia els correus' ?></button><?php endif; ?>
            <form method="dialog"><button>Tanca</button></form>
          </dialog>
        </section>
        <?php
        return (string)ob_get_clean();
    }
}
