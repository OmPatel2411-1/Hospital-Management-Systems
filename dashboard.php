<?php
require_once "db.php";
if (session_status() === PHP_SESSION_NONE) session_start();

// ---------- Auth ----------
if (empty($_SESSION["user_id"]) || empty($_SESSION["role"])) {
    header("Location: login.php");
    exit();
}
$user_id = (int)$_SESSION["user_id"];

// ---------- Config for graphs ----------
$python_bin   = "C:\\Python313\\python.exe";
$python_script = __DIR__ . DIRECTORY_SEPARATOR . "generate_graphs.py";

// IMPORTANT: Graphs folder (your project folder)
$graphs_dir_fs = "D:\\Xampp\\htdocs\\fulltemp\\new1\\graphs";   // filesystem path
$graphs_dir_url = "graphs";                                    // URL folder name (served by Apache)

if (!is_dir($graphs_dir_fs)) {
    @mkdir($graphs_dir_fs, 0777, true);
}

// ---------- Helpers ----------
function redirect_with_anchor(string $anchor): void {
    header("Location: dashboard.php" . $anchor);
    exit();
}
function graph_img(string $fsPath, string $urlPath, string $alt): string {
    if (!file_exists($fsPath)) return "<div class='msg'>No graph yet.</div>";
    $v = @filemtime($fsPath) ?: time(); // cache-bust
    return "<img src='{$urlPath}?v={$v}' alt='".htmlspecialchars($alt,ENT_QUOTES)."' class='graph-img'>";
}

// ---------- Load user & validate status ----------
$stmt = $conn->prepare("SELECT id, name, email, role, status FROM `user` WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$user || $user["status"] !== "approved") {
    $_SESSION = [];
    session_destroy();
    header("Location: login.php");
    exit();
}

// Force role from DB (avoid session tampering)
$role = $user["role"];
$_SESSION["role"] = $role;

// ---------- Role-specific load ----------
$patient_data = null;
$doctor_data  = null;
$patient_id   = null;
$doctor_id    = null;
$patients     = [];

if ($role === "patient") {
    $stmt = $conn->prepare("SELECT * FROM patients WHERE user_id = ? LIMIT 1");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $patient_data = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($patient_data) $patient_id = (int)$patient_data["id"];
} elseif ($role === "doctor") {
    $stmt = $conn->prepare("SELECT * FROM doctor WHERE user_id = ? LIMIT 1");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $doctor_data = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($doctor_data) $doctor_id = (int)$doctor_data["id"];

    $res = $conn->query("
        SELECT p.id, u.name
        FROM patients p
        JOIN `user` u ON p.user_id = u.id
        WHERE u.status = 'approved'
        ORDER BY u.name
    ");
    $patients = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
}

// ---------- Messages ----------
$graph_error = null;
$availability_error = null;
$booking_error = null;
$booking_message = null;
$vitals_error = null;
$vitals_success = null;
$password_error = null;
$password_success = null;

// ---------- Run python helper ----------
function run_graphs(string $python_bin, string $python_script, int $patient_id, string $graphs_dir_fs, ?string &$graph_error): void {
    if (!file_exists($python_script)) {
        $graph_error = "Python script not found: " . $python_script;
        return;
    }
    if (!file_exists($python_bin)) {
        $graph_error = "Python EXE not found: " . $python_bin;
        return;
    }

    // python.exe "script.py" patient_id "D:\...\graphs"
    $cmd = escapeshellarg($python_bin) . " " .
           escapeshellarg($python_script) . " " .
           escapeshellarg((string)$patient_id) . " " .
           escapeshellarg($graphs_dir_fs) . " 2>&1";

    $out = [];
    $code = 0;
    exec($cmd, $out, $code);
    if ($code !== 0) {
        $graph_error = "Graph generation failed:\n" . implode("\n", $out);
    }
}

// ---------- DOCTOR: Enter vitals ----------
if ($role === "doctor" && $_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["submit_vitals"])) {
    if (!$doctor_id) {
        $vitals_error = "Doctor profile not found.";
        redirect_with_anchor("#enter-vitals");
    }

    $pid = (int)($_POST["patient_id"] ?? 0);
    $date = $_POST["date"] ?? "";
    $blood_pressure = trim($_POST["blood_pressure"] ?? "");
    $sugar_level = (int)($_POST["sugar_level"] ?? 0);
    $weight = (float)($_POST["weight"] ?? 0);
    $heart_rate = (int)($_POST["heart_rate"] ?? 0);

    $stmt = $conn->prepare("SELECT user_id FROM patients WHERE id = ? LIMIT 1");
    $stmt->bind_param("i", $pid);
    $stmt->execute();
    $patientRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$patientRow) {
        $vitals_error = "Invalid patient selected.";
        redirect_with_anchor("#enter-vitals");
    }

    $patient_user_id = (int)$patientRow["user_id"];

    try {
        $stmt = $conn->prepare("
            INSERT INTO vitals (user_id, doctor_id, date, blood_pressure, sugar_level, weight, heart_rate)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param("iissidi", $patient_user_id, $doctor_id, $date, $blood_pressure, $sugar_level, $weight, $heart_rate);
        $stmt->execute();
        $stmt->close();

        $vitals_success = "Vitals recorded successfully!";

        // Generate graphs for THAT patient_id (patients table id)
        run_graphs($python_bin, $python_script, $pid, $graphs_dir_fs, $graph_error);

    } catch (mysqli_sql_exception $e) {
        $vitals_error = "Error recording vitals: " . $e->getMessage();
    }

    redirect_with_anchor("#enter-vitals");
}

