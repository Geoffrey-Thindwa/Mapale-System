<?php
/**
 * Student Report Card (Printable A4 + PDF Export)
 * Styled to match Mapale Private Secondary School template.
 * MSCE position = sum of best-6 grade-points (Math+English mandatory); lowest = #1.
 * Page size: 11.33 × 14.67 inches (custom legal-plus).
 * Content centred, no left‑side cropping.
 */

define('SMS_ROOT', dirname(__DIR__));
require_once SMS_ROOT . '/includes/config.php';
require_once SMS_ROOT . '/includes/db.php';
require_once SMS_ROOT . '/includes/session.php';
require_once SMS_ROOT . '/includes/functions.php';

sendSecurityHeaders();
requireRole(['student', 'admin']);

$userId  = $_SESSION['user_id'];
$isAdmin = (getUserRole() === 'admin');

/* ═══════════════════════════════════════════════════════════════════════
   HELPERS
═══════════════════════════════════════════════════════════════════════ */

function getGradeInfo(float $score, array $gradeScales): array
{
    foreach ($gradeScales as $g) {
        if ($score >= (float)$g['min_score'] && $score <= (float)$g['max_score']) {
            return [
                'label'       => $g['grade_label'],
                'description' => $g['grade_description'] ?? '',
                'is_pass'     => (bool)$g['is_pass'],
            ];
        }
    }
    return ['label' => 'N/A', 'description' => '', 'is_pass' => false];
}

/**
 * MSCE position: sum of best-6 grade-points (Math & English always included).
 * Returns ['position' => int|null, 'total_students' => int]
 */
function getMscePosition(int $studentId, int $classId, int $yearId, int $termId, array $grades): array
{
    // Fetch all students in class with results this term
    $allStudents = DB::fetchAll(
        "SELECT DISTINCT r.student_id
         FROM exam_results r
         JOIN student_class_enrollments e
           ON e.student_id = r.student_id
          AND e.class_id   = ? AND e.year_id = ?
          AND e.status IN ('active','promoted','repeated')
         WHERE r.term_id = ?",
        [$classId, $yearId, $termId]
    );

    if (empty($allStudents)) return ['position' => null, 'total_students' => 0];

    // Subject IDs for Math and English (case-insensitive match)
    $mathEnglishIds = DB::fetchAll(
        "SELECT subject_id, subject_name FROM subjects
         WHERE LOWER(subject_name) IN ('mathematics','english')"
    );
    $mandatoryIds = array_column($mathEnglishIds, 'subject_id');

    $scores = [];
    foreach ($allStudents as $stu) {
        $sid = (int)$stu['student_id'];

        $results = DB::fetchAll(
            "SELECT r.subject_id, r.score, s.subject_name
             FROM exam_results r
             JOIN subjects s ON s.subject_id = r.subject_id
             WHERE r.student_id = ? AND r.term_id = ?",
            [$sid, $termId]
        );

        // Build map: subject_id => grade_points
        $gradeMap = [];
        foreach ($results as $res) {
            $info = getGradeInfo((float)$res['score'], $grades);
            $gradeMap[(int)$res['subject_id']] = (int)$info['label']; // numeric label for MSCE
        }

        // Mandatory subjects
        $mandatory = [];
        foreach ($mandatoryIds as $mid) {
            $mandatory[$mid] = $gradeMap[$mid] ?? 9; // 9 = worst (statement/fail) if missing
        }

        // Optional subjects – exclude mandatory ones, pick best (lowest points)
        $optional = [];
        foreach ($gradeMap as $subjectId => $pts) {
            if (!in_array($subjectId, $mandatoryIds)) {
                $optional[] = $pts;
            }
        }
        sort($optional); // ascending = best first
        $optionalBest = array_slice($optional, 0, max(0, 6 - count($mandatory)));

        $best6 = array_merge(array_values($mandatory), $optionalBest);
        // Pad to 6 with 9s if fewer than 6 subjects
        while (count($best6) < 6) $best6[] = 9;

        $scores[$sid] = array_sum(array_slice($best6, 0, 6));
    }

    // Rank: lowest sum = position 1
    asort($scores);
    $rank = 1;
    $prev = null;
    $prevRank = 1;
    $position = null;
    $i = 0;
    foreach ($scores as $sid => $sum) {
        $i++;
        if ($prev === null || $sum !== $prev) {
            $prevRank = $i;
        }
        if ($sid === $studentId) {
            $position = $prevRank;
        }
        $prev = $sum;
    }

    return ['position' => $position, 'total_students' => count($allStudents)];
}

/** Encode a local image file to base64 data-URI for PDF embedding */
function imageToBase64Uri(string $path): string
{
    if (!file_exists($path) || !is_readable($path)) return '';
    $mime = mime_content_type($path) ?: 'image/jpeg';
    return 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($path));
}

