<?php
define('UKLOOLE', true);
require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/admin-layout.php';
requireAdmin();
requirePagePermission('applications');
$db = db();

ensureColumn('applications', 'notes', "`notes` TEXT DEFAULT NULL");
ensureColumn('applications', 'has_laptop', "`has_laptop` TINYINT(1) DEFAULT 0");
ensureColumn('applications', 'has_internet', "`has_internet` TINYINT(1) DEFAULT 0");

$emailSentLabel = null;
$emailSentTo    = null;
$emailFailedLabel = null;
$emailFailedTo    = null;

if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!empty($_POST['delete_id'])) $db->prepare("DELETE FROM applications WHERE id=?")->execute([(int)$_POST['delete_id']]);
    elseif(!empty($_POST['status_id'])){
        $newStatus = trim($_POST['new_status']);
        $appId     = (int)$_POST['status_id'];

        $row = $db->prepare("SELECT a.*, j.title AS job_title FROM applications a LEFT JOIN jobs j ON a.job_id=j.id WHERE a.id=?");
        $row->execute([$appId]);
        $app = $row->fetch();

        $db->prepare("UPDATE applications SET status=? WHERE id=?")->execute([$newStatus,$appId]);

        if($app && $newStatus !== $app['status']){
            $jobTitle = $app['job_title'] ?? 'the role you applied for';
            $vars = [
                'name'             => h($app['name']),
                'job_title'        => h($jobTitle),
                'training_link'    => TRAINING_VIDEOS_URL,
                'onboarding_link'  => ONBOARDING_URL,
            ];

            $sent = false;

            if($newStatus === 'shortlisted'){
                $sent = sendTemplatedMail($app['email'], $app['name'], 'shortlisted', $vars,
                    "You've been shortlisted - $jobTitle",
                    '<p>Hi ' . h($app['name']) . ',</p>
                    <p>Good news! You have been <strong>shortlisted</strong> for the <strong>' . h($jobTitle) . '</strong> role at Ukloole.</p>
                    <p>As a next step, please go through our training videos here: <a href="' . TRAINING_VIDEOS_URL . '">' . TRAINING_VIDEOS_URL . '</a></p>
                    <p>Our team will follow up with further instructions soon.</p>
                    <p>Best,<br>The Ukloole Team</p>',
                    $app['job_id']
                );
            } elseif($newStatus === 'interview'){
                $sent = sendTemplatedMail($app['email'], $app['name'], 'interview', $vars,
                    "Interview invitation - $jobTitle",
                    '<p>Hi ' . h($app['name']) . ',</p>
                    <p>Great news! We would like to invite you for an <strong>interview</strong> for the <strong>' . h($jobTitle) . '</strong> role at Ukloole.</p>
                    <p>Our team will reach out shortly with the date, time, and format (video call or phone) for your interview. If you have any scheduling constraints, feel free to reply to this email and let us know.</p>
                    <p>Best,<br>The Ukloole Team</p>',
                    $app['job_id']
                );
            } elseif($newStatus === 'onboarding'){
                $sent = sendTemplatedMail($app['email'], $app['name'], 'onboarding', $vars,
                    "Welcome to Ukloole - $jobTitle",
                    '<p>Hi ' . h($app['name']) . ',</p>
                    <p>Congratulations! You have successfully passed our process for the <strong>' . h($jobTitle) . '</strong> role, and you are now part of the Ukloole talent pool.</p>
                    <p>Next, please complete onboarding using the link below: <a href="' . ONBOARDING_URL . '">' . ONBOARDING_URL . '</a></p>
                    <p>Our team will guide you through the remaining steps to get you started.</p>
                    <p>Welcome aboard!<br>The Ukloole Team</p>',
                    $app['job_id']
                );
            } elseif($newStatus === 'rejected'){
                $sent = sendTemplatedMail($app['email'], $app['name'], 'rejected', $vars,
                    "Update on your application - $jobTitle",
                    '<p>Hi ' . h($app['name']) . ',</p>
                    <p>Thank you for applying for the <strong>' . h($jobTitle) . '</strong> role at Ukloole, and for the time you invested in your application.</p>
                    <p>After careful review, we have decided not to move forward with your application at this time. This is not a reflection of your abilities, and we encourage you to apply for future roles that match your experience.</p>
                    <p>We wish you the best in your search.</p>
                    <p>Best,<br>The Ukloole Team</p>',
                    $app['job_id']
                );
            }
            // 'reviewing' and 'new' -> no email sent

            if($sent){
                $db->prepare("INSERT INTO application_emails (application_id, template_key) VALUES (?,?)")->execute([$appId, $newStatus]);
                $emailSentLabel = ucfirst($newStatus);
                $emailSentTo    = $app['name'];
            } elseif (in_array($newStatus, ['shortlisted','interview','onboarding','rejected'], true)) {
                $emailFailedLabel = ucfirst($newStatus);
                $emailFailedTo    = $app['name'];
            }
        }

        $redirectUrl = '/admin/applications.php';
        if ($emailSentLabel) $redirectUrl .= '?email_sent=' . urlencode($emailSentLabel) . '&applicant=' . urlencode($emailSentTo);
        elseif ($emailFailedLabel) $redirectUrl .= '?email_failed=' . urlencode($emailFailedLabel) . '&applicant=' . urlencode($emailFailedTo);
        redirect($redirectUrl);
    }
    redirect('/admin/applications.php');
}