// ---------- DOCTOR: Add availability ----------
if ($role === "doctor" && $_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_slot"])) {
    if (!$doctor_id) {
        $availability_error = "Doctor profile not found.";
        redirect_with_anchor("#availability");
    }

    $date = $_POST["date"] ?? "";
    $start_time = $_POST["start_time"] ?? "";
    $end_time = $_POST["end_time"] ?? "";

    if ($date === "" || $start_time === "" || $end_time === "") {
        $availability_error = "Please fill all fields.";
        redirect_with_anchor("#availability");
    }
    if ($end_time <= $start_time) {
        $availability_error = "End time must be after start time.";
        redirect_with_anchor("#availability");
    }

    try {
        $stmt = $conn->prepare("
            SELECT id FROM doctor_availability
            WHERE doctor_id = ? AND date = ? AND start_time = ? AND end_time = ?
            LIMIT 1
        ");
        $stmt->bind_param("isss", $doctor_id, $date, $start_time, $end_time);
        $stmt->execute();
        $exists = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($exists) {
            $availability_error = "This time slot is already added!";
            redirect_with_anchor("#availability");
        }

        $stmt = $conn->prepare("
            INSERT INTO doctor_availability (doctor_id, date, start_time, end_time)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->bind_param("isss", $doctor_id, $date, $start_time, $end_time);
        $stmt->execute();
        $stmt->close();

    } catch (mysqli_sql_exception $e) {
        $availability_error = "Error adding time slot: " . $e->getMessage();
    }

    redirect_with_anchor("#availability");
}

// ---------- PATIENT: Book appointment ----------
if ($role === "patient" && $_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["book_appointment"])) {
    if (!$patient_id) {
        $booking_error = "Patient profile not found.";
        redirect_with_anchor("#book-appointment");
    }

    $doc_id = (int)($_POST["doctor_id"] ?? 0);
    $date = $_POST["date"] ?? "";
    $time = $_POST["time"] ?? "";

    if ($doc_id <= 0 || $date === "" || $time === "") {
        $booking_error = "Please select doctor, date and time.";
        redirect_with_anchor("#book-appointment");
    }

    // check doctor approved
    $stmt = $conn->prepare("
        SELECT d.id
        FROM doctor d
        JOIN `user` u ON d.user_id = u.id
        WHERE d.id = ? AND u.status = 'approved'
        LIMIT 1
    ");
    $stmt->bind_param("i", $doc_id);
    $stmt->execute();
    $okDoc = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$okDoc) {
        $booking_error = "Invalid doctor selected.";
        redirect_with_anchor("#book-appointment");
    }

    // check availability: time in [start_time, end_time)
    $stmt = $conn->prepare("
        SELECT id
        FROM doctor_availability
        WHERE doctor_id = ? AND date = ?
          AND start_time <= ? AND end_time > ?
        LIMIT 1
    ");
    $stmt->bind_param("isss", $doc_id, $date, $time, $time);
    $stmt->execute();
    $slot = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$slot) {
        $booking_error = "Selected time is not available!";
        redirect_with_anchor("#book-appointment");
    }

    // prevent double booking
    $stmt = $conn->prepare("
        SELECT id FROM appointments
        WHERE doctor_id = ? AND date = ? AND time = ? AND status = 'pending'
        LIMIT 1
    ");
    $stmt->bind_param("iss", $doc_id, $date, $time);
    $stmt->execute();
    $already = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($already) {
        $booking_error = "That slot is already booked. Pick another time.";
        redirect_with_anchor("#book-appointment");
    }

    try {
        $stmt = $conn->prepare("
            INSERT INTO appointments (patient_id, doctor_id, date, time, status)
            VALUES (?, ?, ?, ?, 'pending')
        ");
        $stmt->bind_param("iiss", $patient_id, $doc_id, $date, $time);
        $stmt->execute();
        $stmt->close();
        $booking_message = "Appointment booked successfully!";
    } catch (mysqli_sql_exception $e) {
        $booking_error = "Booking failed: " . $e->getMessage();
    }

    redirect_with_anchor("#book-appointment");
}

// ---------- Change password ----------
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["change_password"])) {
    $current_password = $_POST["current_password"] ?? "";
    $new_password = $_POST["new_password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";

    if ($new_password !== $confirm_password) {
        $password_error = "New password and confirm password do not match.";
        redirect_with_anchor("#settings");
    }
    if (strlen($new_password) < 6) {
        $password_error = "New password must be at least 6 characters.";
        redirect_with_anchor("#settings");
    }

    $stmt = $conn->prepare("SELECT password FROM `user` WHERE id = ? LIMIT 1");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row || !password_verify($current_password, $row["password"])) {
        $password_error = "Current password is incorrect.";
        redirect_with_anchor("#settings");
    }

    $hashed = password_hash($new_password, PASSWORD_DEFAULT);
    $stmt = $conn->prepare("UPDATE `user` SET password = ? WHERE id = ?");
    $stmt->bind_param("si", $hashed, $user_id);
    $stmt->execute();
    $stmt->close();

    $password_success = "Password changed successfully!";
    redirect_with_anchor("#settings");
}

// ---------- Patient: generate graphs on load ----------
if ($role === "patient" && $patient_id) {
    run_graphs($python_bin, $python_script, $patient_id, $graphs_dir_fs, $graph_error);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title><?php echo $role === 'patient' ? 'Patient' : 'Doctor'; ?> Dashboard</title>
  <style>
    :root{
      --bg:#0b1220; --card:#101e36; --muted:#9fb0c7; --text:#e9f1ff;
      --accent:#4f8cff; --accent2:#00c4cc; --danger:#ff4d6d; --success:#22c55e;
      --border:rgba(255,255,255,.08); --shadow: 0 18px 45px rgba(0,0,0,.35); --radius:18px;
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
      color: rgba(233,241,255,.9);
      background: rgba(255,255,255,.03);
      transition: .2s;
    }
    .nav a:hover{ border-color: var(--border); background: rgba(255,255,255,.06); transform: translateY(-1px); }
    .nav a .ic{ width:18px; height:18px; opacity:.9; }
    .nav .logout{ margin-top: 10px; background: rgba(255,77,109,.08); border-color: rgba(255,77,109,.25); }
    .nav .logout:hover{ background: rgba(255,77,109,.14); }

    .main{ flex:1; padding: 22px; }
    .topbar{ display:flex; gap:12px; align-items:center; justify-content:space-between; margin-bottom: 16px; }
    .hello h2{ margin:0; font-size: 20px; }
    .hello p{ margin:6px 0 0; color: var(--muted); font-size: 13px; }

    .pill{
      display:flex; align-items:center; gap:10px;
      padding: 10px 12px; border-radius: 999px;
      border: 1px solid var(--border);
      background: rgba(255,255,255,.04);
    }
    .pill .dot{
      width:10px; height:10px; border-radius: 50%;
      background: var(--success);
      box-shadow: 0 0 0 6px rgba(34,197,94,.12);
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
    .card-head{ display:flex; align-items:flex-start; justify-content:space-between; gap:12px; margin-bottom: 12px; }
    .card h3{ margin:0; font-size: 16px; }
    .sub{ margin:6px 0 0; color: var(--muted); font-size: 12px; }
    .badge{
      padding: 6px 10px; border-radius: 999px;
      font-size: 12px; border: 1px solid var(--border);
      background: rgba(255,255,255,.04); white-space:nowrap;
    }

    .row{ display:flex; gap:10px; flex-wrap:wrap; }
    .kpi{
      flex:1; min-width: 180px; padding: 14px;
      border-radius: 16px; border: 1px solid var(--border);
      background: rgba(255,255,255,.04);
    }
    .kpi b{ display:block; font-size: 18px; margin-top: 6px; }
    .kpi span{ color: var(--muted); font-size: 12px; }

    .two-col{ display:grid; grid-template-columns: 1fr 1fr; gap: 16px; }
    .hr{ height:1px; background: rgba(255,255,255,.08); margin: 10px 0; }

    .table{
      width:100%; border-collapse: collapse; overflow:hidden;
      border-radius: 14px; border: 1px solid var(--border);
    }
    .table th, .table td{
      text-align:left; padding: 10px 10px;
      border-bottom: 1px solid rgba(255,255,255,.06);
      font-size: 13px;
    }
    .table th{ background: rgba(255,255,255,.05); font-weight: 600; }

    .form{ display:grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-top: 10px; }
    .form.one{ grid-template-columns: 1fr; }
    label{ font-size: 12px; color: var(--muted); }
    input, select{
      width:100%; padding: 10px 12px; border-radius: 12px;
      border: 1px solid rgba(255,255,255,.12);
      background: rgba(0,0,0,.20); color: var(--text); outline: none;
    }
    .btn{
      padding: 10px 12px; border-radius: 12px;
      border: 1px solid rgba(79,140,255,.45);
      background: linear-gradient(135deg, rgba(79,140,255,.95), rgba(0,196,204,.75));
      color:#081225; font-weight: 700; cursor:pointer;
    }
    .msg{
      margin-top: 10px; padding: 10px 12px;
      border-radius: 14px; border: 1px solid var(--border);
      background: rgba(255,255,255,.04);
      font-size: 13px; white-space: pre-wrap;
    }
    .msg.ok{ border-color: rgba(34,197,94,.35); background: rgba(34,197,94,.08); }
    .msg.err{ border-color: rgba(255,77,109,.35); background: rgba(255,77,109,.08); }

    .graphs{ display:grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-top: 10px; }
    .graphbox{ border: 1px solid var(--border); background: rgba(255,255,255,.03); border-radius: 16px; padding: 12px; }
    .graphbox h4{ margin:0 0 10px; font-size: 13px; }
    .graph-img{ width:100%; border-radius: 12px; border: 1px solid rgba(255,255,255,.08); }

    @media (max-width: 1000px){ .two-col{ grid-template-columns: 1fr; } }
    @media (max-width: 900px){ .graphs{ grid-template-columns: 1fr; } }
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
      <div class="logo">❤</div>
      <div>
        <h1>Medical Portal</h1>
        <p><?php echo $role === "patient" ? "Patient Dashboard" : "Doctor Dashboard"; ?></p>
      </div>
    </div>

    <nav class="nav">
      <a href="index.php">Home</a>
      <a href="#profile">Profile</a>

      <?php if ($role === "patient") { ?>
        <a href="#appointments">Appointments</a>
        <a href="#vitals">Health Vitals</a>
        <a href="#book-appointment">Book Appointment</a>
      <?php } else { ?>
        <a href="#patients">My Patients</a>
        <a href="#appointments">Appointments</a>
        <a href="#availability">Availability</a>
        <a href="#enter-vitals">Enter Vitals</a>
      <?php } ?>

      <a href="#settings">Settings</a>
      <a class="logout" href="logout.php">Logout</a>
    </nav>
  </aside>

  <main class="main">
    <div class="topbar">
      <div class="hello">
        <h2>Welcome, <?php echo htmlspecialchars($user["name"]); ?> 👋</h2>
        <p><?php echo $role === "patient" ? "Track your health, appointments and progress." : "Manage your schedule, patients and vitals."; ?></p>
      </div>
      <div class="pill">
        <div class="dot"></div>
        <div>
          <strong><?php echo strtoupper($role); ?></strong><br/>
          <span><?php echo htmlspecialchars($user["email"]); ?></span>
        </div>
      </div>
    </div>

    <!-- KPI -->
    <div class="card">
      <div class="card-head">
        <div><h3>Overview</h3><div class="sub">Quick snapshot</div></div>
        <span class="badge"><?php echo date("D, d M Y"); ?></span>
      </div>

      <div class="row">
        <?php
        if ($role === "patient" && $patient_id) {
            $stmt = $conn->prepare("SELECT COUNT(*) AS c FROM appointments WHERE patient_id = ? AND status='pending'");
            $stmt->bind_param("i", $patient_id);
            $stmt->execute();
            $pendingCount = (int)($stmt->get_result()->fetch_assoc()["c"] ?? 0);
            $stmt->close();

            $stmt = $conn->prepare("SELECT COUNT(*) AS c FROM vitals WHERE user_id = ?");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $vitalsCount = (int)($stmt->get_result()->fetch_assoc()["c"] ?? 0);
            $stmt->close();
        } elseif ($role === "doctor" && $doctor_id) {
            $stmt = $conn->prepare("SELECT COUNT(*) AS c FROM appointments WHERE doctor_id = ? AND status='pending'");
            $stmt->bind_param("i", $doctor_id);
            $stmt->execute();
            $pendingCount = (int)($stmt->get_result()->fetch_assoc()["c"] ?? 0);
            $stmt->close();

            $stmt = $conn->prepare("SELECT COUNT(*) AS c FROM doctor_availability WHERE doctor_id = ?");
            $stmt->bind_param("i", $doctor_id);
            $stmt->execute();
            $availCount = (int)($stmt->get_result()->fetch_assoc()["c"] ?? 0);
            $stmt->close();
        }
        ?>

        <?php if ($role === "patient") { ?>
          <div class="kpi"><span>Pending Appointments</span><b><?php echo (int)($pendingCount ?? 0); ?></b></div>
          <div class="kpi"><span>Vitals Records</span><b><?php echo (int)($vitalsCount ?? 0); ?></b></div>
          <div class="kpi"><span>Status</span><b>Approved</b></div>
        <?php } else { ?>
          <div class="kpi"><span>Upcoming Appointments</span><b><?php echo (int)($pendingCount ?? 0); ?></b></div>
          <div class="kpi"><span>Availability Slots</span><b><?php echo (int)($availCount ?? 0); ?></b></div>
          <div class="kpi"><span>Status</span><b>Approved</b></div>
        <?php } ?>
      </div>
    </div>

    <!-- Profile -->
    <div class="card" id="profile">
      <div class="card-head">
        <div><h3><?php echo $role === "patient" ? "Patient Profile" : "Doctor Profile"; ?></h3><div class="sub">Your details</div></div>
        <span class="badge"><a href="edit_profile.php">Edit Profile</a></span>
      </div>

      <div class="two-col">
        <div class="card" style="box-shadow:none; border-radius:16px;">
          <h3 style="margin-bottom:6px;">Basic Info</h3>
          <div class="hr"></div>
          <p><b>Name:</b> <?php echo htmlspecialchars($user["name"]); ?></p>
          <p><b>Email:</b> <?php echo htmlspecialchars($user["email"]); ?></p>
          <p><b>Role:</b> <?php echo htmlspecialchars($role); ?></p>
        </div>

        <div class="card" style="box-shadow:none; border-radius:16px;">
          <h3 style="margin-bottom:6px;">Details</h3>
          <div class="hr"></div>
          <?php if ($role === "patient") { ?>
            <p><b>Medical History:</b> <?php echo htmlspecialchars($patient_data["medical_history"] ?? "Not provided"); ?></p>
            <p><b>Blood Group:</b> <?php echo htmlspecialchars($patient_data["blood_group"] ?? "Not provided"); ?></p>
            <p><b>Allergies:</b> <?php echo htmlspecialchars($patient_data["allergies"] ?? "None"); ?></p>
            <p><b>Emergency Contact:</b> <?php echo htmlspecialchars($patient_data["emergency_contact"] ?? "Not provided"); ?></p>
          <?php } else { ?>
            <p><b>Specialization:</b> <?php echo htmlspecialchars($doctor_data["specialization"] ?? "Not specified"); ?></p>
            <p><b>License No:</b> <?php echo htmlspecialchars($doctor_data["medical_license_number"] ?? "Not specified"); ?></p>
            <p><b>Hospital/Clinic:</b> <?php echo htmlspecialchars($doctor_data["hospital_clinic_name"] ?? "Not specified"); ?></p>
            <p><b>Experience:</b> <?php echo htmlspecialchars((string)($doctor_data["years_of_experience"] ?? 0)); ?> yrs</p>
          <?php } ?>
        </div>
      </div>
    </div>

    <!-- ✅ APPOINTMENTS (FIXED: no elseif parse issue) -->
    <div class="card" id="appointments">
      <div class="card-head">
        <div><h3>Upcoming Appointments</h3><div class="sub">Pending only</div></div>
      </div>

      <?php if ($role === "patient") { ?>

        <?php if (!$patient_id) { ?>
          <div class="msg err">Patient profile missing.</div>
        <?php } else { ?>

          <?php
            $stmt = $conn->prepare("
              SELECT a.date, a.time, u.name AS doctor_name
              FROM appointments a
              JOIN doctor d ON a.doctor_id = d.id
              JOIN `user` u ON d.user_id = u.id
              WHERE a.patient_id = ? AND a.status='pending'
              ORDER BY a.date, a.time
              LIMIT 15
            ");
            $stmt->bind_param("i", $patient_id);
            $stmt->execute();
            $res = $stmt->get_result();
          ?>

          <?php if ($res && $res->num_rows > 0) { ?>
            <table class="table">
              <tr><th>Date</th><th>Time</th><th>Doctor</th></tr>
              <?php while ($r = $res->fetch_assoc()) { ?>
                <tr>
                  <td><?php echo htmlspecialchars($r["date"]); ?></td>
                  <td><?php echo htmlspecialchars($r["time"]); ?></td>
                  <td><?php echo htmlspecialchars($r["doctor_name"]); ?></td>
                </tr>
              <?php } ?>
            </table>
          <?php } else { ?>
            <div class="msg">No upcoming appointments.</div>
          <?php } ?>

          <?php $stmt->close(); ?>

        <?php } ?>

      <?php } else { ?>

        <?php if (!$doctor_id) { ?>
          <div class="msg err">Doctor profile missing.</div>
        <?php } else { ?>

          <?php
            $stmt = $conn->prepare("
              SELECT a.date, a.time, u.name AS patient_name
              FROM appointments a
              JOIN patients p ON a.patient_id = p.id
              JOIN `user` u ON p.user_id = u.id
              WHERE a.doctor_id = ? AND a.status='pending'
              ORDER BY a.date, a.time
              LIMIT 15
            ");
            $stmt->bind_param("i", $doctor_id);
            $stmt->execute();
            $res = $stmt->get_result();
          ?>

          <?php if ($res && $res->num_rows > 0) { ?>
            <table class="table">
              <tr><th>Date</th><th>Time</th><th>Patient</th></tr>
              <?php while ($r = $res->fetch_assoc()) { ?>
                <tr>
                  <td><?php echo htmlspecialchars($r["date"]); ?></td>
                  <td><?php echo htmlspecialchars($r["time"]); ?></td>
                  <td><?php echo htmlspecialchars($r["patient_name"]); ?></td>
                </tr>
              <?php } ?>
            </table>
          <?php } else { ?>
            <div class="msg">No upcoming appointments.</div>
          <?php } ?>

          <?php $stmt->close(); ?>

        <?php } ?>

      <?php } ?>
    </div>

    <?php if ($role === "patient") { ?>
      <!-- Vitals + Graphs -->
      <div class="card" id="vitals">
        <div class="card-head">
          <div><h3>Health Vitals</h3><div class="sub">Graphs auto-generated</div></div>
          <span class="badge"><?php echo htmlspecialchars($graphs_dir_url); ?>/</span>
        </div>

        <?php if ($graph_error) { ?>
          <div class="msg err"><?php echo htmlspecialchars($graph_error); ?></div>
        <?php } ?>

        <?php if ($patient_id) { ?>
          <div class="graphs">
            <div class="graphbox">
              <h4>Blood Pressure</h4>
              <?php
                echo graph_img(
                    $graphs_dir_fs . "\\blood_pressure_{$patient_id}.png",
                    $graphs_dir_url . "/blood_pressure_{$patient_id}.png",
                    "Blood Pressure"
                );
              ?>
            </div>

            <div class="graphbox">
              <h4>Sugar Level</h4>
              <?php
                echo graph_img(
                    $graphs_dir_fs . "\\sugar_level_{$patient_id}.png",
                    $graphs_dir_url . "/sugar_level_{$patient_id}.png",
                    "Sugar Level"
                );
              ?>
            </div>

            <div class="graphbox">
              <h4>Weight</h4>
              <?php
                echo graph_img(
                    $graphs_dir_fs . "\\weight_{$patient_id}.png",
                    $graphs_dir_url . "/weight_{$patient_id}.png",
                    "Weight"
                );
              ?>
            </div>

            <div class="graphbox">
              <h4>Heart Rate</h4>
              <?php
                echo graph_img(
                    $graphs_dir_fs . "\\heart_rate_{$patient_id}.png",
                    $graphs_dir_url . "/heart_rate_{$patient_id}.png",
                    "Heart Rate"
                );
              ?>
            </div>
          </div>
        <?php } else { ?>
          <div class="msg err">Patient profile not found.</div>
        <?php } ?>
      </div>

      <!-- Book Appointment -->
      <div class="card" id="book-appointment">
        <div class="card-head">
          <div><h3>Book Appointment</h3><div class="sub">Choose doctor + date + time</div></div>
        </div>

        <form method="POST" class="form one" action="">
          <div>
            <label>Select Doctor</label>
            <select name="doctor_id" required>
              <option value="">Choose a Doctor</option>
              <?php
                $res = $conn->query("
                  SELECT d.id, u.name, d.specialization
                  FROM doctor d
                  JOIN `user` u ON d.user_id = u.id
                  WHERE u.status='approved'
                  ORDER BY u.name
                ");
                if ($res) {
                  while ($doc = $res->fetch_assoc()) {
                    echo "<option value='" . (int)$doc["id"] . "'>" .
                      htmlspecialchars($doc["name"]) . " (" . htmlspecialchars($doc["specialization"] ?? "") . ")" .
                      "</option>";
                  }
                }
              ?>
            </select>
          </div>

          <div class="two-col">
            <div>
              <label>Date</label>
              <input type="date" name="date" required>
            </div>
            <div>
              <label>Time</label>
              <input type="time" name="time" required>
            </div>
          </div>

          <button class="btn" type="submit" name="book_appointment">Book Appointment</button>

          <?php if ($booking_message) { ?><div class="msg ok"><?php echo htmlspecialchars($booking_message); ?></div><?php } ?>
          <?php if ($booking_error) { ?><div class="msg err"><?php echo htmlspecialchars($booking_error); ?></div><?php } ?>
        </form>
      </div>

    <?php } else { ?>

      <!-- Doctor: My Patients -->
      <div class="card" id="patients">
        <div class="card-head">
          <div><h3>My Patients</h3><div class="sub">Patients who booked you</div></div>
        </div>

        <?php if (!$doctor_id) { ?>
          <div class="msg err">Doctor profile not found.</div>
        <?php } else { ?>
          <?php
            $stmt = $conn->prepare("
              SELECT u.name, u.email, p.medical_history
              FROM appointments a
              JOIN patients p ON a.patient_id = p.id
              JOIN `user` u ON p.user_id = u.id
              WHERE a.doctor_id = ?
              GROUP BY u.id
              ORDER BY u.name
              LIMIT 10
            ");
            $stmt->bind_param("i", $doctor_id);
            $stmt->execute();
            $res = $stmt->get_result();
          ?>

          <?php if ($res && $res->num_rows > 0) { ?>
            <table class="table">
              <tr><th>Name</th><th>Email</th><th>Medical History</th></tr>
              <?php while ($p = $res->fetch_assoc()) { ?>
                <tr>
                  <td><?php echo htmlspecialchars($p["name"]); ?></td>
                  <td><?php echo htmlspecialchars($p["email"]); ?></td>
                  <td><?php echo htmlspecialchars($p["medical_history"] ?? ""); ?></td>
                </tr>
              <?php } ?>
            </table>
          <?php } else { ?>
            <div class="msg">No patients yet.</div>
          <?php } ?>

          <?php $stmt->close(); ?>
        <?php } ?>
      </div>

      <!-- Doctor: Availability -->
      <div class="card" id="availability">
        <div class="card-head">
          <div><h3>Set Availability</h3><div class="sub">Add working slots</div></div>
        </div>

        <form method="POST" class="form" action="">
          <div>
            <label>Date</label>
            <input type="date" name="date" required>
          </div>
          <div>
            <label>Start Time</label>
            <input type="time" name="start_time" required>
          </div>
          <div>
            <label>End Time</label>
            <input type="time" name="end_time" required>
          </div>
          <div style="display:flex; align-items:flex-end;">
            <button class="btn" type="submit" name="add_slot" style="width:100%;">Add Slot</button>
          </div>
        </form>

        <?php if ($availability_error) { ?><div class="msg err"><?php echo htmlspecialchars($availability_error); ?></div><?php } ?>

        <div class="hr"></div>
        <h3 style="margin:0 0 10px;">Current Availability</h3>

        <?php
          if ($doctor_id) {
            $stmt = $conn->prepare("
              SELECT date, start_time, end_time
              FROM doctor_availability
              WHERE doctor_id = ?
              ORDER BY date, start_time
              LIMIT 15
            ");
            $stmt->bind_param("i", $doctor_id);
            $stmt->execute();
            $res = $stmt->get_result();
          }
        ?>

        <?php if (!empty($doctor_id) && $res && $res->num_rows > 0) { ?>
          <table class="table">
            <tr><th>Date</th><th>Start</th><th>End</th></tr>
            <?php while ($s = $res->fetch_assoc()) { ?>
              <tr>
                <td><?php echo htmlspecialchars($s["date"]); ?></td>
                <td><?php echo htmlspecialchars($s["start_time"]); ?></td>
                <td><?php echo htmlspecialchars($s["end_time"]); ?></td>
              </tr>
            <?php } ?>
          </table>
        <?php } else { ?>
          <div class="msg">No slots added yet.</div>
        <?php } ?>
        <?php if (!empty($doctor_id)) { $stmt->close(); } ?>
      </div>

      <!-- Doctor: Enter Vitals -->
      <div class="card" id="enter-vitals">
        <div class="card-head">
          <div><h3>Enter Patient Vitals</h3><div class="sub">Submit to generate graphs</div></div>
        </div>

        <form method="POST" class="form" action="">
          <div>
            <label>Select Patient</label>
            <select name="patient_id" required>
              <option value="">-- Select Patient --</option>
              <?php foreach ($patients as $p) { ?>
                <option value="<?php echo (int)$p["id"]; ?>"><?php echo htmlspecialchars($p["name"]); ?></option>
              <?php } ?>
            </select>
          </div>
          <div>
            <label>Date</label>
            <input type="date" name="date" required>
          </div>
          <div>
            <label>Blood Pressure (e.g. 120/80)</label>
            <input type="text" name="blood_pressure" placeholder="120/80" required>
          </div>
          <div>
            <label>Sugar Level (mg/dL)</label>
            <input type="number" name="sugar_level" placeholder="110" required>
          </div>
          <div>
            <label>Weight (kg)</label>
            <input type="number" step="0.1" name="weight" placeholder="70.5" required>
          </div>
          <div>
            <label>Heart Rate (bpm)</label>
            <input type="number" name="heart_rate" placeholder="72" required>
          </div>

          <div style="grid-column:1/-1;">
            <button class="btn" type="submit" name="submit_vitals" style="width:100%;">Submit Vitals</button>
          </div>
        </form>

        <?php if ($vitals_success) { ?><div class="msg ok"><?php echo htmlspecialchars($vitals_success); ?></div><?php } ?>
        <?php if ($vitals_error) { ?><div class="msg err"><?php echo htmlspecialchars($vitals_error); ?></div><?php } ?>
        <?php if ($graph_error) { ?><div class="msg err"><?php echo htmlspecialchars($graph_error); ?></div><?php } ?>
      </div>

    <?php } ?>

    <!-- Settings -->
    <div class="card" id="settings">
      <div class="card-head">
        <div><h3>Settings</h3><div class="sub">Change password</div></div>
      </div>

      <form method="POST" class="form" action="">
        <div>
          <label>Current Password</label>
          <input type="password" name="current_password" required>
        </div>
        <div>
          <label>New Password</label>
          <input type="password" name="new_password" required>
        </div>
        <div style="grid-column:1/-1;">
          <label>Confirm New Password</label>
          <input type="password" name="confirm_password" required>
        </div>
        <div style="grid-column:1/-1;">
          <button class="btn" type="submit" name="change_password" style="width:100%;">Change Password</button>
        </div>
      </form>

      <?php if ($password_success) { ?><div class="msg ok"><?php echo htmlspecialchars($password_success); ?></div><?php } ?>
      <?php if ($password_error) { ?><div class="msg err"><?php echo htmlspecialchars($password_error); ?></div><?php } ?>
    </div>

  </main>
</div>
</body>
</html>
