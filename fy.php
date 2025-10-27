<?php
// fy.php — Admin panel: admin can Open (view inline) or Download uploaded files
// Username: Shank
// Password: Fa4262@#$Fy
session_start();
date_default_timezone_set('Africa/Nairobi');

define('ADMIN_USER','Shank');
define('ADMIN_PASS','Fa4262@#$Fy');

$BASE = __DIR__;
$DATA_DIR = $BASE . '/data';
$UPLOAD_DIR = $BASE . '/uploads';
@mkdir($DATA_DIR,0777,true);
@mkdir($UPLOAD_DIR,0777,true);

$configFile = $DATA_DIR . '/config.json';
$ordersFile = $DATA_DIR . '/orders.json';
$postsFile = $DATA_DIR . '/posts.json';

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

function esc($s){ return htmlspecialchars($s, ENT_QUOTES); }
function save_orders($orders){ global $ordersFile; file_put_contents($ordersFile, json_encode(array_values($orders), JSON_PRETTY_PRINT)); }
function save_config($config){ global $configFile; file_put_contents($configFile, json_encode($config, JSON_PRETTY_PRINT)); }
function save_posts($posts){ global $postsFile; file_put_contents($postsFile, json_encode(array_values($posts), JSON_PRETTY_PRINT)); }
function randTrack(){
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $s=''; for($i=0;$i<8;$i++) $s .= $chars[random_int(0,strlen($chars)-1)];
    return 'DIVI-'.$s;
}
function tmpDir(){ return __DIR__ . '/uploads/tmp_' . session_id(); }
@mkdir(tmpDir(), 0777, true);

// admin actions
$action = $_POST['action'] ?? ($_GET['action'] ?? '');

// LOGIN
if ($action === 'login') {
    $u = $_POST['user'] ?? '';
    $p = $_POST['pass'] ?? '';
    if ($u === ADMIN_USER && $p === ADMIN_PASS) {
        $_SESSION['admin'] = true;
        header('Location: fy.php'); exit;
    } else {
        $error = "Invalid credentials.";
    }
}

// LOGOUT
if ($action === 'logout') {
    session_destroy();
    header('Location: fy.php'); exit;
}

// require admin below for actions
$openActions = ['login'];
if (!isset($_SESSION['admin']) && $action && !in_array($action, $openActions)) {
    header('Location: fy.php'); exit;
}

// Upload to temporary session area (incremental)
if ($action === 'upload_temp') {
    if (!empty($_FILES['tempfiles'])) {
        $uploaded = [];
        foreach ($_FILES['tempfiles']['name'] as $i => $name) {
            if (empty($name)) continue;
            $tmp = $_FILES['tempfiles']['tmp_name'][$i];
            $safe = preg_replace('/[^a-zA-Z0-9_\-\.]/','_',basename($name));
            $dest = tmpDir() . '/' . time() . '_' . bin2hex(random_bytes(4)) . '_' . $safe;
            if (move_uploaded_file($tmp, $dest)) { $uploaded[] = $dest; }
        }
        if (!empty($uploaded)) $success = "Uploaded " . count($uploaded) . " file(s) to temp.";
    } else {
        $error = "No files selected.";
    }
}

// Remove a temp file
if ($action === 'remove_temp') {
    $f = $_POST['file'] ?? '';
    $p = realpath($f);
    if ($p && strpos($p, realpath(tmpDir())) === 0 && file_exists($p)) {
        unlink($p);
        $success = "Removed file.";
    } else $error = "File not found.";
}

