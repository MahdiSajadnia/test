<?php
/**
 * بخش «پروژه‌ها و پویش‌ها» درون پرونده یک شخص — person.php?id=ID#mod-projects
 */
$pdo = db();
$smap = prj_statuses();
$kmap = ['project' => 'پروژه', 'campaign' => 'پویش'];
$unit = prj_unit();

$st1 = $pdo->prepare("SELECT id, code, kind, title, status, progress_pct, 'مسئول اصلی' AS role_title, 0 AS contribution_amount
                      FROM projects_items WHERE lead_person_id = ?
                      UNION ALL
                      SELECT p.id, p.code, p.kind, p.title, p.status, p.progress_pct, pm.role_title, pm.contribution_amount
                      FROM project_members pm JOIN projects_items p ON p.id = pm.project_id
                      WHERE pm.person_id = ?
                      ORDER BY id DESC");
$st1->execute([(int)$id, (int)$id]);
$rows = $st1->fetchAll();
?>
<details class="card fold" id="mod-projects">
    <summary><h3>پروژه‌ها و پویش‌ها (<?= count($rows) ?>)</h3></summary>
    <?php if ($rows): ?>
    <div class="wrap">
        <table>
            <tr><th>کد / نوع</th><th>عنوان پروژه یا پویش</th><th>نقش</th><th>مشارکت (<?= e($unit) ?>)</th><th>وضعیت / پیشرفت</th></tr>
            <?php foreach ($rows as $r): ?>
            <tr>
                <td><b><?= e($r['code']) ?></b> <small class="muted">(<?= e($kmap[$r['kind']] ?? $r['kind']) ?>)</small></td>
                <td><a href="module_page.php?m=projects&p=view&id=<?= (int)$r['id'] ?>"><b><?= e($r['title']) ?></b></a></td>
                <td><?= e($r['role_title']) ?></td>
                <td><?= (int)$r['contribution_amount'] > 0 ? number_format((float)$r['contribution_amount']) : '—' ?></td>
                <td><span class="prj-badge <?= e($r['status']) ?>"><?= e($smap[$r['status']] ?? $r['status']) ?></span> (<?= (int)$r['progress_pct'] ?>٪)</td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>
    <?php else: ?>
        <p class="muted">این شخص در پروژه یا پویشی ثبت نشده است.</p>
    <?php endif; ?>
</details>