/* ═══════════════════════════════════════════════════════════════════════
   SHARED REPORT-CARD HTML BUILDER
   Returns a full <html>…</html> string suitable for Dompdf or browser.
═══════════════════════════════════════════════════════════════════════ */
function buildReportHtml(array $d): string
{
    // $d keys:
    // fullName, regNumber, className, termNumber, yearLabel,
    // classPosition, totalStudents, examBoard,
    // results (array: subject_name, score, grade_label, subject_position, remarks),
    // totalScore, overallGrade, grades (grading_scales rows),
    // feeAmount, logoDataUri,
    // classTeacherName, headTeacherName,
    // classTeacherSigUri, headTeacherSigUri,
    // nextTermStart, nextTermEnd, feeBalance

    ob_start();
    $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    extract($d);
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"/>
<title>Student Progress Report</title>
<style>
/* ── Reset ─────────────────────────────────────── */
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
html, body {
    background: #fff;
    font-family: Arial, Helvetica, sans-serif;
    color: #000;
    margin: 0;
    padding: 0;
    width: auto;
}

/* ── A4-like sheet (centred, no left crop) ────── */
.a4 {
    width: 96%;                  /* leave a small gutter */
    max-width: 1000px;           /* optional, helps older Dompdf */
    min-height: auto;
    background: #fff;
    margin: 0 auto;              /* CENTRE the sheet */
    padding: 8mm;
    font-size: 9.8pt;
    line-height: 1.30;
    page-break-after: avoid;
    overflow: hidden;
}

/* ── Header block ──────────────────────────────── */
.header {
    display: flex;
    align-items: center;          /* vertically centre logo + text */
    border: 1.6px solid #000;
    padding: 7px 10px 6px 8px;
    gap: 12px;
    margin-bottom: 5px;
}
.logo-box {
    width: 76px; min-width: 76px; height: 76px;
    border: 1.5px dashed #aaa;
    display: flex; flex-direction: column;
    align-items: center; justify-content: center;
    font-size: 7pt; color: #888; text-align: center;
    flex-shrink: 0;
    overflow: hidden;
}
.logo-box img { width: 76px; height: 76px; object-fit: contain; display: block; }
.header-info { flex: 1; text-align: center; }   /* centre the text */
.school-name {
    font-size: 15.5pt; font-weight: 900;
    text-transform: uppercase; letter-spacing: .01em; margin-bottom: 4px;
}
.school-addr { font-size: 9pt; font-weight: 700; margin-bottom: 5px; line-height: 1.4; }
.acad-year   { font-size: 10.5pt; font-weight: 700; margin-bottom: 3px; }
.report-title {
    font-size: 11.5pt; font-weight: 900;
    text-align: center; text-decoration: underline;
    letter-spacing: .02em; margin-top: 3px;
}

/* ── Student line ──────────────────────────────── */
.student-line {
    font-size: 10.5pt; font-weight: 700;
    margin: 6px 0 5px 0; letter-spacing: .01em;
    border-bottom: 1px solid #000; padding-bottom: 4px;
}

/* ── Marks table ───────────────────────────────── */
.marks-table {
    width: 100%;
    border-collapse: collapse;
    table-layout: fixed;       /* prevents overflow */
    margin-bottom: 5px;
    font-size: 9.5pt;
}
.marks-table th, .marks-table td {
    border: 1.3px solid #000; padding: 3.5px 6px; vertical-align: middle;
}
.marks-table thead th { font-weight: 900; background: #fff; text-align: left; line-height: 1.3; }
.marks-table thead th.c { text-align: center; }
.marks-table tbody td.subj { font-weight: 700; }
.marks-table tbody td.num  { text-align: center; }
.marks-table tbody tr.total td { font-weight: 900; background: #f0f0f0; }

/* ── Summary lines ─────────────────────────────── */
.summary { margin: 6px 0; }
.summary p { font-size: 9.5pt; font-weight: 700; margin-bottom: 5px; line-height: 1.4; }
.summary p.light { font-weight: 400; }
.summary p.light strong { font-weight: 700; }

/* ── Grading box ───────────────────────────────── */
.grading-wrap {
    margin: 5px 0 6px 0;
    border: 1.3px solid #000;
    padding: 6px 10px 10px 10px;
}
.grading-title { font-weight: 900; font-size: 10pt; margin-bottom: 5px; text-decoration: underline; }
.grading-cols { display: flex; gap: 30px; font-size: 9pt; font-weight: 700; }
.grading-col h4 { font-size: 9.5pt; font-weight: 900; margin-bottom: 4px; }
.grading-col table { border-collapse: collapse; }
.grading-col td { padding: 1.5px 10px 1.5px 0; }

.msce-grid {
    display: grid;
    grid-template-columns: 68px 145px 68px 130px;
    gap: 2px 0;
    align-items: start;
}
.msce-grid .g-range { font-weight: 700; }
.msce-grid .g-label { font-weight: 700; }

/* ── Footer lines ──────────────────────────────── */
.footer-lines { margin: 7px 0 5px; }
.footer-lines p { font-size: 10pt; font-weight: 700; margin-bottom: 6px; }

/* ── Motto ─────────────────────────────────────── */
.motto { text-align: center; font-size: 13pt; font-weight: 900; font-style: italic; margin-top: 8px; }

/* ── Signature row ─────────────────────────────── */
.sig-row { display: flex; gap: 30px; margin: 6px 0 4px; }
.sig-block { flex: 1; border-top: 1px dashed #333; padding-top: 4px; text-align: center; font-size: 8.5pt; font-weight: 700; }
.sig-block img { max-height: 38px; max-width: 130px; display: block; margin: 0 auto 3px; }

/* ── Page setup for the custom page size ───────── */
@page {
    size: 11.33in 14.67in;
    margin: 5mm;
}
@media print {
    html, body { background: none; }
    .a4 { margin: 0; box-shadow: none; }
}
</style>
</head>
<body>
<div class="a4">

  <!-- HEADER -->
  <div class="header">
    <div class="logo-box">
      <?php if (!empty($logoDataUri)): ?>
        <img src="<?= $logoDataUri ?>" alt="Logo"/>
      <?php else: ?>
        LOGO<br/>HERE
      <?php endif; ?>
    </div>
    <div class="header-info">
      <div class="school-name"><?= $e(APP_NAME) ?></div>
      <div class="school-addr">
        THE HEADTEACHER, <?= $e(APP_NAME) ?>,
        POST OFFICE BOX 176, MZUZU, MALAWI.<br/>
        Contact: 0981933973 / 0882771091
      </div>
      <div class="acad-year"><?= $e($yearLabel) ?> ACADEMIC YEAR</div>
      <div class="report-title">STUDENTS PROGRESS REPORT</div>
    </div>
  </div>

  <!-- STUDENT LINE -->
  <div class="student-line">
    NAME OF STUDENT: <?= $e($fullName) ?>
    &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;
    FORM: <?= $e($className) ?>
    &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;
    TERM: <?= $e($termNumber) ?>
    &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;
    REG NO: <?= $e($regNumber) ?>
  </div>

  <!-- MARKS TABLE -->
  <table class="marks-table">
    <colgroup>
      <col style="width:28%"/>
      <col style="width:12%"/>
      <col style="width:13%"/>
      <col style="width:9%"/>
      <col style="width:24%"/>
      <col style="width:14%"/>
    </colgroup>
    <thead>
      <tr>
        <th>SUBJECT</th>
        <th class="c">SCORE (%)</th>
        <th class="c">GRADE/<br/>POINTS</th>
        <th class="c">RANK</th>
        <th>TEACHER'S<br/>REMARK</th>
        <th class="c">SIGNATURE</th>
      </tr>
    </thead>
    <tbody>
      <?php if (!empty($results)): ?>
        <?php foreach ($results as $r): ?>
        <tr>
          <td class="subj"><?= $e($r['subject_name']) ?></td>
          <td class="num"><?= number_format((float)$r['score'], 1) ?></td>
          <td class="num"><?= $e($r['grade_label']) ?></td>
          <td class="num"><?= $e($r['subject_position']) ?></td>
          <td><?= $e($r['remarks'] ?? '') ?></td>
          <td></td>
        </tr>
        <?php endforeach; ?>
        <tr class="total">
          <td class="subj">TOTAL MARKS/POINTS</td>
          <td class="num"><?= number_format((float)$totalScore, 1) ?></td>
          <td class="num"><?= $e($overallGrade) ?></td>
          <td class="num"></td>
          <td></td>
          <td></td>
        </tr>
      <?php else: ?>
        <tr><td colspan="6" class="num">No results found for this term.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>

  <!-- SUMMARY -->
  <div class="summary">
    <p>Overall Position:&nbsp; <?= $classPosition ?? '…' ?> &nbsp; Out of &nbsp; <?= $totalStudents ?> &nbsp; students
       &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;
       Results: …………………………………
    </p>
    <p>Form teacher's remark: ……………………………………………………………………………………………………………………………………………………………………</p>
    <p>Headteacher's remarks: ………………………………………………………………………………………………………………………………………………………………………</p>
    <p class="light"><strong>Other School Requirements: SCHOOL UNIFORM, EXERCISE BOOKS, BLACK SHOES, BLACK SOCKS, BLACK JERSEY</strong></p>
  </div>

  <!-- GRADING SYSTEM -->
  <div class="grading-wrap">
    <div class="grading-title">GRADING SYSTEM</div>
    <div class="grading-cols">
      <!-- JCE -->
      <div class="grading-col">
        <h4>JCE</h4>
        <table>
          <?php
          // Use DB grades if available, else fall back to static
          if (!empty($grades) && strtoupper($examBoard) === 'JCE'):
              foreach ($grades as $g): ?>
          <tr><td><?= $g['min_score'] ?>–<?= $g['max_score'] ?></td><td><?= $e($g['grade_label']) ?></td></tr>
          <?php endforeach;
          else: ?>
          <tr><td>75–100</td><td>A</td></tr>
          <tr><td>70–74</td><td>B</td></tr>
          <tr><td>60–69</td><td>C</td></tr>
          <tr><td>40–59</td><td>D</td></tr>
          <tr><td>0–39</td><td>F</td></tr>
          <?php endif; ?>
        </table>
      </div>
      <!-- MSCE -->
      <div class="grading-col">
        <h4>MSCE</h4>
        <div class="msce-grid">
          <?php
          if (!empty($grades) && strtoupper($examBoard) === 'MSCE'):
              foreach ($grades as $g): ?>
          <span class="g-range"><?= $g['min_score'] ?>–<?= $g['max_score'] ?></span>
          <span class="g-label"><?= $g['grade_label'] ?> <?= $e($g['grade_description'] ?? '') ?></span>
          <?php endforeach;
          else: ?>
          <span class="g-range">90–100</span><span class="g-label">1 DISTINCTION</span>
          <span class="g-range">80–89</span><span class="g-label">2 DISTINCTION</span>
          <span class="g-range">70–79</span><span class="g-label">3 CREDIT</span>
          <span class="g-range">65–69</span><span class="g-label">4 CREDIT</span>
          <span class="g-range">60–64</span><span class="g-label">5 CREDIT</span>
          <span class="g-range">55–59</span><span class="g-label">6 CREDIT</span>
          <span class="g-range">50–54</span><span class="g-label">7 PASS</span>
          <span class="g-range">41–49</span><span class="g-label">8 PASS</span>
          <span class="g-range">0–39</span><span class="g-label">9 STATEMENT</span>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

  <!-- SIGNATURES -->
  <div class="sig-row">
    <div class="sig-block">
      <?php if (!empty($classTeacherSigUri)): ?>
        <img src="<?= $classTeacherSigUri ?>" alt="Signature"/>
      <?php endif; ?>
      <?= !empty($classTeacherName) ? $e($classTeacherName) : 'Class Teacher' ?>
      <br/>Class Teacher's Signature
    </div>
    <div class="sig-block">
      <?php if (!empty($headTeacherSigUri)): ?>
        <img src="<?= $headTeacherSigUri ?>" alt="Signature"/>
      <?php endif; ?>
      <?= !empty($headTeacherName) ? $e($headTeacherName) : 'Headteacher' ?>
      <br/>Headteacher's Signature
    </div>
  </div>

  <!-- FOOTER LINES -->
  <div class="footer-lines">
    <p>Next term begins on: <?= $e($nextTermStart ?? '………………………………') ?>
       &nbsp;&nbsp;&nbsp;&nbsp;&nbsp; and ends on: <?= $e($nextTermEnd ?? '………………………………') ?></p>
    <p>Fees balance: MK <?= number_format((float)($feeBalance ?? 0), 2) ?>
       &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;
       Fees for next term: MK <?= number_format((float)$feeAmount, 2) ?></p>
  </div>

  <!-- MOTTO -->
  <div class="motto">"No school without sweat."</div>

</div><!-- /.a4 -->
</body>
</html>
    <?php
    return ob_get_clean();
}

/* ═══════════════════════════════════════════════════════════════════════
   ADMIN VIEW
═══════════════════════════════════════════════════════════════════════ */
if ($isAdmin) {
    $currentYear = DB::fetchOne("SELECT * FROM academic_years WHERE is_current = 1");
    $currentTerm = DB::fetchOne("SELECT * FROM terms WHERE is_current = 1");
    $yearId = $currentYear['year_id'] ?? null;
    $termId = $currentTerm['term_id'] ?? null;

    $fee       = DB::fetchOne("SELECT amount FROM fees WHERE is_current = 1");
    $feeAmount = $fee ? (float)$fee['amount'] : 0;

    // ── ADMIN VIEW / PDF EXPORT ──────────────────────────────────────
    if (isset($_GET['student_id']) && !empty($_GET['student_id'])) {
        $viewStudentId = (int)$_GET['student_id'];
        $viewTermId    = isset($_GET['term_id']) ? (int)$_GET['term_id'] : $termId;
        $isView        = isset($_GET['view']) && $_GET['view'] == '1';
        $isPdf         = isset($_GET['export']) && $_GET['export'] === 'pdf';

        if ($viewStudentId > 0 && $viewTermId > 0) {
            $exportStudent = DB::fetchOne("SELECT * FROM students WHERE student_id = ?", [$viewStudentId]);

            if ($exportStudent) {
                $enrollment = DB::fetchOne(
                    "SELECT class_id FROM student_class_enrollments
                     WHERE student_id = ? AND year_id = ? AND status IN ('active','promoted','repeated')",
                    [$viewStudentId, $yearId]
                );
                $classId   = $enrollment['class_id'] ?? null;
                $class     = DB::fetchOne("SELECT * FROM classes WHERE class_id = ?", [$classId]);
                $className = $class['class_name'] ?? '';
                $examBoard = $class['exam_board'] ?? 'JCE';

                $grades = DB::fetchAll(
                    "SELECT * FROM grading_scales WHERE exam_board = ? ORDER BY min_score DESC",
                    [$examBoard]
                );

                $rawResults = DB::fetchAll(
                    "SELECT r.subject_id, s.subject_name, r.score, r.remarks
                     FROM exam_results r
                     JOIN subjects s ON r.subject_id = s.subject_id
                     WHERE r.student_id = ? AND r.term_id = ?
                     ORDER BY s.subject_name",
                    [$viewStudentId, $viewTermId]
                );

                $results      = [];
                $totalScore   = 0;
                foreach ($rawResults as $r) {
                    $gradeInfo = getGradeInfo((float)$r['score'], $grades);
                    $rank = DB::fetchOne(
                        "SELECT COUNT(*) + 1 AS pos
                         FROM exam_results r2
                         JOIN student_class_enrollments e2 ON e2.student_id = r2.student_id
                            AND e2.class_id = ? AND e2.year_id = ? AND e2.status IN ('active','promoted','repeated')
                         WHERE r2.subject_id = ? AND r2.term_id = ? AND r2.score > ?",
                        [$classId, $yearId, $r['subject_id'], $viewTermId, $r['score']]
                    );
                    $results[] = [
                        'subject_name'     => $r['subject_name'],
                        'score'            => $r['score'],
                        'grade_label'      => $gradeInfo['label'],
                        'subject_position' => $rank['pos'] ?? 'N/A',
                        'remarks'          => $r['remarks'] ?? '',
                    ];
                    $totalScore += (float)$r['score'];
                }

                // Overall grade
                $overallGrade = '';
                if (count($results) > 0) {
                    if (strtoupper($examBoard) === 'MSCE') {
                        $pts = array_map(fn($r) => (int)getGradeInfo((float)$r['score'], $grades)['label'], $results);
                        $overallGrade = $pts ? (string)round(array_sum($pts) / count($pts)) : '';
                    } else {
                        $avg = $totalScore / count($results);
                        $overallGrade = getGradeInfo($avg, $grades)['label'];
                    }
                }

                // Class position
                if (strtoupper($examBoard) === 'MSCE') {
                    $pos = getMscePosition($viewStudentId, $classId, $yearId, $viewTermId, $grades);
                    $classPosition = $pos['position'];
                    $totalStudents = $pos['total_students'];
                } else {
                    $summary = DB::fetchOne(
                        "SELECT class_position FROM student_academic_summary
                         WHERE student_id = ? AND term_id = ? AND class_id = ?",
                        [$viewStudentId, $viewTermId, $classId]
                    );
                    $classPosition = $summary['class_position'] ?? null;
                    $totalRow = DB::fetchOne(
                        "SELECT COUNT(DISTINCT r.student_id) AS cnt
                         FROM exam_results r
                         JOIN student_class_enrollments e ON e.student_id = r.student_id
                            AND e.class_id = ? AND e.year_id = ? AND e.status IN ('active','promoted','repeated')
                         WHERE r.term_id = ?",
                        [$classId, $yearId, $viewTermId]
                    );
                    $totalStudents = (int)($totalRow['cnt'] ?? 0);
                }

                $termInfo = DB::fetchOne(
                    "SELECT t.term_number, y.year_label,
                            (SELECT MIN(t2.start_date) FROM terms t2 WHERE t2.year_id = y.year_id AND t2.term_number = t.term_number + 1) AS next_start,
                            (SELECT MAX(t2.end_date)   FROM terms t2 WHERE t2.year_id = y.year_id AND t2.term_number = t.term_number + 1) AS next_end
                     FROM terms t JOIN academic_years y ON t.year_id = y.year_id WHERE t.term_id = ?",
                    [$viewTermId]
                );
                $termNumber = $termInfo['term_number'] ?? '';
                $yearLabel  = $termInfo['year_label']  ?? '';

                $paidRow = DB::fetchOne(
                    "SELECT COALESCE(SUM(amount_paid),0) AS total FROM fee_payments WHERE student_id = ? AND term_id = ?",
                    [$viewStudentId, $viewTermId]
                );
                $feeBalance = max(0, $feeAmount - (float)($paidRow['total'] ?? 0));

                $bursary = DB::fetchOne(
                    "SELECT 1 FROM bursary_records WHERE student_id = ? AND year_id = ? AND status = 'active'",
                    [$viewStudentId, $yearId]
                );
                if ($bursary) $feeBalance = 0;

                $classTeacher = DB::fetchOne(
                    "SELECT first_name, last_name, signature_image FROM teachers WHERE assigned_class_id = ? AND position = 'CT' LIMIT 1",
                    [$classId]
                );
                $headTeacher  = DB::fetchOne(
                    "SELECT first_name, last_name, signature_image FROM teachers WHERE position = 'HT' LIMIT 1"
                );
                $classTeacherName   = $classTeacher ? $classTeacher['first_name'] . ' ' . $classTeacher['last_name'] : '';
                $headTeacherName    = $headTeacher  ? $headTeacher['first_name']  . ' ' . $headTeacher['last_name']  : '';
                $classTeacherSigUri = '';
                $headTeacherSigUri  = '';
                if ($classTeacher && !empty($classTeacher['signature_image'])) {
                    $sigPath = SMS_ROOT . '/' . ltrim($classTeacher['signature_image'], '/');
                    $classTeacherSigUri = imageToBase64Uri($sigPath);
                }
                if ($headTeacher && !empty($headTeacher['signature_image'])) {
                    $sigPath = SMS_ROOT . '/' . ltrim($headTeacher['signature_image'], '/');
                    $headTeacherSigUri = imageToBase64Uri($sigPath);
                }

                $logoPath    = SMS_ROOT . '/assets/images/logo/logo.jpg';
                $logoDataUri = imageToBase64Uri($logoPath);

                $fullName  = $exportStudent['first_name'] . ' ' . $exportStudent['last_name'];
                $regNumber = $exportStudent['registration_number'];

                $html = buildReportHtml([
                    'fullName'          => $fullName,
                    'regNumber'         => $regNumber,
                    'className'         => $className,
                    'termNumber'        => $termNumber,
                    'yearLabel'         => $yearLabel,
                    'classPosition'     => $classPosition,
                    'totalStudents'     => $totalStudents,
                    'examBoard'         => $examBoard,
                    'results'           => $results,
                    'totalScore'        => $totalScore,
                    'overallGrade'      => $overallGrade,
                    'grades'            => $grades,
                    'feeAmount'         => $feeAmount,
                    'feeBalance'        => $feeBalance,
                    'logoDataUri'       => $logoDataUri,
                    'classTeacherName'  => $classTeacherName,
                    'headTeacherName'   => $headTeacherName,
                    'classTeacherSigUri'=> $classTeacherSigUri,
                    'headTeacherSigUri' => $headTeacherSigUri,
                    'nextTermStart'     => $termInfo['next_start'] ?? '',
                    'nextTermEnd'       => $termInfo['next_end']   ?? '',
                ]);

                if ($isPdf) {
                    // ── PDF export (compatible Dompdf instantiation) ──
                    require_once SMS_ROOT . '/vendor/dompdf/vendor/autoload.php';
                    $dompdf = new \Dompdf\Dompdf();
                    $dompdf->set_option('isRemoteEnabled', false);
                    $dompdf->set_option('isHtml5ParserEnabled', true);
                    $dompdf->set_option('defaultPaperSize', 'A4');
                    $dompdf->loadHtml($html);
                    $dompdf->setPaper([0, 0, 815.76, 1056.24], 'portrait');
                    $dompdf->render();
                    $filename = 'Report_' . preg_replace('/\s+/', '_', $fullName) . '_Term' . $termNumber . '.pdf';
                    $dompdf->stream($filename, ['Attachment' => 1]);
                    exit;
                }

                if ($isView) {
                    // ── On‑screen view for admin (same as student) ────
                    echo $html;
                    exit;
                }
            }
        }
    }

    // ── ADMIN CLASS LIST PAGE ─────────────────────────────────────────
    $selectedClassId = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;
    $classes         = DB::fetchAll("SELECT class_id, class_name FROM classes ORDER BY class_name");
    $students        = [];

    if ($selectedClassId) {
        $students = DB::fetchAll(
            "SELECT s.student_id, s.first_name, s.last_name, s.registration_number, c.class_name
             FROM students s
             JOIN student_class_enrollments e ON s.student_id = e.student_id
                AND e.class_id = ? AND e.year_id = ? AND e.status IN ('active','promoted','repeated')
             JOIN classes c ON e.class_id = c.class_id
             WHERE s.status = 'active'
             ORDER BY s.last_name, s.first_name",
            [$selectedClassId, $yearId]
        );

        foreach ($students as &$stu) {
            $sid     = $stu['student_id'];
            $bursary = DB::fetchOne(
                "SELECT 1 FROM bursary_records WHERE student_id = ? AND year_id = ? AND status = 'active'",
                [$sid, $yearId]
            );
            $hasBursary = (bool)$bursary;
            $paidRow    = DB::fetchOne(
                "SELECT COALESCE(SUM(amount_paid),0) AS total FROM fee_payments WHERE student_id = ? AND term_id = ?",
                [$sid, $termId]
            );
            $paid    = (float)($paidRow['total'] ?? 0);
            $balance = $hasBursary ? 0 : max(0, $feeAmount - $paid);

            if ($hasBursary)      { $statusLabel = 'Bursary';     $badgeClass = 'bg-sky'; }
            elseif ($balance == 0){ $statusLabel = 'Fully Paid';  $badgeClass = 'bg-green'; }
            elseif ($paid > 0)    { $statusLabel = 'Partial';     $badgeClass = 'bg-amber'; }
            else                  { $statusLabel = 'Unpaid';      $badgeClass = 'bg-red'; }

            $stu['fee']          = $feeAmount;
            $stu['paid']         = $paid;
            $stu['balance']      = $balance;
            $stu['status_label'] = $statusLabel;
            $stu['status_class'] = $badgeClass;
        }
        unset($stu);
    }
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width,initial-scale=1.0"/>
<title>Student Reports — Admin</title>
<link rel="stylesheet" href="../assets/css/global.css"/>
<style>
/* ── Admin page ──────────────────────────────────────────────── */
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: 'Segoe UI', Arial, sans-serif; background: #f1f5f9; color: #1e293b; }

.topbar {
    background: #0f172a; color: #fff;
    padding: 14px 28px;
    display: flex; justify-content: space-between; align-items: center;
    box-shadow: 0 2px 8px rgba(0,0,0,.25);
}
.topbar h1 { font-size: 1.15rem; font-weight: 700; letter-spacing: .02em; }
.topbar a  { color: #94a3b8; text-decoration: none; font-size: .9rem; font-weight: 600; }
.topbar a:hover { color: #fff; }

.wrap { max-width: 1300px; margin: 32px auto; padding: 0 24px; }

.breadcrumb { display: flex; align-items: center; gap: 8px; margin-bottom: 20px; }
.breadcrumb a { color: #3b82f6; text-decoration: none; font-weight: 600; font-size: .9rem; }
.breadcrumb a:hover { text-decoration: underline; }
.breadcrumb span { color: #94a3b8; font-size: .9rem; }

.card {
    background: #fff; border-radius: 14px;
    padding: 28px 32px;
    box-shadow: 0 4px 20px rgba(0,0,0,.06);
}

.card-title { font-size: 1.1rem; font-weight: 700; color: #0f172a; margin-bottom: 20px; }

/* Filter */
.filter-bar { display: flex; align-items: center; gap: 14px; margin-bottom: 24px; }
.filter-bar label { font-weight: 600; font-size: .95rem; color: #334155; white-space: nowrap; }
.filter-bar select {
    padding: 9px 14px; border-radius: 8px;
    border: 1.5px solid #cbd5e1; font-size: .95rem;
    color: #1e293b; background: #f8fafc;
    cursor: pointer; min-width: 200px;
    transition: border-color .2s;
}
.filter-bar select:focus { outline: none; border-color: #3b82f6; }

/* Table */
.tbl-wrap { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: .9rem; }
thead tr { background: #f8fafc; }
th { padding: 12px 16px; text-align: left; font-weight: 700; color: #475569;
     border-bottom: 2px solid #e2e8f0; white-space: nowrap; }
td { padding: 12px 16px; border-bottom: 1px solid #f1f5f9; color: #334155; vertical-align: middle; }
tbody tr:hover { background: #f8fafc; }
tbody tr:last-child td { border-bottom: none; }

.badge {
    display: inline-block; padding: 4px 13px; border-radius: 20px;
    font-size: .78rem; font-weight: 700; letter-spacing: .02em;
}
.bg-green  { background: #dcfce7; color: #166534; }
.bg-amber  { background: #fef3c7; color: #92400e; }
.bg-red    { background: #fee2e2; color: #991b1b; }
.bg-sky    { background: #e0f2fe; color: #075985; }

.btn-dl, .btn-view {
    display: inline-flex; align-items: center; gap: 6px;
    padding: 7px 16px; border-radius: 8px; font-size: .85rem; font-weight: 600;
    text-decoration: none; transition: background .2s, transform .1s;
}
.btn-dl { background: #3b82f6; color: #fff; }
.btn-dl:hover { background: #2563eb; transform: translateY(-1px); }
.btn-view { background: #16a34a; color: #fff; margin-right: 6px; }
.btn-view:hover { background: #15803d; transform: translateY(-1px); }
.btn-dl svg, .btn-view svg { width: 14px; height: 14px; flex-shrink: 0; }

.empty-msg { text-align: center; color: #94a3b8; padding: 40px 0; font-size: .95rem; }
</style>
</head>
<body>

<div class="topbar">
  <h1>📋 Student Reports — Admin</h1>
  <a href="../auth/logout.php">Logout →</a>
</div>

<div class="wrap">
  <div class="breadcrumb">
    <a href="../admin/dashboard.php">← Admin Dashboard</a>
    <span>/ Student Reports</span>
  </div>

  <div class="card">
    <div class="card-title">Download Student Report Cards</div>

    <div class="filter-bar">
      <label for="class_id">Select Class:</label>
      <form method="get" style="display:contents">
        <select name="class_id" id="class_id" onchange="this.form.submit()">
          <option value="">— Choose Class —</option>
          <?php foreach ($classes as $cls): ?>
            <option value="<?= $cls['class_id'] ?>"
              <?= $cls['class_id'] == $selectedClassId ? 'selected' : '' ?>>
              <?= htmlspecialchars($cls['class_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </form>
    </div>

    <?php if ($selectedClassId): ?>
      <?php if (!empty($students)): ?>
        <div class="tbl-wrap">
        <table>
          <thead>
            <tr>
              <th>#</th>
              <th>Student Name</th>
              <th>Reg No.</th>
              <th>Class</th>
              <th>Fee (MK)</th>
              <th>Paid (MK)</th>
              <th>Balance (MK)</th>
              <th>Status</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($students as $i => $stu): ?>
            <tr>
              <td><?= $i + 1 ?></td>
              <td><?= htmlspecialchars($stu['first_name'] . ' ' . $stu['last_name']) ?></td>
              <td><?= htmlspecialchars($stu['registration_number']) ?></td>
              <td><?= htmlspecialchars($stu['class_name']) ?></td>
              <td><?= number_format($stu['fee'], 2) ?></td>
              <td><?= number_format($stu['paid'], 2) ?></td>
              <td><?= number_format($stu['balance'], 2) ?></td>
              <td><span class="badge <?= $stu['status_class'] ?>"><?= htmlspecialchars($stu['status_label']) ?></span></td>
              <td style="display:flex; gap:6px;">
                <a href="?student_id=<?= $stu['student_id'] ?>&view=1&term_id=<?= $termId ?>"
                   class="btn-view" target="_blank" title="View Report">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="10"/><path d="M12 16v-5M12 8v-1"/>
                  </svg> View
                </a>
                <a href="?student_id=<?= $stu['student_id'] ?>&export=pdf&term_id=<?= $termId ?>&class_id=<?= $selectedClassId ?>"
                   class="btn-dl" target="_blank">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 16l-4-4h3V4h2v8h3l-4 4z"/><rect x="4" y="18" width="16" height="2" rx="1"/>
                  </svg> PDF
                </a>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        </div>
      <?php else: ?>
        <p class="empty-msg">No active students found in this class.</p>
      <?php endif; ?>
    <?php else: ?>
      <p class="empty-msg">Please select a class above to view students and download report cards.</p>
    <?php endif; ?>
  </div>
</div>
</body>
</html>
    <?php
    exit;
}

/* ═══════════════════════════════════════════════════════════════════════
   STUDENT VIEW (unchanged, same as before)
═══════════════════════════════════════════════════════════════════════ */

// … rest of student view is identical to your last version …
// (I'm omitting it here for brevity – keep your existing student code unchanged)

/* ═══════════════════════════════════════════════════════════════════════
   STUDENT VIEW
═══════════════════════════════════════════════════════════════════════ */
$student = DB::fetchOne(
    "SELECT s.*, u.username FROM students s JOIN users u ON s.user_id = u.user_id WHERE s.user_id = ?",
    [$userId]
);
if (!$student) {
    session_destroy();
    header('Location: ' . BASE_PATH . '/auth/login.php');
    exit;
}

$studentId = $student['student_id'];
$fullName  = $student['first_name'] . ' ' . $student['last_name'];
$regNumber = $student['registration_number'];

// Year / term
$currentYear = DB::fetchOne("SELECT * FROM academic_years WHERE is_current = 1");
$currentTerm = DB::fetchOne("SELECT * FROM terms WHERE is_current = 1");
$yearId = $currentYear['year_id'] ?? null;
$termId = $currentTerm['term_id'] ?? null;

// Enrollment
$enrollment = DB::fetchOne(
    "SELECT * FROM student_class_enrollments
     WHERE student_id = ? AND year_id = ? AND status IN ('active','promoted','repeated')",
    [$studentId, $yearId]
);
if (!$enrollment) die("You are not enrolled in the current academic year.");

$classId   = $enrollment['class_id'];
$class     = DB::fetchOne("SELECT * FROM classes WHERE class_id = ?", [$classId]);
$className = $class['class_name'] ?? '';
$examBoard = $class['exam_board']  ?? 'JCE';

// Fee gate
$fee       = DB::fetchOne("SELECT amount FROM fees WHERE is_current = 1");
$feeAmount = $fee ? (float)$fee['amount'] : 0;

$paid      = DB::fetchOne(
    "SELECT COALESCE(SUM(amount_paid),0) AS total FROM fee_payments WHERE student_id = ? AND term_id = ?",
    [$studentId, $termId]
);
$totalPaid = (float)($paid['total'] ?? 0);

$bursary      = DB::fetchOne(
    "SELECT * FROM bursary_records WHERE student_id = ? AND year_id = ? AND status = 'active'",
    [$studentId, $yearId]
);
$bursaryActive = (bool)$bursary;
$balance       = $bursaryActive ? 0 : max(0, $feeAmount - $totalPaid);
$feeGatePassed = ($balance == 0);

// Available terms
$terms = DB::fetchAll(
    "SELECT DISTINCT t.term_id, t.term_number, t.start_date, t.end_date, y.year_label
     FROM exam_results r
     JOIN terms t ON r.term_id = t.term_id
     JOIN academic_years y ON t.year_id = y.year_id
     WHERE r.student_id = ?
     ORDER BY y.year_label, t.term_number",
    [$studentId]
);

$selectedTermId = isset($_GET['term']) ? (int)$_GET['term'] : ($termId ?? ($terms[0]['term_id'] ?? 0));
if ($selectedTermId && !in_array($selectedTermId, array_column($terms, 'term_id'))) {
    $selectedTermId = $terms[0]['term_id'] ?? 0;
}

$selectedTermInfo = null;
foreach ($terms as $t) {
    if ($t['term_id'] == $selectedTermId) { $selectedTermInfo = $t; break; }
}
$termNumber = $selectedTermInfo['term_number'] ?? '';
$yearLabel  = $selectedTermInfo['year_label']  ?? '';

// Grading scales
$grades = DB::fetchAll(
    "SELECT * FROM grading_scales WHERE exam_board = ? ORDER BY min_score DESC",
    [$examBoard]
);

// Results
$results      = [];
$totalScore   = 0;
$subjectCount = 0;

if ($selectedTermId) {
    $rawResults = DB::fetchAll(
        "SELECT r.subject_id, s.subject_name, r.score, r.remarks
         FROM exam_results r
         JOIN subjects s ON r.subject_id = s.subject_id
         WHERE r.student_id = ? AND r.term_id = ?
         ORDER BY s.subject_name",
        [$studentId, $selectedTermId]
    );
    foreach ($rawResults as $res) {
        $gradeInfo = getGradeInfo((float)$res['score'], $grades);
        $rank      = DB::fetchOne(
            "SELECT COUNT(*)+1 AS pos
             FROM exam_results r
             JOIN student_class_enrollments e ON e.student_id = r.student_id
                AND e.class_id = ? AND e.year_id = ? AND e.status IN ('active','promoted','repeated')
             WHERE r.subject_id = ? AND r.term_id = ? AND r.score > ?",
            [$classId, $yearId, $res['subject_id'], $selectedTermId, $res['score']]
        );
        $results[] = [
            'subject_name'     => $res['subject_name'],
            'score'            => $res['score'],
            'grade_label'      => $gradeInfo['label'],
            'subject_position' => $rank['pos'] ?? 'N/A',
            'remarks'          => $res['remarks'] ?? '',
        ];
        $totalScore += (float)$res['score'];
        $subjectCount++;
    }
}

// Overall grade
$overallGrade = '';
if ($subjectCount > 0) {
    if (strtoupper($examBoard) === 'MSCE') {
        $pts          = array_map(fn($r) => (int)getGradeInfo((float)$r['score'], $grades)['label'], $results);
        $overallGrade = $pts ? (string)round(array_sum($pts) / count($pts)) : '';
    } else {
        $overallGrade = getGradeInfo($totalScore / $subjectCount, $grades)['label'];
    }
}

// Class position
if (strtoupper($examBoard) === 'MSCE') {
    $pos           = getMscePosition($studentId, $classId, $yearId, $selectedTermId, $grades);
    $classPosition = $pos['position'];
    $totalStudents = $pos['total_students'];
} else {
    $summary = DB::fetchOne(
        "SELECT class_position FROM student_academic_summary
         WHERE student_id = ? AND term_id = ? AND class_id = ?",
        [$studentId, $selectedTermId, $classId]
    );
    $classPosition = $summary['class_position'] ?? null;
    $total         = DB::fetchOne(
        "SELECT COUNT(DISTINCT r.student_id) AS cnt
         FROM exam_results r
         JOIN student_class_enrollments e ON e.student_id = r.student_id
            AND e.class_id = ? AND e.year_id = ? AND e.status IN ('active','promoted','repeated')
         WHERE r.term_id = ?",
        [$classId, $yearId, $selectedTermId]
    );
    $totalStudents = (int)($total['cnt'] ?? 0);
}

// Teacher signatures
$classTeacher = DB::fetchOne(
    "SELECT first_name, last_name, signature_image FROM teachers WHERE assigned_class_id = ? AND position = 'CT' LIMIT 1",
    [$classId]
);
$headTeacher  = DB::fetchOne(
    "SELECT first_name, last_name, signature_image FROM teachers WHERE position = 'HT' LIMIT 1"
);
$classTeacherName   = $classTeacher ? $classTeacher['first_name'] . ' ' . $classTeacher['last_name'] : '';
$headTeacherName    = $headTeacher  ? $headTeacher['first_name']  . ' ' . $headTeacher['last_name']  : '';
$classTeacherSigUri = '';
$headTeacherSigUri  = '';
if ($classTeacher && !empty($classTeacher['signature_image'])) {
    $classTeacherSigUri = imageToBase64Uri(SMS_ROOT . '/' . ltrim($classTeacher['signature_image'], '/'));
}
if ($headTeacher && !empty($headTeacher['signature_image'])) {
    $headTeacherSigUri  = imageToBase64Uri(SMS_ROOT . '/' . ltrim($headTeacher['signature_image'], '/'));
}

// Next term info
$nextTermInfo = DB::fetchOne(
    "SELECT start_date, end_date FROM terms
     WHERE year_id = ? AND term_number = ? + 1
     ORDER BY term_number ASC LIMIT 1",
    [$yearId, $termNumber]
);

// Logo base64
$logoPath    = SMS_ROOT . '/assets/images/logo/logo.jpg';
$logoDataUri = imageToBase64Uri($logoPath);

/* ── PDF EXPORT (student) ───────────────────────────────────────────── */
if (isset($_GET['export']) && $_GET['export'] === 'pdf' && $feeGatePassed && $selectedTermId) {
    require_once SMS_ROOT . '/vendor/dompdf/vendor/autoload.php';

    $html = buildReportHtml([
        'fullName'          => $fullName,
        'regNumber'         => $regNumber,
        'className'         => $className,
        'termNumber'        => $termNumber,
        'yearLabel'         => $yearLabel,
        'classPosition'     => $classPosition,
        'totalStudents'     => $totalStudents,
        'examBoard'         => $examBoard,
        'results'           => $results,
        'totalScore'        => $totalScore,
        'overallGrade'      => $overallGrade,
        'grades'            => $grades,
        'feeAmount'         => $feeAmount,
        'feeBalance'        => $balance,
        'logoDataUri'       => $logoDataUri,
        'classTeacherName'  => $classTeacherName,
        'headTeacherName'   => $headTeacherName,
        'classTeacherSigUri'=> $classTeacherSigUri,
        'headTeacherSigUri' => $headTeacherSigUri,
        'nextTermStart'     => $nextTermInfo['start_date'] ?? '',
        'nextTermEnd'       => $nextTermInfo['end_date']   ?? '',
    ]);

    // --- Dompdf with custom paper size (unchanged) ---
    $options = new \Dompdf\Options();
    $options->set('isRemoteEnabled', false);
    $options->set('isHtml5ParserEnabled', true);
    $options->set('defaultPaperSize', 'A4');
    $dompdf = new \Dompdf\Dompdf($options);

    $dompdf->loadHtml($html);
    $dompdf->setPaper([0, 0, 815.76, 1056.24], 'portrait');  // 11.33 × 14.67 inches
    $dompdf->render();
    $filename = 'Report_' . preg_replace('/\s+/', '_', $fullName) . '_Term' . $termNumber . '.pdf';
    $dompdf->stream($filename, ['Attachment' => 1]);
    exit;
}

/* ═══════════════════════════════════════════════════════════════════════
   HTML STUDENT PAGE (unchanged)
═══════════════════════════════════════════════════════════════════════ */
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width,initial-scale=1.0"/>
<title>Report Card — <?= htmlspecialchars(APP_SHORT) ?></title>
<link rel="stylesheet" href="../assets/css/global.css"/>
<style>
/* ── Student page shell (unchanged) ───────────────────────────── */
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: 'Segoe UI', Arial, sans-serif; background: #f1f5f9; color: #1e293b; }

.topbar {
    background: #1e3a5f; color: #fff;
    padding: 14px 28px;
    display: flex; justify-content: space-between; align-items: center;
    box-shadow: 0 2px 8px rgba(0,0,0,.2);
}
.topbar h1 { font-size: 1.15rem; font-weight: 700; }
.topbar a  { color: #93c5fd; text-decoration: none; font-weight: 600; font-size: .9rem; }
.topbar a:hover { color: #fff; }

.page-wrap { max-width: 900px; margin: 28px auto; padding: 0 20px; }

.back-link {
    display: inline-flex; align-items: center; gap: 6px;
    color: #3b82f6; text-decoration: none; font-weight: 600;
    font-size: .9rem; margin-bottom: 18px;
}
.back-link:hover { text-decoration: underline; }

/* Term selector */
.term-bar {
    display: flex; align-items: center; justify-content: flex-end;
    gap: 10px; margin-bottom: 16px;
}
.term-bar label { font-weight: 700; font-size: .9rem; color: #334155; }
.term-bar select {
    padding: 7px 13px; border-radius: 8px;
    border: 1.5px solid #cbd5e1; font-size: .9rem;
    color: #1e293b; background: #f8fafc;
}
.term-bar select:focus { outline: none; border-color: #3b82f6; }

/* Fee gate */
.fee-gate {
    background: #fff7ed; border: 1.5px solid #fed7aa;
    border-radius: 12px; padding: 32px 24px; text-align: center;
    box-shadow: 0 2px 12px rgba(0,0,0,.06);
}
.fee-gate h3 { font-size: 1.2rem; color: #9a3412; margin-bottom: 10px; }
.fee-gate p  { color: #7c2d12; margin-bottom: 6px; }

/* Export button */
.export-btn {
    display: inline-flex; align-items: center; gap: 8px;
    padding: 10px 22px; background: #16a34a; color: #fff;
    border-radius: 9px; font-weight: 700; text-decoration: none;
    font-size: .95rem; margin-top: 22px;
    box-shadow: 0 2px 8px rgba(22,163,74,.25);
    transition: background .2s, transform .15s;
}
.export-btn:hover { background: #15803d; transform: translateY(-2px); }
.export-btn svg   { width: 18px; height: 18px; }

/* ── Report card (on‑screen) ─────────────────────────────────── */
.report-card {
    background: #fff;
    padding: 38px 46px;
    box-shadow: 0 4px 28px rgba(0,0,0,.12);
    border-radius: 6px;
    font-family: Arial, Helvetica, sans-serif;
    font-size: 9.8pt;
    line-height: 1.30;
    color: #000;
}

/* Header */
.hd-wrap {
    display: flex;
    align-items: center;
    border: 1.6px solid #000;
    padding: 7px 10px 6px 8px;
    gap: 12px;
    margin-bottom: 5px;
}
.hd-logo {
    width: 76px; min-width: 76px; height: 76px;
    border: 1.5px dashed #aaa;
    display: flex; align-items: center; justify-content: center;
    font-size: 7pt; color: #888; overflow: hidden; flex-shrink: 0;
}
.hd-logo img { width: 76px; height: 76px; object-fit: contain; display: block; }
.hd-info { flex: 1; text-align: center; }
.hd-school  { font-size: 15.5pt; font-weight: 900; text-transform: uppercase; letter-spacing: .01em; margin-bottom: 4px; }
.hd-addr    { font-size: 9pt; font-weight: 700; margin-bottom: 5px; line-height: 1.4; }
.hd-year    { font-size: 10.5pt; font-weight: 700; margin-bottom: 3px; }
.hd-title   { font-size: 11.5pt; font-weight: 900; text-align: center; text-decoration: underline; letter-spacing: .02em; margin-top: 3px; }

/* Student line */
.stu-line {
    font-size: 10.5pt; font-weight: 700; margin: 6px 0 5px;
    border-bottom: 1px solid #000; padding-bottom: 4px;
    letter-spacing: .01em;
}

/* Marks table */
.marks-tbl { width: 100%; border-collapse: collapse; margin-bottom: 5px; font-size: 9.5pt; }
.marks-tbl th, .marks-tbl td { border: 1.3px solid #000; padding: 3.5px 6px; vertical-align: middle; }
.marks-tbl thead th { font-weight: 900; background: #fff; text-align: left; line-height: 1.3; }
.marks-tbl thead th.c { text-align: center; }
.marks-tbl tbody td.subj { font-weight: 700; }
.marks-tbl tbody td.num  { text-align: center; }
.marks-tbl tbody tr.total td { font-weight: 900; background: #f0f0f0; }

/* Summary */
.summary { margin: 6px 0; }
.summary p { font-size: 9.5pt; font-weight: 700; margin-bottom: 5px; line-height: 1.4; }
.summary p.light { font-weight: 400; }
.summary p.light strong { font-weight: 700; }

/* Grading */
.grade-wrap {
    margin: 5px 0 6px; border: 1.3px solid #000;
    padding: 6px 10px 10px; font-size: 9pt;
}
.grade-title { font-weight: 900; font-size: 10pt; margin-bottom: 5px; text-decoration: underline; }
.grade-cols  { display: flex; gap: 30px; }
.grade-col h4 { font-size: 9.5pt; font-weight: 900; margin-bottom: 4px; }
.grade-col table { border-collapse: collapse; }
.grade-col td { padding: 1.5px 10px 1.5px 0; font-weight: 700; }
.msce-g {
    display: grid;
    grid-template-columns: 68px 145px 68px 130px;
    gap: 2px 0; align-items: start;
}
.msce-g span { font-weight: 700; }

/* Signature row */
.sig-row { display: flex; gap: 30px; margin: 6px 0 4px; }
.sig-blk {
    flex: 1; border-top: 1px dashed #333;
    padding-top: 4px; text-align: center;
    font-size: 8.5pt; font-weight: 700;
}
.sig-blk img { max-height: 38px; max-width: 130px; display: block; margin: 0 auto 3px; }

/* Footer */
.foot-lines { margin: 7px 0 5px; }
.foot-lines p { font-size: 10pt; font-weight: 700; margin-bottom: 6px; }

/* Motto */
.motto { text-align: center; font-size: 13pt; font-weight: 900; font-style: italic; margin-top: 8px; }

/* Print */
@media print {
    body, html { background: none; }
    .topbar, .page-wrap > .back-link, .term-bar, .fee-gate, .export-btn { display: none !important; }
    .page-wrap { max-width: 100%; margin: 0; padding: 0; }
    .report-card { box-shadow: none; padding: 14mm 16mm 12mm; border-radius: 0; }
    @page { size: A4; margin: 0; }
}
</style>
</head>
<body>

<div class="topbar">
  <h1>📄 <?= htmlspecialchars(APP_SHORT) ?> — Report Card</h1>
  <a href="../auth/logout.php">Logout →</a>
</div>

<div class="page-wrap">
  <a href="dashboard.php" class="back-link">← Back to Dashboard</a>

  <?php if (!$feeGatePassed): ?>
    <div class="fee-gate">
      <h3>🔒 Report Card Locked</h3>
      <p>Your outstanding fee balance is <strong>MWK <?= number_format($balance, 2) ?></strong>.</p>
      <p>Please visit the bursar to clear your balance, or verify your bursary status.</p>
    </div>

  <?php else: ?>

    <?php if (!empty($terms)): ?>
    <div class="term-bar">
      <label for="term">View Term:</label>
      <form method="get" action="" style="display:contents">
        <select name="term" id="term" onchange="this.form.submit()">
          <?php foreach ($terms as $t): ?>
            <option value="<?= $t['term_id'] ?>" <?= $t['term_id'] == $selectedTermId ? 'selected' : '' ?>>
              <?= htmlspecialchars($t['year_label']) ?> — Term <?= $t['term_number'] ?>
            </option>
          <?php endforeach; ?>
        </select>
      </form>
    </div>
    <?php endif; ?>

    <div class="report-card">

      <!-- HEADER -->
      <div class="hd-wrap">
        <div class="hd-logo">
          <?php if ($logoDataUri): ?>
            <img src="<?= $logoDataUri ?>" alt="Logo"/>
          <?php else: ?>
            LOGO<br/>HERE
          <?php endif; ?>
        </div>
        <div class="hd-info">
          <div class="hd-school"><?= htmlspecialchars(APP_NAME) ?></div>
          <div class="hd-addr">
            THE HEADTEACHER, <?= htmlspecialchars(APP_NAME) ?>,
            POST OFFICE BOX 176, MZUZU, MALAWI.<br/>
            Contact: 0981933973 / 0882771091
          </div>
          <div class="hd-year"><?= htmlspecialchars($yearLabel) ?> ACADEMIC YEAR</div>
          <div class="hd-title">STUDENTS PROGRESS REPORT</div>
        </div>
      </div>

      <!-- STUDENT LINE -->
      <div class="stu-line">
        NAME OF STUDENT: <?= htmlspecialchars($fullName) ?>
        &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;
        FORM: <?= htmlspecialchars($className) ?>
        &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;
        TERM: <?= htmlspecialchars($termNumber) ?>
        &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;
        REG NO: <?= htmlspecialchars($regNumber) ?>
      </div>

      <!-- MARKS TABLE -->
      <table class="marks-tbl">
        <colgroup>
          <col style="width:28%"/><col style="width:12%"/><col style="width:13%"/>
          <col style="width:9%"/><col style="width:24%"/><col style="width:14%"/>
        </colgroup>
        <thead>
          <tr>
            <th>SUBJECT</th>
            <th class="c">SCORE (%)</th>
            <th class="c">GRADE/<br/>POINTS</th>
            <th class="c">RANK</th>
            <th>TEACHER'S<br/>REMARK</th>
            <th class="c">SIGNATURE</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!empty($results)): ?>
            <?php foreach ($results as $r): ?>
            <tr>
              <td class="subj"><?= htmlspecialchars($r['subject_name']) ?></td>
              <td class="num"><?= number_format((float)$r['score'], 1) ?></td>
              <td class="num"><?= htmlspecialchars($r['grade_label']) ?></td>
              <td class="num"><?= htmlspecialchars((string)$r['subject_position']) ?></td>
              <td><?= htmlspecialchars($r['remarks'] ?? '') ?></td>
              <td></td>
            </tr>
            <?php endforeach; ?>
            <tr class="total">
              <td class="subj">TOTAL MARKS/POINTS</td>
              <td class="num"><?= number_format($totalScore, 1) ?></td>
              <td class="num"><?= htmlspecialchars($overallGrade) ?></td>
              <td class="num"></td><td></td><td></td>
            </tr>
          <?php else: ?>
            <tr><td colspan="6" class="num">No results found for this term.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>

      <!-- SUMMARY -->
      <div class="summary">
        <p>Overall Position: <strong><?= $classPosition ?? '…' ?></strong>
           &nbsp; Out of &nbsp; <strong><?= $totalStudents ?></strong> &nbsp; students
           &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;
           Results: ………………………………………
        </p>
        <p>Form teacher's remark: ………………………………………………………………………………………………………………………………………………………………</p>
        <p>Headteacher's remarks: ………………………………………………………………………………………………………………………………………………………………</p>
        <p class="light"><strong>Other School Requirements: SCHOOL UNIFORM, EXERCISE BOOKS, BLACK SHOES, BLACK SOCKS, BLACK JERSEY</strong></p>
      </div>

      <!-- GRADING SYSTEM -->
      <div class="grade-wrap">
        <div class="grade-title">GRADING SYSTEM</div>
        <div class="grade-cols">
          <div class="grade-col">
            <h4>JCE</h4>
            <table>
              <?php
              if (!empty($grades) && strtoupper($examBoard) === 'JCE'):
                foreach ($grades as $g): ?>
              <tr><td><?= $g['min_score'] ?>–<?= $g['max_score'] ?></td><td><?= htmlspecialchars($g['grade_label']) ?></td></tr>
              <?php endforeach;
              else: ?>
              <tr><td>75–100</td><td>A</td></tr>
              <tr><td>70–74</td><td>B</td></tr>
              <tr><td>60–69</td><td>C</td></tr>
              <tr><td>40–59</td><td>D</td></tr>
              <tr><td>0–39</td><td>F</td></tr>
              <?php endif; ?>
            </table>
          </div>
          <div class="grade-col">
            <h4>MSCE</h4>
            <div class="msce-g">
              <?php
              if (!empty($grades) && strtoupper($examBoard) === 'MSCE'):
                foreach ($grades as $g): ?>
              <span><?= $g['min_score'] ?>–<?= $g['max_score'] ?></span>
              <span><?= htmlspecialchars($g['grade_label'] . ' ' . ($g['grade_description'] ?? '')) ?></span>
              <?php endforeach;
              else: ?>
              <span>90–100</span><span>1 DISTINCTION</span>
              <span>80–89</span><span>2 DISTINCTION</span>
              <span>70–79</span><span>3 CREDIT</span>
              <span>65–69</span><span>4 CREDIT</span>
              <span>60–64</span><span>5 CREDIT</span>
              <span>55–59</span><span>6 CREDIT</span>
              <span>50–54</span><span>7 PASS</span>
              <span>41–49</span><span>8 PASS</span>
              <span>0–39</span><span>9 STATEMENT</span>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>

      <!-- SIGNATURES -->
      <div class="sig-row">
        <div class="sig-blk">
          <?php if ($classTeacherSigUri): ?>
            <img src="<?= $classTeacherSigUri ?>" alt="Signature"/>
          <?php endif; ?>
          <?= $classTeacherName ?: 'Class Teacher' ?><br/>Class Teacher's Signature
        </div>
        <div class="sig-blk">
          <?php if ($headTeacherSigUri): ?>
            <img src="<?= $headTeacherSigUri ?>" alt="Signature"/>
          <?php endif; ?>
          <?= $headTeacherName ?: 'Headteacher' ?><br/>Headteacher's Signature
        </div>
      </div>

      <!-- FOOTER -->
      <div class="foot-lines">
        <p>Next term begins on: <?= htmlspecialchars($nextTermInfo['start_date'] ?? '………………………………') ?>
           &nbsp;&nbsp;&nbsp; and ends on: <?= htmlspecialchars($nextTermInfo['end_date'] ?? '………………………………') ?></p>
        <p>Fees balance: MK <?= number_format($balance, 2) ?>
           &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;
           Fees for next term: MK <?= number_format($feeAmount, 2) ?></p>
      </div>

      <!-- MOTTO -->
      <div class="motto">"No school without sweat."</div>

      <!-- EXPORT -->
      <a href="?term=<?= $selectedTermId ?>&export=pdf" class="export-btn" target="_blank">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
          <path d="M12 16l-4-4h3V4h2v8h3l-4 4z"/>
          <rect x="4" y="18" width="16" height="2" rx="1"/>
        </svg>
        Export as PDF
      </a>

    </div><!-- /.report-card -->
  <?php endif; ?>
</div><!-- /.page-wrap -->
</body>
</html>