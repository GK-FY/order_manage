<?php
session_start();
date_default_timezone_set('Africa/Nairobi');

/**
 * index.php - User panel (full)
 * - Shows announcements (HTML from admin)
 * - Allows tracking by DIVI-XXXXXXXX
 * - Shows filenames only (no download links)
 * - Printable / Save-as-PDF view with attractive colors and subtle background image
 *
 * Drop this file in the same folder as fy.php (admin) and the data/uploads folders it uses.
 */

$BASE = __DIR__;
$DATA_DIR = $BASE . '/data';
$UPLOAD_DIR = $BASE . '/uploads';
@mkdir($DATA_DIR, 0777, true);
@mkdir($UPLOAD_DIR, 0777, true);

$configFile = $DATA_DIR . '/config.json';
$ordersFile = $DATA_DIR . '/orders.json';
$postsFile = $DATA_DIR . '/posts.json';

// create defaults if missing
if (!file_exists($configFile)) {
    $default = [
        'site_title' => 'DIVI Services',
        'logo_text' => 'DIVI',
        'footer' => 'Powered by DIVI - Fast & Secure',
        'background_image' => '',
    ];
    file_put_contents($configFile, json_encode($default, JSON_PRETTY_PRINT));
}
if (!file_exists($ordersFile)) file_put_contents($ordersFile, json_encode([], JSON_PRETTY_PRINT));
if (!file_exists($postsFile)) file_put_contents($postsFile, json_encode([], JSON_PRETTY_PRINT));

$config = json_decode(file_get_contents($configFile), true);
$orders = json_decode(file_get_contents($ordersFile), true);
$posts = json_decode(file_get_contents($postsFile), true);

// helpers
function esc($s){ return htmlspecialchars($s, ENT_QUOTES); }
function niceDate($t){ return date('Y-m-d H:i:s', $t); }

/**
 * original_filename
 * Attempts to show the exact filename admin uploaded.
 * Admin naming convention used by fy.php: {timestamp}_{hex}_{originalSafeName}
 * If that pattern is present, extract originalSafeName; otherwise fallback to basename.
 */
function original_filename($filepath) {
    $bn = basename($filepath);
    if (preg_match('/^\d+_[0-9a-fA-F]+_(.+)$/', $bn, $m)) {
        return $m[1];
    }
    return $bn;
}

// handle track search
$tracking = trim($_GET['track'] ?? '');
$found = null;
if ($tracking) {
    foreach ($orders as $o) {
        if (strcasecmp($o['tracking'], $tracking) === 0) { $found = $o; break; }
    }
}

