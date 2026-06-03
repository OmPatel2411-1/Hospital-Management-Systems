<?php

if (!empty($_SESSION["user_id"]) && !empty($_SESSION["role"])) {
  // Admin -> admin.php, others -> dashboard.php
  header("Location: " . ($_SESSION["role"] === "admin" ? "admin.php" : "dashboard.php"));
  exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Medical Portal</title>
  <style>
    :root{
      --bg:#0b1220;
      --card:#0f1a2e;
      --muted:#9fb0c7;
      --text:#e9f1ff;
      --accent:#4f8cff;
      --accent2:#00c4cc;
      --border:rgba(255,255,255,.10);
      --shadow: 0 18px 45px rgba(0,0,0,.35);
      --radius:18px;
    }
    *{box-sizing:border-box}
    body{
      margin:0;
      font-family: ui-sans-serif, system-ui, -apple-system, Segoe UI, Roboto, Helvetica, Arial;
      color:var(--text);
      background:
        radial-gradient(1200px 600px at 20% 10%, rgba(79,140,255,.25), transparent 55%),
        radial-gradient(1000px 550px at 80% 0%, rgba(0,196,204,.18), transparent 55%),
        var(--bg);
    }
    a{text-decoration:none;color:inherit}
    .nav{
      position:sticky; top:0;
      display:flex; align-items:center; justify-content:space-between;
      padding:16px 22px;
      background: rgba(11,18,32,.65);
      backdrop-filter: blur(10px);
      border-bottom:1px solid var(--border);
      z-index:10;
    }
    .brand{display:flex;align-items:center;gap:10px}
    .logo{
      width:38px;height:38px;border-radius:12px;
      display:grid;place-items:center;
      background: linear-gradient(135deg, rgba(79,140,255,.95), rgba(0,196,204,.85));
      box-shadow: var(--shadow);
    }
    .brand b{font-size:14px;letter-spacing:.3px}
    .navlinks{display:flex;gap:10px;flex-wrap:wrap}
    .btn{
      padding:10px 14px;
      border-radius:12px;
      border:1px solid var(--border);
      background: rgba(255,255,255,.04);
      color: var(--text);
      font-weight:600;
      transition:.15s;
    }
    .btn:hover{transform: translateY(-1px); background: rgba(255,255,255,.07);}
    .btn.primary{
      border-color: rgba(79,140,255,.45);
      background: linear-gradient(135deg, rgba(79,140,255,.95), rgba(0,196,204,.75));
      color:#071022;
    }
    .hero{
      max-width:1100px;
      margin: 0 auto;
      padding: 56px 22px 20px;
      display:grid;
      grid-template-columns: 1.2fr .8fr;
      gap: 18px;
      align-items: center;
    }
    @media (max-width: 920px){ .hero{grid-template-columns:1fr; padding-top:28px;} }
    .title{
      font-size:44px; line-height:1.1; margin:0;
      letter-spacing:.2px;
    }
    .subtitle{
      margin:14px 0 22px;
      color: var(--muted);
      font-size:16px;
      max-width: 620px;
    }
    .actions{display:flex;gap:12px;flex-wrap:wrap}
    .card{
      background: linear-gradient(180deg, rgba(15,26,46,.96), rgba(10,18,32,.96));
      border: 1px solid var(--border);
      border-radius: var(--radius);
      box-shadow: var(--shadow);
      padding: 18px;
    }
    .mini{
      display:grid; gap:12px;
    }
    .stat{
      padding:14px;
      border-radius:16px;
      border:1px solid var(--border);
      background: rgba(255,255,255,.04);
    }
    .stat span{color:var(--muted);font-size:12px}
    .stat b{display:block;margin-top:6px;font-size:18px}
    .grid{
      max-width:1100px;
      margin: 0 auto;
      padding: 14px 22px 60px;
      display:grid;
      grid-template-columns: repeat(3, 1fr);
      gap: 14px;
    }
    @media (max-width: 920px){ .grid{grid-template-columns:1fr;} }
    .feature h3{margin:0 0 8px;font-size:16px}
    .feature p{margin:0;color:var(--muted);font-size:13px;line-height:1.5}
    .footer{
      padding:18px 22px;
      border-top:1px solid var(--border);
      color: var(--muted);
      text-align:center;
    }
  </style>
</head>
<body>

  <header class="nav">
    <div class="brand">
      <div class="logo">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none">
          <path d="M12 21s-7-4.35-9.5-8.5C.6 9 2.2 6 5.3 6c1.9 0 3.1 1 3.7 2 .6-1 1.8-2 3.7-2 3.1 0 4.7 3 2.8 6.5C19 16.65 12 21 12 21Z" stroke="white" stroke-width="1.7"/>
        </svg>
      </div>
      <div>
        <b>Medical Portal</b><br>
        <span style="color:var(--muted); font-size:12px;">Appointments • Vitals • Doctors</span>
      </div>
    </div>
    <div class="navlinks">
      <a class="btn" href="login.php">Login</a>
      <a class="btn primary" href="signup.php">Create Account</a>
    </div>
  </header>

  <section class="hero">
    <div class="card">
      <h1 class="title">Your healthcare, <span style="color:var(--accent2)">simplified</span>.</h1>
      <p class="subtitle">
        Book appointments, manage doctor availability, and track vitals with auto-generated graphs — all inside one secure portal.
      </p>
      <div class="actions">
        <a class="btn primary" href="login.php">Get Started</a>
        <a class="btn" href="signup.php">Sign Up</a>
      </div>
      <div style="height:12px"></div>
      <div class="mini">
        <div class="stat">
          <span>Fast onboarding</span>
          <b>Signup → Admin approval → Dashboard</b>
        </div>
        <div class="stat">
          <span>Vitals tracking</span>
          <b>BP • Sugar • Weight • HR graphs</b>
        </div>
      </div>
    </div>

    <div class="card">
      <h3 style="margin:0 0 10px;">Why people use this</h3>
      <div class="mini">
        <div class="stat"><span>Patients</span><b>See vitals + appointments</b></div>
        <div class="stat"><span>Doctors</span><b>Set availability + enter vitals</b></div>
        <div class="stat"><span>Admin</span><b>Approve users + manage records</b></div>
      </div>
    </div>
  </section>

  <section class="grid">
    <div class="card feature">
      <h3>Book Appointments</h3>
      <p>Pick a doctor, date and time. Availability is checked automatically.</p>
    </div>
    <div class="card feature">
      <h3>Doctor Availability</h3>
      <p>Doctors can add time slots. Duplicate slots are blocked.</p>
    </div>
    <div class="card feature">
      <h3>Vitals & Graphs</h3>
      <p>Doctors enter vitals. Python generates graphs that appear in patient dashboard.</p>
    </div>
  </section>

  <div class="footer">© <?php echo date("Y"); ?> Medical Portal • Built on PHP + MySQL (XAMPP)</div>

</body>
</html>