// Create order using all temp files (or uploaded files in form)
if ($action === 'create_order') {
    $client_name = trim($_POST['client_name'] ?? '');
    $client_email = trim($_POST['client_email'] ?? '');
    $client_phone = trim($_POST['client_phone'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $status = trim($_POST['status'] ?? 'Pending');
    $admin_message = trim($_POST['admin_message'] ?? '');

    // collect temp files
    $filesSaved = [];
    $td = tmpDir();
    if (is_dir($td)) {
        foreach (scandir($td) as $fn) {
            if (in_array($fn,['.','..'])) continue;
            $src = $td . '/' . $fn;
            if (is_file($src)) {
                $new = $UPLOAD_DIR . '/' . $fn;
                if (rename($src, $new)) $filesSaved[] = str_replace('\\','/',$new);
            }
        }
        // clear tmp dir
        @rmdir($td);
        @mkdir($td, 0777, true);
    }

    // also accept files uploaded directly on create form
    if (!empty($_FILES['files_create']) && !empty($_FILES['files_create']['name'])) {
        if (is_array($_FILES['files_create']['name'])) {
            foreach ($_FILES['files_create']['name'] as $i => $n) {
                if (empty($n)) continue;
                $tmp = $_FILES['files_create']['tmp_name'][$i];
                $safe = preg_replace('/[^a-zA-Z0-9_\-\.]/','_',basename($n));
                $dest = $UPLOAD_DIR . '/' . time() . '_' . bin2hex(random_bytes(4)) . '_' . $safe;
                if (move_uploaded_file($tmp, $dest)) $filesSaved[] = str_replace('\\','/',$dest);
            }
        }
    }

    $tracking = randTrack();
    $order = [
        'tracking'=>$tracking,
        'client_name'=>$client_name,
        'client_email'=>$client_email,
        'client_phone'=>$client_phone,
        'description'=>$description,
        'files'=>$filesSaved,
        'status'=>$status,
        'admin_message'=>$admin_message,
        'created_at'=>time(),
        'history'=> [
            ['by'=>'Admin','status'=>$status,'note'=>$admin_message,'at'=>time()]
        ],
    ];
    $orders[] = $order;
    save_orders($orders);
    $success = "Order created: $tracking";
}

// Edit order: update status, message, add files or add note
if ($action === 'edit_order') {
    $track = $_POST['tracking'] ?? '';
    foreach ($orders as &$o) {
        if ($o['tracking'] === $track) {
            $o['client_name'] = $_POST['client_name'] ?? $o['client_name'];
            $o['client_email'] = $_POST['client_email'] ?? $o['client_email'];
            $o['client_phone'] = $_POST['client_phone'] ?? $o['client_phone'];
            $o['description'] = $_POST['description'] ?? $o['description'];
            $newStatus = $_POST['status'] ?? $o['status'];
            $admin_message = $_POST['admin_message'] ?? $o['admin_message'] ?? '';

            // add uploaded files
            if (!empty($_FILES['files_edit']) && !empty($_FILES['files_edit']['name'])) {
                if (is_array($_FILES['files_edit']['name'])) {
                    foreach ($_FILES['files_edit']['name'] as $i => $n) {
                        if (empty($n)) continue;
                        $tmp = $_FILES['files_edit']['tmp_name'][$i];
                        $safe = preg_replace('/[^a-zA-Z0-9_\-\.]/','_',basename($n));
                        $dest = $UPLOAD_DIR . '/' . time() . '_' . bin2hex(random_bytes(4)) . '_' . $safe;
                        if (move_uploaded_file($tmp, $dest)) $o['files'][] = str_replace('\\','/',$dest);
                    }
                }
            }

            if ($newStatus !== $o['status'] || $admin_message !== ($o['admin_message'] ?? '')) {
                $o['history'][] = ['by'=>'Admin','status'=>$newStatus,'note'=>$admin_message,'at'=>time()];
            }
            $o['status'] = $newStatus;
            $o['admin_message'] = $admin_message;
            break;
        }
    }
    unset($o);
    save_orders($orders);
    $success = "Order updated.";
}

// delete order
if ($action === 'delete_order') {
    $t = $_POST['tracking'] ?? '';
    foreach ($orders as $k=>$o) {
        if ($o['tracking'] === $t) {
            if (!empty($o['files'])) {
                foreach ($o['files'] as $f) if (file_exists($f)) @unlink($f);
            }
            unset($orders[$k]);
            save_orders($orders);
            $success = "Deleted $t";
            break;
        }
    }
}

// serve file download (admin only) -> forces download
if (isset($_GET['file']) && isset($_SESSION['admin'])) {
    $f = $_GET['file'];
    $p = realpath($f);
    $uploads_real = realpath($UPLOAD_DIR);
    if ($p && $uploads_real && strpos($p, $uploads_real) === 0 && file_exists($p)) {
        $basename = basename($p);
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="'.rawurlencode($basename).'"');
        header('Content-Length: ' . filesize($p));
        // send file
        readfile($p); exit;
    } else { echo "File not found or access denied."; exit; }
}

// serve file inline/view (admin only) -> attempts to show file in browser
if (isset($_GET['view']) && isset($_SESSION['admin'])) {
    $f = $_GET['view'];
    $p = realpath($f);
    $uploads_real = realpath($UPLOAD_DIR);
    if ($p && $uploads_real && strpos($p, $uploads_real) === 0 && file_exists($p)) {
        // Use mime_content_type if available, else fallback
        $mime = @mime_content_type($p) ?: 'application/octet-stream';
        // For safe inline viewing, set Content-Disposition inline
        header('Content-Type: ' . $mime);
        header('Content-Disposition: inline; filename="'.rawurlencode(basename($p)).'"');
        header('Content-Length: ' . filesize($p));
        readfile($p); exit;
    } else { echo "File not found or access denied."; exit; }
}

// Save config
if ($action === 'save_config') {
    $config['site_title'] = trim($_POST['site_title'] ?? $config['site_title']);
    $config['logo_text'] = trim($_POST['logo_text'] ?? $config['logo_text']);
    $config['footer'] = trim($_POST['footer'] ?? $config['footer']);
    $config['background_image'] = trim($_POST['background_image'] ?? $config['background_image']);
    save_config($config);
    $success = "Settings saved.";
}

// Posts management (admin can create posts with HTML content)
if ($action === 'create_post') {
    $title = trim($_POST['title'] ?? '');
    $content = $_POST['content'] ?? ''; // raw HTML allowed (admin-only)
    $published = isset($_POST['published']) ? true : false;
    $posts[] = ['title'=>$title,'content'=>$content,'published'=>$published,'at'=>time()];
    save_posts($posts);
    $success = "Post created.";
}
if ($action === 'delete_post') {
    $idx = intval($_POST['index']);
    if (isset($posts[$idx])) {
        array_splice($posts, $idx, 1);
        save_posts($posts);
        $success = "Post removed.";
    }
}
if ($action === 'toggle_post') {
    $idx = intval($_POST['index']);
    if (isset($posts[$idx])) {
        $posts[$idx]['published'] = empty($posts[$idx]['published']) ? true : false;
        save_posts($posts);
        $success = "Post updated.";
    }
}

// Fetch current temp files for display
function listTempFiles(){
    $td = tmpDir();
    $list = [];
    if (is_dir($td)) {
        foreach (scandir($td) as $fn) {
            if (in_array($fn,['.','..'])) continue;
            $list[] = $td . '/' . $fn;
        }
    }
    return $list;
}

// sorting orders newest first
usort($orders, function($a,$b){ return $b['created_at'] - $a['created_at']; });

// handle search query (tracking or other)
$q = trim($_GET['q'] ?? '');
$filteredOrders = $orders;
if ($q !== '') {
    $filteredOrders = array_filter($orders, function($o) use($q){
        return stripos($o['tracking'],$q)!==false || stripos($o['client_name'],$q)!==false || stripos($o['client_phone'],$q)!==false || stripos($o['client_email'],$q)!==false;
    });
}

// quick stats for sidebar badges
$totalOrders = count($orders);
$pendingCount = count(array_filter($orders, fn($o)=>stripos($o['status'],'pending')!==false));
$completedCount = count(array_filter($orders, fn($o)=>stripos($o['status'],'complete')!==false || stripos($o['status'],'done')!==false));
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>Admin — <?=esc($config['site_title'])?></title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600;800&display=swap" rel="stylesheet">
  <style>
    :root{
      --bg-1:#071427;
      --bg-2:#0b1320;
      --muted:#9aa4b2;
      --accent:#6a3dff;
      --accent-2:#00c2ff;
      --success:#33c481;
      --danger:#ff5c6c;
    }
    *{box-sizing:border-box}
    body{margin:0;font-family:Inter,Arial,Helvetica,sans-serif;background:linear-gradient(180deg,var(--bg-1),var(--bg-2));color:#eaf2ff;min-height:100vh}
    .app { display:flex; min-height:100vh; gap:20px; }

    /* BACKDROP: blocks and hides the content while sidebar is open */
    .backdrop {
      position:fixed;
      inset:0;
      background: rgba(0,0,0,0.70); /* fairly dark so nothing shows */
      z-index:1090;
      display:none;
    }

    /* SIDEBAR is an opaque OVERLAY — it will NOT allow seeing the content through */
    .sidebar {
      position:fixed;
      left:0; top:0; bottom:0;
      width:320px;
      z-index:1100;
      padding:18px;
      background: #071427; /* solid, opaque background — no transparency */
      border-right:1px solid rgba(255,255,255,0.03);
      transform: translateX(-120%);
      transition: transform .24s ease, width .18s ease;
      overflow:auto;
      -webkit-overflow-scrolling: touch;
      box-shadow: 0 40px 120px rgba(2,6,23,0.8);
    }
    /* visible overlay */
    .sidebar.open { transform: translateX(0); }

    /* collapsed (icons-only) — also opaque */
    .sidebar.collapsed { width:80px; transform: translateX(0); }
    .sidebar .title, .sidebar .subtitle { transition: opacity .12s ease; }
    .sidebar.collapsed .title, .sidebar.collapsed .subtitle { opacity:0; pointer-events:none; }

    /* small screens: hidden by default; toggled open via .open */
    @media (max-width:900px) {
      .sidebar { width:280px; transform: translateX(-120%); }
      .sidebar.open { transform: translateX(0); }
      .sidebar.collapsed { width:80px; }
    }

    .brand { display:flex; align-items:center; gap:12px; margin-bottom:16px; }
    .brand .logo { width:56px; height:56px; border-radius:10px; display:flex;align-items:center;justify-content:center;font-weight:900;color:#071022;background:linear-gradient(90deg,var(--accent),var(--accent-2)); }
    .brand .title { font-weight:800; font-size:16px; color:#eaf2ff; }
    .subtitle { color:var(--muted); font-size:12px; }

    .menu { margin-top:10px; display:flex; flex-direction:column; gap:6px; }
    .menu-item { display:flex; align-items:center; gap:12px; padding:10px; border-radius:10px; cursor:pointer; color:#eaf2ff; transition: background .12s; }
    .menu-item .icon { width:36px; text-align:center; font-size:16px; }
    .menu-item .label { font-weight:700; color:#eaf2ff; }
    .menu-item .sub { color:var(--muted); font-size:12px; margin-top:4px; }
    .menu-item:hover { background:rgba(255,255,255,0.02); transform:none; }
    .menu-item.active { background:rgba(255,255,255,0.03); box-shadow:none; }

    .submenu { margin-left:44px; display:none; flex-direction:column; gap:6px; margin-top:6px; }
    .submenu.expanded { display:flex; }

    .badge { background: rgba(255,255,255,0.06); padding:6px 8px; border-radius:999px; font-weight:800; font-size:12px; color:#071022; }

    /* content area — full width, sidebar is overlay so content doesn't shift */
    .content { flex:1; padding:18px; margin-left:0; min-height:100vh; }
    .topbar { display:flex; align-items:center; justify-content:space-between; gap:12px; margin-bottom:18px; }
    .top-left { display:flex; align-items:center; gap:12px; }

    .btn { background:linear-gradient(90deg,var(--accent),var(--accent-2)); color:#071022; padding:10px 12px; border-radius:10px; font-weight:800; border:none; cursor:pointer; }
    .ghost { background:transparent; border:1px solid rgba(255,255,255,0.04); color:inherit; padding:8px 10px; border-radius:8px; cursor:pointer; }
    .card { background:linear-gradient(180deg, rgba(255,255,255,0.02), rgba(255,255,255,0.01)); padding:16px; border-radius:12px; border:1px solid rgba(255,255,255,0.03); color:inherit; }

    input[type=text], input[type=password], textarea, select { padding:10px; border-radius:8px; outline:none; border:1px solid rgba(255,255,255,0.04); background:transparent; color:inherit; width:100%; }
    label{ font-weight:700; font-size:13px; display:block; margin-top:8px; color:#eaf2ff }
    .grid-2 { display:grid; grid-template-columns:1fr 1fr; gap:12px; }
    .list { margin-top:12px; display:flex; flex-direction:column; gap:10px; }
    .order-row { display:flex; justify-content:space-between; gap:12px; padding:12px; border-radius:10px; background:rgba(255,255,255,0.01); border:1px solid rgba(255,255,255,0.02); }
    .file-pill { padding:8px 10px; border-radius:8px; background:rgba(255,255,255,0.02); font-size:13px; color:#eaf2ff; display:inline-flex; align-items:center; gap:8px; }

    .file-actions a { margin-left:6px; text-decoration:none; padding:6px 8px; border-radius:6px; font-size:13px; display:inline-block; }
    .file-actions .open { background:rgba(255,255,255,0.04); color:#eaf2ff; border:1px solid rgba(255,255,255,0.03); }
    .file-actions .down { background:rgba(0,0,0,0.0); color:var(--muted); border:1px solid rgba(255,255,255,0.03); }

    @media (max-width:900px) {
      .topbar { flex-direction:column; align-items:flex-start; gap:10px; }
    }
  </style>
</head>
<body>
<?php if(empty($_SESSION['admin'])): ?>
  <!-- LOGIN -->
  <div style="min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px">
    <div style="width:420px; max-width:96%; background:linear-gradient(180deg,#061827,#071a2f); border-radius:14px; padding:22px; border:1px solid rgba(255,255,255,0.04); box-shadow:0 20px 60px rgba(2,6,23,0.6);">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:12px">
        <div style="display:flex;align-items:center;gap:12px">
          <div style="width:56px;height:56px;border-radius:12px;background:linear-gradient(90deg,var(--accent),var(--accent-2));display:flex;align-items:center;justify-content:center;font-weight:900;color:#071022;">DIV</div>
          <div>
            <div style="font-weight:900;font-size:18px;color:#eaf2ff"><?=esc($config['site_title'])?> Admin</div>
            <div style="color:var(--muted);font-size:13px">Secure control panel</div>
          </div>
        </div>
        <div style="color:var(--muted);font-size:13px">Welcome</div>
      </div>

      <p style="color:var(--muted);margin-top:12px">Sign in with your admin credentials to manage orders, upload documents, and post announcements to the user panel.</p>

      <?php if(!empty($error)): ?><div style="background:rgba(255,77,108,0.08);padding:10px;border-radius:8px;margin-bottom:10px;color:#ffd8dc"><?=esc($error)?></div><?php endif; ?>

      <form method="post" style="margin-top:8px">
        <input type="hidden" name="action" value="login" />
        <label>Username</label>
        <input name="user" type="text" placeholder="Admin username" required />
        <label>Password</label>
        <input name="pass" type="password" placeholder="Password" required />
        <div style="display:flex;justify-content:space-between;align-items:center;margin-top:12px">
          <div style="color:var(--muted);font-size:13px">Admin: <strong><?=ADMIN_USER?></strong></div>
          <button class="btn" type="submit">Sign in</button>
        </div>
      </form>

      <div style="margin-top:12px;color:var(--muted);font-size:13px">Tip: the admin panel supports incremental uploads and HTML posts to the user panel.</div>
    </div>
  </div>
<?php else: ?>
  <!-- BACKDROP -->
  <div id="backdrop" class="backdrop" tabindex="-1" aria-hidden="true"></div>

  <!-- Main app -->
  <div class="app">
    <!-- SIDEBAR (overlay, opaque) -->
    <aside id="sidebar" class="sidebar" aria-label="Main navigation" role="navigation" aria-hidden="true">
      <div class="brand" role="img" aria-hidden="false">
        <div class="logo"><?=esc($config['logo_text'])?></div>
        <div>
          <div class="title"><?=esc($config['site_title'])?></div>
          <div class="subtitle">Admin Console</div>
        </div>
      </div>

      <div style="display:flex;gap:8px;align-items:center;justify-content:space-between">
        <div style="display:flex;gap:8px;align-items:center">
          <div style="font-size:12px;color:var(--muted)">Orders</div>
          <div style="margin-left:6px" class="badge"><?= $totalOrders ?></div>
        </div>
        <div style="font-size:12px;color:var(--muted)">
          <span style="margin-right:6px" title="Pending">&#9203; <?= $pendingCount ?></span>
          <span title="Completed">&#9989; <?= $completedCount ?></span>
        </div>
      </div>

      <div class="menu" role="menu" aria-label="Sidebar menu" style="margin-top:12px">
        <div class="menu-item" data-panel="dashboard" tabindex="0" role="menuitem" aria-pressed="false">
          <div class="icon">&#127968;</div>
          <div>
            <div class="label">Dashboard</div>
            <div class="sub">Create orders • Quick stats</div>
          </div>
        </div>

        <div class="menu-item" data-submenu="orders-sub" tabindex="0" role="button" aria-expanded="false">
          <div class="icon">&#128230;</div>
          <div style="flex:1">
            <div class="label">Orders</div>
            <div class="sub">View, search & manage</div>
          </div>
        </div>
        <div id="orders-sub" class="submenu" aria-hidden="true">
          <div class="menu-item" data-panel="orders" tabindex="0"><div class="icon">&#128270;</div><div><div class="label">View Orders</div></div></div>
          <div class="menu-item" data-panel="dashboard" tabindex="0"><div class="icon">&#10133;</div><div><div class="label">Create Order</div></div></div>
        </div>

        <div class="menu-item" data-panel="temp" tabindex="0">
          <div class="icon">&#128193;</div>
          <div>
            <div class="label">Upload Temp</div>
            <div class="sub">Incremental uploads</div>
          </div>
        </div>

        <div class="menu-item" data-panel="posts" tabindex="0">
          <div class="icon">&#128221;</div>
          <div>
            <div class="label">Posts</div>
            <div class="sub">Announcements (HTML)</div>
          </div>
        </div>

        <div class="menu-item" data-panel="settings" tabindex="0">
          <div class="icon">&#9881;&#65039;</div>
          <div>
            <div class="label">Settings</div>
            <div class="sub">Site configuration</div>
          </div>
        </div>

        <div style="height:1px;background:rgba(255,255,255,0.02);margin:12px 0;border-radius:6px"></div>

        <form method="post">
          <input type="hidden" name="action" value="logout">
          <button type="submit" class="menu-item" style="background:transparent;border:none;text-align:left;padding:8px 6px;border-radius:8px;cursor:pointer;">
            <div class="icon">&#128274;</div>
            <div>
              <div class="label">Logout</div>
              <div class="sub">Secure sign out</div>
            </div>
          </button>
        </form>
      </div>

      <div style="position:absolute;bottom:18px;left:18px;right:18px">
        <div style="color:var(--muted);font-size:13px">Signed in as <strong><?=ADMIN_USER?></strong></div>
      </div>
    </aside>

    <!-- MAIN CONTENT (never moves or reflects under the sidebar) -->
    <main class="content" role="main">
      <div class="topbar">
        <div class="top-left">
          <button id="btnToggle" class="ghost" aria-label="Toggle sidebar">&#9776;</button>

          <form method="get" style="display:flex;gap:8px;align-items:center" aria-label="Search orders">
            <input type="text" name="q" placeholder="Search by tracking, name, phone or email" value="<?=esc($q)?>" />
            <button class="btn" type="submit">Search</button>
            <button type="button" class="ghost" onclick="location.href='fy.php'">Clear</button>
          </form>
        </div>

        <div style="display:flex;gap:12px;align-items:center">
          <div style="color:var(--muted);font-size:13px">Server: <?=date('Y-m-d H:i:s')?></div>
          <div class="card" style="padding:8px;border-radius:8px;color:var(--muted)">Total Orders: <strong><?= $totalOrders ?></strong></div>
        </div>
      </div>

      <!-- DASHBOARD -->
      <section id="panel-dashboard" style="display:block">
        <div class="card">
          <div style="display:flex;justify-content:space-between;align-items:center">
            <div>
              <div style="font-weight:900;font-size:18px">Create Order</div>
              <div style="color:var(--muted)">Quickly create orders and attach files from your temp uploads.</div>
            </div>
            <div style="color:var(--muted)">Tip: upload files in Upload Temp first</div>
          </div>

          <?php if(!empty($success)): ?><div style="margin-top:12px;padding:10px;border-radius:8px;background:rgba(51,196,129,0.08);color:#dffaf0"><?=esc($success)?></div><?php endif; ?>
          <?php if(!empty($error)): ?><div style="margin-top:12px;padding:10px;border-radius:8px;background:rgba(255,77,108,0.06);color:#ffd8dc"><?=esc($error)?></div><?php endif; ?>

          <form method="post" enctype="multipart/form-data" style="margin-top:12px">
            <input type="hidden" name="action" value="create_order" />
            <div class="grid-2">
              <div>
                <label>Client name</label>
                <input name="client_name" required />
              </div>
              <div>
                <label>Status</label>
                <select name="status">
                  <option>Pending</option>
                  <option>Processing</option>
                  <option>Completed</option>
                  <option>Rejected</option>
                </select>
              </div>
            </div>

            <div style="display:flex;gap:12px;margin-top:8px">
              <div style="flex:1">
                <label>Client email</label>
                <input name="client_email" />
              </div>
              <div style="flex:1">
                <label>Client phone</label>
                <input name="client_phone" />
              </div>
            </div>

            <label>Description</label>
            <textarea name="description" rows="3"></textarea>

            <label style="margin-top:8px">Upload additional files (or use Upload Temp)</label>
            <input type="file" name="files_create[]" multiple />

            <label>Admin message / reason</label>
            <input name="admin_message" />

            <div style="margin-top:12px;display:flex;gap:8px">
              <button class="btn" type="submit">Create Order</button>
              <button type="reset" class="ghost">Reset</button>
            </div>
          </form>

          <div style="margin-top:18px; display:flex; gap:12px; flex-wrap:wrap;">
            <div class="card" style="padding:12px; min-width:150px;">
              <div style="font-weight:900;font-size:20px;"><?= $totalOrders ?></div>
              <div style="color:var(--muted)">Total Orders</div>
            </div>
            <div class="card" style="padding:12px; min-width:150px;">
              <div style="font-weight:900;font-size:20px;"><?= $pendingCount ?></div>
              <div style="color:var(--muted)">Pending</div>
            </div>
            <div class="card" style="padding:12px; min-width:150px;">
              <div style="font-weight:900;font-size:20px;"><?= $completedCount ?></div>
              <div style="color:var(--muted)">Completed</div>
            </div>
          </div>
        </div>
      </section>

      <!-- ORDERS -->
      <section id="panel-orders" style="display:none; margin-top:12px">
        <div class="card">
          <div style="display:flex;justify-content:space-between;align-items:center">
            <div>
              <div style="font-weight:900;font-size:18px">Orders (<?=count($filteredOrders)?>)</div>
              <div style="color:var(--muted)"><?= $q ? "Search results for '".esc($q)."'" : "All orders" ?></div>
            </div>
            <div><button class="btn" onclick="showPanel('dashboard')">Create Order</button></div>
          </div>

          <div class="list" style="margin-top:12px">
            <?php if(empty($filteredOrders)): ?>
              <div style="color:var(--muted)">No orders found.</div>
            <?php else: foreach($filteredOrders as $o): ?>
              <div class="order-row">
                <div>
                  <div style="font-weight:800"><?=esc($o['client_name']?:'—')?></div>
                  <div style="color:var(--muted)"><?=esc($o['client_email'])?> • <?=esc($o['client_phone'])?></div>
                  <div style="color:var(--muted)">Tracking: <strong><?=esc($o['tracking'])?></strong> • <?=date('Y-m-d H:i',$o['created_at'])?></div>
                </div>
                <div style="text-align:right;min-width:220px">
                  <div style="font-weight:800"><?=esc($o['status'])?></div>
                  <div style="margin-top:8px;display:flex;gap:8px;justify-content:flex-end">
                    <button class="btn" onclick="openEdit('<?=esc($o['tracking'])?>')">Edit</button>
                    <form method="post" style="display:inline" onsubmit="return confirm('Delete order?');">
                      <input type="hidden" name="action" value="delete_order">
                      <input type="hidden" name="tracking" value="<?=esc($o['tracking'])?>">
                      <button class="ghost" type="submit">Delete</button>
                    </form>
                    <a class="ghost" href="index.php?track=<?=urlencode($o['tracking'])?>" target="_blank" style="padding:10px;border-radius:8px;text-decoration:none;color:inherit;background:transparent;border:1px solid rgba(255,255,255,0.03);">Open</a>
                  </div>
                  <?php if(!empty($o['files'])): ?>
                    <div style="margin-top:8px;display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end">
                      <?php foreach($o['files'] as $f): ?>
                        <?php $enc = urlencode($f); $base = esc(basename($f)); ?>
                        <div class="file-pill">
                          <span style="font-weight:700;"><?= $base ?></span>
                          <span class="file-actions">
                            <a class="open" href="fy.php?view=<?= $enc ?>" target="_blank" title="Open inline (admin only)">Open</a>
                            <a class="down" href="fy.php?file=<?= $enc ?>" title="Download (admin only)">Download</a>
                          </span>
                        </div>
                      <?php endforeach; ?>
                    </div>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; endif; ?>
          </div>
        </div>
      </section>

      <!-- UPLOAD TEMP -->
      <section id="panel-temp" style="display:none; margin-top:12px">
        <div class="card">
          <div style="font-weight:900;font-size:18px">Temporary Upload Area</div>
          <div style="color:var(--muted);margin-top:6px">Upload files incrementally — they remain in your session until you create an order.</div>

          <form method="post" enctype="multipart/form-data" style="margin-top:10px">
            <input type="hidden" name="action" value="upload_temp" />
            <label>Choose files (multiple)</label>
            <input type="file" name="tempfiles[]" multiple />
            <div style="margin-top:10px"><button class="btn" type="submit">Upload to Temp</button></div>
          </form>

          <div style="margin-top:12px">
            <div style="color:var(--muted)">Current temp files</div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px">
              <?php $tmp = listTempFiles(); if(empty($tmp)) echo '<div style="color:var(--muted)">No files in temp.</div>'; else foreach($tmp as $tfile): ?>
                <?php $enc = urlencode($tfile); $base = esc(basename($tfile)); ?>
                <div style="background:rgba(255,255,255,0.02);padding:8px;border-radius:8px;">
                  <div style="font-weight:700"><?= $base ?></div>
                  <div style="margin-top:6px;display:flex;gap:8px">
                    <form method="post" style="display:inline">
                      <input type="hidden" name="action" value="remove_temp">
                      <input type="hidden" name="file" value="<?=esc($tfile)?>">
                      <button class="ghost" type="submit">Remove</button>
                    </form>
                    <!-- Admin-only view/download for temp files -->
                    <a class="ghost" href="fy.php?view=<?= $enc ?>" target="_blank">Open</a>
                    <a class="ghost" href="fy.php?file=<?= $enc ?>">Download</a>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
      </section>

      <!-- POSTS -->
      <section id="panel-posts" style="display:none; margin-top:12px">
        <div class="card">
          <div style="font-weight:900;font-size:18px">Announcements / Posts</div>
          <div style="color:var(--muted);margin-top:6px">Create HTML announcements for the user panel.</div>

          <form method="post" style="margin-top:10px">
            <input type="hidden" name="action" value="create_post" />
            <label>Title</label>
            <input name="title" />
            <label>Content (HTML allowed)</label>
            <textarea name="content" rows="6"></textarea>
            <label><input type="checkbox" name="published"> Publish now</label>
            <div style="margin-top:10px"><button class="btn" type="submit">Create Post</button></div>
          </form>

          <?php if(!empty($posts)): ?>
            <div style="margin-top:12px">
              <?php foreach($posts as $idx=>$p): ?>
                <div style="margin-top:10px;padding:12px;border-radius:8px;background:rgba(255,255,255,0.01)">
                  <div style="display:flex;justify-content:space-between;align-items:center">
                    <div>
                      <div style="font-weight:800"><?=esc($p['title']?:'Untitled')?></div>
                      <div style="color:var(--muted)">Created <?=date('Y-m-d H:i', $p['at'] ?? time())?></div>
                    </div>
                    <div>
                      <form method="post" style="display:inline"><input type="hidden" name="action" value="toggle_post"><input type="hidden" name="index" value="<?=intval($idx)?>"><button class="ghost" type="submit"><?=empty($p['published']) ? 'Publish' : 'Unpublish'?></button></form>
                      <form method="post" style="display:inline" onsubmit="return confirm('Remove post?')"><input type="hidden" name="action" value="delete_post"><input type="hidden" name="index" value="<?=intval($idx)?>"><button class="ghost" type="submit">Delete</button></form>
                    </div>
                  </div>
                  <div style="margin-top:8px;background:rgba(255,255,255,0.01);padding:8px;border-radius:6px">
                    <div><?= $p['content'] ?></div>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </section>

      <!-- SETTINGS -->
      <section id="panel-settings" style="display:none; margin-top:12px">
        <div class="card">
          <div style="font-weight:900;font-size:18px">Site Settings</div>
          <form method="post" style="margin-top:10px">
            <input type="hidden" name="action" value="save_config" />
            <label>Site title</label>
            <input name="site_title" value="<?=esc($config['site_title'])?>" />
            <label>Logo text</label>
            <input name="logo_text" value="<?=esc($config['logo_text'])?>" />
            <label>Footer</label>
            <input name="footer" value="<?=esc($config['footer'])?>" />
            <label>Background image (URL)</label>
            <input name="background_image" value="<?=esc($config['background_image'])?>" />
            <div style="margin-top:10px"><button class="btn" type="submit">Save settings</button></div>
          </form>
        </div>
      </section>

      <!-- EDIT ORDER -->
      <section id="editPanel" style="display:none; margin-top:12px">
        <div class="card">
          <h3 style="font-weight:900">Edit Order <span id="editTrack"></span></h3>
          <form method="post" enctype="multipart/form-data" id="editForm" style="margin-top:10px">
            <input type="hidden" name="action" value="edit_order" />
            <input type="hidden" name="tracking" id="edit_tracking" />
            <label>Client name</label>
            <input name="client_name" id="edit_name" />
            <div class="grid-2">
              <div>
                <label>Client email</label>
                <input name="client_email" id="edit_email" />
              </div>
              <div>
                <label>Client phone</label>
                <input name="client_phone" id="edit_phone" />
              </div>
            </div>
            <label>Description</label>
            <textarea name="description" id="edit_desc" rows="3"></textarea>
            <label>Upload more files</label>
            <input type="file" name="files_edit[]" multiple />
            <label>Status</label>
            <select name="status" id="edit_status">
              <option>Pending</option>
              <option>Processing</option>
              <option>Completed</option>
              <option>Rejected</option>
            </select>
            <label>Admin message</label>
            <input name="admin_message" id="edit_admin_message" />
            <div style="margin-top:10px;display:flex;gap:8px">
              <button class="btn" type="submit">Save changes</button>
              <button type="button" class="ghost" onclick="closeEdit()">Close</button>
            </div>
          </form>

          <!-- show files for this order (files added earlier) -->
          <div id="editFiles" style="margin-top:12px"></div>
        </div>
      </section>

    </main>
  </div>

  <script>
    document.addEventListener('DOMContentLoaded', function(){
      const sidebar = document.getElementById('sidebar');
      const backdrop = document.getElementById('backdrop');
      const btnToggle = document.getElementById('btnToggle');
      const panels = ['dashboard','orders','temp','posts','settings'];

      // show/hide panels
      window.showPanel = function(name){
        panels.forEach(p=>{
          const el = document.getElementById('panel-' + p);
          if (el) el.style.display = (p === name) ? 'block' : 'none';
        });
        // hide edit panel when switching
        const edit = document.getElementById('editPanel');
        if (edit) edit.style.display = 'none';

        // mark active item
        document.querySelectorAll('.menu-item').forEach(mi=>{
          mi.classList.remove('active');
          if(mi.dataset && mi.dataset.panel === name) mi.classList.add('active');
        });
      };

      function openSidebarOverlay(){
        sidebar.classList.add('open');
        sidebar.classList.remove('collapsed');
        backdrop.style.display = 'block';
        sidebar.setAttribute('aria-hidden','false');
        backdrop.setAttribute('aria-hidden','false');
      }
      function collapseSidebarIcons(){
        sidebar.classList.remove('open');
        sidebar.classList.add('collapsed');
        backdrop.style.display = 'none';
        sidebar.setAttribute('aria-hidden','false');
        backdrop.setAttribute('aria-hidden','true');
      }
      function closeSidebar(){
        sidebar.classList.remove('open');
        sidebar.classList.remove('collapsed');
        backdrop.style.display = 'none';
        sidebar.setAttribute('aria-hidden','true');
        backdrop.setAttribute('aria-hidden','true');
      }
      function toggleSidebar(){
        if (sidebar.classList.contains('open')) {
          if (window.innerWidth > 900) collapseSidebarIcons();
          else closeSidebar();
        } else if (sidebar.classList.contains('collapsed')) {
          openSidebarOverlay();
        } else {
          openSidebarOverlay();
        }
      }
      if (btnToggle) btnToggle.addEventListener('click', function(e){ e.preventDefault(); toggleSidebar(); });

      if (backdrop) {
        backdrop.addEventListener('click', function(){ closeSidebar(); });
      }

      // Menu binding
      document.querySelectorAll('.menu-item').forEach(mi=>{
        mi.addEventListener('click', function(e){
          const submenuId = mi.dataset.submenu;
          if (submenuId) {
            const sub = document.getElementById(submenuId);
            if (sub) {
              const expanded = sub.classList.toggle('expanded');
              mi.setAttribute('aria-expanded', expanded ? 'true' : 'false');
              sub.setAttribute('aria-hidden', expanded ? 'false' : 'true');
            }
            return;
          }
          const target = mi.dataset.panel;
          if (target) {
            showPanel(target);
            if (window.innerWidth <= 900) closeSidebar();
          }
        });
        mi.addEventListener('keydown', function(e){ if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); mi.click(); } });
      });

      // submenu children mapping to panels
      document.querySelectorAll('.submenu .menu-item[data-panel]').forEach(smi=>{
        smi.addEventListener('click', function(){
          const target = smi.dataset.panel;
          if (target) {
            showPanel(target);
            if (window.innerWidth <= 900) closeSidebar();
          }
        });
      });

      // load orders for client-side edit
      window.orders = <?=json_encode(array_values($orders))?>;

      window.openEdit = function(track){
        const o = window.orders.find(x=>x.tracking === track);
        if(!o) { alert('Order not found'); return; }
        panels.forEach(p=>{ const el=document.getElementById('panel-'+p); if(el) el.style.display='none'; });
        document.getElementById('editPanel').style.display = 'block';
        document.getElementById('editTrack').innerText = ' ' + track;
        document.getElementById('edit_tracking').value = track;
        document.getElementById('edit_name').value = o.client_name || '';
        document.getElementById('edit_email').value = o.client_email || '';
        document.getElementById('edit_phone').value = o.client_phone || '';
        document.getElementById('edit_desc').value = o.description || '';
        document.getElementById('edit_status').value = o.status || 'Pending';
        document.getElementById('edit_admin_message').value = o.admin_message || '';

        // render current files for this order with Open/Download actions for admin
        const editFiles = document.getElementById('editFiles');
        editFiles.innerHTML = '';
        if (o.files && o.files.length) {
          const wrap = document.createElement('div');
          wrap.style.marginTop = '12px';
          wrap.innerHTML = '<div style="font-weight:800">Attached files</div>';
          o.files.forEach(f=>{
            const enc = encodeURIComponent(f);
            const base = f.split('/').pop();
            const block = document.createElement('div');
            block.style.marginTop = '8px';
            block.style.display = 'flex';
            block.style.gap = '8px';
            block.style.alignItems = 'center';
            block.innerHTML = '<div style="padding:8px;border-radius:8px;background:rgba(255,255,255,0.02)"><strong style="font-weight:700;color:#eaf2ff">'+(base)+'</strong></div>'
              + '<div style="display:flex;gap:8px"><a class="open" href="fy.php?view='+enc+'" target="_blank" style="padding:6px 8px;border-radius:6px;background:rgba(255,255,255,0.04);color:#eaf2ff;text-decoration:none">Open</a>'
              + '<a class="down" href="fy.php?file='+enc+'" style="padding:6px 8px;border-radius:6px;background:transparent;color:var(--muted);text-decoration:none">Download</a></div>';
            wrap.appendChild(block);
          });
          editFiles.appendChild(wrap);
        } else {
          editFiles.innerHTML = '<div style="color:var(--muted);margin-top:12px">No files attached to this order.</div>';
        }

        // ensure overlay closed so edit view is clear
        closeSidebar();
        window.scrollTo({top:0,behavior:'smooth'});
      };

      window.closeEdit = function(){
        document.getElementById('editPanel').style.display = 'none';
        showPanel('dashboard');
      };

      // Initialize default panel
      showPanel('dashboard');

      // On resize: if viewport is small and sidebar was collapsed/opened weirdly, reset
      window.addEventListener('resize', function(){
        if (window.innerWidth <= 900) {
          sidebar.classList.remove('collapsed');
        }
      });
    });
  </script>
<?php endif; ?>
</body>
</html>
