<?php
require_once "db.php";

// ---------- Auth ----------
if (empty($_SESSION["user_id"]) || empty($_SESSION["role"])) {
    header("Location: login.php");
    exit();
}

$admin_id = (int)$_SESSION["user_id"];

// Load admin from DB + validate admin role
$stmt = $conn->prepare("SELECT id, name, email, role, status FROM `user` WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$admin = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$admin || $admin["role"] !== "admin") {
    header("Location: login.php");
    exit();
}

// ---------- Flash messages ----------
$flash_ok = null;
$flash_err = null;

// ---------- Helpers ----------
function is_valid_role(string $role): bool {
    return in_array($role, ["patient", "doctor", "admin"], true);
}
function is_valid_status(string $status): bool {
    return in_array($status, ["pending", "approved", "rejected"], true);
}

// ---------- POST Actions (approve/reject/delete/update) ----------
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["action"])) {
    $action = $_POST["action"];

    // Basic CSRF-ish guard (optional): if you already have session token system, plug it here.
    // if (empty($_POST["token"]) || $_POST["token"] !== ($_SESSION["token"] ?? "")) { ... }

    if ($action === "approve" || $action === "reject") {
        $uid = (int)($_POST["user_id"] ?? 0);
        $newStatus = ($action === "approve") ? "approved" : "rejected";

        try {
            // Block modifying admin users
            $stmt = $conn->prepare("SELECT id, role FROM `user` WHERE id = ? LIMIT 1");
            $stmt->bind_param("i", $uid);
            $stmt->execute();
            $u = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$u) {
                $flash_err = "User not found!";
            } elseif ($u["role"] === "admin") {
                $flash_err = "Admin user cannot be modified.";
            } else {
                $stmt = $conn->prepare("UPDATE `user` SET status = ? WHERE id = ?");
                $stmt->bind_param("si", $newStatus, $uid);
                $stmt->execute();
                $stmt->close();

                $flash_ok = "User status updated to: " . strtoupper($newStatus);
            }
        } catch (mysqli_sql_exception $e) {
            $flash_err = "DB error: " . $e->getMessage();
        }
    }

    elseif ($action === "delete") {
        $uid = (int)($_POST["user_id"] ?? 0);

        try {
            // Block deleting yourself + admins
            $stmt = $conn->prepare("SELECT id, role FROM `user` WHERE id = ? LIMIT 1");
            $stmt->bind_param("i", $uid);
            $stmt->execute();
            $u = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$u) {
                $flash_err = "User not found!";
            } elseif ($uid === $admin_id) {
                $flash_err = "You cannot delete your own admin account.";
            } elseif ($u["role"] === "admin") {
                $flash_err = "Admin user cannot be deleted.";
            } else {
                // OPTIONAL: delete related data (safe order)
                // 1) appointments (patient_id or doctor_id)
                // 2) vitals (user_id)
                // 3) doctor_availability (doctor_id)
                // 4) doctor/patients rows
                // 5) user row

                // find patient/doctor IDs for cleanup
                $patient_id = null;
                $doctor_id = null;

                $stmt = $conn->prepare("SELECT id FROM patients WHERE user_id = ? LIMIT 1");
                $stmt->bind_param("i", $uid);
                $stmt->execute();
                $r = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($r) $patient_id = (int)$r["id"];

                $stmt = $conn->prepare("SELECT id FROM doctor WHERE user_id = ? LIMIT 1");
                $stmt->bind_param("i", $uid);
                $stmt->execute();
                $r = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($r) $doctor_id = (int)$r["id"];

                if ($patient_id) {
                    $stmt = $conn->prepare("DELETE FROM appointments WHERE patient_id = ?");
                    $stmt->bind_param("i", $patient_id);
                    $stmt->execute();
                    $stmt->close();
                }
                if ($doctor_id) {
                    $stmt = $conn->prepare("DELETE FROM appointments WHERE doctor_id = ?");
                    $stmt->bind_param("i", $doctor_id);
                    $stmt->execute();
                    $stmt->close();

                    $stmt = $conn->prepare("DELETE FROM doctor_availability WHERE doctor_id = ?");
                    $stmt->bind_param("i", $doctor_id);
                    $stmt->execute();
                    $stmt->close();
                }

                // vitals linked to user_id
                $stmt = $conn->prepare("DELETE FROM vitals WHERE user_id = ?");
                $stmt->bind_param("i", $uid);
                $stmt->execute();
                $stmt->close();

                // role tables
                $stmt = $conn->prepare("DELETE FROM patients WHERE user_id = ?");
                $stmt->bind_param("i", $uid);
                $stmt->execute();
                $stmt->close();

                $stmt = $conn->prepare("DELETE FROM doctor WHERE user_id = ?");
                $stmt->bind_param("i", $uid);
                $stmt->execute();
                $stmt->close();

                // finally user
                $stmt = $conn->prepare("DELETE FROM `user` WHERE id = ?");
                $stmt->bind_param("i", $uid);
                $stmt->execute();
                $stmt->close();

                $flash_ok = "User removed successfully.";
            }
        } catch (mysqli_sql_exception $e) {
            $flash_err = "Delete failed: " . $e->getMessage();
        }
    }

    elseif ($action === "update") {
        $uid = (int)($_POST["user_id"] ?? 0);
        $name = trim($_POST["name"] ?? "");
        $email = trim($_POST["email"] ?? "");
        $role = trim($_POST["role"] ?? "");
        $status = trim($_POST["status"] ?? "");

        if ($uid <= 0) $flash_err = "Invalid user!";
        elseif ($name === "" || $email === "") $flash_err = "Name & Email required!";
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $flash_err = "Invalid email format!";
        elseif (!is_valid_role($role)) $flash_err = "Invalid role!";
        elseif (!is_valid_status($status)) $flash_err = "Invalid status!";
        else {
            try {
                // Block editing admin accounts (and yourself as admin)
                $stmt = $conn->prepare("SELECT id, role FROM `user` WHERE id = ? LIMIT 1");
                $stmt->bind_param("i", $uid);
                $stmt->execute();
                $u = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$u) {
                    $flash_err = "User not found!";
                } elseif ($u["role"] === "admin") {
                    $flash_err = "Admin users cannot be edited from here.";
                } else {
                    // Update user main table
                    $stmt = $conn->prepare("UPDATE `user` SET name=?, email=?, role=?, status=? WHERE id=?");
                    $stmt->bind_param("ssssi", $name, $email, $role, $status, $uid);
                    $stmt->execute();
                    $stmt->close();

                    // Ensure role-specific record exists (minimal)
                    if ($role === "patient") {
                        $stmt = $conn->prepare("SELECT id FROM patients WHERE user_id=? LIMIT 1");
                        $stmt->bind_param("i", $uid);
                        $stmt->execute();
                        $exists = $stmt->get_result()->fetch_assoc();
                        $stmt->close();

                        if (!$exists) {
                            $stmt = $conn->prepare("INSERT INTO patients (user_id) VALUES (?)");
                            $stmt->bind_param("i", $uid);
                            $stmt->execute();
                            $stmt->close();
                        }
                    } elseif ($role === "doctor") {
                        $stmt = $conn->prepare("SELECT id FROM doctor WHERE user_id=? LIMIT 1");
                        $stmt->bind_param("i", $uid);
                        $stmt->execute();
                        $exists = $stmt->get_result()->fetch_assoc();
                        $stmt->close();

                        if (!$exists) {
                            $stmt = $conn->prepare("INSERT INTO doctor (user_id) VALUES (?)");
                            $stmt->bind_param("i", $uid);
                            $stmt->execute();
                            $stmt->close();
                        }
                    }

                    $flash_ok = "User updated successfully.";
                }
            } catch (mysqli_sql_exception $e) {
                $flash_err = "Update failed: " . $e->getMessage();
            }
        }
    }
}

