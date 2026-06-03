<?php
require_once "db.php";


if (!empty($_SESSION["user_id"]) && !empty($_SESSION["role"])) {
    header("Location: " . ($_SESSION["role"] === "admin" ? "admin.php" : "dashboard.php"));
    exit();
}

$error = null;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($email === "" || $password === "") {
        $error = "Please enter both email and password.";
    } else {
        $stmt = $conn->prepare("SELECT id, name, email, role, status, password FROM `user` WHERE email=? LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($user && password_verify($password, $user["password"])) {
            if ($user["status"] !== "approved") {
                $error = "Your account is not approved yet.";
            } else {
                $_SESSION["user_id"] = (int)$user["id"];
                $_SESSION["role"] = $user["role"];
                header("Location: " . ($user["role"] === "admin" ? "admin.php" : "dashboard.php"));
                exit();
            }
        } else {
            $error = "Invalid email or password.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Login - Medical Portal</title>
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
    .msg{margin-top:12px;padding:10px 12px;border-radius:14px;border:1px solid rgba(255,77,109,.35);background:rgba(255,77,109,.08);font-size:13px}
    label{display:block;margin:12px 0 6px;color:var(--muted);font-size:12px}
    input{
      width:100%;padding:10px 12px;border-radius:12px;
      border:1px solid rgba(255,255,255,.12);
      background:rgba(0,0,0,.20);color:var(--text);outline:none;
    }
    input:focus{border-color:rgba(79,140,255,.55);box-shadow:0 0 0 6px rgba(79,140,255,.12)}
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
          <div style="color:var(--muted);font-size:12px">Secure login</div>
        </div>
      </div>

      <h1>Welcome back</h1>
      <p>Login to manage appointments, vitals and your profile.</p>

      <?php if ($error): ?>
        <div class="msg"><?php echo htmlspecialchars($error); ?></div>
      <?php endif; ?>

      <form method="POST" action="">
        <label>Email</label>
        <input type="email" name="email" required>

        <label>Password</label>
        <input type="password" name="password" required>

        <button class="btn" type="submit">Login</button>
        <div class="link">Don’t have an account? <a href="signup.php">Sign up</a></div>
        <div class="link"><a href="index.php">← Back to Home</a></div>
      </form>
    </div>

    <div class="card side">
      <h1 style="margin-top:0">What you can do</h1>
      <p>One portal for patients, doctors and admin.</p>
      <div class="stat"><span>Patients</span><b>View graphs + track vitals</b></div>
      <div class="stat"><span>Doctors</span><b>Enter vitals + manage schedule</b></div>
      <div class="stat"><span>Admin</span><b>Approve users + manage records</b></div>
    </div>
  </div>
</body>
</html>