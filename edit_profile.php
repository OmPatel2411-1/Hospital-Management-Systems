<?php
require_once "db.php";

if (empty($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

$user_id = (int)$_SESSION["user_id"];

// Load user + role from DB (don’t trust session role)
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

$role = $user["role"];

// Load role-specific profile
if ($role === "patient") {
    $stmt = $conn->prepare("SELECT * FROM patients WHERE user_id = ? LIMIT 1");
} else {
    $stmt = $conn->prepare("SELECT * FROM doctor WHERE user_id = ? LIMIT 1");
}
$stmt->bind_param("i", $user_id);
$stmt->execute();
$profile_data = $stmt->get_result()->fetch_assoc();
$stmt->close();

$error = "";

// Handle form submit
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $name = trim($_POST["name"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($name === "") {
        $error = "Name is required.";
    } else {
        try {
            $conn->begin_transaction();

            // Update `user`
            if ($password !== "") {
                if (strlen($password) < 6) {
                    throw new Exception("Password must be at least 6 characters.");
                }
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("UPDATE `user` SET name = ?, password = ? WHERE id = ?");
                $stmt->bind_param("ssi", $name, $hashed_password, $user_id);
            } else {
                $stmt = $conn->prepare("UPDATE `user` SET name = ? WHERE id = ?");
                $stmt->bind_param("si", $name, $user_id);
            }
            $stmt->execute();
            $stmt->close();

            // Update role-specific table
            if ($role === "patient") {
                $medical_history = trim($_POST["medical_history"] ?? "");
                $blood_group = trim($_POST["blood_group"] ?? "");
                $allergies = trim($_POST["allergies"] ?? "");
                $emergency_contact = trim($_POST["emergency_contact"] ?? "");

                $stmt = $conn->prepare("
                    UPDATE patients
                    SET medical_history = ?, blood_group = ?, allergies = ?, emergency_contact = ?
                    WHERE user_id = ?
                ");
                $stmt->bind_param("ssssi", $medical_history, $blood_group, $allergies, $emergency_contact, $user_id);
                $stmt->execute();
                $stmt->close();
            } else { // doctor
                $specialization = trim($_POST["specialization"] ?? "");
                $medical_license_number = trim($_POST["medical_license_number"] ?? "");
                $hospital_clinic_name = trim($_POST["hospital_clinic_name"] ?? "");
                $years_of_experience = (int)($_POST["years_of_experience"] ?? 0);

                // Store license as NULL if blank (matches schema)
                $licenseOrNull = $medical_license_number === "" ? null : $medical_license_number;

                $stmt = $conn->prepare("
                    UPDATE doctor
                    SET specialization = ?, medical_license_number = ?, hospital_clinic_name = ?, years_of_experience = ?
                    WHERE user_id = ?
                ");
                // s s s i i
                $stmt->bind_param("sssii", $specialization, $licenseOrNull, $hospital_clinic_name, $years_of_experience, $user_id);
                $stmt->execute();
                $stmt->close();
            }

            $conn->commit();
            header("Location: dashboard.php");
            exit();
        } catch (Throwable $e) {
            $conn->rollback();
            $error = $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Profile - Medical Portal</title>
    <style>
        body { font-family: 'Segoe UI', sans-serif; background-color: #f0f4f8; padding: 20px; }
        .form-container { background-color: white; padding: 30px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1); max-width: 600px; margin: auto; }
        h2 { color: #007bff; text-align: center; margin-bottom: 20px; }
        .error { color: red; text-align: center; margin-bottom: 15px; }
        label { display: block; margin: 10px 0 5px; }
        input, select, textarea { width: 100%; padding: 10px; margin-bottom: 15px; border: 1px solid #ddd; border-radius: 5px; }
        button { width: 100%; padding: 10px; background-color: #007bff; color: white; border: none; border-radius: 5px; cursor: pointer; }
        button:hover { background-color: #0056b3; }
    </style>
</head>
<body>
<div class="form-container">
    <h2>Edit Profile</h2>

    <?php if ($error !== "") { ?>
        <p class="error"><?php echo htmlspecialchars($error); ?></p>
    <?php } ?>

    <form method="POST" action="">
        <label>Name</label>
        <input type="text" name="name" value="<?php echo htmlspecialchars($user['name']); ?>" required>

        <label>Password (leave blank to keep current)</label>
        <input type="password" name="password" placeholder="Enter new password">

        <?php if ($role === 'patient') { ?>
            <label>Medical History</label>
            <textarea name="medical_history"><?php echo htmlspecialchars($profile_data['medical_history'] ?? ''); ?></textarea>

            <label>Blood Group</label>
            <input type="text" name="blood_group" value="<?php echo htmlspecialchars($profile_data['blood_group'] ?? ''); ?>">

            <label>Allergies</label>
            <textarea name="allergies"><?php echo htmlspecialchars($profile_data['allergies'] ?? ''); ?></textarea>

            <label>Emergency Contact</label>
            <input type="text" name="emergency_contact" value="<?php echo htmlspecialchars($profile_data['emergency_contact'] ?? ''); ?>">
        <?php } else { ?>
            <label>Specialization</label>
            <input type="text" name="specialization" value="<?php echo htmlspecialchars($profile_data['specialization'] ?? ''); ?>">

            <label>Medical License Number</label>
            <input type="text" name="medical_license_number" value="<?php echo htmlspecialchars($profile_data['medical_license_number'] ?? ''); ?>">

            <label>Hospital/Clinic Name</label>
            <input type="text" name="hospital_clinic_name" value="<?php echo htmlspecialchars($profile_data['hospital_clinic_name'] ?? ''); ?>">

            <label>Years of Experience</label>
            <input type="number" name="years_of_experience" value="<?php echo htmlspecialchars((string)($profile_data['years_of_experience'] ?? 0)); ?>">
        <?php } ?>

        <button type="submit">Save Changes</button>
    </form>
</div>
</body>
</html>