// ---------- Stats ----------
$stats = [
    "pending" => 0, "approved" => 0, "rejected" => 0,
    "patients" => 0, "doctors" => 0
];

$res = $conn->query("SELECT status, COUNT(*) AS c FROM `user` GROUP BY status");
if ($res) while ($r = $res->fetch_assoc()) if (isset($stats[$r["status"]])) $stats[$r["status"]] = (int)$r["c"];

$res = $conn->query("SELECT role, COUNT(*) AS c FROM `user` GROUP BY role");
if ($res) while ($r = $res->fetch_assoc()) {
    if ($r["role"] === "patient") $stats["patients"] = (int)$r["c"];
    if ($r["role"] === "doctor")  $stats["doctors"]  = (int)$r["c"];
}

// ---------- Search + Load Users ----------
$q = trim($_GET["q"] ?? "");
$where = "";
$params = [];
$types = "";

if ($q !== "") {
    $where = "WHERE (name LIKE ? OR email LIKE ? OR role LIKE ? OR status LIKE ?)";
    $like = "%".$q."%";
    $params = [$like, $like, $like, $like];
    $types = "ssss";
}

$sql = "SELECT id, name, email, role, status FROM `user` $where ORDER BY id DESC LIMIT 200";
$stmt = $conn->prepare($sql);
if ($q !== "") $stmt->bind_param($types, ...$params);
$stmt->execute();
$users = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// ---------- Edit panel load ----------
$edit_id = (int)($_GET["edit"] ?? 0);
$edit_user = null;

