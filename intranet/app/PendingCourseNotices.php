<?php
declare(strict_types=1);

require_once __DIR__.'/PendingCourseNoticeHistory.php';
require_once __DIR__.'/IntranetPendingCourseMailComposer.php';

/** CUR-013. Read and render eligible recipients. */
final class PendingCourseNotices
{
    private const STUDENTS = <<<'SQL'
SELECT c.`ANY`, c.MES, c.CURS, c.NOM_CURS, c.DATAI,
       i.PAGAMENT, i.ENTITAT, i.ID, i.NOM, i.COGNOMS, i.CORREU, i.DATA_INSC, i.correu_pendent_inici_gen AS avisat
FROM curs c
LEFT JOIN inscripcions i ON i.`ANY`=c.`ANY` AND i.MES=c.MES AND i.CURS=c.CURS AND i.`INSC CURS`='0'
WHERE c.ESTAT='P' AND c.CURS NOT LIKE '%0%'
ORDER BY c.`ANY`, c.MES, c.CURS, i.COGNOMS, i.NOM, i.ID
SQL;

    private const TUTORS = <<<'SQL'
SELECT DISTINCT c.`ANY`, c.MES, c.CURS, p.DNI, p.NOM, p.COGNOMS, p.MAIL_PRISMA AS CORREU
FROM curs c JOIN aula a ON a.ID_AULA=c.ID_AULA
JOIN rel_cuho r ON a.ID_CUHO=r.id_cuho
JOIN honoraris h ON r.id_hono=h.ID
JOIN personal p ON h.DNI_TUTOR=p.DNI
WHERE c.ESTAT='P' AND c.CURS NOT LIKE '%0%' AND a.AULA='A' AND h.PERFIL='tutor' AND p.ESTAT=1
ORDER BY c.`ANY`, c.MES, c.CURS, p.COGNOMS, p.NOM
SQL;

    private static function key(array $row): string
    {
        return serialize([(string)$row['ANY'],(string)$row['MES'],(string)$row['CURS']]);
    }

    /** Fetch bound columns; works without mysqli_stmt::get_result/mysqlnd. */
    private static function rows(ConnexioWeb $db, string $sql, array $columns, ?array $edition): iterable
    {
        if ($edition !== null) {
            $sql = str_replace('ORDER BY', 'AND c.`ANY`=? AND c.MES=? AND c.CURS=? ORDER BY', $sql);
        }
        try {
            $stmt = $db->prepare($sql);
            if ($edition !== null && !$stmt->bind_param('sss', $edition[0], $edition[1], $edition[2])) {
                throw new RuntimeException('CUR013_SCOPE_FAILED', 503);
            }
            $values = array_fill_keys($columns, null);
            $refs = [];
            foreach ($values as &$value) $refs[] = &$value;
            unset($value);
            if (!$stmt->execute() || !$stmt->bind_result(...$refs)) {
                throw new RuntimeException('CUR013_READ_FAILED', 503);
            }
            while (($fetched = $stmt->fetch()) === true) {
                // Copy values, never retain mysqli's references to the following row.
                $row = [];
                foreach ($values as $name=>$value) $row[$name] = $value;
                yield $row;
            }
            if ($fetched === false) throw new RuntimeException('CUR013_FETCH_FAILED', 503);
        } finally {
            $db->closeStmt();
        }
    }

