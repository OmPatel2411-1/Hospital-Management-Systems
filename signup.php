<?php
require_once "db.php";


if (!empty($_SESSION["user_id"]) && !empty($_SESSION["role"])) {
    header("Location: " . ($_SESSION["role"] === "admin" ? "admin.php" : "dashboard.php"));
    exit();
}

$signup_error = null;
$signup_success = null;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $name = trim($_POST["name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";
    $role = $_POST["role"] ?? "";

    if ($name === "" || $email === "" || $password === "" || ($role !== "patient" && $role !== "doctor")) {
        $signup_error = "Please fill all fields correctly.";
    } else {
        // check email exists
        $stmt = $conn->prepare("SELECT id FROM `user` WHERE email=? LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $exists = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($exists) {
            $signup_error = "Email already registered. Please login.";
        } else {
            $hashed = password_hash($password, PASSWORD_DEFAULT);

            $conn->begin_transaction();
            try {
                $stmt = $conn->prepare("INSERT INTO `user` (name, email, password, role, status) VALUES (?, ?, ?, ?, 'pending')");
                $stmt->bind_param("ssss", $name, $email, $hashed, $role);
                $stmt->execute();
                $new_user_id = $stmt->insert_id;
                $stmt->close();

                if ($role === "patient") {
                    $stmt = $conn->prepare("INSERT INTO patients (user_id, medical_history, blood_group, allergies, emergency_contact) VALUES (?, '', '', '', '')");
                    $stmt->bind_param("i", $new_user_id);
                    $stmt->execute();
                    $stmt->close();
                } else {
                    $stmt = $conn->prepare("INSERT INTO doctor (user_id, specialization, medical_license_number, hospital_clinic_name, years_of_experience) VALUES (?, '', '', '', 0)");
                    $stmt->bind_param("i", $new_user_id);
                    $stmt->execute();
                    $stmt->close();
                }

                $conn->commit();
                $signup_success = "Signup successful! Please wait for admin approval.";
            } catch (mysqli_sql_exception $e) {
                $conn->rollback();
                $signup_error = "Signup failed: " . $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Signup - Medical Portal</title>
  <style>
    :root{--bg:#0b1220;--card:#0f1a2e;--muted:#9fb0c7;--text:#e9f1ff;--accent:#4f8cff;--accent2:#00c4cc;--border:rgba(255,255,255,.10);--shadow:0 18px 45px rgba(0,0,0,.35);--r:18px;}
    *{box-sizing:border-box}
    body{
      margin:0; min-height:100vh;
      display:grid; place-items:center;
      font-family: ui-sans-serif, system-ui, -apple-system, Segoe UI, Roboto, Helvetica, Arial;
      color:var(--text);
      background:
        radial-gradient(1200px 600px at 20% 10%, rgba(79,140,255,.25), transparent 55%),
        radial-gradient(1000px 550px at 80% 0%, rgba(0,196,204,.18), transparent 55%),
        var(--bg);
      padding:22px;
    }
    .wrap{max-width:980px;width:100%;display:grid;grid-template-columns:1.1fr .9fr;gap:16px;}
    @media(max-width:920px){.wrap{grid-template-columns:1fr}}
    .card{
      background: linear-gradient(180deg, rgba(15,26,46,.96), rgba(10,18,32,.96));
      border:1px solid var(--border);
      border-radius:var(--r);
      box-shadow:var(--shadow);
      padding:18px;
    }
    .brand{display:flex;align-items:center;gap:10px;margin-bottom:10px}
    .logo{width:40px;height:40px;border-radius:12px;display:grid;place-items:center;background:linear-gradient(135deg, rgba(79,140,255,.95), rgba(0,196,204,.85));}
    h1{margin:8px 0 6px;font-size:22px}
    p{margin:0;color:var(--muted);font-size:13px;line-height:1.5}
    .msg{margin-top:12px;padding:10px 12px;border-radius:14px;border:1px solid var(--border);background:rgba(255,255,255,.04);font-size:13px}
    .msg.err{border-color:rgba(255,77,109,.35);background:rgba(255,77,109,.08)}
    .msg.ok{border-color:rgba(34,197,94,.35);background:rgba(34,197,94,.08)}
    label{display:block;margin:12px 0 6px;color:var(--muted);font-size:12px}
    input,select{
      width:100%;padding:10px 12px;border-radius:12px;
      border:1px solid rgba(255,255,255,.12);
      background:rgba(0,0,0,.20);color:var(--text);outline:none;
    }
    input:focus, select:focus{border-color:rgba(79,140,255,.55);box-shadow:0 0 0 6px rgba(79,140,255,.12)}
    .btn{
      width:100%;margin-top:12px;
      padding:10px 12px;border-radius:12px;
      border:1px solid rgba(79,140,255,.45);
      background: linear-gradient(135deg, rgba(79,140,255,.95), rgba(0,196,204,.75));
      color:#071022;font-weight:800;cursor:pointer;
      transition:.15s;
    }
    .btn:hover{transform:translateY(-1px);filter:brightness(1.05)}
    .link{margin-top:10px;font-size:13px;color:var(--muted);text-align:center}
    .link a{color:var(--text);text-decoration:underline}
    .side .stat{padding:14px;border-radius:16px;border:1px solid var(--border);background:rgba(255,255,255,.04);margin-top:12px}
    .side .stat span{color:var(--muted);font-size:12px}
    .side .stat b{display:block;margin-top:6px;font-size:16px}
  </style>
</head>
<body>
  <div class="wrap">
    <div class="card">
      <div class="brand">
        <div class="logo">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none">
            <path d="M12 21s-7-4.35-9.5-8.5C.6 9 2.2 6 5.3 6c1.9 0 3.1 1 3.7 2 .6-1 1.8-2 3.7-2 3.1 0 4.7 3 2.8 6.5C19 16.65 12 21 12 21Z" stroke="white" stroke-width="1.7"/>
          </svg>
        </div>
        <div>
          <div style="font-weight:800">Medical Portal</div>
          <div style="color:var(--muted);font-size:12px">Create account</div>
        </div>
      </div>

      <h1>Get started</h1>
      <p>Create your patient/doctor account. Admin will approve it before login.</p>

      <?php if ($signup_error): ?>
        <div class="msg err"><?php echo htmlspecialchars($signup_error); ?></div>
      <?php endif; ?>
      <?php if ($signup_success): ?>
        <div class="msg ok"><?php echo htmlspecialchars($signup_success); ?></div>
      <?php endif; ?>

      <form method="POST" action="">
        <label>Name</label>
        <input type="text" name="name" required>

        <label>Email</label>
        <input type="email" name="email" required>

        <label>Password</label>
        <input type="password" name="password" required>

        <label>Role</label>
        <select name="role" required>
          <option value="">Select Role</option>
          <option value="patient">Patient</option>
          <option value="doctor">Doctor</option>
        </select>

        <button class="btn" type="submit">Create Account</button>
        <div class="link">Already have an account? <a href="login.php">Login</a></div>
        <div class="link"><a href="index.php">← Back to Home</a></div>
      </form>
    </div>

    <div class="card side">
      <h1 style="margin-top:0">What happens next?</h1>
      <p>After signup your account stays in <b>pending</b> state until admin approves.</p>
      <div class="stat"><span>Step 1</span><b>Create account</b></div>
      <div class="stat"><span>Step 2</span><b>Admin approves</b></div>
      <div class="stat"><span>Step 3</span><b>Login & use dashboard</b></div>
    </div>
  </div>
</body>
</html>