$q      = trim($_GET['q'] ?? '');
$status = trim($_GET['status'] ?? '');
$validStatuses = ['new','reviewing','shortlisted','interview','onboarding','rejected'];
if (!in_array($status, $validStatuses, true)) $status = '';

$where  = [];
$params = [];
if ($q !== '') { $where[] = '(a.email LIKE ? OR a.name LIKE ?)'; $params[] = '%'.$q.'%'; $params[] = '%'.$q.'%'; }
if ($status !== '') { $where[] = 'a.status = ?'; $params[] = $status; }
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$stmt = $db->prepare("SELECT a.*,j.title AS job_title FROM applications a LEFT JOIN jobs j ON a.job_id=j.id $whereSql ORDER BY a.created_at DESC");
$stmt->execute($params);
$apps = $stmt->fetchAll();

// Counts per status for the filter pills (independent of the current filter, but respects search)
$countWhere  = $q !== '' ? 'WHERE a.email LIKE ? OR a.name LIKE ?' : '';
$countParams = $q !== '' ? ['%'.$q.'%', '%'.$q.'%'] : [];
$countStmt = $db->prepare("SELECT a.status, COUNT(*) AS c FROM applications a $countWhere GROUP BY a.status");
$countStmt->execute($countParams);
$statusCounts = ['new'=>0,'reviewing'=>0,'shortlisted'=>0,'interview'=>0,'onboarding'=>0,'rejected'=>0];
$totalCount = 0;
foreach ($countStmt->fetchAll() as $row) { $statusCounts[$row['status']] = (int)$row['c']; $totalCount += (int)$row['c']; }