if ($edit_id > 0) {
    $stmt = $conn->prepare("SELECT id, name, email, role, status FROM `user` WHERE id=? LIMIT 1");
    $stmt->bind_param("i", $edit_id);
    $stmt->execute();
    $edit_user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    // Safety: do not allow editing admin via UI
    if ($edit_user && $edit_user["role"] === "admin") $edit_user = null;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Admin Dashboard - Medical Portal</title>
  <style>
    :root{
      --bg:#0b1220; --panel:#0f1a2e; --card:#101e36;
      --muted:#9fb0c7; --text:#e9f1ff; --accent:#4f8cff; --accent2:#00c4cc;
      --danger:#ff4d6d; --success:#22c55e; --warning:#fbbf24;
      --border:rgba(255,255,255,.08); --shadow: 0 18px 45px rgba(0,0,0,.35);
      --radius:18px;
    }
    *{ box-sizing:border-box; }
    body{
      margin:0;
      font-family: ui-sans-serif, system-ui, -apple-system, Segoe UI, Roboto, Helvetica, Arial;
      background: radial-gradient(1200px 600px at 20% 10%, rgba(79,140,255,.25), transparent 55%),
                  radial-gradient(1000px 550px at 80% 0%, rgba(0,196,204,.18), transparent 55%),
                  var(--bg);
      color:var(--text);
    }
    a{ color:inherit; text-decoration:none; }
    .layout{ display:flex; min-height:100vh; }

    .sidebar{
      width: 290px; padding: 20px 16px;
      background: linear-gradient(180deg, rgba(15,26,46,.96), rgba(10,18,32,.98));
      border-right: 1px solid var(--border);
      position: sticky; top:0; height:100vh;
    }
    .brand{
      display:flex; align-items:center; gap:10px;
      padding: 14px 12px; border-radius: 16px;
      background: rgba(255,255,255,.04);
      border: 1px solid var(--border);
      margin-bottom: 16px;
    }
    .logo{
      width:38px; height:38px; border-radius: 12px;
      display:grid; place-items:center;
      background: linear-gradient(135deg, rgba(79,140,255,.95), rgba(0,196,204,.85));
      box-shadow: var(--shadow);
    }
    .brand h1{ font-size: 14px; margin:0; }
    .brand p{ margin:2px 0 0; font-size: 12px; color: var(--muted); }

    .nav{ margin-top: 12px; display:flex; flex-direction:column; gap:8px; }
    .nav a{
      display:flex; align-items:center; gap:10px;
      padding: 12px 12px; border-radius: 14px;
      border: 1px solid transparent;
      background: rgba(255,255,255,.03);
      transition: .2s;
    }
    .nav a:hover{ border-color: var(--border); background: rgba(255,255,255,.06); transform: translateY(-1px); }
    .nav a.active{ border-color: rgba(79,140,255,.35); background: rgba(79,140,255,.12); }
    .nav .logout{
      margin-top: 10px;
      background: rgba(255,77,109,.08);
      border-color: rgba(255,77,109,.25);
    }
    .nav .logout:hover{ background: rgba(255,77,109,.14); }
    .ic{ width:18px; height:18px; opacity:.9; }

    .main{ flex:1; padding: 22px; }
    .topbar{ display:flex; gap:12px; align-items:center; justify-content:space-between; margin-bottom: 16px; }
    .hello h2{ margin:0; font-size: 20px; }
    .hello p{ margin:6px 0 0; color: var(--muted); font-size: 13px; }

    .pill{
      display:flex; align-items:center; gap:10px;
      padding: 10px 12px; border-radius: 999px;
      border: 1px solid var(--border); background: rgba(255,255,255,.04);
    }
    .pill .dot{
      width:10px; height:10px; border-radius:50%;
      background: var(--accent2); box-shadow: 0 0 0 6px rgba(0,196,204,.12);
    }
    .pill strong{ font-size: 13px; }
    .pill span{ color: var(--muted); font-size: 12px; }

    .card{
      background: linear-gradient(180deg, rgba(16,30,54,.96), rgba(15,26,46,.96));
      border: 1px solid var(--border);
      border-radius: var(--radius);
      box-shadow: var(--shadow);
      padding: 16px;
      margin-bottom: 16px;
    }
    .card-head{
      display:flex; align-items:flex-start; justify-content:space-between; gap:12px; margin-bottom: 12px;
    }
    .card h3{ margin:0; font-size: 16px; }
    .sub{ margin:6px 0 0; color: var(--muted); font-size: 12px; }
    .badge{
      padding: 6px 10px; border-radius: 999px; font-size: 12px;
      border: 1px solid var(--border); background: rgba(255,255,255,.04);
      white-space:nowrap;
    }

    .row{ display:flex; gap:10px; flex-wrap:wrap; }
    .kpi{
      flex:1; min-width: 180px; padding: 14px;
      border-radius: 16px; border: 1px solid var(--border);
      background: rgba(255,255,255,.04);
    }
    .kpi span{ color: var(--muted); font-size: 12px; }
    .kpi b{ display:block; font-size: 18px; margin-top: 6px; }

    .msg{
      margin-top: 10px; padding: 10px 12px;
      border-radius: 14px; border: 1px solid var(--border);
      background: rgba(255,255,255,.04); font-size: 13px; white-space: pre-wrap;
    }
    .msg.ok{ border-color: rgba(34,197,94,.35); background: rgba(34,197,94,.08); }
    .msg.err{ border-color: rgba(255,77,109,.35); background: rgba(255,77,109,.08); }

    .table{ width:100%; border-collapse: collapse; overflow:hidden; border-radius: 14px; border: 1px solid var(--border); }
    .table th, .table td{
      text-align:left; padding: 10px 10px;
      border-bottom: 1px solid rgba(255,255,255,.06);
      font-size: 13px;
    }
    .table th{ background: rgba(255,255,255,.05); font-weight: 600; }
    .table td{ color: rgba(233,241,255,.86); }

    .actions{ display:flex; gap:8px; flex-wrap:wrap; }
    .btn{
      padding: 9px 12px; border-radius: 12px;
      border: 1px solid rgba(255,255,255,.12);
      background: rgba(255,255,255,.06);
      color: var(--text); font-weight: 700;
      cursor:pointer; transition:.15s;
    }
    .btn:hover{ transform: translateY(-1px); background: rgba(255,255,255,.09); }

    .btn-approve{ border-color: rgba(34,197,94,.35); background: rgba(34,197,94,.12); }
    .btn-reject{ border-color: rgba(255,77,109,.35); background: rgba(255,77,109,.12); }
    .btn-edit{ border-color: rgba(79,140,255,.35); background: rgba(79,140,255,.12); }
    .btn-del{ border-color: rgba(255,77,109,.35); background: rgba(255,77,109,.10); }

    .chip{
      display:inline-block; padding: 4px 10px; border-radius: 999px; font-size: 12px;
      border: 1px solid var(--border); background: rgba(255,255,255,.04);
    }
    .chip.pending{ border-color: rgba(251,191,36,.35); background: rgba(251,191,36,.10); }
    .chip.approved{ border-color: rgba(34,197,94,.35); background: rgba(34,197,94,.10); }
    .chip.rejected{ border-color: rgba(255,77,109,.35); background: rgba(255,77,109,.10); }

    .searchbar{ display:flex; gap:10px; align-items:center; margin-top: 10px; }
    input[type="text"], select{
      width:100%; padding: 10px 12px;
      border-radius: 12px; border: 1px solid rgba(255,255,255,.12);
      background: rgba(0,0,0,.20); color: var(--text);
      outline:none;
    }
    input[type="text"]:focus, select:focus{
      border-color: rgba(79,140,255,.55);
      box-shadow: 0 0 0 6px rgba(79,140,255,.12);
    }

    /* Slide edit panel */
    .drawer{
      position: fixed; top:0; right:0; height:100vh; width: 420px;
      background: linear-gradient(180deg, rgba(16,30,54,.98), rgba(10,18,32,.98));
      border-left: 1px solid var(--border);
      box-shadow: -25px 0 60px rgba(0,0,0,.45);
      transform: translateX(100%);
      transition: .25s;
      padding: 18px;
      z-index: 1000;
    }
    .drawer.open{ transform: translateX(0); }
    .drawer h3{ margin:0 0 6px; }
    .drawer .sub{ margin-bottom: 12px; }
    .drawer .grid{ display:grid; grid-template-columns: 1fr; gap: 10px; }
    .drawer .row2{ display:grid; grid-template-columns: 1fr 1fr; gap:10px; }
    .drawer .close{
      position:absolute; top:12px; right:12px;
      background: rgba(255,255,255,.06);
      border: 1px solid rgba(255,255,255,.12);
      border-radius: 10px;
      padding: 6px 10px;
      cursor:pointer;
    }

    @media (max-width: 900px){
      .drawer{ width: 100%; }
    }
    @media (max-width: 760px){
      .layout{ flex-direction:column; }
      .sidebar{ width:auto; height:auto; position:relative; }
      .main{ padding: 14px; }
      .topbar{ flex-direction:column; align-items:flex-start; }
    }
  </style>
</head>
<body>
<div class="layout">

  <aside class="sidebar">
    <div class="brand">
      <div class="logo">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none">
          <path d="M12 3l8 4v10l-8 4-8-4V7l8-4Z" stroke="white" stroke-width="1.7"/>
          <path d="M12 7v10" stroke="white" stroke-width="1.7"/>
          <path d="M8 10h8" stroke="white" stroke-width="1.7"/>
        </svg>
      </div>
      <div>
        <h1>Admin Panel</h1>
        <p>Manage Users</p>
      </div>
    </div>

    <nav class="nav">
      <!-- ✅ FIXED Home -->
      <a class="active" href="admin.php">
        <svg class="ic" viewBox="0 0 24 24" fill="none"><path d="M3 10.5 12 3l9 7.5V21a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1V10.5Z" stroke="currentColor" stroke-width="1.7"/></svg>
        Home
      </a>

      <a href="#manage-users">
        <svg class="ic" viewBox="0 0 24 24" fill="none"><path d="M16 11a4 4 0 1 0-4-4 4 4 0 0 0 4 4Z" stroke="currentColor" stroke-width="1.7"/><path d="M2 21a7 7 0 0 1 14 0" stroke="currentColor" stroke-width="1.7"/></svg>
        Manage Users
      </a>

      <a class="logout" href="logout.php">
        <svg class="ic" viewBox="0 0 24 24" fill="none"><path d="M10 17l5-5-5-5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/><path d="M15 12H3" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/><path d="M21 3v18" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
        Logout
      </a>
    </nav>
  </aside>

  <main class="main">
    <div class="topbar">
      <div class="hello">
        <h2>Welcome, <?php echo htmlspecialchars($admin["name"]); ?> 👋</h2>
        <p>Search, edit, approve, reject, and remove users from one place.</p>
      </div>
      <div class="pill">
        <div class="dot"></div>
        <div>
          <strong>ADMIN</strong><br/>
          <span><?php echo htmlspecialchars($admin["email"]); ?></span>
        </div>
      </div>
    </div>

    <!-- Overview -->
    <div class="card">
      <div class="card-head">
        <div>
          <h3>Platform Overview</h3>
          <div class="sub">Quick stats</div>
        </div>
        <span class="badge"><?php echo date("D, d M Y"); ?></span>
      </div>
      <div class="row">
        <div class="kpi"><span>Pending</span><b><?php echo (int)$stats["pending"]; ?></b></div>
        <div class="kpi"><span>Approved</span><b><?php echo (int)$stats["approved"]; ?></b></div>
        <div class="kpi"><span>Rejected</span><b><?php echo (int)$stats["rejected"]; ?></b></div>
        <div class="kpi"><span>Doctors</span><b><?php echo (int)$stats["doctors"]; ?></b></div>
        <div class="kpi"><span>Patients</span><b><?php echo (int)$stats["patients"]; ?></b></div>
      </div>

      <?php if ($flash_ok) { ?><div class="msg ok"><?php echo htmlspecialchars($flash_ok); ?></div><?php } ?>
      <?php if ($flash_err) { ?><div class="msg err"><?php echo htmlspecialchars($flash_err); ?></div><?php } ?>
    </div>

    <!-- Manage Users -->
    <div class="card" id="manage-users">
      <div class="card-head">
        <div>
          <h3>Manage Users</h3>
          <div class="sub">Search + Approve/Reject + Edit + Remove</div>
        </div>
        <span class="badge"><?php echo count($users); ?> showing</span>
      </div>

      <form class="searchbar" method="GET" action="admin.php">
        <input type="text" name="q" value="<?php echo htmlspecialchars($q); ?>" placeholder="Search by name/email/role/status...">
        <button class="btn btn-edit" type="submit">Search</button>
        <a class="btn" href="admin.php">Reset</a>
      </form>

      <div style="margin-top:12px;"></div>

      <table class="table">
        <tr>
          <th>ID</th>
          <th>Name</th>
          <th>Email</th>
          <th>Role</th>
          <th>Status</th>
          <th style="width:360px;">Actions</th>
        </tr>

        <?php foreach ($users as $u) { ?>
          <?php
            $isAdminUser = ($u["role"] === "admin");
            $statusClass = $u["status"];
          ?>
          <tr>
            <td><?php echo (int)$u["id"]; ?></td>
            <td><?php echo htmlspecialchars($u["name"]); ?></td>
            <td><?php echo htmlspecialchars($u["email"]); ?></td>
            <td><?php echo htmlspecialchars($u["role"]); ?></td>
            <td><span class="chip <?php echo htmlspecialchars($statusClass); ?>"><?php echo htmlspecialchars($u["status"]); ?></span></td>
            <td>
              <?php if ($isAdminUser) { ?>
                <span class="chip">Protected</span>
              <?php } else { ?>
                <div class="actions">
                  <form method="POST" style="margin:0;">
                    <input type="hidden" name="action" value="approve">
                    <input type="hidden" name="user_id" value="<?php echo (int)$u["id"]; ?>">
                    <button class="btn btn-approve" type="submit">Approve</button>
                  </form>

                  <form method="POST" style="margin:0;">
                    <input type="hidden" name="action" value="reject">
                    <input type="hidden" name="user_id" value="<?php echo (int)$u["id"]; ?>">
                    <button class="btn btn-reject" type="submit">Reject</button>
                  </form>

                  <a class="btn btn-edit" href="admin.php?<?php echo ($q!=="" ? "q=".urlencode($q)."&" : ""); ?>edit=<?php echo (int)$u["id"]; ?>#manage-users">
                    Edit
                  </a>

                  <form method="POST" style="margin:0;" onsubmit="return confirm('Are you sure you want to DELETE this user? This will remove related data too.');">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="user_id" value="<?php echo (int)$u["id"]; ?>">
                    <button class="btn btn-del" type="submit">Remove</button>
                  </form>
                </div>
              <?php } ?>
            </td>
          </tr>
        <?php } ?>
      </table>
    </div>
  </main>
</div>

<!-- Edit Drawer -->
<div class="drawer <?php echo ($edit_user ? "open" : ""); ?>">
  <a class="close" href="admin.php<?php echo ($q!=="" ? "?q=".urlencode($q) : ""); ?>#manage-users">✕</a>

  <?php if ($edit_user) { ?>
    <h3>Edit User</h3>
    <div class="sub">Update user info (Admin accounts are protected)</div>

    <form method="POST" class="grid" action="admin.php<?php echo ($q!=="" ? "?q=".urlencode($q) : ""); ?>#manage-users">
      <input type="hidden" name="action" value="update">
      <input type="hidden" name="user_id" value="<?php echo (int)$edit_user["id"]; ?>">

      <div>
        <label>Name</label>
        <input type="text" name="name" value="<?php echo htmlspecialchars($edit_user["name"]); ?>" required>
      </div>

      <div>
        <label>Email</label>
        <input type="text" name="email" value="<?php echo htmlspecialchars($edit_user["email"]); ?>" required>
      </div>

      <div class="row2">
        <div>
          <label>Role</label>
          <select name="role" required>
            <option value="patient" <?php echo ($edit_user["role"]==="patient"?"selected":""); ?>>patient</option>
            <option value="doctor"  <?php echo ($edit_user["role"]==="doctor"?"selected":""); ?>>doctor</option>
            <option value="admin"   <?php echo ($edit_user["role"]==="admin"?"selected":""); ?>>admin</option>
          </select>
        </div>

        <div>
          <label>Status</label>
          <select name="status" required>
            <option value="pending"  <?php echo ($edit_user["status"]==="pending"?"selected":""); ?>>pending</option>
            <option value="approved" <?php echo ($edit_user["status"]==="approved"?"selected":""); ?>>approved</option>
            <option value="rejected" <?php echo ($edit_user["status"]==="rejected"?"selected":""); ?>>rejected</option>
          </select>
        </div>
      </div>

      <button class="btn btn-edit" type="submit">Save Changes</button>
      <a class="btn" href="admin.php<?php echo ($q!=="" ? "?q=".urlencode($q) : ""); ?>#manage-users">Cancel</a>

      <div class="msg" style="margin-top:12px;">
        Tip: Role change will auto-create minimal row in <b>doctor</b> or <b>patients</b> table if missing.
      </div>
    </form>
  <?php } else { ?>
    <h3>No user selected</h3>
    <div class="sub">Click Edit from Manage Users table</div>
  <?php } ?>
</div>

</body>
</html>