    public static function read(ConnexioWeb $db, ?array $edition = null, bool $inspectHistory = false): array
    {
        try {
            $db->connectarBD();
            $groups = [];
            $columns = ['ANY','MES','CURS','NOM_CURS','DATAI','PAGAMENT','ENTITAT','ID','NOM','COGNOMS','CORREU','DATA_INSC','avisat'];
            foreach (self::rows($db,self::STUDENTS,$columns,$edition) as $row) {
                $key = self::key($row);
                $course = array_intersect_key($row,array_flip(array_slice($columns,0,5)));
                $groups[$key] ??= ['course'=>$course,'students'=>[],'tutors'=>[],'review'=>false];
                if ($groups[$key]['course'] !== $course || ($row['ID'] !== null && isset($groups[$key]['students'][$row['ID']]))) {
                    // More than one source row for the same recipient/edition is ambiguous.
                    $groups[$key]['review'] = true;
                }
                if ($row['ID'] !== null) $groups[$key]['students'][$row['ID']] = $row;
            }
            if (!$groups) return [];
            foreach (self::rows($db,self::TUTORS,['ANY','MES','CURS','DNI','NOM','COGNOMS','CORREU'],$edition) as $row) {
                $key = self::key($row);
                if (empty($groups[$key]['students'])) continue;
                if (!$row['DNI'] || (isset($groups[$key]['tutors'][$row['DNI']]) && $groups[$key]['tutors'][$row['DNI']] !== $row)) {
                    $groups[$key]['review'] = true;
                    continue;
                }
                $groups[$key]['tutors'][$row['DNI']] = $row;
            }
            foreach ($groups as &$group) {
                $inspection = $inspectHistory ? PendingCourseNoticeHistory::inspect($group['course']) : null;
                foreach ($group['students'] as &$person) {
                    if ((float)$person['PAGAMENT']!=0 || trim((string)$person['ENTITAT'])!=='') continue;
                    $inspection ??= PendingCourseNoticeHistory::inspect($group['course']);
                    $responses = $inspection['responses'];
                    $person['legacy_response'] = $responses===null ? null : ($responses[$person['ID']]??false);
                }
                unset($person);
                if ($inspectHistory && $inspection !== null) {
                    $responses = $inspection['responses'];
                    $group['history'] = [
                        'status'=>$inspection['status'],
                        'records'=>$responses === null ? null : count($responses),
                        'replies'=>$responses === null ? null : count(array_filter($responses)),
                    ];
                }
            }
            unset($group);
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
            <label>Data límit per decidir l’inici<input type="date" min="<?= (new DateTimeImmutable('today',new DateTimeZone('Europe/Madrid')))->format('Y-m-d') ?>" required></label>
            <label>Hora límit<select required><option value="">Tria l’hora</option>
              <?php for ($h=8; $h<=18; ++$h): ?><option><?= sprintf('%02d:00', $h) ?></option><?php endfor; ?>
            </select></label>
          </div>
          <p>Revisa els destinataris de cada edició. <?php if ($channel === 'qa'): ?>L’avís i el resguard només s’enviaran a la bústia de proves.
              <?php elseif ($channel === 'natural'): ?>Cada persona rebrà un correu individual i Secretaria, el resguard corresponent.
              <?php else: ?><?= $escape($reason ?: 'Enviament no disponible amb els permisos o la configuració actuals.') ?><?php endif; ?></p>
          <p role="status" data-count><?= count($groups) === 1 ? "1 edició" : count($groups)." edicions" ?></p>
          <?php foreach ($groups as $group):
              $course = $group['course']; ?>
            <details open data-year="<?= $escape($course['ANY']) ?>" data-month="<?= $escape($course['MES']) ?>" data-code="<?= $escape($course['CURS']) ?>">
              <summary><strong><?= $escape($course['CURS'].' · '.$course['NOM_CURS']) ?></strong>
                <span><?= $escape($course['MES'].' / '.$course['ANY']) ?> · Inici <?= self::date($course['DATAI']) ?></span>
              </summary>
              <?php if (isset($group['history'])):
                  $history = $group['history'];
                  $historyMessage = match ($history['status']) {
                      'valid' => 'Fitxer validat · '.$history['records'].' matrícules registrades · '.$history['replies'].' amb resposta.',
                      'journal_valid' => 'Històric i registre de respostes validats · '.$history['records'].' matrícules registrades · '.$history['replies'].' amb resposta.',
                      'journal_directory_missing', 'journal_file_missing' => 'Registre de respostes validat · '.$history['records'].' matrícules registrades · '.$history['replies'].' amb resposta. Cal contrastar l’arxiu històric no localitzat.',
                      'directory_missing' => 'Directori històric no localitzat. Cal contrastar els fitxers desplegats per FTP.',
                      'file_missing' => 'Fitxer no localitzat per a aquesta edició. Cal contrastar-ho amb l’arxiu original.',
                      'invalid' => 'Format d’observacions invàlid. Cal revisar el fitxer original.',
                      'invalid_edition' => 'Identificador d’edició invàlid.',
                      default => 'Font històrica inaccessible. Cal revisar els permisos i la ubicació.',
                  }; ?>
                <p<?= in_array($history['status'],['valid','journal_valid'],true) ? '' : ' class="notice-warning"' ?> data-history-status="<?= $escape($history['status']) ?>"><strong>Històric d’observacions:</strong> <?= $escape($historyMessage) ?></p>
              <?php endif; ?>
              <?php if (!empty($group['review'])): ?><p class="notice-warning" role="alert">Cal revisar les dades d’aquesta edició abans d’enviar avisos. S’han detectat registres repetits o discrepants.</p><?php endif; ?>
              <?php if (!$group['students']): ?>
                <p>No hi ha alumnes per avisar.</p>
              <?php else: ?>
                <div class="notice-actions">
                  <span>Alumnes · <?= count($group['students']) ?> · Tutors · <?= count($group['tutors']) ?></span>
                  <?php if ($group['tutors']): ?>
                  <button type="button" data-only="students">Només alumnes</button>
                  <button type="button" data-only="tutors">Només tutors</button>
                  <?php endif; ?>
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
                            $sent = (int)($person['avisat'] ?? 0) === 1;
                            $variant = '';
                            $variantError = '';
                            try { $variant = IntranetPendingCourseMailComposer::generalVariant($type,$person); }
                            catch (InvalidArgumentException $invalid) { $variantError = $invalid->getMessage(); } ?>
                        <tr>
                          <td><?= $escape($name) ?></td><td><?= $label ?></td>
                          <td><?= $escape($email ?: '—') ?></td>
                          <td><?= self::date($person['DATA_INSC'] ?? null, true) ?></td>
                          <td><?php if ($sent): ?>Ja avisat/da
                              <?php elseif (!empty($group['review'])): ?>Pendent de revisió
                              <?php elseif ($channel && ($previous = PendingCourseDelivery::previous($course,$type,$person))): ?><?= $escape($previous) ?>
                              <?php elseif (!in_array($person['avisat'] ?? null,[null,'','0',0],true)): ?>Revisa l’estat
                              <?php elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)): ?>Revisa el correu
                              <?php elseif ($variantError === 'CUR013_OBSERVATIONS_REVIEW'): ?>Revisa les observacions històriques
                              <?php elseif ($variantError): ?>Revisa el pagament
                              <?php else: ?><label><input type="checkbox" data-kind="<?= $type ?>" data-mail-variant="<?= $escape($variant) ?>" checked value="<?= $channel ? PendingCourseDelivery::token($course,$type,$person,$secret) : '' ?>" aria-label="Avisar <?= $escape($name) ?>"> Avisar</label>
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
            <div class="notice-dialog-actions">
            <?php if ($channel): ?><button type="button" data-send><?= $channel === 'qa' ? 'Envia a la bústia de proves' : 'Confirma i envia els correus' ?></button><?php endif; ?>
            <form method="dialog"><button>Tanca</button></form>
            </div>
          </dialog>
        </section>
        <?php
        return (string)ob_get_clean();
    }
}