// Build a per-applicant email history so HR can see what's already been sent
$db->exec("CREATE TABLE IF NOT EXISTS `application_emails` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `application_id` int(11) NOT NULL,
  `template_key` varchar(50) NOT NULL,
  `sent_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `application_id` (`application_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
$emailLog = [];
$logRows = $db->query("SELECT application_id, template_key, MAX(sent_at) AS last_sent FROM application_emails GROUP BY application_id, template_key")->fetchAll();
foreach ($logRows as $lr) { $emailLog[$lr['application_id']][] = $lr; }

adminHeader('Applications','applications');
?>
<?php if(!empty($_GET['email_sent'])): ?>
<script>alert(<?= json_encode($_GET['email_sent'] . ' email sent to ' . ($_GET['applicant'] ?? 'the applicant') . '.') ?>);</script>
<?php endif; ?>
<?php if(!empty($_GET['email_failed'])): ?>
<script>alert(<?= json_encode('Status was updated, but the ' . $_GET['email_failed'] . ' email FAILED to send to ' . ($_GET['applicant'] ?? 'the applicant') . '. Please check manually or try changing the status again.') ?>);</script>
<?php endif; ?>
<script>
const EMAIL_LABELS = {
  shortlisted: 'Shortlisted (training video link)',
  interview:   'Interview invitation',
  onboarding:  'Onboarding / welcome to talent pool',
  rejected:    'Rejection'
};
function confirmStatusChange(sel){
  const newStatus = sel.value;
  const original  = sel.getAttribute('data-original');
  const name      = sel.getAttribute('data-name');
  if (EMAIL_LABELS[newStatus]) {
    const ok = confirm('Send the "' + EMAIL_LABELS[newStatus] + '" email to ' + name + '?');
    if (!ok) { sel.value = original; return; }
  }
  sel.form.submit();
}

function saveAppMeta(id, field, value, el){
  fetch('/admin/save_application_meta.php', {
    method: 'POST',
    headers: {'Content-Type':'application/x-www-form-urlencoded'},
    body: 'id=' + encodeURIComponent(id) + '&field=' + encodeURIComponent(field) + '&value=' + encodeURIComponent(value)
  }).then(r => r.json()).then(data => {
    if (el) {
      el.style.transition = 'box-shadow .3s';
      el.style.boxShadow = data.ok ? '0 0 0 2px #22c55e55' : '0 0 0 2px #ef444455';
      setTimeout(() => { el.style.boxShadow = ''; }, 600);
    }
  }).catch(() => { if (el) { el.style.boxShadow = '0 0 0 2px #ef444455'; setTimeout(() => el.style.boxShadow='', 600); } });
}

let noteTimers = {};
function onNoteInput(el, id){
  clearTimeout(noteTimers[id]);
  noteTimers[id] = setTimeout(() => saveAppMeta(id, 'notes', el.value, el), 700);
}
function onCheckToggle(el, id, field){
  saveAppMeta(id, field, el.checked ? '1' : '0', el);
}
</script>
<style>
.apps-table-wrap { font-size: .8rem; }
.apps-scroll { overflow: auto; max-height: 72vh; border-top: 1px solid #f1f5f9; }
.apps-scroll table { min-width: 1150px; }
.apps-scroll thead th { position: sticky; top: 0; z-index: 2; background: #f8fafc; }
.apps-table-wrap th, .apps-table-wrap td { padding: .5rem .6rem; vertical-align: middle; }
.apps-table-wrap th { font-size: .72rem !important; text-transform: uppercase; letter-spacing: .03em; color: #64748b; white-space: nowrap; }
.apps-table-wrap td, .apps-table-wrap td * { font-size: .78rem; }
.apps-table-wrap .form-select-sm { font-size: .74rem !important; padding: .2rem .4rem; }
.apps-table-wrap .form-check-label { font-size: .7rem !important; }
.apps-table-wrap textarea.form-control-sm { font-size: .74rem !important; padding: .3rem .4rem; min-width: 140px; }
.apps-table-wrap .badge { font-size: .62rem !important; padding: .25em .45em; }
.apps-table-wrap .btn-sm { padding: .18rem .4rem; font-size: .74rem !important; }
.apps-table-wrap td strong { font-size: .82rem !important; }
.apps-table-wrap small { font-size: .68rem !important; }
.apps-scroll::-webkit-scrollbar { height: 12px; width: 12px; }
.apps-scroll::-webkit-scrollbar-track { background: #f1f5f9; }
.apps-scroll::-webkit-scrollbar-thumb { background: #94a3b8; border-radius: 10px; }
.apps-scroll::-webkit-scrollbar-thumb:hover { background: #64748b; }
</style>
<div class="admin-table apps-table-wrap">
<div class="p-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
<h6 class="fw-bold mb-0">Job Applications (<?= count($apps) ?>)</h6>
<form method="get" class="d-flex gap-2">
<?php if($status !== ''): ?><input type="hidden" name="status" value="<?= h($status) ?>"><?php endif; ?>
<input type="text" name="q" class="form-control form-control-sm" style="width:240px" placeholder="Search by email or name" value="<?= h($q) ?>">
<button type="submit" class="btn btn-sm btn-primary-custom"><i class="bi bi-search"></i></button>
<?php if($q !== '' || $status !== ''): ?><a href="/admin/applications.php" class="btn btn-sm btn-outline-secondary">Clear</a><?php endif; ?>
</form>
</div>
<div class="px-3 pt-3 pb-2 border-bottom d-flex flex-wrap gap-2">
<?php
$statusLabels = ['new'=>'New','reviewing'=>'Reviewing','shortlisted'=>'Shortlisted','interview'=>'Interview','onboarding'=>'Onboarding','rejected'=>'Rejected'];
$qParam = $q !== '' ? '&q=' . urlencode($q) : '';
?>
<a href="/admin/applications.php?<?= $q !== '' ? 'q=' . urlencode($q) : '' ?>" class="btn btn-sm <?= $status === '' ? 'btn-primary-custom' : 'btn-outline-secondary' ?>">All (<?= $totalCount ?>)</a>
<?php foreach ($statusLabels as $sKey => $sLabel): ?>
<a href="/admin/applications.php?status=<?= $sKey ?><?= $qParam ?>" class="btn btn-sm <?= $status === $sKey ? 'btn-primary-custom' : 'btn-outline-secondary' ?>"><?= $sLabel ?> (<?= $statusCounts[$sKey] ?>)</a>
<?php endforeach; ?>
</div>
<div class="px-3 pt-2" style="font-size:.72rem;color:#94a3b8"><i class="bi bi-arrow-left-right me-1"></i>Scroll sideways to see more columns</div>
<div class="apps-scroll">
<table class="table table-hover mb-0">
<thead><tr><th>#</th><th>Name</th><th>Email</th><th>Applied For</th><th>Status</th><th>Ready?</th><th>Notes</th><th>Date</th><th>Actions</th></tr></thead>
<tbody>
<?php if(empty($apps)): ?><tr><td colspan="9" class="text-center py-4 text-muted"><?php
    if ($q !== '' && $status !== '') echo 'No "' . h($statusLabels[$status]) . '" applications match "' . h($q) . '"';
    elseif ($status !== '') echo 'No applications are currently "' . h($statusLabels[$status]) . '"';
    elseif ($q !== '') echo 'No applications match "' . h($q) . '"';
    else echo 'No applications yet';
?></td></tr>
<?php else: foreach($apps as $a): ?>
<tr>
<td><?= $a['id'] ?></td>
<td><strong><?= h($a['name']) ?></strong><?php if($a['phone']): ?><br><small class="text-muted"><?= h($a['phone']) ?></small><?php endif; ?></td>
<td><a href="mailto:<?= h($a['email']) ?>"><?= h($a['email']) ?></a></td>
<td><?= h($a['job_title']??'Unknown Position') ?></td>
<td>
<form method="post" class="d-inline">
<input type="hidden" name="status_id" value="<?= $a['id'] ?>">
<select name="new_status" data-original="<?= h($a['status']) ?>" data-name="<?= h($a['name']) ?>" onchange="confirmStatusChange(this)" class="form-select form-select-sm" style="width:auto">
<?php foreach(['new','reviewing','shortlisted','interview','onboarding','rejected'] as $s): ?><option value="<?= $s ?>" <?= $a['status']===$s?'selected':'' ?>><?= ucfirst($s) ?></option><?php endforeach; ?>
</select>
</form>
<?php if (!empty($emailLog[$a['id']])): ?>
<div class="mt-1">
<?php foreach ($emailLog[$a['id']] as $log): ?>
<span class="badge bg-light text-dark border me-1 mb-1" style="font-size:.68rem;font-weight:500" title="Sent <?= date('M j, Y g:ia', strtotime($log['last_sent'])) ?>">
<i class="bi bi-envelope-check-fill text-success"></i> <?= h(ucfirst($log['template_key'])) ?>
</span>
<?php endforeach; ?>
</div>
<?php endif; ?>
</td>
<td style="min-width:80px">
<div class="form-check">
<input class="form-check-input" type="checkbox" id="laptop<?= $a['id'] ?>" onchange="onCheckToggle(this,<?= $a['id'] ?>,'has_laptop')" <?= !empty($a['has_laptop'])?'checked':'' ?>>
<label class="form-check-label" for="laptop<?= $a['id'] ?>">Laptop</label>
</div>
<div class="form-check">
<input class="form-check-input" type="checkbox" id="internet<?= $a['id'] ?>" onchange="onCheckToggle(this,<?= $a['id'] ?>,'has_internet')" <?= !empty($a['has_internet'])?'checked':'' ?>>
<label class="form-check-label" for="internet<?= $a['id'] ?>">Internet</label>
</div>
</td>
<td style="min-width:150px">
<textarea class="form-control form-control-sm" rows="2" placeholder="Add a note..." oninput="onNoteInput(this,<?= $a['id'] ?>)"><?= h($a['notes'] ?? '') ?></textarea>
</td>
<td><?= date('M j, Y',strtotime($a['created_at'])) ?></td>
<td>
<?php if($a['cover_letter']): ?><button class="btn btn-sm btn-outline-info me-1" data-bs-toggle="modal" data-bs-target="#modal<?= $a['id'] ?>" title="View Cover Letter"><i class="bi bi-file-text"></i></button>
<div class="modal fade" id="modal<?= $a['id'] ?>" tabindex="-1"><div class="modal-dialog"><div class="modal-content p-4"><h5>Cover Letter — <?= h($a['name']) ?></h5><p style="white-space:pre-wrap"><?= h($a['cover_letter']) ?></p><button class="btn btn-secondary" data-bs-dismiss="modal">Close</button></div></div></div><?php endif; ?>
<?php if(!empty($a['cv_file'])): ?><a href="<?= h($a['cv_file']) ?>" target="_blank" class="btn btn-sm btn-outline-success me-1" title="Download CV"><i class="bi bi-download"></i> CV</a><?php endif; ?>
<?php if(!empty($a['cv_link'])): ?><a href="<?= h($a['cv_link']) ?>" target="_blank" class="btn btn-sm btn-outline-primary me-1" title="View CV Link"><i class="bi bi-link-45deg"></i> CV Link</a><?php endif; ?>
<form method="post" class="d-inline" onsubmit="return confirm('Delete?')">
<input type="hidden" name="delete_id" value="<?= $a['id'] ?>">
<button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
</form>
</td>
</tr>
<?php endforeach; endif; ?>
</tbody></table>
</div>
</div>
<?php adminFooter(); ?>