// printable page (for browser Print -> Save as PDF)
if (isset($_GET['print']) && $_GET['print'] == '1' && $tracking && $found) {
    $bg = esc($config['background_image']);
    $logo = esc($config['logo_text']);
    $site = esc($config['site_title']);
    $footer = esc($config['footer']);
    $trackingEsc = esc($found['tracking']);
    $created = esc(niceDate($found['created_at']));
    $clientName = esc($found['client_name'] ?? 'N/A');
    $clientEmail = esc($found['client_email'] ?? '');
    $clientPhone = esc($found['client_phone'] ?? '');
    $description = nl2br(esc($found['description'] ?? ''));
    $status = esc($found['status'] ?? 'Pending');
    $adminMsg = nl2br(esc($found['admin_message'] ?? 'No message'));

    // Files: show original filenames only (no links)
    $filesHtml = '';
    if (!empty($found['files'])) {
        $filesHtml .= '<ul style="margin:6px 0 0 18px;padding:0;">';
        foreach ($found['files'] as $f) {
            $orig = esc(original_filename($f));
            $filesHtml .= "<li style=\"margin-bottom:6px;\">$orig</li>";
        }
        $filesHtml .= '</ul>';
    } else {
        $filesHtml = '<div style="color:#666;margin-top:6px;">No files attached.</div>';
    }

    $historyHtml = '';
    if (!empty($found['history'])) {
        foreach ($found['history'] as $h) {
            $hStatus = esc($h['status'] ?? '');
            $hAt = esc(niceDate($h['at'] ?? time()));
            $hNote = nl2br(esc($h['note'] ?? ''));
            $historyHtml .= "<div style=\"margin-bottom:10px;padding:10px;border-radius:8px;background:#fbfbff;border:1px solid #eef4ff;\">
                <div style=\"font-weight:700;\">$hStatus <span style=\"font-weight:400;color:#666\">• $hAt</span></div>
                <div style=\"margin-top:6px;color:#333;\">$hNote</div>
            </div>";
        }
    }

    // Pretty printable HTML with stronger accent colors
    echo "<!doctype html>
<html>
<head>
  <meta charset='utf-8'>
  <title>Print - $trackingEsc</title>
  <meta name='viewport' content='width=device-width,initial-scale=1'>
  <style>
    @page { margin: 18mm; }
    body { font-family: Inter, Arial, sans-serif; margin:0; color:#0f1724; background-color:#f6f9fc; }
    body:before {
      content: '';
      position: fixed; top:0;left:0;right:0;bottom:0;
      background-image: url(\"$bg\");
      background-size: cover; background-position: center;
      opacity: 0.06; pointer-events: none; z-index: 0; filter: blur(0.5px);
    }
    .sheet { position: relative; z-index:1; max-width:920px; margin:18px auto; background:#fff; border-radius:12px; padding:26px; box-shadow:0 12px 40px rgba(9,10,25,0.06); }
    .header { display:flex; align-items:center; justify-content:space-between; gap:12px; }
    .logo { font-weight:900; font-size:22px; color:#5b2bff; background: linear-gradient(90deg, rgba(91,43,255,0.08), rgba(0,194,255,0.06)); padding:6px 10px; border-radius:8px; display:inline-block;}
    .site { color:#475569; font-size:13px; }
    .meta { color:#6b7280; font-size:13px; }
    h1 { margin:14px 0 8px; font-size:20px; color:#0b1220; }
    .card { border-radius:10px; padding:14px; background: linear-gradient(180deg, #ffffff, #fbfdff); border:1px solid #eef6ff; margin-top:12px; }
    .label { color:#475569; font-weight:700; font-size:13px; margin-bottom:6px; display:block; }
    .value { color:#0b1220; font-size:15px; }
    .files-list { margin-top:8px; color:#0b1220; }
    .status-badge { display:inline-block; padding:8px 12px; border-radius:999px; font-weight:800; color:#fff; }
    .status-pending{ background: #ffb020; }
    .status-processing{ background: #0b84ff; }
    .status-completed{ background: #19b45b; }
    .status-rejected{ background: #ff4d6d; }
    .footer { margin-top:22px; color:#64748b; font-size:13px; text-align:center; }
    @media print {
      body:before { opacity: 0.02; }
      .sheet { box-shadow: none; border: 1px solid #e9eef6; }
    }
  </style>
</head>
<body>
  <div class='sheet'>
    <div class='header'>
      <div>
        <div class='logo'>$logo</div>
        <div class='site' style='margin-top:6px;'>$site</div>
      </div>
      <div style='text-align:right'>
        <div class='meta'>Tracking</div>
        <div style='font-weight:900;font-size:16px;color:#0b1220;'>$trackingEsc</div>
        <div class='meta' style='margin-top:6px;'>Created: $created</div>
      </div>
    </div>

    <h1>Submission Summary</h1>

    <div class='card'>
      <div style='display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap'>
        <div style='flex:1;min-width:220px'>
          <span class='label'>Client</span>
          <div class='value'>$clientName</div>
          <div class='meta' style='margin-top:6px;'>$clientEmail • $clientPhone</div>
        </div>
        <div style='min-width:220px;text-align:right'>
          <span class='label'>Status</span>";
    // colorize status for print
    $stLower = strtolower($found['status'] ?? '');
    $sclass = 'status-pending';
    if (strpos($stLower, 'process') !== false) $sclass = 'status-processing';
    if (strpos($stLower, 'complete') !== false || strpos($stLower, 'done') !== false) $sclass = 'status-completed';
    if (strpos($stLower, 'reject') !== false || strpos($stLower, 'decline') !== false) $sclass = 'status-rejected';
    echo "<div class='status-badge $sclass'>$status</div>
          <div class='meta' style='margin-top:8px;'>Admin Message:</div>
          <div style='margin-top:6px;color:#0b1220;'>$adminMsg</div>
        </div>
      </div>

      <div style='margin-top:14px'>
        <span class='label'>Description</span>
        <div class='value'>$description</div>
      </div>

      <div style='margin-top:14px'>
        <span class='label'>Files attached</span>
        <div class='files-list'>$filesHtml</div>
      </div>

      <div style='margin-top:14px'>
        <span class='label'>History & Notes</span>
        <div>$historyHtml</div>
      </div>
    </div>

    <div class='footer'>$footer</div>
  </div>
</body>
</html>";
    exit;
}

?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title><?=esc($config['site_title'])?> - Track & Updates</title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600;800&display=swap" rel="stylesheet">
  <style>
    :root{
      --bg:#f4f7fb;
      --card:#ffffff;
      --primary:#5b2bff;      /* deep purple */
      --accent:#00c2ff;       /* cyan */
      --danger:#ff4d6d;       /* coral */
      --warm:#ffb020;         /* warm amber */
      --muted:#6b7280;
    }
    *{box-sizing:border-box}
    html,body{height:100%}
    body{
      margin:0;
      font-family:Inter,system-ui,Arial;
      background:var(--bg);
      color:#0b1220;
      background-image: url('<?=esc($config['background_image'])?>');
      background-size: cover;
      background-position: center;
    }
    /* subtle white overlay so background does not obscure content */
    body::before{
      content:""; position:fixed; inset:0; background:linear-gradient(rgba(255,255,255,0.62), rgba(255,255,255,0.62)); z-index:0; pointer-events:none;
    }
    .container{position:relative;z-index:1; max-width:1100px;margin:36px auto;padding:22px;}
    .top{display:flex;align-items:center;justify-content:space-between;gap:18px}
    .brand{display:flex;align-items:center;gap:14px}
    .logo{
      display:inline-flex; align-items:center; gap:10px;
      background:linear-gradient(90deg,var(--primary),var(--accent));
      color:#fff;padding:10px;border-radius:12px;font-weight:900;
      box-shadow: 0 8px 30px rgba(91,43,255,0.12);
    }
    .brand .text{line-height:1}
    .brand .title{font-weight:800;font-size:20px}
    .brand .subtitle{color:var(--muted);font-size:13px}
    .card{background:rgba(255,255,255,0.98);border-radius:14px;padding:18px;box-shadow:0 8px 30px rgba(9,10,25,0.04);margin-top:18px}
    .search-row{display:flex;gap:10px}
    input[type=text]{flex:1;padding:12px;border-radius:12px;border:1px solid #eef4ff;box-shadow:none}
    .btn{
      padding:10px 14px;border-radius:12px;border:none;background:linear-gradient(90deg,var(--primary),var(--accent));color:#fff;font-weight:800;cursor:pointer;
      box-shadow: 0 8px 20px rgba(0,194,255,0.12);
    }
    .muted{color:var(--muted)}
    .posts{display:grid;grid-template-columns:2fr 1fr;gap:14px;margin-top:18px}
    .post{background:#fff;border-radius:12px;padding:14px;border:1px solid #f0f6ff}
    .post .title{font-weight:700}
    .info{display:flex;justify-content:space-between;align-items:center;gap:10px}
    .files{display:flex;flex-wrap:wrap;gap:8px;margin-top:10px}
    .file{background:linear-gradient(180deg,#fbfbff,#fff);padding:10px 12px;border-radius:10px;border:1px solid #eef6ff;min-width:170px}
    .file .name{font-weight:800;color:#0b1220}
    .file .meta{font-size:12px;color:var(--muted);margin-top:6px}
    .status{font-weight:800;padding:8px 14px;border-radius:999px;display:inline-block;color:#fff}
    .status.pending{background:var(--warm)}
    .status.processing{background:var(--primary)}
    .status.done{background:#19b45b}
    .status.rejected{background:var(--danger)}
    footer{margin-top:22px;text-align:center;color:var(--muted)}
    .download-btn{background:#0b1220;color:#fff;padding:10px 12px;border-radius:10px;border:none;cursor:pointer}
    @media(max-width:900px){ .posts{grid-template-columns:1fr} .top{flex-direction:column;align-items:flex-start} .search-row{flex-direction:column} .file{min-width:unset} }
  </style>
</head>
<body>
  <div class="container">
    <div class="top">
      <div class="brand">
        <div class="logo"><?=esc($config['logo_text'])?></div>
        <div class="text">
          <div class="title"><?=esc($config['site_title'])?></div>
          <div class="subtitle">Track your submission with a <strong style="color:var(--primary)">DIVI-XXXXXXXX</strong> code</div>
        </div>
      </div>
      <div class="muted">Need help? Contact your admin.</div>
    </div>

    <div class="card">
      <div style="display:flex;justify-content:space-between;align-items:center">
        <div>
          <div style="font-weight:800">Track your submission</div>
          <div class="muted">Enter your DIVI tracking code to view current status, admin notes and the filenames uploaded by admin (files are not downloadable here).</div>
        </div>
        <div class="muted">Server time: <?=date('Y-m-d H:i:s')?></div>
      </div>

      <form method="get" style="margin-top:14px">
        <div class="search-row">
          <input type="text" name="track" placeholder="DIVI-AB12CD34" value="<?=esc($tracking)?>" required>
          <button type="submit" class="btn">Track</button>
        </div>
      </form>

      <?php if($tracking): ?>
        <div style="margin-top:14px">
          <?php if(!$found): ?>
            <div class="post" style="border-left:4px solid #ff8a8a">
              <div style="font-weight:900;color:#b2001b">No submission found for <?=esc($tracking)?></div>
              <div class="muted">Please confirm your code with the admin.</div>
            </div>
          <?php else: ?>
            <div class="post">
              <div class="info">
                <div>
                  <div style="font-weight:900;font-size:18px"><?=esc($found['client_name']?:'Unnamed')?></div>
                  <div class="muted">Tracking: <strong><?=esc($found['tracking'])?></strong>  Created: <?=esc(niceDate($found['created_at']))?></div>
                </div>
                <?php
                  $st = strtolower($found['status'] ?? '');
                  $cls = 'pending';
                  if (strpos($st, 'process') !== false) $cls = 'processing';
                  if (strpos($st, 'complete') !== false || strpos($st, 'done') !== false) $cls = 'done';
                  if (strpos($st, 'reject') !== false || strpos($st, 'decline') !== false) $cls = 'rejected';
                ?>
                <div style="text-align:right">
                  <div class="status <?=$cls?>"><?=esc($found['status']?:'Pending')?></div>
                  <div class="muted" style="margin-top:8px">Admin Message: <strong><?=esc($found['admin_message']?:'No message yet')?></strong></div>
                </div>
              </div>

              <div style="margin-top:14px">
                <strong>Description</strong>
                <div class="muted" style="margin-top:8px"><?=nl2br(esc($found['description']?:'No description'))?></div>
              </div>

              <div style="margin-top:14px">
                <strong>Files (filenames only)</strong>
                <div class="files" style="margin-top:10px">
                  <?php
                    if (!empty($found['files'])) {
                      foreach ($found['files'] as $f) {
                        $orig = original_filename($f);
                        echo '<div class="file">';
                        echo '<div class="name">'.esc($orig).'</div>';
                        echo '<div class="meta">Uploaded by Admin  '.esc(date('Y-m-d', file_exists($f) ? filemtime($f) : $found['created_at'])).'</div>';
                        echo '</div>';
                      }
                    } else {
                      echo '<div class="muted">No files attached yet.</div>';
                    }
                  ?>
                </div>
              </div>

              <?php if(!empty($found['history'])): ?>
                <div style="margin-top:14px">
                  <strong>History</strong>
                  <?php foreach($found['history'] as $h): ?>
                    <div style="padding:10px;margin-top:10px;border-radius:10px;background:#fbfdff;border:1px solid #eef7ff">
                      <div style="font-weight:800"><?=esc($h['status'])?> <span style="font-weight:400;color:var(--muted)">• <?=esc(niceDate($h['at']))?></span></div>
                      <div class="muted" style="margin-top:8px"><?=nl2br(esc($h['note']?:''))?></div>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>

              <div style="margin-top:18px;display:flex;gap:10px;flex-wrap:wrap">
                <button onclick="openPrintable('<?=esc($found['tracking'])?>')" class="download-btn">Download PDF / Print</button>
                <button onclick="window.location='index.php';" style="background:#fff;border:1px solid #eef4ff;padding:10px 12px;border-radius:10px;cursor:pointer">New search</button>
              </div>
            </div>
          <?php endif; ?>
        </div>
      <?php endif; ?>

    </div>

    <div class="posts">
      <div>
        <div style="display:flex;align-items:center;justify-content:space-between;">
          <h3 style="margin:0">Latest announcements</h3>
          <div class="muted">From Admin</div>
        </div>

        <?php if(empty($posts)): ?>
          <div class="post" style="margin-top:12px">No announcements yet.</div>
        <?php else: foreach(array_reverse($posts) as $p): ?>
          <?php if(!empty($p['published'])): ?>
            <div class="post" style="margin-top:12px">
              <div style="display:flex;justify-content:space-between;align-items:center">
                <div style="font-weight:800"><?=esc($p['title']?:'Untitled')?></div>
                <div class="muted"><?=esc(date('Y-m-d H:i', $p['at'] ?? time()))?></div>
              </div>
              <div style="margin-top:10px">
                <div><?= $p['content'] ?></div>
              </div>
            </div>
          <?php endif; endforeach; endif; ?>
      </div>

      <aside>
        <div class="card">
          <div style="font-weight:800">How to use</div>
          <div class="muted" style="margin-top:8px">Ask admin for your tracking code (DIVI-XXXXXXXX). Use the tracker above to check status and view filenames. The PDF is created with the browser Print &#8594; Save as PDF option (works on mobile & desktop).</div>
        </div>

        <div class="card" style="margin-top:12px">
          <div style="font-weight:800">Quick links</div>
          <div style="margin-top:8px">
            <a href="index.php" class="muted">Home</a><br>
            <a href="#" class="muted">Contact admin</a>
          </div>
        </div>
      </aside>
    </div>

    <footer>
      <div style="color:var(--muted)"><?=esc($config['footer'])?></div>
    </footer>
  </div>

<script>
function openPrintable(tracking){
  fetch('?print=1&track='+encodeURIComponent(tracking))
    .then(r=>r.text()).then(html=>{
      const w = window.open('', '_blank');
      w.document.write(html);
      w.document.close();
      w.onload = function(){ setTimeout(()=>w.print(), 350); };
    }).catch(err=>{
      alert('Unable to open printable view: ' + err);
    });
}
</script>
</body>
</html>